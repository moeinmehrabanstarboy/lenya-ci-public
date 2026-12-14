import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('WAMP AI setup preserves the existing environment and creates local voice secrets safely', () => {
    const setup = read('scripts/setup-wamp-ai.ps1');

    assert.ok(
        setup.includes('Copy-Item -LiteralPath $envFile -Destination $backup'),
    );
    assert.ok(
        setup.includes(
            '[System.Security.Cryptography.RandomNumberGenerator]::Create()',
        ),
    );
    assert.ok(setup.includes("Set-EnvValue -Name 'AI_VOICE_STREAM_SECRET'"));
    assert.ok(setup.includes('GetLeftPart([UriPartial]::Authority)'));
    assert.ok(setup.includes('function Get-LocalOriginAliases'));
    assert.ok(
        setup.includes(
            "Set-EnvValue -Name 'AI_VOICE_ALLOWED_ORIGINS' -Value ($BrowserOrigins -join ',')",
        ),
    );
    const repair = read('scripts/fix-wamp-ai-voice-config.ps1');
    assert.ok(repair.includes("Set-EnvValue -Name 'AI_VOICE_ALLOWED_ORIGINS'"));
    assert.ok(repair.includes("'http://127.0.0.1:8090/asr/transcribe'"));
    assert.ok(repair.includes("'http://127.0.0.1:8090/tts/synthesize'"));
    assert.ok(repair.includes("'ws://127.0.0.1:8090/live'"));
    assert.ok(repair.includes('artisan config:clear'));
    assert.ok(repair.includes('[switch] $SkipConfigClear'));
    assert.ok(
        repair.includes('Copy-Item -LiteralPath $envFile -Destination $backup'),
    );
    assert.ok(!/AI_VOICE_STREAM_SECRET\s*=/.test(repair));
    assert.ok(!/migrate:fresh|DROP\s+DATABASE|db:wipe/i.test(repair));
    assert.ok(setup.includes("'http://127.0.0.1:8090/asr/transcribe'"));
    assert.ok(setup.includes("'http://127.0.0.1:8090/tts/synthesize'"));
    assert.ok(setup.includes("'ws://127.0.0.1:8090/live'"));
    assert.ok(setup.includes('[switch] $SkipVoice'));
    assert.ok(
        setup.includes(
            "$parts.Length -ne 3 -or $parts[0] -ne '3.11' -or $parts[1] -ne '64'",
        ),
    );
    assert.ok(setup.includes("'lenya-python-probe-{0}.py'"));
    assert.ok(
        setup.includes(
            'Run a temporary Python file instead of passing source through -c.',
        ),
    );
    assert.ok(setup.includes('& $Executable @LauncherArguments $probeScript'));
    assert.ok(setup.includes('Remove-Item -LiteralPath $probeScript -Force'));
    assert.ok(
        !setup.includes(
            'struct.calcsize(chr(80))*8,sys.executable,sep=chr(59)',
        ),
    );
    assert.ok(setup.includes('struct.calcsize("P") * 8'));
    assert.ok(setup.includes('$resolved = $parts[2].Trim()'));
    assert.ok(setup.includes("[string] $Python311InstallerPath = ''"));
    assert.ok(
        setup.includes(
            'https://www.python.org/ftp/python/3.11.9/python-3.11.9-amd64.exe',
        ),
    );
    assert.ok(
        setup.includes(
            '5EE42C4EEE1E6B4464BB23722F90B45303F79442DF63083F05322F1785F5FDDE',
        ),
    );
    assert.ok(
        setup.includes('Get-AuthenticodeSignature -FilePath $installerPath'),
    );
    assert.ok(setup.includes('Python Software Foundation'));
    assert.ok(setup.includes('InstallAllUsers=0'));
    assert.ok(setup.includes('PrependPath=0'));
    assert.ok(setup.includes('TargetDir="{0}"'));
    assert.ok(
        setup.includes(
            'Start-Process -FilePath $installerPath -ArgumentList $installerArguments -Wait -PassThru',
        ),
    );
    assert.ok(
        setup.includes('python-3.11.9-amd64.exe in your Downloads folder'),
    );
    assert.ok(!setup.includes('pymanager'));
    assert.ok(!setup.includes('Add-AppxPackage'));
    assert.ok(!setup.includes('9NQ7512CXL7T'));
    assert.ok(setup.includes("'Python.Python.3.11'"));
    assert.ok(setup.includes("'--version', '3.11.9'"));
    assert.ok(setup.includes("'--architecture', 'x64'"));
    assert.ok(setup.includes("'--scope', 'user'"));
    assert.ok(setup.includes("'--source', 'winget'"));
    assert.ok(setup.includes("'--override', $wingetCustomArguments"));
    assert.ok(setup.includes('& $winget.Source @wingetArguments'));
    assert.ok(setup.includes('function Invoke-ResilientDownload'));
    assert.ok(setup.includes('[Net.SecurityProtocolType]::Tls12'));
    assert.ok(setup.includes("Get-Command 'curl.exe'"));
    assert.ok(setup.includes("'--retry-connrefused'"));
    assert.ok(setup.includes('& $curl.Source @curlArguments'));
    assert.ok(
        setup.includes(
            'Invoke-ResilientDownload -Uri $installerUrl -Destination $installerPath',
        ),
    );
    assert.ok(
        setup.includes(
            'Invoke-ResilientDownload -Uri "$modelBaseUrl/$modelFile" -Destination $temporary',
        ),
    );
    assert.ok(!setup.includes('$manager.Source install'));
    assert.ok(setup.includes('$python311 -m venv $venvPath'));
    assert.ok(
        setup.includes(
            "Join-Path $env:LOCALAPPDATA 'Lenya\\AI\\Python311\\python\\python.exe'",
        ),
    );
    assert.ok(
        setup.includes(
            "Join-Path $env:LOCALAPPDATA 'Lenya\\AI\\Python311\\python.exe'",
        ),
    );
    assert.ok(
        !setup.includes("throw 'Python Launcher (py.exe) was not found."),
    );
    assert.ok(!/migrate:fresh|DROP\s+DATABASE|db:wipe/i.test(setup));
    assert.ok(!/Write-Host\s+\$secret/i.test(setup));
});

void test('Windows WAMP validation provisions the standalone CPython runtime securely', () => {
    const workflow = read('.github/workflows/wamp-ai-setup-validation.yml');

    assert.ok(
        workflow.includes(
            'https://www.python.org/ftp/python/3.11.9/python-3.11.9-amd64.exe',
        ),
    );
    assert.ok(
        workflow.includes(
            '5EE42C4EEE1E6B4464BB23722F90B45303F79442DF63083F05322F1785F5FDDE',
        ),
    );
    assert.ok(
        workflow.includes('Get-AuthenticodeSignature -FilePath $installer'),
    );
    assert.ok(workflow.includes('InstallAllUsers=0'));
    assert.ok(workflow.includes('TargetDir="{0}"'));
    assert.ok(workflow.includes('scripts/fix-wamp-ai-voice-config.ps1'));
    assert.ok(workflow.includes('test_audio_media.py'));
    assert.ok(!workflow.includes('python-manager-26.5.msix'));
    assert.ok(!workflow.includes('Add-AppxPackage'));
});

void test('WAMP Voice launcher uses loopback, validates configuration and avoids duplicate service processes', () => {
    const launcher = read('scripts/start-local-ai-voice.ps1');

    assert.ok(launcher.includes('$secret.Length -lt 32'));
    assert.ok(launcher.includes("'127.0.0.1', 8090"));
    assert.ok(launcher.includes("'http://127.0.0.1:8090/health'"));
    assert.ok(launcher.includes("$env:AI_VOICE_HOST = '127.0.0.1'"));
    assert.ok(launcher.includes('function Get-LocalOriginAliases'));
    assert.ok(
        launcher.includes(
            'The running process keeps its original environment.',
        ),
    );
    assert.ok(
        launcher.includes(
            "$env:AI_VOICE_ALLOWED_ORIGINS = $BrowserOrigins -join ','",
        ),
    );
    assert.ok(launcher.includes("$env:HF_HUB_DISABLE_XET = '1'"));
    assert.ok(launcher.includes("$env:HF_HUB_DOWNLOAD_TIMEOUT = '120'"));
    assert.ok(launcher.includes("$env:HF_HUB_ETAG_TIMEOUT = '30'"));
    assert.ok(launcher.includes("$env:HF_HUB_VERBOSITY = 'info'"));
    assert.ok(
        launcher.includes(
            "Join-Path $ProjectRoot 'scripts\\download-whisper-model.py'",
        ),
    );
    assert.ok(launcher.includes('& $python $whisperDownloader'));
    assert.ok(launcher.includes('$downloadExitCode = $LASTEXITCODE'));
    assert.ok(
        launcher.indexOf('& $python $whisperDownloader') <
            launcher.indexOf('& $python $service'),
    );

    const downloader = read('scripts/download-whisper-model.py');
    assert.ok(downloader.includes('snapshot_download_fn('));
    assert.ok(downloader.includes('repo_id=REPOSITORY'));
    assert.ok(downloader.includes('"Systran/faster-whisper-small"'));
    assert.ok(downloader.includes('"model.bin"'));
    assert.ok(downloader.includes('max_workers=1'));
    assert.ok(downloader.includes('MAX_DOWNLOAD_ATTEMPTS = 6'));
    assert.ok(downloader.includes('BASE_RETRY_DELAY_SECONDS = 5'));
    assert.ok(downloader.includes('_is_transient_network_error'));
    assert.ok(downloader.includes('the existing download cache is retained'));
    assert.ok(downloader.includes('sleep_fn(delay)'));
    assert.ok(downloader.includes('MINIMUM_MODEL_BYTES'));
    assert.ok(downloader.includes('progress is shown below'));
    assert.ok(launcher.includes('Keep this PowerShell window open'));
    assert.ok(!/Write-Host\s+\$secret/i.test(launcher));
    assert.ok(!launcher.includes("$env:AI_VOICE_HOST = '0.0.0.0'"));
});

void test('WAMP AI setup documentation points to the one-command installer and separate Voice launcher', () => {
    const guide = read('docs/ai-execution/WAMP-LOCAL-AI-SETUP.md');

    assert.ok(guide.includes('.\\scripts\\setup-wamp-ai.ps1'));
    assert.ok(guide.includes('.\\scripts\\start-local-ai-voice.ps1'));
    assert.ok(guide.includes('SkipVoice'));
    assert.ok(guide.includes('Python.Python.3.11'));
    assert.ok(guide.includes('WinGet'));
});

void test('live voice sends periodic keepalives so long local inference does not hit the idle timeout', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const service = read('tests/Support/LiveSpeechService/app.py');
    const audioMedia = read('tests/Support/LiveSpeechService/audio_media.py');
    assert.ok(
        service.includes('is_supported_audio_media_type(file.content_type)'),
    );
    assert.ok(audioMedia.includes('"video/webm"'));
    assert.ok(audioMedia.includes('"video/mp4"'));

    assert.ok(hook.includes('window.setInterval'));
    assert.ok(hook.includes("type: 'ping'"));
    assert.ok(hook.includes('window.clearInterval'));
    assert.ok(hook.includes('}, 15000);'));
    assert.ok(service.includes('command == "ping"'));
});

void test('WAMP AI benchmark is local-only, bounded and reports latency without saving prompts or transcripts', () => {
    const benchmark = read('scripts/benchmark-wamp-ai.ps1');

    assert.ok(benchmark.includes('Assert-LoopbackUrl'));
    assert.ok(benchmark.includes('remote hosts are blocked'));
    assert.ok(benchmark.includes('http://127.0.0.1:11434'));
    assert.ok(benchmark.includes('http://127.0.0.1:8090'));
    assert.ok(benchmark.includes('num_ctx = $Context'));
    assert.ok(benchmark.includes('first_token_ms'));
    assert.ok(benchmark.includes('ttft_p95'));
    assert.ok(benchmark.includes('completion_p99'));
    assert.ok(benchmark.includes('tokens_per_second'));
    assert.ok(benchmark.includes('reference_word_error_rate'));
    assert.ok(benchmark.includes("microphone_loopback = 'not_measured'"));
    assert.ok(benchmark.includes('prompt_content_saved = $false'));
    assert.ok(
        !/Set-ExecutionPolicy|migrate:fresh|db:wipe|DROP\s+DATABASE/i.test(
            benchmark,
        ),
    );
    assert.ok(!/https:\/\/|https:/.test(benchmark));
});
