<?php

namespace App\Services\Payroll;

use App\Models\LedgerEntry;
use App\Models\PayrollRun;
use App\Models\PayrollRunCorrection;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

final class PayrollRunCorrectionService
{
    private const CORRECTION_TYPES = ['earning', 'deduction', 'tax', 'insurance', 'employer_insurance', 'other'];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly ReverseFinancialTransaction $reversals,
        private readonly PostFinancialJournalEntry $journal,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Create a maker-owned draft. Every correction line changes one existing
     * account balance from the posted journal; debit and credit deltas must
     * balance exactly before the draft can be stored.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws JsonException
     */
    public function create(Workspace $workspace, User $actor, array $data): PayrollRunCorrection
    {
        $validated = Validator::make($data, [
            'run_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:80'],
            'lines.*.original_slip_id' => ['required', 'integer', 'min:1'],
            'lines.*.correction_type' => ['required', 'string', 'in:'.implode(',', self::CORRECTION_TYPES)],
            'lines.*.component_code' => ['required', 'string', 'max:48', 'regex:/^[A-Za-z0-9._-]+$/'],
            'lines.*.description' => ['required', 'string', 'min:2', 'max:180'],
            'lines.*.amount_delta' => ['required', 'numeric'],
            'lines.*.chart_account_id' => ['required', 'integer', 'min:1'],
        ])->validate();

        foreach ($validated['lines'] as $index => $line) {
            $rawAmount = $line['amount_delta'] ?? null;
            if ((! is_string($rawAmount) && ! is_int($rawAmount))
                || preg_match('/^-?(0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', (string) $rawAmount) !== 1) {
                throw ValidationException::withMessages([
                    "lines.{$index}.amount_delta" => 'تغییر مبلغ باید به‌صورت عدد صحیح یا رشته اعشاری دقیق و حداکثر با چهار رقم اعشار ارسال شود؛ مقدار شناور یا نمای علمی مجاز نیست.',
                ]);
            }
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $validated['run_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeCorrection($lockedWorkspace, $actor, $run->branch_id === null ? null : (int) $run->branch_id);

            if (! in_array($run->status, ['posted', 'locked'], true) || $run->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'run_id' => 'اصلاحیه فقط برای اجرای حقوق ثبت‌شده در دفترکل قابل ایجاد است.',
                ]);
            }

            $pendingCorrection = PayrollRunCorrection::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('original_run_id', $run->getKey())
                ->whereIn('status', ['draft', 'pending_review', 'approved'])
                ->lockForUpdate()
                ->exists();

            if ($pendingCorrection) {
                throw ValidationException::withMessages([
                    'run_id' => 'برای این اجرا یک اصلاحیه باز وجود دارد؛ ابتدا آن را ارسال، رد یا نهایی کنید.',
                ]);
            }

            $latestPostedCorrection = PayrollRunCorrection::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('original_run_id', $run->getKey())
                ->where('status', 'posted')
                ->orderByDesc('id')
                ->first(['journal_entry_id']);

            $effectiveJournalId = $latestPostedCorrection?->journal_entry_id
                ?? (int) $run->journal_entry_id;

            $entry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($effectiveJournalId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($entry->type !== 'journal'
                || DB::table('ledger_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('reversal_of_id', $entry->getKey())
                    ->exists()) {
                throw ValidationException::withMessages([
                    'run_id' => 'ثبت مؤثر اجرای حقوق قبلاً برگشت خورده یا دیگر قابل اصلاح نیست.',
                ]);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

            if (! $organization
                || strtoupper((string) $organization->currency) !== strtoupper((string) $entry->currency)
                || strtoupper((string) $run->currency) !== strtoupper((string) $entry->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'ارز اجرای حقوق، سند دفترکل و ارز مبنای سازمان یکسان نیست.',
                ]);
            }

            $workspaceTimezone = filled($organization->timezone)
                ? (string) $organization->timezone
                : (string) config('app.timezone', 'UTC');

            $slips = DB::table('payroll_slips')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('run_id', $run->getKey())
                ->orderBy('id')
                ->get(['id', 'employee_id', 'branch_id', 'gross_amount', 'deduction_amount', 'tax_amount',
                    'employee_insurance_amount', 'employer_insurance_amount', 'net_amount', 'currency']);

            if ($slips->isEmpty() || $slips->count() !== (int) $run->employee_count) {
                throw ValidationException::withMessages([
                    'run_id' => 'فیش‌های اجرای اصلی کامل نیستند؛ اصلاحیه ساخته نشد.',
                ]);
            }

            $slipsById = $slips->keyBy('id');
            $journalLines = DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('ledger_entry_id', $entry->getKey())
                ->orderBy('line_number')
                ->lockForUpdate()
                ->get(['chart_account_id', 'side', 'amount']);

            $accountBalances = $this->accountBalances($journalLines);
            if (count($accountBalances) < 2) {
                throw ValidationException::withMessages([
                    'run_id' => 'سند حقوق ساختار حسابداری قابل اصلاح ندارد.',
                ]);
            }

            $chartAccountIds = array_keys($accountBalances);
            $chartAccounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $chartAccountIds)
                ->where('is_active', true)
                ->get(['id', 'account_type'])
                ->keyBy('id');

            if ($chartAccounts->count() !== count($chartAccountIds)) {
                throw ValidationException::withMessages([
                    'run_id' => 'حساب‌های معین سند اصلی باید فعال و متعلق به همین فضای کاری باشند.',
                ]);
            }

            $normalizedLines = [];
            $debitDelta = '0.0000';
            $creditDelta = '0.0000';
            $accountDeltas = [];
            $slipDeltas = [];
            $uniqueLineKeys = [];

            foreach ($validated['lines'] as $index => $line) {
                $slipId = (int) $line['original_slip_id'];
                $slip = $slipsById->get($slipId);
                $accountId = (int) $line['chart_account_id'];

                if (! $slip) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.original_slip_id" => 'فیش انتخاب‌شده متعلق به اجرای حقوق اصلی نیست.',
                    ]);
                }

                if (! isset($accountBalances[$accountId])) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.chart_account_id" => 'حساب انتخاب‌شده در سند دفترکل مؤثر اجرای اصلی وجود ندارد.',
                    ]);
                }

                $rawAmount = trim((string) $line['amount_delta']);
                $amount = $this->currencyPolicy->normalize(
                    $rawAmount,
                    (int) $organization->currency_precision,
                    (string) $organization->rounding_mode,
                );

                if (Decimal::compare($amount, '0') === 0 || Decimal::compare($rawAmount, $amount) !== 0) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.amount_delta" => 'تغییر مبلغ باید غیرصفر و دقیقاً مطابق دقت ارز سازمان باشد.',
                    ]);
                }

                $side = $accountBalances[$accountId]['side'];
                $correctionType = (string) $line['correction_type'];
                $componentCode = strtoupper((string) $line['component_code']);
                $uniqueLineKey = $slipId.'|'.$correctionType.'|'.$componentCode;

                if (isset($uniqueLineKeys[$uniqueLineKey])) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.component_code" => 'برای هر فیش، نوع اصلاح و کد مولفه باید یکتا باشد.',
                    ]);
                }
                $uniqueLineKeys[$uniqueLineKey] = true;

                $accountType = (string) $chartAccounts[$accountId]->account_type;
                $validAccount = match ($correctionType) {
                    'earning', 'employer_insurance' => $side === 'debit' && $accountType === 'expense',
                    'deduction' => $side === 'credit' && in_array($accountType, ['asset', 'liability'], true),
                    'tax', 'insurance' => $side === 'credit' && $accountType === 'liability',
                    'other' => $side === 'credit'
                        && $accountType === 'liability'
                        && $componentCode === 'NET_PAYABLE',
                    default => false,
                };

                if (! $validAccount) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.chart_account_id" => $correctionType === 'other'
                            ? 'ردیف موازنه فقط به حساب بدهیِ بستانکار و با کد مولفه NET_PAYABLE متصل می‌شود.'
                            : 'نوع حساب و سمت بدهکار/بستانکار با نوع اصلاح انتخاب‌شده سازگار نیست.',
                    ]);
                }

                if ($side === 'debit') {
                    $debitDelta = Decimal::add($debitDelta, $amount);
                    $slipDeltas[$slipId]['debit'] = Decimal::add(
                        $slipDeltas[$slipId]['debit'] ?? '0.0000',
                        $amount,
                    );
                } else {
                    $creditDelta = Decimal::add($creditDelta, $amount);
                    $slipDeltas[$slipId]['credit'] = Decimal::add(
                        $slipDeltas[$slipId]['credit'] ?? '0.0000',
                        $amount,
                    );
                }

                $accountDeltas[$accountId] = Decimal::add(
                    $accountDeltas[$accountId] ?? '0.0000',
                    $amount,
                );

                $normalizedLines[] = [
                    'original_slip_id' => $slipId,
                    'employee_id' => (int) $slip->employee_id,
                    'correction_type' => $correctionType,
                    'component_code' => $componentCode,
                    'description' => trim($line['description']),
                    'amount_delta' => $amount,
                    'chart_account_id' => $accountId,
                ];
            }

            if (Decimal::compare($debitDelta, $creditDelta) !== 0) {
                throw ValidationException::withMessages([
                    'lines' => 'جمع تغییرات بدهکار و بستانکار باید دقیقاً برابر باشد؛ هر اصلاحیه باید سند جایگزین متوازن بسازد.',
                ]);
            }

            foreach ($slipDeltas as $slipId => $delta) {
                if (Decimal::compare($delta['debit'] ?? '0.0000', $delta['credit'] ?? '0.0000') !== 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'تغییرات حسابداری هر فیش باید مستقل از سایر پرسنل متوازن باشد.',
                    ]);
                }
            }

            $replacementLines = $this->applyDeltas($accountBalances, $accountDeltas);
            if (count($replacementLines) < 2 || count($replacementLines) > 40) {
                throw ValidationException::withMessages([
                    'lines' => 'پس از اصلاح، سند جایگزین باید بین دو تا چهل ردیف معتبر داشته باشد.',
                ]);
            }

            $priorPostedLines = $this->postedCorrectionLines(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $run->getKey(),
            );
            $effectiveSlipsBefore = $this->correctedSlipSnapshots($slips, $priorPostedLines);
            $effectiveSlipsAfterPreview = $this->correctedSlipSnapshots(
                $slips,
                array_merge($priorPostedLines->all(), $normalizedLines),
            );

            $beforeSnapshot = [
                'schema' => 'lenya.payroll_run_correction.v1',
                'run' => [
                    'id' => (int) $run->getKey(),
                    'revision' => (int) $run->revision,
                    'status' => (string) $run->status,
                    'currency' => (string) $run->currency,
                    'employee_count' => (int) $run->employee_count,
                ],
                'effective_journal_entry_id' => (int) $entry->getKey(),
                'journal_lines' => $journalLines->map(static fn (object $line): array => [
                    'chart_account_id' => (int) $line->chart_account_id,
                    'side' => (string) $line->side,
                    'amount' => (string) $line->amount,
                ])->all(),
                'slips' => $slips->map(static fn (object $slip): array => [
                    'slip_id' => (int) $slip->id,
                    'employee_id' => (int) $slip->employee_id,
                    'branch_id' => $slip->branch_id === null ? null : (int) $slip->branch_id,
                    'gross' => (string) $slip->gross_amount,
                    'deductions' => (string) $slip->deduction_amount,
                    'tax' => (string) $slip->tax_amount,
                    'employee_insurance' => (string) $slip->employee_insurance_amount,
                    'employer_insurance' => (string) $slip->employer_insurance_amount,
                    'net' => (string) $slip->net_amount,
                    'currency' => (string) $slip->currency,
                ])->all(),
                'effective_slips_before' => $effectiveSlipsBefore,
                'effective_slips_after_preview' => $effectiveSlipsAfterPreview,
                'draft_lines' => $normalizedLines,
            ];

            $correction = PayrollRunCorrection::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'original_run_id' => $run->getKey(),
                'original_journal_entry_id' => $entry->getKey(),
                'status' => 'draft',
                'reason' => trim($validated['reason']),
                'before_snapshot' => [
                    'ciphertext' => Crypt::encryptString(json_encode(
                        $beforeSnapshot,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    )),
                ],
                'created_by' => $actor->getKey(),
            ]);

            foreach ($normalizedLines as $line) {
                DB::table('payroll_run_correction_lines')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'correction_id' => $correction->getKey(),
                    ...$line,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'created',
                null,
                'draft',
                'پیش‌نویس اصلاحیه اجرای حقوق ایجاد شد.',
                $actor,
                ['run_id' => (int) $run->getKey(), 'line_count' => count($normalizedLines)],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.created',
                (int) $correction->getKey(),
                [
                    'original_run_id' => (int) $run->getKey(),
                    'original_journal_entry_id' => (int) $entry->getKey(),
                    'line_count' => count($normalizedLines),
                    'currency' => (string) $run->currency,
                    'reason_length' => mb_strlen(trim($validated['reason'])),
                ],
            );

            return $correction->load('lines');
        });
    }

    public function cancelDraft(
        Workspace $workspace,
        User $actor,
        int $correctionId,
        string $reason,
    ): PayrollRunCorrection {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل لغو پیش‌نویس باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $correctionId, $reason, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $correction = $this->lockedCorrection(
                $lockedWorkspace,
                $correctionId,
                (int) $tenant->getKey(),
            );

            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_run_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeCorrection(
                $lockedWorkspace,
                $actor,
                $run->branch_id === null ? null : (int) $run->branch_id,
            );

            if ($correction->status !== 'draft'
                || (int) $correction->created_by !== (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'correction' => 'فقط سازنده می‌تواند پیش‌نویس خودش را لغو کند؛ پس از ارسال، لغو از این مسیر مجاز نیست.',
                ]);
            }

            $correction->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $actor->getKey(),
                'cancel_reason' => $reason,
            ])->save();

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'cancelled',
                'draft',
                'cancelled',
                'سازنده، پیش‌نویس اصلاحیه را پیش از ارسال برای بررسی لغو کرد.',
                $actor,
                ['reason_length' => mb_strlen($reason)],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.cancelled',
                (int) $correction->getKey(),
                [
                    'original_run_id' => (int) $run->getKey(),
                    'reason_length' => mb_strlen($reason),
                ],
            );

            return $correction->refresh();
        });
    }

    public function submit(
        Workspace $workspace,
        User $actor,
        int $correctionId,
    ): PayrollRunCorrection {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $correctionId, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $correction = $this->lockedCorrection($lockedWorkspace, $correctionId, $tenant->getKey());
            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_run_id)
                ->firstOrFail();

            $this->authorizeCorrection($lockedWorkspace, $actor, $run->branch_id === null ? null : (int) $run->branch_id);

            if ($correction->status !== 'draft' || (int) $correction->created_by !== (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'correction' => 'فقط سازنده می‌تواند پیش‌نویس اصلاحیه خود را برای بررسی ارسال کند.',
                ]);
            }

            $correction->forceFill([
                'status' => 'pending_review',
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
            ])->save();

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'submitted',
                'draft',
                'pending_review',
                'اصلاحیه برای بررسی مستقل ارسال شد.',
                $actor,
                [],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.submitted',
                (int) $correction->getKey(),
                ['original_run_id' => (int) $run->getKey(), 'line_count' => $correction->lines()->count()],
            );

            return $correction->refresh();
        });
    }

    public function approve(
        Workspace $workspace,
        User $actor,
        int $correctionId,
    ): PayrollRunCorrection {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $correctionId, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $correction = $this->lockedCorrection($lockedWorkspace, $correctionId, $tenant->getKey());
            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_run_id)
                ->firstOrFail();

            $this->authorizeCorrection($lockedWorkspace, $actor, $run->branch_id === null ? null : (int) $run->branch_id);

            if ($correction->status !== 'pending_review') {
                throw ValidationException::withMessages([
                    'correction' => 'فقط اصلاحیه در انتظار بررسی قابل تأیید است.',
                ]);
            }

            if ((int) $correction->created_by === (int) $actor->getKey()
                || (int) ($correction->submitted_by ?? 0) === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'correction' => 'برای کنترل دو‌مرحله‌ای، تأییدکننده باید با سازنده و ارسال‌کننده اصلاحیه متفاوت باشد.',
                ]);
            }

            $correction->forceFill([
                'status' => 'approved',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ])->save();

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'approved',
                'pending_review',
                'approved',
                'اصلاحیه توسط کاربر مستقل تأیید شد.',
                $actor,
                [],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.approved',
                (int) $correction->getKey(),
                [
                    'original_run_id' => (int) $run->getKey(),
                    'created_by' => (int) $correction->created_by,
                    'submitted_by' => (int) ($correction->submitted_by ?? 0),
                ],
            );

            return $correction->refresh();
        });
    }

    public function reject(
        Workspace $workspace,
        User $actor,
        int $correctionId,
        string $reason,
    ): PayrollRunCorrection {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل رد اصلاحیه باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $correctionId, $reason, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $correction = $this->lockedCorrection($lockedWorkspace, $correctionId, $tenant->getKey());
            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_run_id)
                ->firstOrFail();

            $this->authorizeCorrection($lockedWorkspace, $actor, $run->branch_id === null ? null : (int) $run->branch_id);

            if ($correction->status !== 'pending_review'
                || (int) $correction->created_by === (int) $actor->getKey()
                || (int) ($correction->submitted_by ?? 0) === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'correction' => 'اصلاحیه قابل رد نیست یا تفکیک وظایف بررسی‌کننده رعایت نشده است.',
                ]);
            }

            $correction->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ])->save();

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'rejected',
                'pending_review',
                'rejected',
                'اصلاحیه در بررسی مستقل رد شد.',
                $actor,
                ['reason' => $reason],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.rejected',
                (int) $correction->getKey(),
                ['original_run_id' => (int) $run->getKey(), 'reason_length' => mb_strlen($reason)],
            );

            return $correction->refresh();
        });
    }

    /**
     * Reverse the currently effective journal and post an adjusted replacement
     * in one database transaction. The original run and its issued payslips are
     * never edited.
     *
     * @throws JsonException
     */
    public function post(
        Workspace $workspace,
        User $actor,
        int $correctionId,
    ): PayrollRunCorrection {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $correctionId, $tenant): PayrollRunCorrection {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $correction = $this->lockedCorrection($lockedWorkspace, $correctionId, $tenant->getKey());
            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_run_id)
                ->lockForUpdate()
                ->firstOrFail();

            $workspaceTimezone = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->value('timezone');
            $workspaceTimezone = filled($workspaceTimezone)
                ? (string) $workspaceTimezone
                : (string) config('app.timezone', 'UTC');

            $this->authorizeCorrection($lockedWorkspace, $actor, $run->branch_id === null ? null : (int) $run->branch_id);

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'finance.manage',
                $run->branch_id === null ? null : (int) $run->branch_id,
                true,
            );

            if ($correction->status === 'posted'
                && $correction->reversal_journal_entry_id !== null
                && $correction->journal_entry_id !== null) {
                return $correction;
            }

            if ($correction->status !== 'approved' || $correction->reviewed_by === null
                || (int) $correction->reviewed_by === (int) $correction->created_by) {
                throw ValidationException::withMessages([
                    'correction' => 'فقط اصلاحیه تأییدشده توسط کاربر مستقل قابل ثبت در دفترکل است.',
                ]);
            }

            $entry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($correction->original_journal_entry_id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasPriorReversal = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('reversal_of_id', $entry->getKey())
                ->exists();

            if ($entry->type !== 'journal' || $hasPriorReversal) {
                throw ValidationException::withMessages([
                    'original_journal_entry_id' => 'ثبت مؤثر از زمان ایجاد اصلاحیه تغییر کرده یا قبلاً برگشت خورده است؛ پیش‌نویس جدید بسازید.',
                ]);
            }

            $journalLines = DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('ledger_entry_id', $entry->getKey())
                ->orderBy('line_number')
                ->lockForUpdate()
                ->get(['chart_account_id', 'side', 'amount']);

            $accountBalances = $this->accountBalances($journalLines);
            $accountDeltas = [];
            foreach ($correction->lines as $line) {
                $accountId = (int) $line->chart_account_id;
                if (! isset($accountBalances[$accountId])) {
                    throw ValidationException::withMessages([
                        'correction' => 'یکی از حساب‌های اصلاحیه دیگر در سند مؤثر وجود ندارد.',
                    ]);
                }

                $accountDeltas[$accountId] = Decimal::add(
                    $accountDeltas[$accountId] ?? '0.0000',
                    (string) $line->amount_delta,
                );
            }

            $replacementLines = $this->applyDeltas($accountBalances, $accountDeltas);
            $debit = '0.0000';
            $credit = '0.0000';
            foreach ($replacementLines as $line) {
                if ($line['side'] === 'debit') {
                    $debit = Decimal::add($debit, $line['amount']);
                } else {
                    $credit = Decimal::add($credit, $line['amount']);
                }
            }

            if (Decimal::compare($debit, $credit) !== 0 || Decimal::compare($debit, '0') <= 0) {
                throw ValidationException::withMessages([
                    'correction' => 'سند جایگزین متوازن نیست؛ هیچ برگشت یا ثبت جدیدی انجام نشد.',
                ]);
            }

            $reversal = $this->reversals->execute(
                $lockedWorkspace,
                $entry,
                $actor,
                'اصلاحیه حقوق و دستمزد #'.$correction->getKey().' — '.$correction->reason,
                allowPayrollRunCorrection: true,
            );

            $runSlips = DB::table('payroll_slips')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('run_id', $run->getKey())
                ->orderBy('id')
                ->get([
                    'id', 'employee_id', 'branch_id', 'gross_amount',
                    'deduction_amount', 'tax_amount',
                    'employee_insurance_amount', 'employer_insurance_amount',
                    'net_amount', 'currency',
                ]);

            if ($runSlips->isEmpty() || $runSlips->count() !== (int) $run->employee_count) {
                throw ValidationException::withMessages([
                    'run_id' => 'فیش‌های اجرای اصلی کامل نیستند؛ ثبت اصلاحیه متوقف شد.',
                ]);
            }

            $priorPostedLines = $this->postedCorrectionLines(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $run->getKey(),
            );
            $effectiveSlips = $this->correctedSlipSnapshots(
                $runSlips,
                array_merge($priorPostedLines->all(), $correction->lines->all()),
            );

            $payrollPayables = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('payroll_slip_id', $runSlips->pluck('id')->all())
                ->orderBy('payroll_slip_id')
                ->lockForUpdate()
                ->get([
                    'id',
                    'payroll_slip_id',
                    'journal_entry_id',
                    'branch_id',
                    'currency',
                    'total_amount',
                    'paid_amount',
                    'status',
                    'due_date',
                ]);

            if ($payrollPayables->isNotEmpty()) {
                if ($payrollPayables->count() !== $runSlips->count()
                    || $payrollPayables->contains(
                        static fn (object $payable): bool => (int) $payable->journal_entry_id !== (int) $entry->getKey(),
                    )) {
                    throw ValidationException::withMessages([
                        'payroll_payables' => 'اتصال پرداختنی‌ها به فیش‌ها یا سند دفترکل مؤثر کامل و سازگار نیست؛ اصلاحیه متوقف شد.',
                    ]);
                }

                $payableIds = $payrollPayables->pluck('id')->all();
                $hasUnreversedPayments = DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->whereIn('payable_id', $payableIds)
                    ->whereNull('reversed_at')
                    ->exists();

                if ($hasUnreversedPayments
                    || $payrollPayables->contains(
                        static fn (object $payable): bool => Decimal::compare((string) $payable->paid_amount, '0') > 0,
                    )) {
                    throw ValidationException::withMessages([
                        'payroll_payables' => 'برای یکی از فیش‌ها پرداخت ثبت شده است؛ ابتدا پرداخت را از مسیر رسمی برگشت دهید و سپس اصلاحیه حقوق را ثبت کنید.',
                    ]);
                }

                $hasOutstandingCheque = DB::table('financial_cheques')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('direction', 'outgoing')
                    ->whereIn('payable_id', $payableIds)
                    ->whereIn('status', ['registered', 'issued', 'returned'])
                    ->exists();

                if ($hasOutstandingCheque) {
                    throw ValidationException::withMessages([
                        'payroll_payables' => 'برای یکی از فیش‌ها چک صادره باز وجود دارد؛ ابتدا چک را با رویداد و برگشت رسمی تعیین تکلیف کنید.',
                    ]);
                }
            }

            $replacementEntryId = $this->journal->execute($lockedWorkspace, $actor, [
                'currency' => (string) $entry->currency,
                'branch_id' => $entry->branch_id === null ? null : (int) $entry->branch_id,
                'occurred_at' => now($workspaceTimezone)->toDateString(),
                'description' => 'سند جایگزین اصلاحیه حقوق #'.$correction->getKey(),
                'source_type' => 'payroll_correction',
                'source_id' => (int) $correction->getKey(),
                'idempotency_key' => 'payroll-correction:'.$correction->getKey().':replacement:v1',
                'lines' => $replacementLines,
            ]);

            $afterSnapshot = [
                'schema' => 'lenya.payroll_run_correction.v1',
                'original_run_id' => (int) $run->getKey(),
                'previous_journal_entry_id' => (int) $entry->getKey(),
                'reversal_journal_entry_id' => (int) $reversal->getKey(),
                'replacement_journal_entry_id' => $replacementEntryId,
                'replacement_lines' => $replacementLines,
                'effective_slips_after' => $effectiveSlips,
                'posted_at' => now()->toIso8601String(),
            ];

            if ($payrollPayables->isNotEmpty()) {
                $effectiveSlipsById = collect($effectiveSlips)->keyBy('slip_id');

                foreach ($payrollPayables as $payable) {
                    $effectiveSlip = $effectiveSlipsById->get((int) $payable->payroll_slip_id);

                    if (! $effectiveSlip
                        || strtoupper((string) $effectiveSlip['currency']) !== strtoupper((string) $payable->currency)
                        || (int) ($effectiveSlip['branch_id'] ?? 0) !== (int) ($payable->branch_id ?? 0)) {
                        throw ValidationException::withMessages([
                            'payroll_payables' => 'ارز یا شعبه پرداختنی با فیش اصلاح‌شده مطابقت ندارد؛ همگام‌سازی متوقف شد.',
                        ]);
                    }

                    $newAmount = (string) $effectiveSlip['net'];
                    if (Decimal::compare($newAmount, '0') < 0) {
                        throw ValidationException::withMessages([
                            'payroll_payables' => 'خالص اصلاح‌شده فیش نمی‌تواند منفی شود.',
                        ]);
                    }

                    $newStatus = Decimal::compare($newAmount, '0') > 0 ? 'open' : 'cancelled';
                    $newPayloadHash = hash('sha256', json_encode([
                        'payroll_slip_id' => (int) $payable->payroll_slip_id,
                        'run_id' => (int) $run->getKey(),
                        'employee_id' => (int) $effectiveSlip['employee_id'],
                        'branch_id' => $effectiveSlip['branch_id'] === null ? null : (int) $effectiveSlip['branch_id'],
                        'journal_entry_id' => $replacementEntryId,
                        'currency' => strtoupper((string) $payable->currency),
                        'net_amount' => $newAmount,
                        'due_date' => (string) $payable->due_date,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                    DB::table('financial_payables')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('id', $payable->id)
                        ->where('payroll_slip_id', $payable->payroll_slip_id)
                        ->update([
                            'journal_entry_id' => $replacementEntryId,
                            'total_amount' => $newAmount,
                            'base_total' => $newAmount,
                            'status' => $newStatus,
                            'payload_hash' => $newPayloadHash,
                            'updated_at' => now(),
                        ]);

                    DB::table('payroll_payable_events')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $lockedWorkspace->getKey(),
                        'payable_id' => $payable->id,
                        'payroll_slip_id' => $payable->payroll_slip_id,
                        'event_type' => 'correction_adjusted',
                        'from_amount' => (string) $payable->total_amount,
                        'to_amount' => $newAmount,
                        'from_status' => (string) $payable->status,
                        'to_status' => $newStatus,
                        'journal_entry_id' => $replacementEntryId,
                        'actor_user_id' => $actor->getKey(),
                        'reason' => 'payroll_correction:'.$correction->getKey(),
                        'occurred_at' => now(),
                        'created_at' => now(),
                    ]);
                }
            }

            $correction->forceFill([
                'status' => 'posted',
                'reversal_journal_entry_id' => $reversal->getKey(),
                'journal_entry_id' => $replacementEntryId,
                'after_snapshot' => [
                    'ciphertext' => Crypt::encryptString(json_encode(
                        $afterSnapshot,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    )),
                ],
                'posted_at' => now(),
            ])->save();

            $this->recordEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $correction->getKey(),
                'posted',
                'approved',
                'posted',
                'ثبت اصلی معکوس و سند جایگزین متوازن در دفترکل ثبت شد.',
                $actor,
                [
                    'reversal_journal_entry_id' => (int) $reversal->getKey(),
                    'replacement_journal_entry_id' => $replacementEntryId,
                ],
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.correction.posted',
                (int) $correction->getKey(),
                [
                    'original_run_id' => (int) $run->getKey(),
                    'original_journal_entry_id' => (int) $entry->getKey(),
                    'reversal_journal_entry_id' => (int) $reversal->getKey(),
                    'replacement_journal_entry_id' => $replacementEntryId,
                    'currency' => (string) $entry->currency,
                    'line_count' => count($replacementLines),
                    'payroll_payable_adjustment_count' => $payrollPayables->count(),
                ],
            );

            return $correction->refresh();
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function postedCorrectionLines(int $tenantId, int $workspaceId, int $runId): Collection
    {
        return DB::table('payroll_run_correction_lines as lines')
            ->join('payroll_run_corrections as corrections', function ($join): void {
                $join->on('corrections.id', '=', 'lines.correction_id')
                    ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                    ->on('corrections.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('corrections.tenant_id', $tenantId)
            ->where('corrections.workspace_id', $workspaceId)
            ->where('corrections.original_run_id', $runId)
            ->where('corrections.status', 'posted')
            ->orderBy('lines.id')
            ->get([
                'lines.original_slip_id',
                'lines.correction_type',
                'lines.amount_delta',
            ]);
    }

    /**
     * Apply payroll-affecting correction lines to immutable original slips.
     * "other" lines are accounting counterpart lines and do not change slip totals.
     *
     * @param  iterable<object>  $slips
     * @param  iterable<object|array<string, mixed>>  $correctionLines
     * @return array<int, array<string, int|string|null>>
     */
    private function correctedSlipSnapshots(iterable $slips, iterable $correctionLines): array
    {
        $snapshots = [];

        foreach ($slips as $slip) {
            $id = (int) $slip->id;
            $snapshots[$id] = [
                'slip_id' => $id,
                'employee_id' => (int) $slip->employee_id,
                'branch_id' => $slip->branch_id === null ? null : (int) $slip->branch_id,
                'currency' => (string) $slip->currency,
                'gross' => (string) $slip->gross_amount,
                'deductions' => (string) $slip->deduction_amount,
                'tax' => (string) $slip->tax_amount,
                'employee_insurance' => (string) $slip->employee_insurance_amount,
                'employer_insurance' => (string) $slip->employer_insurance_amount,
                'net' => (string) $slip->net_amount,
            ];
        }

        foreach ($correctionLines as $line) {
            $slipId = (int) data_get($line, 'original_slip_id');
            if (! isset($snapshots[$slipId])) {
                throw ValidationException::withMessages([
                    'correction' => 'یکی از اصلاحات به فیشی خارج از اجرای حقوق متصل است.',
                ]);
            }

            $amount = (string) data_get($line, 'amount_delta');
            $type = (string) data_get($line, 'correction_type');

            switch ($type) {
                case 'earning':
                    $snapshots[$slipId]['gross'] = Decimal::add($snapshots[$slipId]['gross'], $amount);
                    $snapshots[$slipId]['net'] = Decimal::add($snapshots[$slipId]['net'], $amount);
                    break;
                case 'deduction':
                    $snapshots[$slipId]['deductions'] = Decimal::add($snapshots[$slipId]['deductions'], $amount);
                    $snapshots[$slipId]['net'] = Decimal::subtract($snapshots[$slipId]['net'], $amount);
                    break;
                case 'tax':
                    $snapshots[$slipId]['tax'] = Decimal::add($snapshots[$slipId]['tax'], $amount);
                    $snapshots[$slipId]['net'] = Decimal::subtract($snapshots[$slipId]['net'], $amount);
                    break;
                case 'insurance':
                    $snapshots[$slipId]['employee_insurance'] = Decimal::add($snapshots[$slipId]['employee_insurance'], $amount);
                    $snapshots[$slipId]['net'] = Decimal::subtract($snapshots[$slipId]['net'], $amount);
                    break;
                case 'employer_insurance':
                    $snapshots[$slipId]['employer_insurance'] = Decimal::add($snapshots[$slipId]['employer_insurance'], $amount);
                    break;
                case 'other':
                    break;
                default:
                    throw ValidationException::withMessages([
                        'correction' => 'نوع یکی از اقلام اصلاحیه معتبر نیست.',
                    ]);
            }
        }

        foreach ($snapshots as $snapshot) {
            foreach (['gross', 'deductions', 'tax', 'employee_insurance', 'employer_insurance', 'net'] as $field) {
                if (Decimal::compare((string) $snapshot[$field], '0') < 0) {
                    throw ValidationException::withMessages([
                        'correction' => 'اصلاحیه نمی‌تواند مبلغ ناخالص، کسور یا خالص فیش را منفی کند.',
                    ]);
                }
            }

            $expectedNet = Decimal::subtract(
                Decimal::subtract(
                    Decimal::subtract((string) $snapshot['gross'], (string) $snapshot['deductions']),
                    (string) $snapshot['tax'],
                ),
                (string) $snapshot['employee_insurance'],
            );

            if (Decimal::compare($expectedNet, (string) $snapshot['net']) !== 0) {
                throw ValidationException::withMessages([
                    'correction' => 'اثر اصلاحیه روی خالص فیش با اجزای ناخالص، کسور، مالیات و بیمه کارمند سازگار نیست.',
                ]);
            }
        }

        ksort($snapshots);

        return array_values($snapshots);
    }

    /**
     * @param  iterable<object>  $lines
     * @return array<int, array{side:string,amount:string}>
     */
    private function accountBalances(iterable $lines): array
    {
        $balances = [];
        $debit = '0.0000';
        $credit = '0.0000';

        foreach ($lines as $line) {
            $accountId = (int) ($line->chart_account_id ?? 0);
            $side = (string) $line->side;
            $amount = (string) $line->amount;

            if ($accountId < 1 || ! in_array($side, ['debit', 'credit'], true)
                || Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'سند قبلی شامل ردیف فاقد حساب معین یا مبلغ معتبر است.',
                ]);
            }

            if (isset($balances[$accountId]) && $balances[$accountId]['side'] !== $side) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'یک حساب معین در هر دو سمت سند استفاده شده و اصلاح خودکار آن مبهم است.',
                ]);
            }

            $balances[$accountId] ??= ['side' => $side, 'amount' => '0.0000'];
            $balances[$accountId]['amount'] = Decimal::add($balances[$accountId]['amount'], $amount);

            if ($side === 'debit') {
                $debit = Decimal::add($debit, $amount);
            } else {
                $credit = Decimal::add($credit, $amount);
            }
        }

        if (count($balances) < 2 || Decimal::compare($debit, $credit) !== 0) {
            throw ValidationException::withMessages([
                'journal_entry_id' => 'سند اصلی متوازن نیست یا حساب‌های آن برای اصلاح معین نیستند.',
            ]);
        }

        return $balances;
    }

    /**
     * @param  array<int, array{side:string,amount:string}>  $balances
     * @param  array<int, string>  $deltas
     * @return list<array{chart_account_id:int,side:string,amount:string}>
     */
    private function applyDeltas(array $balances, array $deltas): array
    {
        $lines = [];
        foreach ($balances as $accountId => $balance) {
            $amount = Decimal::add(
                $balance['amount'],
                $deltas[$accountId] ?? '0.0000',
            );

            if (Decimal::compare($amount, '0') < 0) {
                throw ValidationException::withMessages([
                    'lines' => 'مبلغ اصلاحی باعث منفی‌شدن مانده یک حساب دفترکل می‌شود.',
                ]);
            }

            if (Decimal::compare($amount, '0') === 0) {
                continue;
            }

            $lines[] = [
                'chart_account_id' => (int) $accountId,
                'side' => $balance['side'],
                'amount' => $amount,
            ];
        }

        return $lines;
    }

    private function authorizeCorrection(
        Workspace $workspace,
        User $actor,
        ?int $branchId,
    ): void {
        $this->authorization->assertBranchAccess(
            $workspace,
            $actor,
            'payroll.manage',
            $branchId,
            true,
        );
        $this->authorization->assertBranchAccess(
            $workspace,
            $actor,
            'payroll.compensation.view',
            $branchId,
        );
    }

    private function lockedCorrection(Workspace $workspace, int $correctionId, int $tenantId): PayrollRunCorrection
    {
        return PayrollRunCorrection::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($correctionId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordEvent(
        int $tenantId,
        int $workspaceId,
        int $correctionId,
        string $eventKey,
        ?string $fromStatus,
        string $toStatus,
        string $summary,
        User $actor,
        array $metadata,
    ): void {
        DB::table('payroll_run_correction_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'correction_id' => $correctionId,
            'event_key' => $eventKey,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'summary' => $summary,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'actor_user_id' => $actor->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
