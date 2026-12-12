import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('WAMP AI setup preserves the existing environment and creates local voice secrets safely', () => {
    const setup = read('scripts/setup-wamp-ai.ps1');

    assert.ok(setup.includes("Copy-Item -LiteralPath $envFile -Destination $backup"));
    assert.ok(setup.includes('[System.Security.Cryptography.RandomNumberGenerator]::Create()'));
    assert.ok(setup.includes("Set-EnvValue -Name 'AI_VOICE_STREAM_SECRET'"));
    assert.ok(setup.includes('GetLeftPart([UriPartial]::Authority)'));
    assert.ok(setup.includes("'http://127.0.0.1:8090/asr/transcribe'"));
    assert.ok(setup.includes("'http://127.0.0.1:8090/tts/synthesize'"));
    assert.ok(setup.includes("'ws://127.0.0.1:8090/live'"));
    assert.ok(setup.includes('[switch] $SkipVoice'));
    assert.ok(setup.includes("[string] $PythonManagerPackagePath = ''"));
    assert.ok(setup.includes("Join-Path $env:USERPROFILE 'Downloads\\python-manager-26.5.msix'"));
    assert.ok(setup.includes('Copy-Item -LiteralPath $manualManagerPackage -Destination $managerPackage -Force'));
    assert.ok(setup.includes('The Python install manager failed its official SHA-256 integrity check.'));
    assert.ok(setup.includes('-PythonManagerPackagePath'));
    assert.ok(setup.includes('https://www.python.org/downloads/release/pymanager-265/'));
    assert.ok(setup.includes("Get-Command 'pymanager'"));
    assert.ok(setup.includes("Get-AppxPackage -Name 'PythonSoftwareFoundation.PythonManager'"));
    assert.ok(setup.includes("Add-AppxPackage -Path $managerPackage"));
    assert.ok(setup.includes('https://www.python.org/ftp/python/pymanager/python-manager-26.5.msix'));
    assert.ok(setup.includes('D2C237955A362FE6176680F577D0E8BC11FCA75D55CF7905DA6BEA2393139418'));
    assert.ok(setup.includes('function Invoke-ResilientDownload'));
    assert.ok(setup.includes('[Net.SecurityProtocolType]::Tls12'));
    assert.ok(setup.includes("Get-Command 'curl.exe'"));
    assert.ok(setup.includes("'--retry-connrefused'"));
    assert.ok(setup.includes('& $curl.Source @curlArguments'));
    assert.ok(setup.includes('Invoke-ResilientDownload -Uri $managerUrl -Destination $managerPackage'));
    assert.ok(setup.includes('Invoke-ResilientDownload -Uri "$modelBaseUrl/$modelFile" -Destination $temporary'));
    assert.ok(setup.includes('$manager.Source install "--target=$pythonRuntime" 3.11'));
    assert.ok(!setup.includes('winget install'));
    assert.ok(setup.includes('$python311 -m venv $venvPath'));
    assert.ok(setup.includes("Join-Path $env:LOCALAPPDATA 'Lenya\\AI\\Python311\\python\\python.exe'"));
    assert.ok(setup.includes("Join-Path $env:LOCALAPPDATA 'Lenya\\AI\\Python311\\python.exe'"));
    assert.ok(!setup.includes("throw 'Python Launcher (py.exe) was not found."));
    assert.ok(!/migrate:fresh|DROP\s+DATABASE|db:wipe/i.test(setup));
    assert.ok(!/Write-Host\s+\$secret/i.test(setup));
});

void test('Windows WAMP validation uses the same resilient Python manager download contract', () => {
    const workflow = read('.github/workflows/wamp-ai-setup-validation.yml');

    assert.ok(workflow.includes('function Invoke-ResilientDownload'));
    assert.ok(workflow.includes('[Net.SecurityProtocolType]::Tls12'));
    assert.ok(workflow.includes("Get-Command 'curl.exe'"));
    assert.ok(workflow.includes("'--retry-connrefused'"));
    assert.ok(workflow.includes('& $curl.Source @curlArguments'));
    assert.ok(workflow.includes('Invoke-ResilientDownload -Uri'));
    assert.ok(!workflow.includes("Invoke-WebRequest -Uri 'https://www.python.org/ftp/python/pymanager/python-manager-26.5.msix'"));
});

void test('WAMP Voice launcher uses loopback, validates configuration and avoids duplicate service processes', () => {
    const launcher = read('scripts/start-local-ai-voice.ps1');

    assert.ok(launcher.includes('$secret.Length -lt 32'));
    assert.ok(launcher.includes("'127.0.0.1', 8090"));
    assert.ok(launcher.includes("'http://127.0.0.1:8090/health'"));
    assert.ok(launcher.includes("$env:AI_VOICE_HOST = '127.0.0.1'"));
    assert.ok(launcher.includes('$env:AI_VOICE_ALLOWED_ORIGINS = $BrowserOrigin'));
    assert.ok(launcher.includes('Keep this PowerShell window open'));
    assert.ok(!/Write-Host\s+\$secret/i.test(launcher));
    assert.ok(!launcher.includes("$env:AI_VOICE_HOST = '0.0.0.0'"));
});

void test('WAMP AI setup documentation points to the one-command installer and separate Voice launcher', () => {
    const guide = read('docs/ai-execution/WAMP-LOCAL-AI-SETUP.md');

    assert.ok(guide.includes('.\\scripts\\setup-wamp-ai.ps1'));
    assert.ok(guide.includes('.\\scripts\\start-local-ai-voice.ps1'));
    assert.ok(guide.includes('SkipVoice'));
});

void test('live voice sends periodic keepalives so long local inference does not hit the idle timeout', () => {
    const hook = read('resources/js/hooks/ai/use-live-voice.ts');
    const service = read('tests/Support/LiveSpeechService/app.py');

    assert.ok(hook.includes('window.setInterval'));
    assert.ok(hook.includes("type: 'ping'"));
    assert.ok(hook.includes('window.clearInterval'));
    assert.ok(hook.includes('}, 15000);'));
    assert.ok(service.includes('command == "ping"'));
});
