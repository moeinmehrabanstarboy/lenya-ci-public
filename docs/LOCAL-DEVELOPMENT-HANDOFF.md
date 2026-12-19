# راهنمای تحویل و اجرای محلی Lenya

این راهنما نسخهٔ شاخهٔ `development` را برای تست روی Windows/WAMP آماده می‌کند. این تحویل، نسخهٔ محلی برای بازبینی است؛ به معنی تکمیل پذیرش بصری تمام ۱۳۱ صفحه یا انتشار production نیست.

## وضعیت نسخه و شواهد CI

- مخزن: [lenya-ci-public](https://github.com/moeinmehrabanstarboy/lenya-ci-public)
- شاخهٔ تحویل: `development`
- **Commit پیشنهادی برای تست محلی:** `5f7f064272f5883068feadd3083b7f50117bea57`
- اجرای [Tests #50451352769](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50451352769) روی همین Commit: موفق؛ job کیفیت شامل ۱٬۳۸۱ تست PHP، ۱۲٬۱۵۹ assertion، ۱۳ تست skipped، ۴۷۹ قرارداد Frontend، بررسی OpenAPI، کنترل کیفیت ایستا، تولید Wayfinder، Build نهایی Vite و loyalty regression را با موفقیت گذراند.
- اجرای مرورگر/دسترس‌پذیری در همان run: موفق؛ ۱۴/۱۴ آزمون Assistant 4 browser/axe، همراه با آزمون‌های واقعی چرخه فرم‌ها، درخواست‌های مرورگر به Laravel، و بررسی API بدون mock. اجرای Qwen فارسی (۴ تست/۳۳ assertion) و Piper/Faster-Whisper فارسی (۱ تست/۲۳ assertion) نیز موفق بود.
- اجرای [Security Audit #50451352705](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50451352705) روی همان Commit: موفق.
- اجرای [Frontend Format #50451352715](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50451352715) روی همان Commit: موفق.
- اجرای [MySQL 8.4 #50450654545](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50450654545) روی Commit `4b97da726d13b3fcb0b1190bbd73f5471e342769`: موفق؛ migrationها، مجموعهٔ کامل Laravel و rollback/reapply migrationها همگی موفق شدند. اجرای دقیقاً روی SHA فعلی، [MySQL #50451352724](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50451352724)، در زمان آخرین ثبت در مرحلهٔ اجرای کامل Laravel suite بود. از `4b97da7` تا `5f7f064` هیچ منطق PHP، migration یا dependency تغییر نکرده؛ تغییرات بعدی فقط whitespace فرانت‌اند و assertionهای تست Frontend بوده‌اند.
- شاخهٔ `main` دست‌نخورده مانده است؛ هیچ merge یا PR انجام نشده است.
- این نسخه برای **تست محلی روی WAMP** آماده است، اما تأیید نهایی محیط محلی فقط پس از اجرای آن روی دستگاه مقصد ممکن است. تست WAMP در این محیط راه دور اجرا نشده است.

## ۱. دریافت امن development روی Windows

PowerShell را باز کنید و بلوک زیر را اجرا کنید. مسیر پیش‌فرض مطابق راهنمای WAMP است. اگر پوشه موجود باشد، اسکریپت فقط وقتی آن را به‌روزرسانی می‌کند که یک clone معتبر از همین مخزن، remote صحیح و working tree تمیز داشته باشد. هیچ reset، clean، rebase، force یا merge اجرا نمی‌شود.

```powershell
$ErrorActionPreference = 'Stop'
$ProjectPath = 'C:\wamp64\www\lenya'
$RepositoryUrl = 'https://github.com/moeinmehrabanstarboy/lenya-ci-public.git'
$ExpectedOrigin = 'https://github.com/moeinmehrabanstarboy/lenya-ci-public'

if (-not (Test-Path -LiteralPath $ProjectPath)) {
    $Parent = Split-Path -Parent $ProjectPath
    if (-not (Test-Path -LiteralPath $Parent)) {
        New-Item -ItemType Directory -Force -Path $Parent | Out-Null
    }
    git clone --single-branch --branch development $RepositoryUrl $ProjectPath
    if ($LASTEXITCODE -ne 0) { throw 'Cloning development failed.' }
}

if (-not (Test-Path -LiteralPath (Join-Path $ProjectPath '.git'))) {
    throw "The target exists but is not a Git clone. Nothing was overwritten. Choose a new ProjectPath and rerun."
}

Push-Location $ProjectPath
try {
    $Origin = (git remote get-url origin).Trim()
    if ($LASTEXITCODE -ne 0) { throw 'Could not read the origin remote.' }
    $NormalizedOrigin = $Origin -replace '\.git$', ''
    if ($NormalizedOrigin -ne $ExpectedOrigin) {
        throw "Unexpected origin remote: $Origin. Nothing was fetched or changed."
    }

    $DirtyState = git status --porcelain
    if ($LASTEXITCODE -ne 0) { throw 'Could not inspect the Git working tree.' }
    if ($DirtyState) {
        throw 'Local changes exist. Commit or back them up yourself before updating; this script will not stash or discard them.'
    }

    git fetch origin development
    if ($LASTEXITCODE -ne 0) { throw 'Fetching development failed.' }

    $LocalDevelopment = git branch --list development
    if ($LocalDevelopment) {
        git switch development
    } else {
        git switch --track -c development origin/development
    }
    if ($LASTEXITCODE -ne 0) { throw 'Could not switch to development.' }

    git pull --ff-only origin development
    if ($LASTEXITCODE -ne 0) { throw 'Fast-forward update failed. Local history was not rewritten.' }

    if ((git branch --show-current).Trim() -ne 'development') {
        throw 'The active branch is not development.'
    }

    Write-Host "Checked out branch: development" -ForegroundColor Green
    Write-Host "Commit: $((git rev-parse HEAD).Trim())" -ForegroundColor Green
    git status --short --branch
}
finally {
    Pop-Location
}
```

این روند فقط working tree محلی را روی `development` می‌برد. شاخهٔ `main` در GitHub یا سیستم محلی merge یا بازنویسی نمی‌شود. اگر پوشه مقصد فایل‌های محلی غیر Git دارد، مسیر تازه‌ای مثل `C:\\wamp64\\www\\lenya-development` انتخاب کنید.

## ۲. نصب وابستگی‌ها و تنظیم دیتابیس تست

پیش‌نیازهای پروژه: PHP `^8.3`، Composer و Node.js 22. در WAMP نسخهٔ PHP فعال در CLI را نیز بررسی کنید.

```powershell
Set-Location 'C:\wamp64\www\lenya'
php --version
composer --version
node --version
composer install --no-interaction
npm ci

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
}
```

پیش از اجرای migration، در phpMyAdmin یک دیتابیس محلی جداگانه مثل `lenya_local_test` بسازید و `.env` را طوری تنظیم کنید که فقط به همان دیتابیس محلی وصل شود. مقادیر `DB_HOST`، `DB_PORT`، `DB_DATABASE`، `DB_USERNAME` و `DB_PASSWORD` باید مطابق MySQL همان دستگاه باشند. هیچ اطلاعات production یا رمز واقعی را در Git یا پیام گفتگو قرار ندهید.

اگر `APP_KEY` خالی است، فقط در نصب تازه آن را تولید کنید؛ کلید موجود را بی‌دلیل عوض نکنید:

```powershell
$AppKeyLine = Get-Content '.env' | Where-Object { $_ -match '^APP_KEY=' } | Select-Object -First 1
if ($AppKeyLine -match '^APP_KEY=\s*$') {
    php artisan key:generate
    if ($LASTEXITCODE -ne 0) { throw 'APP_KEY generation failed.' }
}
php artisan config:clear
```

پس از اینکه مطمئن شدید `DB_DATABASE` به دیتابیس تست محلی اشاره می‌کند:

```powershell
php artisan migrate --force
npm run build
php artisan route:list
```

از `migrate:fresh`، `db:wipe`، حذف دیتابیس یا پاک‌کردن جدول‌ها استفاده نکنید. اگر migration خطا داد، توقف کنید و علت را بررسی کنید؛ برای عبور از خطا دیتابیس را reset نکنید.

## ۳. اجرای برنامه

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

مرورگر را روی [http://127.0.0.1:8000](http://127.0.0.1:8000) باز کنید. اگر از Apache VirtualHost در WAMP استفاده می‌کنید، DocumentRoot باید به پوشهٔ `public` پروژه اشاره کند، نه ریشهٔ مخزن.

## ۴. تست AI محلی (اختیاری)

برای تست رابط کاربری اصلی، AI را می‌توان فعلاً نادیده گرفت. برای آماده‌سازی فقط چت محلی، پس از تنظیم `.env`:

```powershell
.\scripts\setup-wamp-ai.ps1 -SkipVoice
```

این گزینه نصب سنگین Voice را رد می‌کند. برای چت متن، Ollama باید روی `127.0.0.1:11434` در دسترس باشد و حداقل یک مدل محلی نصب شده باشد. مسیر کامل نصب Voice و تست ASR/TTS در [راهنمای WAMP AI](ai-execution/WAMP-LOCAL-AI-SETUP.md) آمده است. سرویس‌های محلی AI و Voice را روی `0.0.0.0` منتشر نکنید.

## ۵. دامنهٔ تست محلی

در بازبینی محلی، ابتدا Dashboard، Workspace و مسیرهای ورود/ثبت‌نام و Settings را در عرض‌های دسکتاپ و موبایل بررسی کنید؛ Light/Dark، RTL، focus و پیمایش با صفحه‌کلید را هم کنترل کنید. فرم‌ها، مجوزها، routeها و عملیات حساس را با دیتابیس تست جداگانه بیازمایید.

**محدودیت پذیرش:** Checkpoint فعلی هنوز پذیرش بصری و دسترس‌پذیری تمام ۱۳۱ صفحه و ۸۶ کامپوننت را تأیید نمی‌کند. این checkout برای تست محلی برش فعلی آماده است، اما بازبینی سراسری صفحه‌به‌صفحه و تأیید نهایی مالک همچنان جداگانه باقی می‌ماند.
, ''
    if ($NormalizedOrigin -ne $ExpectedOrigin) {
        throw "Unexpected origin remote: $Origin. Nothing was fetched or changed."
    }

    $DirtyState = git status --porcelain
    if ($LASTEXITCODE -ne 0) { throw 'Could not inspect the Git working tree.' }
    if ($DirtyState) {
        throw 'Local changes exist. Commit or back them up yourself before updating; this script will not stash or discard them.'
    }

    git fetch origin development
    if ($LASTEXITCODE -ne 0) { throw 'Fetching development failed.' }

    $LocalDevelopment = git branch --list development
    if ($LocalDevelopment) {
        git switch development
    } else {
        git switch --track -c development origin/development
    }
    if ($LASTEXITCODE -ne 0) { throw 'Could not switch to development.' }

    git pull --ff-only origin development
    if ($LASTEXITCODE -ne 0) { throw 'Fast-forward update failed. Local history was not rewritten.' }

    if ((git branch --show-current).Trim() -ne 'development') {
        throw 'The active branch is not development.'
    }

    Write-Host "Checked out branch: development" -ForegroundColor Green
    Write-Host "Commit: $((git rev-parse HEAD).Trim())" -ForegroundColor Green
    git status --short --branch
}
finally {
    Pop-Location
}
```

این روند فقط working tree محلی را روی `development` می‌برد. شاخهٔ `main` در GitHub یا سیستم محلی merge یا بازنویسی نمی‌شود. اگر پوشه مقصد فایل‌های محلی غیر Git دارد، مسیر تازه‌ای مثل `C:\\wamp64\\www\\lenya-development` انتخاب کنید.

## ۲. نصب وابستگی‌ها و تنظیم دیتابیس تست

پیش‌نیازهای پروژه: PHP `^8.3`، Composer و Node.js 22. در WAMP نسخهٔ PHP فعال در CLI را نیز بررسی کنید.

```powershell
Set-Location 'C:\wamp64\www\lenya'
php --version
composer --version
node --version
composer install --no-interaction
npm ci

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
}
```

پیش از اجرای migration، در phpMyAdmin یک دیتابیس محلی جداگانه مثل `lenya_local_test` بسازید و `.env` را طوری تنظیم کنید که فقط به همان دیتابیس محلی وصل شود. مقادیر `DB_HOST`، `DB_PORT`، `DB_DATABASE`، `DB_USERNAME` و `DB_PASSWORD` باید مطابق MySQL همان دستگاه باشند. هیچ اطلاعات production یا رمز واقعی را در Git یا پیام گفتگو قرار ندهید.

اگر `APP_KEY` خالی است، فقط در نصب تازه آن را تولید کنید؛ کلید موجود را بی‌دلیل عوض نکنید:

```powershell
$AppKeyLine = Get-Content '.env' | Where-Object { $_ -match '^APP_KEY=' } | Select-Object -First 1
if ($AppKeyLine -match '^APP_KEY=\s*$') {
    php artisan key:generate
    if ($LASTEXITCODE -ne 0) { throw 'APP_KEY generation failed.' }
}
php artisan config:clear
```

پس از اینکه مطمئن شدید `DB_DATABASE` به دیتابیس تست محلی اشاره می‌کند:

```powershell
php artisan migrate --force
npm run build
php artisan route:list
```

از `migrate:fresh`، `db:wipe`، حذف دیتابیس یا پاک‌کردن جدول‌ها استفاده نکنید. اگر migration خطا داد، توقف کنید و علت را بررسی کنید؛ برای عبور از خطا دیتابیس را reset نکنید.

## ۳. اجرای برنامه

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

مرورگر را روی [http://127.0.0.1:8000](http://127.0.0.1:8000) باز کنید. اگر از Apache VirtualHost در WAMP استفاده می‌کنید، DocumentRoot باید به پوشهٔ `public` پروژه اشاره کند، نه ریشهٔ مخزن.

## ۴. تست AI محلی (اختیاری)

برای تست رابط کاربری اصلی، AI را می‌توان فعلاً نادیده گرفت. برای آماده‌سازی فقط چت محلی، پس از تنظیم `.env`:

```powershell
.\scripts\setup-wamp-ai.ps1 -SkipVoice
```

این گزینه نصب سنگین Voice را رد می‌کند. برای چت متن، Ollama باید روی `127.0.0.1:11434` در دسترس باشد و حداقل یک مدل محلی نصب شده باشد. مسیر کامل نصب Voice و تست ASR/TTS در [راهنمای WAMP AI](ai-execution/WAMP-LOCAL-AI-SETUP.md) آمده است. سرویس‌های محلی AI و Voice را روی `0.0.0.0` منتشر نکنید.

## ۵. دامنهٔ تست محلی

در بازبینی محلی، ابتدا Dashboard، Workspace و مسیرهای ورود/ثبت‌نام و Settings را در عرض‌های دسکتاپ و موبایل بررسی کنید؛ Light/Dark، RTL، focus و پیمایش با صفحه‌کلید را هم کنترل کنید. فرم‌ها، مجوزها، routeها و عملیات حساس را با دیتابیس تست جداگانه بیازمایید.

**محدودیت پذیرش:** Checkpoint فعلی هنوز پذیرش بصری و دسترس‌پذیری تمام ۱۳۱ صفحه و ۸۶ کامپوننت را تأیید نمی‌کند. این checkout برای تست محلی برش فعلی آماده است، اما بازبینی سراسری صفحه‌به‌صفحه و تأیید نهایی مالک همچنان جداگانه باقی می‌ماند.
