<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class VandarDirectDebitService
{
    public function banks(): array
    {
        $response = Http::acceptJson()
            ->timeout(10)
            ->get('https://health.vandar.io/subscription');

        if ($response->successful() === false || is_array($response->json('result.banks')) === false) {
            throw ValidationException::withMessages([
                'payment_method' => 'وضعیت بانک‌های پرداخت خودکار در دسترس نیست.',
            ]);
        }

        return $response->json('result.banks');
    }

    public function activeBanks(): array
    {
        $this->assertConfigured();

        $response = $this->client()->get(
            $this->businessUrl('subscription/banks/actives'),
        );
        $banks = $response->json('result.banks');

        if ($response->successful() === false || is_array($banks) === false) {
            throw ValidationException::withMessages([
                'payment_method' => 'فهرست بانک‌های فعال پذیرنده از وندار دریافت نشد.',
            ]);
        }

        return array_values(array_filter(
            $banks,
            fn (array $bank): bool => ($bank['has_direct_debit_ability'] ?? false) === true
                && ($bank['is_healthy_on_direct_debit'] ?? false) === true,
        ));
    }

    public function requestAuthorization(
        string $bankCode,
        string $mobile,
        string $callbackUrl,
        int $amount,
        string $expirationDate,
        ?string $name = null,
        ?string $email = null,
        int $monthlyCount = 1,
    ): string {
        $this->assertConfigured();

        if (preg_match('/^09\d{9}$/', $mobile) !== 1 || $amount < 1
            || $bankCode === '' || $monthlyCount < 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $expirationDate) !== 1
            || $expirationDate <= now()->toDateString()
            || filter_var($callbackUrl, FILTER_VALIDATE_URL) === false
            || strlen($callbackUrl) > 255) {
            throw ValidationException::withMessages([
                'payment_method' => 'اطلاعات مجوز برداشت بانکی معتبر نیست.',
            ]);
        }

        $payload = [
            'bank_code' => $bankCode,
            'mobile' => $mobile,
            'callback_url' => $callbackUrl,
            'count' => $monthlyCount,
            'limit' => $amount,
            'expiration_date' => $expirationDate,
            'wage_type' => 'APPLICATION_SELF',
        ];

        if (filled($name)) {
            $payload['name'] = $name;
        }

        if (filled($email)) {
            $payload['email'] = $email;
        }

        $response = $this->client()
            ->post($this->businessUrl('subscription/authorization/store'), $payload);

        $token = $response->json('result.authorization.token');

        if ($response->successful() === false || is_string($token) === false || $token === '') {
            throw ValidationException::withMessages([
                'payment_method' => 'درخواست مجوز برداشت خودکار توسط وندار پذیرفته نشد.',
            ]);
        }

        return $token;
    }

    public function verifyAuthorization(string $authorizationId): void
    {
        $this->assertConfigured();

        $response = $this->client()->patch(
            $this->businessUrl('subscription/authorization/'.rawurlencode($authorizationId).'/verify'),
        );

        if ($response->successful() === false || $response->json('status') !== 1) {
            throw ValidationException::withMessages([
                'payment_method' => 'تأیید مجوز برداشت بانکی موفق نبود.',
            ]);
        }
    }

    public function createWithdrawal(
        string $authorizationId,
        int $amount,
        string $trackId,
        string $notifyUrl,
        bool $instant = true,
        ?string $withdrawalDate = null,
        int $maxRetryCount = 1,
    ): array {
        $this->assertConfigured();

        if ($amount < 1 || $authorizationId === '' || $trackId === ''
            || filter_var($notifyUrl, FILTER_VALIDATE_URL) === false
            || strlen($notifyUrl) > 2048 || $maxRetryCount < 1 || $maxRetryCount > 16
            || ($instant === false && ($withdrawalDate === null
                || preg_match('/^\d{4}-\d{2}-\d{2}$/', $withdrawalDate) !== 1
                || $withdrawalDate <= now()->toDateString()))) {
            throw ValidationException::withMessages([
                'payment' => 'اطلاعات برداشت بانکی معتبر نیست.',
            ]);
        }

        $payload = [
            'authorization_id' => $authorizationId,
            'amount' => $amount,
            'is_instant' => $instant ? 1 : 0,
            'notify_url' => $notifyUrl,
            'track_id' => $trackId,
            'max_retry_count' => $instant ? 1 : $maxRetryCount,
            'description' => 'Lenya subscription renewal',
        ];

        if ($instant === false) {
            $payload['withdrawal_date'] = $withdrawalDate;
        }

        $response = $this->client()
            ->post($this->businessUrl('subscription/withdrawal/store'), $payload);

        $withdrawal = $response->json('result.withdrawal');

        if ($response->successful() === false || is_array($withdrawal) === false
            || ! is_string($withdrawal['id'] ?? null)) {
            throw ValidationException::withMessages([
                'payment' => 'درخواست برداشت وجه توسط وندار ثبت نشد.',
            ]);
        }

        return $withdrawal;
    }

    public function showAuthorization(string $authorizationId): array
    {
        $this->assertConfigured();

        $response = $this->client()->get(
            $this->businessUrl('subscription/authorization/'.rawurlencode($authorizationId)),
        );

        $authorization = $response->json('result.authorizations');

        if ($response->successful() === false || is_array($authorization) === false) {
            throw ValidationException::withMessages([
                'payment_method' => 'وضعیت مجوز برداشت بانکی از وندار قابل دریافت نیست.',
            ]);
        }

        return $authorization;
    }

    public function showWithdrawalByTrackId(string $trackId): ?array
    {
        $this->assertConfigured();

        $response = $this->client()->get(
            $this->businessUrl('subscription/withdrawal/track-id/'.rawurlencode($trackId)),
        );

        if ($response->status() === 404) {
            return null;
        }

        $withdrawal = $response->json('result.withdrawal');

        if ($response->successful() === false || is_array($withdrawal) === false) {
            throw ValidationException::withMessages([
                'payment' => 'وضعیت برداشت با شناسه پیگیری از وندار قابل دریافت نیست.',
            ]);
        }

        return $withdrawal;
    }

    public function showWithdrawal(string $withdrawalId): array
    {
        $this->assertConfigured();

        $response = $this->client()->get(
            $this->businessUrl('subscription/withdrawal/'.rawurlencode($withdrawalId)),
        );

        $withdrawal = $response->json('result.withdrawal');

        if ($response->successful() === false || is_array($withdrawal) === false) {
            throw ValidationException::withMessages([
                'payment' => 'وضعیت برداشت وجه از وندار قابل دریافت نیست.',
            ]);
        }

        return $withdrawal;
    }

    public function cancelWithdrawal(string $withdrawalId): void
    {
        $this->assertConfigured();

        $response = $this->client()->put(
            $this->businessUrl('subscription/withdrawal/'.rawurlencode($withdrawalId)),
        );

        if ($response->successful() === false && ! in_array($response->status(), [404, 410], true)) {
            throw ValidationException::withMessages([
                'payment' => 'لغو برداشت زمان‌بندی‌شده توسط وندار پذیرفته نشد.',
            ]);
        }
    }

    public function revokeAuthorization(string $authorizationId): void
    {
        $this->assertConfigured();

        $response = $this->client()->delete(
            $this->businessUrl('subscription/authorization/'.rawurlencode($authorizationId)),
        );

        if ($response->successful() === false && ! in_array($response->status(), [404, 410], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'لغو مجوز برداشت بانکی توسط وندار پذیرفته نشد.',
            ]);
        }
    }

    private function client()
    {
        return Http::acceptJson()
            ->withToken((string) config('services.vandar.subscription_token'))
            ->timeout(15);
    }

    private function businessUrl(string $path): string
    {
        $business = rawurlencode((string) config('services.vandar.business'));

        return 'https://api.vandar.io/v3/business/'.$business.'/'.$path;
    }

    private function assertConfigured(): void
    {
        if (config('services.vandar.direct_debit_enabled') !== true
            || ! filled(config('services.vandar.subscription_token'))
            || ! filled(config('services.vandar.business'))) {
            throw ValidationException::withMessages([
                'payment_method' => 'پرداخت خودکار هنوز برای این پذیرنده فعال و پیکربندی نشده است.',
            ]);
        }
    }
}
