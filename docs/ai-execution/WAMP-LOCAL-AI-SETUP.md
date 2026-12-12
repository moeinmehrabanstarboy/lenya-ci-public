# راه‌اندازی هوش مصنوعی Lenya در Windows / WAMP

این راهنما برای اجرای محلی Lenya روی Windows با WAMP، MySQL و Ollama نوشته شده است. مسیر نمونه پروژه:

~~~powershell
C:\wamp64\www\lenya
~~~

## نصب خودکار پیشنهادی

برای پیکربندی چت محلی و نصب سرویس گفتار فارسی، از ریشه پروژه یک PowerShell باز کنید و اسکریپت آماده را اجرا کنید:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'
Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
.\scripts\setup-wamp-ai.ps1
~~~

این اسکریپت از `.env` موجود نسخه پشتیبان می‌گیرد و تنظیمات AI را بدون جایگزینی سایر مقادیر حفظ می‌کند؛ Secret گفتار را روی همان سیستم تولید می‌کند و Pythonهای موجود را بررسی می‌کند. اگر Python 3.11 شصت‌وچهاربیتی موجود نباشد، ابتدا بستهٔ رسمی CPython با شناسهٔ `Python.Python.3.11` و نسخهٔ دقیق `3.11.9` را از منبع WinGet نصب می‌کند. نصب در مسیر خصوصی `%LOCALAPPDATA%\Lenya\AI\Python311` انجام می‌شود و با تنظیم `PrependPath=0`، PATH کاربر و سیستم تغییر نمی‌کند. بستهٔ WinGet از نصب‌کنندهٔ رسمی python.org و هش منتشرشده در مانیفست استفاده می‌کند. اگر WinGet در دسترس نباشد یا نصب آن موفق نشود، اسکریپت به دانلود مستقیم نصب‌کنندهٔ رسمی CPython 3.11.9 برمی‌گردد؛ فایل دانلودشده با SHA-256 و امضای Authenticode متعلق به Python Software Foundation بررسی می‌شود. سپس محیط مجازی Voice، وابستگی‌ها و مدل Piper فارسی را آماده می‌کند.

اگر WinGet در دسترس نباشد یا نصب آن شکست بخورد، اسکریپت ابتدا دانلود مستقیم را امتحان می‌کند. اگر دانلود نیز به‌دلیل خطای TLS شکست بخورد، مرورگر پیش‌فرض را با لینک رسمی باز می‌کند. فایل `python-3.11.9-amd64.exe` را در پوشه Downloads ذخیره کنید و اسکریپت را دوباره اجرا کنید؛ SHA-256 و امضای Authenticode پیش از نصب کنترل می‌شوند.

لینک مستقیم:
https://www.python.org/ftp/python/3.11.9/python-3.11.9-amd64.exe

برای تعیین مسیر دلخواه فایل دانلودشده:

~~~powershell
.\scripts\setup-wamp-ai.ps1 -Python311InstallerPath "$env:USERPROFILE\Downloads\python-3.11.9-amd64.exe"
~~~

برای آماده‌سازی فقط چت متنی و رد کردن نصب اختیاری Voice:

~~~powershell
.\scripts\setup-wamp-ai.ps1 -SkipVoice
~~~

Origin مرورگر از بخش scheme/host/port تنظیم `APP_URL` استخراج می‌شود و مسیرهایی مانند `/lenya/public` به Origin اضافه نمی‌شوند. اگر برنامه را با نشانی دیگری باز می‌کنید، همان Origin را صریحاً بدهید؛ برای نمونه `-BrowserOrigin 'http://localhost'`.

پس از نصب Voice، در یک پنجره PowerShell جداگانه سرویس را اجرا کنید:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'
.\scripts\start-local-ai-voice.ps1
~~~

برای اصلاح نصب موجود بدون نصب مجدد Python یا مدل‌ها، پس از دریافت آخرین development اسکریپت سبک `.\scripts\fix-wamp-ai-voice-config.ps1` را اجرا کنید. این اسکریپت فقط Originهای دقیق loopback و نشانی‌های محلی ASR/TTS/WebSocket را در `.env` تنظیم می‌کند، نسخه پشتیبان می‌گیرد و `php artisan config:clear` را اجرا می‌کند؛ Secret، دیتابیس و وابستگی‌ها را تغییر نمی‌دهد. سپس در پنجره Python قدیمی `Ctrl+C` بزنید و `.\scripts\start-local-ai-voice.ps1` را دوباره اجرا کنید تا allowlist جدید اعمال شود.

پنجره سرویس باید هنگام استفاده از Voice باز بماند. مدل Faster-Whisper با اندازه `small` در اولین اجرای سرویس دریافت می‌شود؛ بنابراین شروع اول می‌تواند به دانلود چندصد مگابایتی نیاز داشته باشد. راه‌انداز ویندوز، در صورت وجود مشکل در انتقال Xet، از مسیر دانلود معمول HTTPS استفاده می‌کند و timeoutهای دانلود/بررسی metadata را افزایش می‌دهد؛ تنظیمات فقط برای همان پردازش Voice اعمال می‌شوند و نیازی به HF_TOKEN برای مدل عمومی نیست. پیش از اجرای سرور، یک پیش‌دانلود مستقل با نوار پیشرفت اجرا می‌شود؛ زیرا Faster-Whisper در مسیر داخلی خود progress bar را خاموش می‌کند. فایل‌ها در همان کش Hugging Face ذخیره می‌شوند و اجرای بعدی از کش استفاده می‌کند. انتقال ترتیبی است و خطاهای اتصال گذرا در حداکثر ۶ تلاش با تأخیر افزایشی دوباره امتحان می‌شوند؛ کش دانلود ناقص حفظ می‌شود و پاک نمی‌شود. اگر اتصال در همه تلاش‌ها با WinError 10054 قطع شود، دسترسی HTTPS به میزبان‌های دانلود و CDN متعلق به Hugging Face را در فایروال یا پراکسی شبکه بررسی کنید. سرویس فقط روی `127.0.0.1:8090` گوش می‌دهد.

## اصول ایمنی پیش از نصب

- از فایل .env موجود نسخه پشتیبان بگیرید؛ آن را با .env.example جایگزین نکنید.
- از migrate:fresh، حذف دیتابیس یا پاک‌کردن جدول‌ها برای نصب استفاده نکنید.
- Ollama و سرویس گفتار را فقط روی loopback اجرا کنید؛ آن‌ها را با 0.0.0.0 در شبکه منتشر نکنید.
- مسیر پیش‌فرض تولید متن محلی و Ollama است. تأیید ارسال داده به سرویس بیرونی خاموش می‌ماند.
- فایل‌های وزن مدل‌های صوتی داخل Git نیستند و باید جداگانه در سیستم مقصد تهیه شوند.

## ۱. بررسی پیش‌نیازهای Windows

در PowerShell:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'

php --version
php -m
composer --version
node --version
npm --version
ollama --version
~~~

نسخه PHP پروژه باید با شرط PHP ^8.3 در composer.json سازگار باشد. در WAMP، نسخه PHP فعال در CLI را با نسخه مورد استفاده Apache اشتباه نگیرید. افزونه‌های موردنیاز Laravel و این برنامه، از جمله curl، fileinfo، mbstring، openssl، pdo_mysql، intl، tokenizer، xml و ctype باید فعال باشند.

Node و npm را مطابق نسخه‌های پشتیبانی‌شده در CI نگه دارید. CI فعلی فرانت‌اند را با Node 22 آزمایش می‌کند؛ نسخه‌های دیگر باید در خود سیستم مقصد نیز build شوند.

در پنل WAMP، سرویس MySQL را روشن کنید. دیتابیس موجود را حفظ کنید. اگر دیتابیس Lenya هنوز ایجاد نشده، فقط یک بار با phpMyAdmin یا MySQL آن را با utf8mb4 بسازید؛ دیتابیس موجود را Drop یا Reset نکنید.

## ۲. نصب وابستگی‌ها

در ریشه پروژه:

~~~powershell
composer install --no-interaction
npm ci
~~~

این دستورات وابستگی‌ها را نصب می‌کنند و فایل .env موجود را بازنویسی نمی‌کنند.

اگر .env وجود ندارد، آن را یک بار از نمونه بسازید:

~~~powershell
if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
}
~~~

## ۳. تنظیم دیتابیس و AI در .env

مقادیر دیتابیس را با تنظیمات واقعی MySQL در WAMP هماهنگ کنید. نمونه زیر فقط در صورتی مناسب است که دیتابیس lenia و کاربر محلی root بدون رمز در سیستم شما تعریف شده باشد:

~~~dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
APP_LOCALE=fa

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lenia
DB_USERNAME=root
DB_PASSWORD=

AI_RUNTIME_DRIVER=ollama
AI_RUNTIME_BASE_URL=http://127.0.0.1:11434
AI_RUNTIME_MODEL=
AI_RUNTIME_MODEL_DISCOVERY=true
AI_RUNTIME_PREFERRED_MODELS=qwen3.5:4b,qwen3.5:2b,qwen3:4b
AI_RUNTIME_ALLOWED_HOSTS=
AI_RUNTIME_CONNECT_TIMEOUT=3
AI_RUNTIME_TIMEOUT=60
AI_RUNTIME_HEALTH_TIMEOUT=2
AI_RUNTIME_THINK=

AI_API_DATA_PROCESSING_APPROVED=false

AI_VOICE_ALLOWED_HOSTS=localhost,127.0.0.1
AI_VOICE_ASR_URL=
AI_VOICE_TTS_URL=
AI_VOICE_TIMEOUT=60
AI_VOICE_CONNECT_TIMEOUT=5
~~~

AI_RUNTIME_MODEL را خالی بگذارید تا مدل‌های محلی نصب‌شده کشف شوند و اولویت مدل‌های فهرست‌شده اعمال شود. اگر مدل مشخصی می‌خواهید، ابتدا مطمئن شوید همان نام دقیق در ollama list وجود دارد و سپس آن را در این متغیر قرار دهید.

رمز واقعی دیتابیس، کلیدها و سایر اطلاعات حساس را در مخزن Commit نکنید. اگر MySQL شما رمز دارد، مقدار DB_PASSWORD را مطابق سیستم خود تنظیم کنید.

## ۴. آماده‌سازی Ollama

Ollama باید روی همان سیستم در حال اجرا باشد. در یک PowerShell جداگانه:

~~~powershell
ollama list
Invoke-RestMethod -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 5
~~~

اگر مدل پیشنهادی نصب نیست و دسترسی دریافت آن را دارید:

~~~powershell
ollama pull qwen3.5:4b
ollama list
~~~

اگر ollama serve از قبل به‌عنوان سرویس یا برنامه پس‌زمینه اجرا می‌شود، نمونه دیگری را روی همان پورت اجرا نکنید. در غیر این صورت آن را در پنجره جداگانه با ollama serve اجرا کنید.

مدل‌های دارای پسوند :cloud در انتخاب خودکار مدل محلی استفاده نمی‌شوند. مسیر تولید متن به‌صورت پیش‌فرض به API ابری Failover نمی‌کند.

## ۵. آماده‌سازی Laravel و ساخت فرانت‌اند

در ریشه پروژه:

~~~powershell
$AppKeyLine = Get-Content '.env' | Where-Object { $_ -match '^APP_KEY=' } | Select-Object -First 1
if ($AppKeyLine -match '^APP_KEY=\s*$') {
    php artisan key:generate
}
php artisan config:clear
php artisan migrate --force
php artisan route:list --path=api/ai/v1
npm run build
~~~

اگر APP_KEY از قبل مقدار دارد، آن را بی‌دلیل دوباره تولید نکنید؛ تغییر کلید می‌تواند دسترسی به داده‌های رمزنگاری‌شده موجود را مختل کند. php artisan key:generate فقط برای نصب تازه و زمانی اجرا شود که APP_KEY خالی است.

migrate --force مهاجرت‌های اعمال‌نشده را اجرا می‌کند و دیتابیس را از نو نمی‌سازد. اگر Migration خطا داد، پیام خطا و وضعیت دیتابیس را بررسی کنید؛ برای رفع خطا دیتابیس را پاک نکنید.

## ۶. اجرای Lenya

برای همان حالت توسعه محلی مورد استفاده این راهنما، در یک PowerShell:

~~~powershell
php artisan serve --host=127.0.0.1 --port=8000
~~~

سپس برنامه را در مرورگر باز کنید:

http://localhost:8000

در صورت استفاده از Apache و VirtualHost در WAMP، DocumentRoot باید به پوشه public پروژه اشاره کند؛ پوشه ریشه پروژه را به‌عنوان DocumentRoot عمومی منتشر نکنید. برای دسترسی میکروفون، از localhost یا HTTPS استفاده کنید و مجوز میکروفون را فقط هنگام شروع قابلیت صوتی بدهید.

## ۷. بررسی اتصال AI

ابتدا API Ollama را بررسی کنید:

~~~powershell
Invoke-RestMethod -Uri 'http://127.0.0.1:11434/api/version' -TimeoutSec 5
Invoke-RestMethod -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 5
~~~

سپس با یک کاربر وارد برنامه شوید، صفحه دستیار را باز کنید و یک پیام فارسی ارسال کنید. موفقیت واقعی یعنی پاسخ از مدل محلی دریافت شود و پیام و پاسخ در تاریخچه گفتگو باقی بمانند؛ نمایش صرف وضعیت سبز Runtime به‌تنهایی تست مکالمه محسوب نمی‌شود.

در صورت model_unavailable، نام دقیق مدل را بررسی کنید. در صورت runtime_unavailable، اجرای Ollama، پورت 11434 و تنظیم URL را بررسی کنید. بعد از هر تغییر .env، php artisan config:clear را اجرا کنید.

## ۸. راه‌اندازی اختیاری گفتار فارسی محلی (ASR/TTS)

چت متنی به سرویس گفتار وابسته نیست و نصب پیش‌فرض، Voice را عمداً غیرفعال نگه می‌دارد. برای فعال‌سازی هر دو مسیر Push-to-talk و مکالمه زنده، سرویس مرجع در tests/Support/LiveSpeechService را با Python 3.11 و وابستگی‌های همان پوشه اجرا کنید؛ سرویس هنگام شروع مدل Faster-Whisper و فایل مدل Piper فارسی را واقعاً بارگذاری می‌کند. وزن مدل‌ها داخل Git نیستند.

سه تنظیم Laravel برای Voice معمولی الزامی‌اند: `AI_VOICE_ASR_URL` و `AI_VOICE_TTS_URL` باید به مسیرهای سرویس محلی روی پورت 8090 اشاره کنند. مکالمه زنده علاوه بر آن به `AI_VOICE_WS_URL`، یک Secret تصادفی حداقل ۳۲ بایتی در `AI_VOICE_STREAM_SECRET` و Origin دقیق مرورگر در `AI_VOICE_ALLOWED_ORIGINS` نیاز دارد. Origin فقط scheme + hostname + port است؛ مسیر پوشه‌ای WAMP مانند `/lenya/public` در Origin قرار نمی‌گیرد. اگر `AI_VOICE_ALLOWED_ORIGINS` خالی باشد، مقدار پیش‌فرض از Origin تنظیم‌شده در `APP_URL` ساخته می‌شود. اگر برنامه را با hostname یا port دیگری باز می‌کنید، Origin واقعی را صریحاً تنظیم کنید.

Ticket فقط پس از احراز هویت Laravel صادر می‌شود، به Origin و Tenant/Workspace جاری محدود است، یک‌بارمصرف است و پس از ۴۵ ثانیه منقضی می‌شود. Secret را در Git یا چت قرار ندهید. سرویس Python را فقط با یک process روی loopback اجرا کنید؛ cache ضد Replay فعلاً در حافظه همان process است و برای چند worker باید به store مشترک منتقل شود.

در PowerShell از ریشه پروژه:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'

$Python311 = Join-Path $env:LOCALAPPDATA 'Lenya\AI\Python311\python.exe'
if (-not (Test-Path -LiteralPath $Python311 -PathType Leaf)) {
    throw 'Run scripts/setup-wamp-ai.ps1 first to install the isolated Python 3.11 runtime.'
}
& $Python311 --version
$PythonEnv = Join-Path $env:LOCALAPPDATA 'Lenya\AI\voice-venv'
if (-not (Test-Path -LiteralPath (Join-Path $PythonEnv 'Scripts\python.exe') -PathType Leaf)) {
    & $Python311 -m venv $PythonEnv
    if ($LASTEXITCODE -ne 0) { throw 'Creating the local Voice Python environment failed.' }
}
& (Join-Path $PythonEnv 'Scripts\python.exe') -m pip install --upgrade pip
& (Join-Path $PythonEnv 'Scripts\python.exe') -m pip install -r tests\Support\LiveSpeechService\requirements.txt

$ModelDir = Join-Path $env:LOCALAPPDATA 'Lenya\AI\SpeechModels'
New-Item -ItemType Directory -Force -Path $ModelDir | Out-Null

$Revision = 'cafdcbdb455e4a9ab2ef18dccb3e21dce6a25ee9'
$BaseUrl = "https://huggingface.co/MahtaFetrat/Mana-Persian-Piper/resolve/$($Revision)"

Invoke-WebRequest "$BaseUrl/fa_IR-mana-medium.onnx" -OutFile (Join-Path $ModelDir 'fa_IR-mana-medium.onnx')
Invoke-WebRequest "$BaseUrl/fa_IR-mana-medium.onnx.json" -OutFile (Join-Path $ModelDir 'fa_IR-mana-medium.onnx.json')
~~~

دریافت اولیه مدل Faster-Whisper نیز ممکن است به شبکه نیاز داشته باشد. سرویس در اولین اجرا مدل را واقعاً بارگذاری می‌کند؛ فایل مدل غایب یا سرویس آماده‌نشده با پاسخ ساختگی جایگزین نمی‌شود.

ابتدا در یک PowerShell از ریشه پروژه یک Secret مستقل بسازید و مقدار آن را فقط در فایل محلی `.env` قرار دهید. خروجی را در مخزن یا چت Commit نکنید:

~~~powershell
php -r "echo bin2hex(random_bytes(32));"
~~~

مقدار ۶۴ کاراکتری خروجی را در `AI_VOICE_STREAM_SECRET` در `.env` قرار دهید. PHP و سرویس Python باید دقیقاً همان مقدار را بخوانند.

برای راه‌اندازی سرویس گفتار، در یک پنجره PowerShell جداگانه:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'

$SecretLine = Get-Content '.env' | Where-Object { $_ -match '^AI_VOICE_STREAM_SECRET=' } | Select-Object -First 1
if (-not $SecretLine) {
    throw 'AI_VOICE_STREAM_SECRET is missing from .env.'
}
$VoiceSecret = ($SecretLine -replace '^AI_VOICE_STREAM_SECRET=', '').Trim().Trim('"').Trim("'")
if ($VoiceSecret.Length -lt 32) {
    throw 'AI_VOICE_STREAM_SECRET must contain at least 32 characters.'
}

$env:AI_VOICE_STREAM_SECRET = $VoiceSecret
# Use only the exact scheme/host/port shown in the browser address bar; omit /lenya/public.
$BrowserOrigin = 'http://localhost'
$env:AI_VOICE_ALLOWED_ORIGINS = $BrowserOrigin
$env:AI_VOICE_MAX_CONNECTIONS = '2'
$env:AI_VOICE_MAX_SESSION_SECONDS = '900'
$env:AI_VOICE_MAX_TTS_CHUNK_CHARACTERS = '1200'
$env:AI_VOICE_MAX_TTS_SESSION_CHARACTERS = '12000'
$env:AI_ASR_MODEL = 'medium'
$env:AI_TTS_MODEL_PATH = (Join-Path $env:LOCALAPPDATA 'Lenya\AI\SpeechModels\fa_IR-mana-medium.onnx')
$env:AI_VOICE_HOST = '127.0.0.1'
$env:AI_VOICE_PORT = '8090'

& (Join-Path $env:LOCALAPPDATA 'Lenya\AI\voice-venv\Scripts\python.exe') tests\Support\LiveSpeechService\app.py
~~~

بعد از آماده‌شدن سرویس، در .env برنامه Laravel قرار دهید:

~~~dotenv
AI_VOICE_ALLOWED_HOSTS=localhost,127.0.0.1
AI_VOICE_ALLOWED_ORIGINS=http://localhost
# Replace with the exact browser origin (scheme + host + optional port), without any path.
AI_VOICE_ASR_URL=http://127.0.0.1:8090/asr/transcribe
AI_VOICE_TTS_URL=http://127.0.0.1:8090/tts/synthesize
AI_VOICE_WS_URL=ws://127.0.0.1:8090/live
# AI_VOICE_STREAM_SECRET must keep the same 64-character value generated above; do not replace it.
AI_VOICE_STREAM_TICKET_TTL=45
AI_VOICE_MAX_SESSION_SECONDS=900
AI_VOICE_MAX_CONNECTIONS=2
AI_VOICE_MAX_TTS_CHUNK_CHARACTERS=1200
AI_VOICE_MAX_TTS_SESSION_CHARACTERS=12000
AI_VOICE_TIMEOUT=180
AI_VOICE_CONNECT_TIMEOUT=5
~~~

سپس در PowerShell دیگری سرویس را بررسی کنید:

~~~powershell
Invoke-RestMethod -Uri 'http://127.0.0.1:8090/health' -TimeoutSec 10
~~~

برای جلوگیری از افشای Secret، مقدار آن را چاپ نکنید؛ فقط طول آن را بررسی کنید:

~~~powershell
if ($env:AI_VOICE_STREAM_SECRET.Length -lt 32) {
    throw 'Voice stream secret is not available in the service process.'
}
~~~

سرویس باید روی همان process واحد باقی بماند؛ چند نمونه یا چند worker مستقل، cache ضد Replay جداگانه خواهند داشت. ارتباط زنده صدا را به دیسک ذخیره نمی‌کند و با بستن جلسه، bufferهای موقت همان اتصال آزاد می‌شوند.

در نهایت پیکربندی Laravel را پاک‌سازی کنید و برنامه را دوباره راه‌اندازی کنید:

~~~powershell
php artisan config:clear
~~~

ضبط فقط پس از کلیک کاربر و تأیید مرورگر شروع می‌شود. برای آزمون کامل، شروع مکالمه صوتی، تشخیص گفتار فارسی، دریافت پاسخ مدل، تولید صدای فارسی، توقف جلسه و بسته‌شدن میکروفون را بررسی کنید.

## ۹. عیب‌یابی سریع

- could not find driver: افزونه pdo_mysql در PHP فعال WAMP/CLI را بررسی کنید.
- runtime_unavailable: Ollama و آدرس 127.0.0.1:11434 را بررسی کنید.
- runtime_model_unavailable: نام مدل را با ollama list تطبیق دهید.
- voice_secret_not_configured: مقدار تصادفی حداقل ۳۲ بایتی AI_VOICE_STREAM_SECRET را در .env و process سرویس Python یکسان قرار دهید.
- voice_origin_not_allowed: مقدار AI_VOICE_ALLOWED_ORIGINS باید دقیقاً scheme + host + port مرورگر باشد؛ مسیر /lenya/public را وارد نکنید.
- voice_asr_not_configured / voice_tts_not_configured: نشانی‌های AI_VOICE_ASR_URL و AI_VOICE_TTS_URL را تنظیم کنید.
- voice_asr_unavailable / voice_tts_unavailable / voice_stream_unavailable: سرویس Python، مدل‌های واقعی، پورت 8090 و URLهای محلی را بررسی کنید.
- خطای میکروفون: مجوز مرورگر و استفاده از localhost/HTTPS را بررسی کنید.
- تغییر .env اثر ندارد: php artisan config:clear را اجرا و PHP server را دوباره راه‌اندازی کنید.

## ۱۰. محدوده تأیید

سبزشدن CI روی GitHub، موفقیت مدل روی سخت‌افزار WAMP را تضمین نمی‌کند. کیفیت ASR/TTS فارسی، زمان پاسخ Qwen، حافظه مصرفی و تعداد نشست‌های هم‌زمان باید روی همان رایانه هدف اندازه‌گیری شوند. آزمون بار محلی روی Fixture معادل اثبات ظرفیت ۱۰۰۰ کاربر هم‌زمان نیست.



## ۹. Benchmark محلی Ollama/Qwen و گفتار فارسی

برای اندازه‌گیری روی همان دستگاه Windows/WAMP، پس از اجرای Ollama و نصب مدل Qwen محلی، اسکریپت فقط‌خواندنی زیر را اجرا کنید:

~~~powershell
Set-Location 'C:\wamp64\www\lenya'
.\scripts\benchmark-wamp-ai.ps1 -Iterations 3
~~~

اسکریپت فقط به نشانی‌های loopback متصل می‌شود، مدل محلی Qwen را از فهرست Ollama انتخاب می‌کند، یک Warm-up انجام می‌دهد و سپس اجرای اندازه‌گیری‌شده را تکرار می‌کند. خروجی شامل نسخه Ollama، مدل و Quantization، مشخصات CPU/RAM/GPU، زمان اولین توکن، زمان تکمیل، سرعت تولید و P50/P95/P99 است. محتوای Prompt یا پاسخ مدل در گزارش ذخیره نمی‌شود.

برای اندازه‌گیری اختیاری مسیر محلی Piper و Faster-Whisper، سرویس Voice را در پنجره جداگانه اجرا کنید و این گزینه را اضافه کنید:

~~~powershell
.\scripts\benchmark-wamp-ai.ps1 -Iterations 3 -IncludeVoice
~~~

این آزمون صوتی یک عبارت آزمایشی را با Piper تولید می‌کند و WAV را به Faster-Whisper محلی می‌دهد؛ زمان TTS/ASR و WER نمونه‌ای ثبت می‌شوند. این آزمون، کیفیت میکروفون/بلندگو یا Loopback واقعی را اندازه نمی‌گیرد و جایگزین تست صوتی با دستگاه مالک نیست.

گزارش JSON در مسیر storage/logs ذخیره می‌شود. هیچ مدل یا وابستگی دانلود نمی‌شود، تنظیمات .env و دیتابیس تغییر نمی‌کنند و هیچ درخواست Benchmark به میزبان بیرونی ارسال نمی‌شود. آزمون تک‌کاربره است و ظرفیت هم‌زمانی یا ۱۰۰۰ کاربر را اثبات نمی‌کند.
