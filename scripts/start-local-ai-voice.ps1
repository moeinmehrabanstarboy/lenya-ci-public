[CmdletBinding()]
param(
    [string] $ProjectRoot = (Split-Path -Parent $PSScriptRoot),
    [string] $BrowserOrigin = ''
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $ProjectRoot -PathType Container)) {
    throw "Project directory was not found: $ProjectRoot"
}
$ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
$envFile = Join-Path $ProjectRoot '.env'
if (-not (Test-Path -LiteralPath $envFile -PathType Leaf)) {
    throw '.env is missing. Run scripts/setup-wamp-ai.ps1 first.'
}

function Get-DotEnvValue {
    param(
        [Parameter(Mandatory)][string] $Name,
        [Parameter(Mandatory)][string] $Path
    )
    $pattern = '^[ \t]*{0}=(.*)$' -f [regex]::Escape($Name)
    $line = Get-Content -LiteralPath $Path | Where-Object { $_ -match $pattern } | Select-Object -First 1
    if ($null -eq $line) { return '' }

    $value = ($line -split '=', 2)[1].Trim()
    if ($value.Length -ge 2) {
        $first = $value[0]
        $last = $value[$value.Length - 1]
        if (($first -eq '"' -and $last -eq '"') -or ($first -eq "'" -and $last -eq "'")) {
            $value = $value.Substring(1, $value.Length - 2)
        }
    }
    return $value
}

$secret = Get-DotEnvValue -Name 'AI_VOICE_STREAM_SECRET' -Path $envFile
if ($secret.Length -lt 32) {
    throw 'AI_VOICE_STREAM_SECRET is missing or too short. Rerun scripts/setup-wamp-ai.ps1.'
}

$appUrl = Get-DotEnvValue -Name 'APP_URL' -Path $envFile
$parsedAppUrl = $null
if (-not [uri]::TryCreate($appUrl, [UriKind]::Absolute, [ref] $parsedAppUrl)) {
    throw 'APP_URL in .env is not a valid absolute URL.'
}
if ($parsedAppUrl.Scheme -notin @('http', 'https')) {
    throw 'APP_URL must use HTTP or HTTPS.'
}

if ([string]::IsNullOrWhiteSpace($BrowserOrigin)) {
    $BrowserOrigin = $parsedAppUrl.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
}
else {
    $parsedOrigin = $null
    if (-not [uri]::TryCreate($BrowserOrigin, [UriKind]::Absolute, [ref] $parsedOrigin)) {
        throw 'BrowserOrigin must be an absolute HTTP or HTTPS origin.'
    }
    if ($parsedOrigin.Scheme -notin @('http', 'https')) {
        throw 'BrowserOrigin must use HTTP or HTTPS.'
    }
    $BrowserOrigin = $parsedOrigin.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
}

function Get-LocalOriginAliases {
    param([Parameter(Mandatory)][string] $Origin)

    $parsed = $null
    if (-not [uri]::TryCreate($Origin, [UriKind]::Absolute, [ref] $parsed)) {
        throw 'BrowserOrigin must be a valid absolute URL.'
    }

    $origins = New-Object System.Collections.Generic.List[string]
    [void]$origins.Add($parsed.GetLeftPart([UriPartial]::Authority).TrimEnd('/'))

    $aliasHost = switch ($parsed.Host.ToLowerInvariant()) {
        'localhost' { '127.0.0.1' }
        '127.0.0.1' { 'localhost' }
        default { '' }
    }

    if ($aliasHost -ne '') {
        $alias = New-Object System.UriBuilder($parsed)
        $alias.Host = $aliasHost
        $aliasOrigin = $alias.Uri.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
        if (-not $origins.Contains($aliasOrigin)) {
            [void]$origins.Add($aliasOrigin)
        }
    }

    return $origins.ToArray()
}

$BrowserOrigins = @(Get-LocalOriginAliases -Origin $BrowserOrigin)

$voiceRoot = Join-Path $env:LOCALAPPDATA 'Lenya\AI'
$python = Join-Path $voiceRoot 'voice-venv\Scripts\python.exe'
$modelPath = Join-Path $voiceRoot 'SpeechModels\fa_IR-mana-medium.onnx'
$service = Join-Path $ProjectRoot 'tests\Support\LiveSpeechService\app.py'

foreach ($requiredPath in @($python, $modelPath, $service)) {
    if (-not (Test-Path -LiteralPath $requiredPath -PathType Leaf)) {
        throw "Required local Voice file is missing: $requiredPath. Run scripts/setup-wamp-ai.ps1 first."
    }
}

try {
    $health = Invoke-RestMethod -Uri 'http://127.0.0.1:8090/health' -TimeoutSec 3
    if ($health.status -eq 'ready') {
        Write-Host 'Local Voice service is already running and healthy on 127.0.0.1:8090.' -ForegroundColor Green
        Write-Host "Expected browser origins for this launch: $($BrowserOrigins -join ', ')" -ForegroundColor DarkGray
        Write-Host 'The running process keeps its original environment. If .env origins changed, stop it with Ctrl+C and launch this script again.' -ForegroundColor Yellow
        return
    }
}
catch {
    # Health is unavailable; check whether another process owns the port.
}

$portProbe = New-Object System.Net.Sockets.TcpClient
$portBusy = $false
try {
    $pending = $portProbe.BeginConnect('127.0.0.1', 8090, $null, $null)
    if ($pending.AsyncWaitHandle.WaitOne(300)) {
        try {
            $portProbe.EndConnect($pending)
            $portBusy = $true
        }
        catch {
            $portBusy = $false
        }
    }
}
finally {
    $portProbe.Dispose()
}

if ($portBusy) {
    throw 'Port 8090 is occupied by a service that did not return the expected /health response. Inspect that process before starting Voice.'
}

$env:AI_VOICE_STREAM_SECRET = $secret
$env:AI_VOICE_ALLOWED_ORIGINS = $BrowserOrigins -join ','
$env:AI_VOICE_MAX_CONNECTIONS = '2'
$env:AI_VOICE_MAX_SESSION_SECONDS = '900'
$env:AI_VOICE_MAX_TTS_CHUNK_CHARACTERS = '1200'
$env:AI_VOICE_MAX_TTS_SESSION_CHARACTERS = '12000'
$env:AI_ASR_MODEL = 'small'
$env:AI_TTS_MODEL_PATH = $modelPath
$env:AI_VOICE_HOST = '127.0.0.1'
$env:AI_VOICE_PORT = '8090'

# Prefer standard HTTPS downloads on Windows when the Xet transport stalls.
# These values are read by huggingface_hub when Python imports it.
$env:HF_HUB_DISABLE_XET = '1'
$env:HF_HUB_DOWNLOAD_TIMEOUT = '120'
$env:HF_HUB_ETAG_TIMEOUT = '30'
$env:HF_HUB_VERBOSITY = 'info'

Set-Location -LiteralPath $ProjectRoot

$whisperDownloader = Join-Path $ProjectRoot 'scripts\download-whisper-model.py'
if (-not (Test-Path -LiteralPath $whisperDownloader -PathType Leaf)) {
    throw "Whisper model download helper is missing: $whisperDownloader"
}

Write-Host 'Preparing the Whisper small model before starting Voice. Download progress will be visible.' -ForegroundColor Cyan
& $python $whisperDownloader
$downloadExitCode = $LASTEXITCODE
if ($downloadExitCode -ne 0) {
    throw "Whisper model preparation failed (exit code: $downloadExitCode). Review the download error above and retry."
}

Write-Host "Starting local Persian speech service on 127.0.0.1:8090 for $BrowserOrigin" -ForegroundColor Green
Write-Host 'Keep this PowerShell window open while using Voice. The stream secret is not displayed.' -ForegroundColor DarkGray

& $python $service
if ($LASTEXITCODE -ne 0) {
    throw "The local Voice service exited with code $LASTEXITCODE. Check Python model and dependency errors above."
}
