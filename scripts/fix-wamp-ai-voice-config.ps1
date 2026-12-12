[CmdletBinding()]
param(
    [string] $ProjectRoot = (Split-Path -Parent $PSScriptRoot),
    [switch] $SkipConfigClear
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

$script:EnvText = [System.IO.File]::ReadAllText($envFile)

function Get-EnvValue {
    param([Parameter(Mandatory)][string] $Name)

    $pattern = '(?m)^[ \t]*{0}=(.*)$' -f [regex]::Escape($Name)
    $match = [regex]::Match($script:EnvText, $pattern)
    if (-not $match.Success) {
        return ''
    }

    $value = $match.Groups[1].Value.Trim()
    if ($value.Length -ge 2) {
        $first = $value[0]
        $last = $value[$value.Length - 1]
        if (($first -eq '"' -and $last -eq '"') -or ($first -eq "'" -and $last -eq "'")) {
            $value = $value.Substring(1, $value.Length - 2)
        }
    }

    return $value
}

function Set-EnvValue {
    param(
        [Parameter(Mandatory)][string] $Name,
        [Parameter(Mandatory)][AllowEmptyString()][string] $Value
    )

    $pattern = '(?m)^[ \t]*{0}=.*$' -f [regex]::Escape($Name)
    $replacement = '{0}={1}' -f $Name, $Value
    if ([regex]::IsMatch($script:EnvText, $pattern)) {
        $regex = [regex]::new($pattern)
        $script:EnvText = $regex.Replace($script:EnvText, $replacement, 1)
    }
    else {
        $script:EnvText = $script:EnvText.TrimEnd([char]13, [char]10) +
            [Environment]::NewLine + $replacement + [Environment]::NewLine
    }
}

function Get-LocalOriginAliases {
    param([Parameter(Mandatory)][string] $Url)

    $parsed = $null
    if (-not [uri]::TryCreate($Url, [UriKind]::Absolute, [ref] $parsed)) {
        throw 'APP_URL in .env must be a valid absolute URL.'
    }
    if ($parsed.Scheme -notin @('http', 'https') -or $parsed.UserInfo -ne '') {
        throw 'APP_URL must use HTTP or HTTPS and must not contain credentials.'
    }

    $origins = New-Object System.Collections.Generic.List[string]
    [void]$origins.Add($parsed.GetLeftPart([UriPartial]::Authority).TrimEnd('/'))

    $aliasHost = switch ($parsed.Host.ToLowerInvariant()) {
        'localhost' { '127.0.0.1' }
        '127.0.0.1' { 'localhost' }
        default { '' }
    }

    if ($aliasHost -ne '') {
        $alias = [System.UriBuilder]::new($parsed)
        $alias.Host = $aliasHost
        $aliasOrigin = $alias.Uri.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
        if (-not $origins.Contains($aliasOrigin)) {
            [void]$origins.Add($aliasOrigin)
        }
    }

    return $origins.ToArray()
}

$appUrl = Get-EnvValue -Name 'APP_URL'
if ([string]::IsNullOrWhiteSpace($appUrl)) {
    throw 'APP_URL is missing from .env; no voice origin changes were made.'
}

$origins = New-Object System.Collections.Generic.List[string]
$existingOrigins = Get-EnvValue -Name 'AI_VOICE_ALLOWED_ORIGINS'
foreach ($existingOrigin in ($existingOrigins -split ',')) {
    $candidate = $existingOrigin.Trim().TrimEnd('/')
    if ($candidate -eq '') {
        continue
    }

    $parsedExisting = $null
    $isValidOrigin = [uri]::TryCreate($candidate, [UriKind]::Absolute, [ref] $parsedExisting)
    if (-not $isValidOrigin) {
        throw 'AI_VOICE_ALLOWED_ORIGINS contains an invalid origin; no changes were made.'
    }
    if ($parsedExisting.Scheme -notin @('http', 'https') -or $parsedExisting.UserInfo -ne '') {
        throw 'AI_VOICE_ALLOWED_ORIGINS contains an invalid origin; no changes were made.'
    }

    $normalizedExisting = $parsedExisting.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
    if (-not $origins.Contains($normalizedExisting)) {
        [void]$origins.Add($normalizedExisting)
    }
}

foreach ($origin in (Get-LocalOriginAliases -Url $appUrl)) {
    if (-not $origins.Contains($origin)) {
        [void]$origins.Add($origin)
    }
}

Set-EnvValue -Name 'AI_VOICE_ALLOWED_ORIGINS' -Value ($origins -join ',')
Set-EnvValue -Name 'AI_VOICE_ASR_URL' -Value 'http://127.0.0.1:8090/asr/transcribe'
Set-EnvValue -Name 'AI_VOICE_TTS_URL' -Value 'http://127.0.0.1:8090/tts/synthesize'
Set-EnvValue -Name 'AI_VOICE_WS_URL' -Value 'ws://127.0.0.1:8090/live'

$backup = '{0}.backup-{1}' -f $envFile, (Get-Date -Format 'yyyyMMdd-HHmmssfff')
Copy-Item -LiteralPath $envFile -Destination $backup

$encoding = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($envFile, $script:EnvText, $encoding)

if (-not $SkipConfigClear) {
    $php = Get-Command 'php' -ErrorAction SilentlyContinue
    if ($null -eq $php -or $php.CommandType -ne 'Application') {
        throw '.env was safely updated, but php.exe is not on PATH. Run php artisan config:clear from the project root using the WAMP PHP executable.'
    }

    Push-Location -LiteralPath $ProjectRoot
    try {
        & $php.Source artisan config:clear
        if ($LASTEXITCODE -ne 0) {
            throw "Laravel config:clear failed with exit code $LASTEXITCODE."
        }
    }
    finally {
        Pop-Location
    }
}
else {
    Write-Host 'Laravel config:clear was skipped as requested.' -ForegroundColor DarkGray
}

Write-Host 'Local Voice configuration updated. Existing secrets and database settings were preserved.' -ForegroundColor Green
Write-Host "Allowed browser origins: $($origins -join ', ')" -ForegroundColor Cyan
Write-Host 'ASR: http://127.0.0.1:8090/asr/transcribe'
Write-Host 'TTS: http://127.0.0.1:8090/tts/synthesize'
Write-Host "Backup: $backup" -ForegroundColor DarkGray
Write-Host 'Restart the Python Voice process so its WebSocket origin allowlist is refreshed.' -ForegroundColor Yellow
