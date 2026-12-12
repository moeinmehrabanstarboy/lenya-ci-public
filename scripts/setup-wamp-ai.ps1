[CmdletBinding()]
param(
    [string] $ProjectRoot = (Split-Path -Parent $PSScriptRoot),
    [string] $BrowserOrigin = '',
    [string] $Python311InstallerPath = '',
    [switch] $SkipVoice
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $ProjectRoot -PathType Container)) {
    throw "Project directory was not found: $ProjectRoot"
}
$ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
Set-Location -LiteralPath $ProjectRoot

$envFile = Join-Path $ProjectRoot '.env'
$envExample = Join-Path $ProjectRoot '.env.example'
if (-not (Test-Path -LiteralPath $envFile -PathType Leaf)) {
    if (-not (Test-Path -LiteralPath $envExample -PathType Leaf)) {
        throw 'Neither .env nor .env.example exists in the project root.'
    }
    Copy-Item -LiteralPath $envExample -Destination $envFile
    Write-Host 'Created .env from .env.example.' -ForegroundColor Green
}
else {
    $backup = '{0}.backup-{1}' -f $envFile, (Get-Date -Format 'yyyyMMdd-HHmmss')
    Copy-Item -LiteralPath $envFile -Destination $backup
    Write-Host "Protected existing .env: $backup" -ForegroundColor DarkGray
}

$script:EnvText = [System.IO.File]::ReadAllText($envFile)

function Get-EnvValue {
    param([Parameter(Mandatory)][string] $Name)
    $pattern = '(?m)^[ \t]*{0}=(.*)$' -f [regex]::Escape($Name)
    $match = [regex]::Match($script:EnvText, $pattern)
    if (-not $match.Success) { return '' }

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
        $script:EnvText = $script:EnvText.TrimEnd([char]13, [char]10) + [Environment]::NewLine + $replacement + [Environment]::NewLine
    }
}

function Set-EnvDefault {
    param([Parameter(Mandatory)][string] $Name, [Parameter(Mandatory)][string] $Value)
    if ([string]::IsNullOrWhiteSpace((Get-EnvValue -Name $Name))) {
        Set-EnvValue -Name $Name -Value $Value
    }
}

function Get-Origin {
    param([Parameter(Mandatory)][string] $Url)
    $parsed = $null
    if (-not [uri]::TryCreate($Url, [UriKind]::Absolute, [ref] $parsed)) {
        throw 'APP_URL or BrowserOrigin is not a valid absolute URL.'
    }
    if ($parsed.Scheme -notin @('http', 'https')) {
        throw 'The browser origin must use HTTP or HTTPS.'
    }
    return $parsed.GetLeftPart([UriPartial]::Authority).TrimEnd('/')
}

function Get-LocalOriginAliases {
    param([Parameter(Mandatory)][string] $Url)

    $origin = Get-Origin -Url $Url
    $parsed = $null
    if (-not [uri]::TryCreate($Url, [UriKind]::Absolute, [ref] $parsed)) {
        throw 'BrowserOrigin is not a valid absolute URL.'
    }

    $origins = New-Object System.Collections.Generic.List[string]
    [void]$origins.Add($origin)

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

function Invoke-ResilientDownload {
    param(
        [Parameter(Mandatory)][string] $Uri,
        [Parameter(Mandatory)][string] $Destination,
        [ValidateRange(1, 3600)][int] $TimeoutSec = 600
    )

    $destinationDirectory = Split-Path -Parent $Destination
    if (-not (Test-Path -LiteralPath $destinationDirectory -PathType Container)) {
        New-Item -ItemType Directory -Force -Path $destinationDirectory | Out-Null
    }
    Remove-Item -LiteralPath $Destination -Force -ErrorAction SilentlyContinue

    try {
        # Windows PowerShell 5.1 may otherwise negotiate an obsolete TLS version.
        if ($PSVersionTable.PSVersion.Major -lt 6) {
            [Net.ServicePointManager]::SecurityProtocol =
                [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
        }

        $null = Invoke-WebRequest -Uri $Uri -OutFile $Destination -UseBasicParsing -TimeoutSec $TimeoutSec
    }
    catch {
        $webRequestError = $_
        Remove-Item -LiteralPath $Destination -Force -ErrorAction SilentlyContinue

        $curl = Get-Command 'curl.exe' -ErrorAction SilentlyContinue
        if ($null -eq $curl -or $curl.CommandType -ne 'Application') {
            throw "HTTPS download failed and curl.exe is unavailable. Invoke-WebRequest error: $($webRequestError.Exception.Message)"
        }

        $curlArguments = @(
            '--fail',
            '--location',
            '--silent',
            '--show-error',
            '--retry', '3',
            '--retry-delay', '2',
            '--retry-connrefused',
            '--connect-timeout', '20',
            '--max-time', [string]$TimeoutSec,
            '--output', $Destination,
            $Uri
        )
        & $curl.Source @curlArguments
        if ($LASTEXITCODE -ne 0) {
            Remove-Item -LiteralPath $Destination -Force -ErrorAction SilentlyContinue
            throw "curl.exe could not download the required file (exit code: $LASTEXITCODE). Check HTTPS access to the download host and retry."
        }
    }

    if (-not (Test-Path -LiteralPath $Destination -PathType Leaf)) {
        throw "The download did not create the expected file: $Destination"
    }
    if ((Get-Item -LiteralPath $Destination).Length -le 0) {
        Remove-Item -LiteralPath $Destination -Force -ErrorAction SilentlyContinue
        throw "The downloaded file is empty: $Destination"
    }
}

Set-EnvDefault -Name 'APP_URL' -Value 'http://localhost:8000'
Set-EnvDefault -Name 'AI_RUNTIME_DRIVER' -Value 'ollama'
Set-EnvDefault -Name 'AI_RUNTIME_BASE_URL' -Value 'http://127.0.0.1:11434'
Set-EnvDefault -Name 'AI_RUNTIME_MODEL_DISCOVERY' -Value 'true'
Set-EnvDefault -Name 'AI_RUNTIME_PREFERRED_MODELS' -Value 'qwen3.5:4b,qwen3.5:2b,qwen3:4b'
Set-EnvDefault -Name 'AI_RUNTIME_CONNECT_TIMEOUT' -Value '3'
Set-EnvDefault -Name 'AI_RUNTIME_TIMEOUT' -Value '60'

if (-not $SkipVoice) {
    if ([string]::IsNullOrWhiteSpace($BrowserOrigin)) {
        $BrowserOrigin = Get-Origin -Url (Get-EnvValue -Name 'APP_URL')
    }
    else {
        $BrowserOrigin = Get-Origin -Url $BrowserOrigin
    }

    Set-EnvDefault -Name 'AI_VOICE_ALLOWED_HOSTS' -Value 'localhost,127.0.0.1'
    $BrowserOrigins = @(Get-LocalOriginAliases -Url $BrowserOrigin)
    Set-EnvValue -Name 'AI_VOICE_ALLOWED_ORIGINS' -Value ($BrowserOrigins -join ',')
    Set-EnvValue -Name 'AI_VOICE_ASR_URL' -Value 'http://127.0.0.1:8090/asr/transcribe'
    Set-EnvValue -Name 'AI_VOICE_TTS_URL' -Value 'http://127.0.0.1:8090/tts/synthesize'
    Set-EnvValue -Name 'AI_VOICE_WS_URL' -Value 'ws://127.0.0.1:8090/live'
    Set-EnvValue -Name 'AI_VOICE_TIMEOUT' -Value '180'
    Set-EnvValue -Name 'AI_VOICE_CONNECT_TIMEOUT' -Value '5'

    $secret = Get-EnvValue -Name 'AI_VOICE_STREAM_SECRET'
    if ($secret.Length -lt 32) {
        $bytes = New-Object byte[] 32
        $random = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $random.GetBytes($bytes) } finally { $random.Dispose() }
        $secret = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
        Set-EnvValue -Name 'AI_VOICE_STREAM_SECRET' -Value $secret
    }
    Remove-Variable secret -ErrorAction SilentlyContinue

    # Save the generated secret and local endpoints before installing large dependencies.
    $encoding = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($envFile, $script:EnvText, $encoding)

    function Test-Python311Executable {
        param(
            [Parameter(Mandatory)][string] $Executable,
            [string[]] $LauncherArguments = @()
        )

        if (-not (Test-Path -LiteralPath $Executable -PathType Leaf)) {
            return $null
        }

        try {
            # Run a temporary Python file instead of passing source through -c.
            # Windows PowerShell 5.1 can strip nested quotes from native -c arguments.
            $probeScript = Join-Path ([System.IO.Path]::GetTempPath()) (
                'lenya-python-probe-{0}.py' -f [guid]::NewGuid().ToString('N')
            )
            $probeSource = @'
import sys
import struct
print("%d.%d;%d;%s" % (
    sys.version_info.major,
    sys.version_info.minor,
    struct.calcsize("P") * 8,
    sys.executable
))
'@
            $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
            [System.IO.File]::WriteAllText($probeScript, $probeSource, $utf8NoBom)

            try {
                $probe = & $Executable @LauncherArguments $probeScript 2>$null
                $probeExitCode = $LASTEXITCODE
            }
            finally {
                Remove-Item -LiteralPath $probeScript -Force -ErrorAction SilentlyContinue
            }
            if ($probeExitCode -ne 0) { return $null }

            $line = @($probe) | Select-Object -Last 1
            if ($null -eq $line) { return $null }
            $parts = $line.ToString().Trim().Split(';')
            if ($parts.Length -ne 3 -or $parts[0] -ne '3.11' -or $parts[1] -ne '64') {
                return $null
            }

            $resolved = $parts[2].Trim()
            if (Test-Path -LiteralPath $resolved -PathType Leaf) {
                return (Resolve-Path -LiteralPath $resolved).Path
            }
        }
        catch {
            return $null
        }

        return $null
    }

    function Resolve-Python311Executable {
        $launchers = @(
            @{ Name = 'py'; Arguments = @('-3.11') },
            @{ Name = 'python'; Arguments = @() },
            @{ Name = 'python3'; Arguments = @() }
        )

        foreach ($launcher in $launchers) {
            $command = Get-Command $launcher.Name -ErrorAction SilentlyContinue
            if ($null -eq $command -or $command.CommandType -ne 'Application') {
                continue
            }

            $candidate = Test-Python311Executable -Executable $command.Source -LauncherArguments $launcher.Arguments
            if ($candidate) {
                Write-Host "Using existing 64-bit Python 3.11: $candidate" -ForegroundColor Green
                return $candidate
            }
        }

        $knownPaths = @(
            (Join-Path $env:LOCALAPPDATA 'Programs\Python\Python311\python.exe'),
            (Join-Path $env:LOCALAPPDATA 'Python\pythoncore-3.11-64\python.exe'),
            (Join-Path $env:LOCALAPPDATA 'Lenya\AI\Python311\python\python.exe'),
            (Join-Path $env:LOCALAPPDATA 'Lenya\AI\Python311\python.exe'),
            (Join-Path $env:ProgramFiles 'Python311\python.exe')
        )
        foreach ($knownPath in $knownPaths) {
            if (-not [string]::IsNullOrWhiteSpace($knownPath)) {
                $candidate = Test-Python311Executable -Executable $knownPath
                if ($candidate) {
                    Write-Host "Using existing 64-bit Python 3.11: $candidate" -ForegroundColor Green
                    return $candidate
                }
            }
        }

        $pythonRuntime = Join-Path $env:LOCALAPPDATA 'Lenya\AI\Python311'
        $runtimeExecutable = Join-Path $pythonRuntime 'python.exe'
        $installerUrl = 'https://www.python.org/ftp/python/3.11.9/python-3.11.9-amd64.exe'
        $expectedInstallerHash = '5EE42C4EEE1E6B4464BB23722F90B45303F79442DF63083F05322F1785F5FDDE'

        if (-not (Test-Path -LiteralPath $runtimeExecutable -PathType Leaf)) {
            $installerPath = ''
            if (-not [string]::IsNullOrWhiteSpace($Python311InstallerPath)) {
                if (-not (Test-Path -LiteralPath $Python311InstallerPath -PathType Leaf)) {
                    throw "The supplied Python 3.11 installer was not found: $Python311InstallerPath"
                }
                $installerPath = (Resolve-Path -LiteralPath $Python311InstallerPath).Path
            }
            else {
                $downloadCandidates = @()
                if (-not [string]::IsNullOrWhiteSpace($env:USERPROFILE)) {
                    $downloadCandidates += (Join-Path $env:USERPROFILE 'Downloads\python-3.11.9-amd64.exe')
                }
                $installerPath = $downloadCandidates |
                    Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } |
                    Select-Object -First 1
            }

            $downloadedByScript = $false
            if ([string]::IsNullOrWhiteSpace($installerPath)) {
                $winget = Get-Command 'winget.exe' -ErrorAction SilentlyContinue
                if ($null -ne $winget -and $winget.CommandType -eq 'Application') {
                    Write-Host 'Trying the official CPython 3.11.9 x64 WinGet package in the private Lenya AI directory...' -ForegroundColor Cyan
                    $wingetCustomArguments = @(
                        '/quiet',
                        'InstallAllUsers=0',
                        'PrependPath=0',
                        'Include_launcher=0',
                        'Include_test=0',
                        'Include_pip=1',
                        'Include_doc=0',
                        'Include_tcltk=0',
                        ('TargetDir="{0}"' -f $pythonRuntime)
                    ) -join ' '
                    $wingetArguments = @(
                        'install',
                        '--id', 'Python.Python.3.11',
                        '--exact',
                        '--version', '3.11.9',
                        '--architecture', 'x64',
                        '--scope', 'user',
                        '--source', 'winget',
                        '--silent',
                        '--accept-package-agreements',
                        '--accept-source-agreements',
                        '--override', $wingetCustomArguments
                    )
                    & $winget.Source @wingetArguments
                    $wingetExitCode = $LASTEXITCODE

                    if ($wingetExitCode -eq 0) {
                        $candidate = Test-Python311Executable -Executable $runtimeExecutable
                        if ($candidate) {
                            Write-Host "Installed isolated Python runtime through WinGet: $candidate" -ForegroundColor Green
                            return $candidate
                        }
                        Write-Warning 'WinGet completed but the expected private Python runtime was not found. Falling back to the verified standalone installer.'
                    }
                    else {
                        Write-Warning "WinGet could not install CPython 3.11.9 (exit code: $wingetExitCode). Falling back to the verified standalone installer."
                    }
                }
            }

            if ([string]::IsNullOrWhiteSpace($installerPath)) {
                $installerPath = Join-Path $env:TEMP 'python-3.11.9-amd64.exe'
                Write-Host 'WinGet was unavailable or unsuccessful. Trying the official standalone CPython installer download...' -ForegroundColor Cyan
                try {
                    Invoke-ResilientDownload -Uri $installerUrl -Destination $installerPath -TimeoutSec 600
                    $downloadedByScript = $true
                }
                catch {
                    $downloadError = $_.Exception.Message
                    try { Start-Process $installerUrl -ErrorAction Stop | Out-Null } catch { }
                    throw "Automatic Python download failed. Your browser has been opened to the official Python 3.11.9 x64 installer. Save it as python-3.11.9-amd64.exe in your Downloads folder, then rerun this script. Original download error: $downloadError"
                }
            }

            try {
                $actualInstallerHash = (Get-FileHash -LiteralPath $installerPath -Algorithm SHA256).Hash.ToUpperInvariant()
                if ($actualInstallerHash -ne $expectedInstallerHash) {
                    throw 'The Python 3.11.9 installer failed its SHA-256 integrity check. The package was not installed.'
                }

                $signature = Get-AuthenticodeSignature -FilePath $installerPath
                if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch 'Python Software Foundation') {
                    throw 'The Python installer does not have a valid Python Software Foundation Authenticode signature.'
                }

                New-Item -ItemType Directory -Force -Path $pythonRuntime | Out-Null
                $installerArguments = @(
                    '/quiet',
                    'InstallAllUsers=0',
                    'PrependPath=0',
                    'Include_launcher=0',
                    'Include_test=0',
                    'Include_pip=1',
                    'Include_doc=0',
                    'Include_tcltk=0',
                    ('TargetDir="{0}"' -f $pythonRuntime)
                )
                Write-Host 'Installing verified CPython 3.11.9 x64 into the private Lenya AI directory...' -ForegroundColor Cyan
                $installProcess = Start-Process -FilePath $installerPath -ArgumentList $installerArguments -Wait -PassThru
                if ($installProcess.ExitCode -ne 0) {
                    throw "The official Python installer failed (exit code: $($installProcess.ExitCode))."
                }
            }
            finally {
                if ($downloadedByScript) {
                    Remove-Item -LiteralPath $installerPath -Force -ErrorAction SilentlyContinue
                }
            }
        }

        $candidate = Test-Python311Executable -Executable $runtimeExecutable
        if (-not $candidate) {
            throw 'The Python installer did not produce a working 64-bit Python 3.11 runtime.'
        }

        Write-Host "Installed isolated Python runtime: $candidate" -ForegroundColor Green
        return $candidate
    }

    $python311 = Resolve-Python311Executable

    $voiceRoot = Join-Path $env:LOCALAPPDATA 'Lenya\AI'
    $venvPath = Join-Path $voiceRoot 'voice-venv'
    $venvPython = Join-Path $venvPath 'Scripts\python.exe'
    $modelDirectory = Join-Path $voiceRoot 'SpeechModels'
    New-Item -ItemType Directory -Force -Path $voiceRoot, $modelDirectory | Out-Null

    if (-not (Test-Path -LiteralPath $venvPython -PathType Leaf)) {
        & $python311 -m venv $venvPath
        if ($LASTEXITCODE -ne 0) { throw 'Creating the local Voice Python environment failed.' }
    }

    & $venvPython -m pip install --upgrade pip --disable-pip-version-check
    if ($LASTEXITCODE -ne 0) { throw 'Updating pip in the local Voice environment failed.' }

    $requirements = Join-Path $ProjectRoot 'tests\Support\LiveSpeechService\requirements.txt'
    if (-not (Test-Path -LiteralPath $requirements -PathType Leaf)) {
        throw 'The bundled local speech requirements file is missing.'
    }
    & $venvPython -m pip install -r $requirements
    if ($LASTEXITCODE -ne 0) { throw 'Installing the local Voice Python dependencies failed.' }

    $revision = 'cafdcbdb455e4a9ab2ef18dccb3e21dce6a25ee9'
    $modelBaseUrl = "https://huggingface.co/MahtaFetrat/Mana-Persian-Piper/resolve/$revision"
    foreach ($modelFile in @('fa_IR-mana-medium.onnx', 'fa_IR-mana-medium.onnx.json')) {
        $destination = Join-Path $modelDirectory $modelFile
        if (Test-Path -LiteralPath $destination -PathType Leaf) { continue }

        $temporary = "$destination.download"
        try {
            Invoke-ResilientDownload -Uri "$modelBaseUrl/$modelFile" -Destination $temporary -TimeoutSec 600
            if (-not (Test-Path -LiteralPath $temporary -PathType Leaf) -or (Get-Item -LiteralPath $temporary).Length -lt 1024) {
                throw "Downloaded model file is incomplete: $modelFile"
            }
            Move-Item -LiteralPath $temporary -Destination $destination -Force
        }
        finally {
            Remove-Item -LiteralPath $temporary -Force -ErrorAction SilentlyContinue
        }
    }

    Write-Host "Local Voice dependencies and Persian Piper model are ready. Browser origin: $BrowserOrigin" -ForegroundColor Green
    Write-Host 'Faster-Whisper small is downloaded by the speech service on its first start.' -ForegroundColor DarkGray
}
else {
    Write-Host 'Voice installation was skipped; local text AI settings were prepared.' -ForegroundColor Yellow
}

$encoding = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($envFile, $script:EnvText, $encoding)

if ((Test-Path -LiteralPath (Join-Path $ProjectRoot 'artisan')) -and (Test-Path -LiteralPath (Join-Path $ProjectRoot 'vendor\autoload.php'))) {
    if (Get-Command php -ErrorAction SilentlyContinue) {
        & php artisan config:clear
        if ($LASTEXITCODE -ne 0) { throw 'Laravel config:clear failed.' }
    }
}

if ((Test-Path -LiteralPath (Join-Path $ProjectRoot 'node_modules')) -and (Get-Command npm -ErrorAction SilentlyContinue)) {
    & npm run build
    if ($LASTEXITCODE -ne 0) { throw 'The frontend production build failed.' }
}
else {
    Write-Warning 'Frontend build was skipped because node_modules or npm is unavailable. Run npm ci, then npm run build.'
}

try {
    $ollama = Invoke-RestMethod -Uri 'http://127.0.0.1:11434/api/tags' -TimeoutSec 4
    $modelCount = @($ollama.models).Count
    if ($modelCount -eq 0) {
        Write-Warning 'Ollama is reachable but has no models. Install a supported local model before testing chat.'
    }
    else {
        Write-Host "Ollama is reachable ($modelCount model(s) installed)." -ForegroundColor Green
    }
}
catch {
    Write-Warning 'Ollama is not reachable at 127.0.0.1:11434. Start Ollama before testing text chat.'
}

Write-Host ''
Write-Host 'Lenya local AI setup is complete.' -ForegroundColor Green
if (-not $SkipVoice) {
    Write-Host 'Start local Persian Voice in a separate PowerShell window:' -ForegroundColor Cyan
    Write-Host '.\scripts\start-local-ai-voice.ps1'
}
Write-Host 'No database reset or migration was executed. Existing .env values were preserved except the AI settings configured above.' -ForegroundColor DarkGray
