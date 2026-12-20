# راهنمای پذیرش محلی Flame در Windows / WAMP

این راهنما نسخهٔ شاخهٔ `feature/flame-full-application-intelligence` را در یک checkout جدا اجرا می‌کند. مسیر فعلی توسعهٔ شما عمداً حفظ می‌شود.

## ۱. دریافت شاخه در پوشهٔ جداگانه

PowerShell را باز کنید و فرمان‌ها را اجرا کنید:

```powershell
$Repo = 'https://github.com/moeinmehrabanstarboy/lenya-ci-public.git'
$Branch = 'feature/flame-full-application-intelligence'
$Destination = 'C:\wamp64\www\lenya-flame-full-application-intelligence'
$ExistingDevelopment = 'C:\wamp64\www\lenya'

if (Test-Path -LiteralPath $Destination) {
    throw "Destination already exists. Inspect it manually; this script will not overwrite it: $Destination"
}

if (Test-Path -LiteralPath $ExistingDevelopment) {
    Push-Location $ExistingDevelopment
    try {
        $ExistingBranch = (& git branch --show-current).Trim()
        Write-Host "Existing checkout branch: $ExistingBranch"
        if ($ExistingBranch -ne 'development') {
            Write-Warning 'The existing checkout is not on development. It will still not be modified.'
        }
    }
    finally {
        Pop-Location
    }
}

git clone --single-branch --branch $Branch $Repo $Destination
if ($LASTEXITCODE -ne 0) {
    throw 'Cloning the Flame branch failed.'
}

Set-Location $Destination
$ActualBranch = (& git branch --show-current).Trim()
$ActualCommit = (& git rev-parse HEAD).Trim()
if ($ActualBranch -ne $Branch) {
    throw "Unexpected branch after clone: $ActualBranch"
}

Write-Host "Branch: $ActualBranch"
Write-Host "Commit: $ActualCommit"
git status --short --branch
```

این کار فقط پوشهٔ مقصد جدید را می‌سازد؛ پوشهٔ `C:\wamp64\www\lenya`، شاخهٔ `development` و PR را تغییر نمی‌دهد.

## ۲. پیش‌نیازها و دیتابیس مستقل

نسخه‌ها را بررسی کنید:

```powershell
php --version
composer --version
node --version
npm --version
php -m
```

پروژه به PHP `^8.3` نیاز دارد. افزونه‌های موردنیاز شامل `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `intl`, `tokenizer`, `xml` و `ctype` هستند. CI فرانت‌اند را با Node 22 آزمایش می‌کند؛ اگر Node 24 روی دستگاه شما خطای سازگاری داد، Node 22 را برای پذیرش محلی به‌کار ببرید.

در MySQL یک دیتابیس آزمایشی مستقل بسازید؛ دیتابیس توسعه را دوباره استفاده نکنید:

```sql
CREATE DATABASE lenya_flame_test
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

از حساب کاربری و رمز MySQL محلی خودتان استفاده کنید. از دیتابیس اصلی یا دیتابیس فعلی development برای این پذیرش استفاده نکنید.

## ۳. آماده‌سازی محیط محلی

در پوشهٔ checkout جدید:

```powershell
Set-Location 'C:\wamp64\www\lenya-flame-full-application-intelligence'

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
}

composer install --no-interaction
npm ci
```

در فایل `.env` فقط تنظیمات محلی خودتان را قرار دهید؛ مقدار `DB_DATABASE` را به `lenya_flame_test` تغییر دهید و میزبان/کاربر/رمز MySQL را مطابق WAMP تنظیم کنید. فایل `.env` را Commit یا برای دیگران ارسال نکنید.

کلید برنامه را فقط اگر خالی است تولید کنید. کلید موجود را بی‌دلیل عوض نکنید:

```powershell
$AppKeyLine = Get-Content '.env' | Where-Object { $_ -match '^APP_KEY=' } | Select-Object -First 1
if (-not $AppKeyLine -or $AppKeyLine -match '^APP_KEY=\s*$') {
    php artisan key:generate
}
php artisan config:clear
```

اجرای migration فقط روی دیتابیس تازهٔ `lenya_flame_test` مجاز است. از `migrate:fresh`, `db:wipe`, حذف جدول یا Drop کردن دیتابیس استفاده نکنید:

```powershell
php artisan migrate --force
```

## ۴. ساخت فرانت‌اند و تست محلی

```powershell
npm run build
npm run check
npm run types:check
composer ci:check:static
php artisan test
npm run test:frontend:contracts
```

CI قبلی روی commit `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` برای مجموعهٔ اصلی تست‌ها موفق بوده است. تغییر نسخه‌بندی PDF/تصویر و دو تست جدید روی code/test commit `979a6759d6a1b827f8a92eaa10279b2ec538ac0d` هستند و در زمان آخرین ثبت این راهنما CI آن‌ها هنوز در حال اجرا بود؛ نتیجه را پیش از پذیرش محلی از GitHub Actions بررسی کنید. این فرمان‌ها، پذیرش مستقل روی Windows/WAMP شما هستند.

## ۵. اجرای برنامه و worker

در PowerShell اول:

```powershell
php artisan serve --host=127.0.0.1 --port=8001
```

در PowerShell دوم:

```powershell
php artisan queue:work --queue=ai-documents,default --tries=3
```

سپس برنامه را در `http://127.0.0.1:8001` باز کنید. اگر در WAMP از Apache و VirtualHost استفاده می‌کنید، DocumentRoot باید به پوشهٔ `public` همین checkout جدید اشاره کند؛ ریشهٔ مخزن را مستقیماً منتشر نکنید.

برای چت محلی، Ollama باید روی `127.0.0.1:11434` اجرا باشد و مدل موردنظر نصب شده باشد. راهنمای کامل نصب و Voice فارسی در [WAMP-LOCAL-AI-SETUP.md](../WAMP-LOCAL-AI-SETUP.md) قرار دارد. راه‌اندازی Voice اختیاری است؛ سرویس‌های محلی را فقط روی loopback اجرا کنید و هیچ secret یا endpoint داخلی را در پاسخ‌های AI منتشر نکنید.

## ۶. چک‌لیست پذیرش

- ورود و خروج و بارگذاری Dashboard.
- مکالمهٔ فارسی با مدل محلی و ثبت تاریخچه.
- کشف ابزارها با توجه به نقش کاربر و فضای کاری.
- حافظهٔ خصوصی: عدم دسترسی کاربر دیگر.
- حافظهٔ مشترک: اعضا فقط یادداشت‌های معمولی و مدیران یادداشت‌های محرمانه را ببینند.
- پیش‌نمایش، تأیید و اجرای عملیات؛ رد نسخه‌های قدیمی و تکرار idempotent.
- بارگذاری، جست‌وجو، فهرست مدیریتی، retry و حذف منابع دانشی؛ بررسی صف `ai-documents`.
- عدم نمایش endpoint، token، stream secret و اطلاعات حساس در پاسخ یا log.
- آزمون Voice فقط در صورت نصب سرویس Piper/Faster-Whisper محلی.

در پایان، branch و commit را ثبت کنید:

```powershell
git branch --show-current
git rev-parse HEAD
git status --short --branch
```

تا وقتی پذیرش محلی تمام نشده، شاخهٔ feature را merge نکنید و checkout توسعهٔ موجود را تغییر ندهید.


## Knowledge document versioning acceptance

On the latest feature branch, manager-only PDF/image version promotion is available for a candidate that has already been uploaded using the authenticated Workspace knowledge UI and completed local processing. The AI action does not upload binary files. It requires two ready same-family documents, exact revisions for both, explicit confirmation and a separate approval. It retains the previous encrypted source as `superseded`.

Run the focused regression before the full suite:

```powershell
php artisan test tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php
```

The exact code/test commit is `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`. The documentation-only updates are later commits on the same feature branch; the isolated WAMP checkout must fetch the feature branch before testing.

## Knowledge document version restoration acceptance

The manager-only action `workspace.knowledge.source.restore_version` can reactivate a retained superseded PDF/image version from the same version group as the current ready document. Restoration requires explicit confirmation, separate approval, exact current revisions for both source rows, valid retained encrypted files and their searchable indexes. It appends a new version number instead of rewinding history; the formerly active version remains superseded. No file or chunk is deleted.

The focused test file already includes the promotion-and-restore lifecycle plus wrong-group and missing-confirmation rejection. Run:

```powershell
php artisan test tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php
```

The feature code/test commit containing version restoration is `c0cf31d80640eb2a1051a68b499023e8b051ddfd`. Fetch the latest feature branch tip in the isolated checkout and inspect exact-head CI before accepting the build locally.
## Latest syntax fix

An initial full SQLite run exposed a missing comma between the two document-version tool definitions. This prevented `WorkspaceKnowledgeSourceManagementToolProvider` from loading and caused a large set of cascading failures. The separator is fixed in commit `c0cf31d80640eb2a1051a68b499023e8b051ddfd`; fresh SQLite, MySQL 8.4, browser/API and security workflows for this SHA must pass before local acceptance.
## Manager-only version history read acceptance

The manager-only action `workspace.knowledge.source.history.read` returns a maximum of 20 version entries for a source ID. It exposes safe history metadata and opaque revision selectors only; original filenames, checksums, storage paths, raw metadata and document contents remain private. Non-manager users cannot discover this action.

The latest feature branch code HEAD when this section was written is `8c8751dfb6b9905f3071369a680b684cf1774724`. Fetch this exact feature branch before local testing and confirm current-head CI is green.


## Current branch and exact CI handoff — 2026-12-19/20

Fetch `feature/flame-full-application-intelligence` at HEAD `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`. Provider file has been restored to the complete one-class implementation and now includes one bounded manager-only `workspace.knowledge.source.history.read` definition. Do not use the intermediate malformed Provider revisions.

Current exact-head workflows: browser/API `50561720901` (job `156013585790`, in progress), MySQL 8.4 `50561720922`, full tests `50561720932`, security `50561720870` (dependency audits completed; workflow cleanup still finishing). Confirm all pass before local acceptance. Focused feature suite:
```powershell
php artisan test tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php
```


## Current cost-center rename and latest CI acceptance

The isolated feature branch includes manager-only `finance.cost_center.update`. It changes only the display name after an exact directory revision, branch authorization and independent preview approval. The domain service revalidates the revision and branch under row locks and records an audit event. It does not change codes, branches, balances, transactions or ledger entries.

Run the focused regression before the complete suite:

```powershell
php artisan test tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php
```

Latest code/test commit: `68e1b533124b29d0a8827f64185911d8e51544d8`. Exact-head CI is still running: SQLite suite `50562721092`, MySQL 8.4 suite `50562721177`, security audit `50562721136` (passed). Do not mark the branch ready until both full test suites finish successfully. After that, use the existing isolated-checkout instructions below; do not overwrite the current `C:\\wamp64\\www\\lenya` development checkout.


## Latest cost-center audit correction

The cost-center rename audit event `financial.cost_center.renamed` is now registered in the audit allowlist and normalizes only the previous/new display names (each 1–120 characters). The focused test asserts that the audit row is stored against the cost-center subject with the expected names. Code/test commit: `d85c0faf82cd79e2e4641994a524c6f2913f6a15`.

Latest CI: security audit passed; MySQL 8.4 suite in progress; full SQLite PHPUnit suite queued. Do not start local acceptance until exact-head SQLite and MySQL are green.


## Cross-database audit assertion correction

The MySQL 8.4 full suite passed all tests except one test-only audit JSON key-order comparison (1,471 passed, 1 failed, 1 skipped). The decoded `name_before` and `name_after` values were correct; only object key order differed. The test now compares each key separately. Test-only fix: `efdb3567b30471ecc979001ed197e6cffaebb270`.

Fresh exact-head runs: SQLite tests `50563525462` pending, MySQL 8.4 `50563525470` in progress, security `50563525468` in progress. Await green results before local acceptance.
