[CmdletBinding()]
param(
    [string] $OllamaUrl = 'http://127.0.0.1:11434',
    [string] $Model = '',
    [ValidateRange(1, 10)][int] $Iterations = 3,
    [ValidateRange(30, 600)][int] $TimeoutSeconds = 180,
    [ValidateRange(32, 4096)][int] $MaxTokens = 256,
    [ValidateRange(512, 32768)][int] $ContextTokens = 8192,
    [string] $Prompt = 'به زبان فارسی فقط یک جمله کوتاه بنویس و توضیح بده چرا ثبت دقیق درآمد و هزینه برای یک کسب‌وکار مهم است.',
    [string] $OutputPath = '',
    [switch] $SkipWarmup,
    [switch] $IncludeVoice
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Net.Http -ErrorAction Stop

function Assert-LoopbackUrl {
    param([Parameter(Mandatory)][string] $Url)
    $parsed = $null
    if (-not [uri]::TryCreate($Url, [UriKind]::Absolute, [ref] $parsed)) {
        throw 'A valid absolute local service URL is required.'
    }
    $hostName = $parsed.DnsSafeHost.ToLowerInvariant()
    if ($parsed.Scheme -ne 'http' -or
        $parsed.AbsolutePath -ne '/' -or
        $hostName -notin @('127.0.0.1', 'localhost', '::1') -or
        $parsed.UserInfo -ne '' -or $parsed.Query -ne '' -or $parsed.Fragment -ne '') {
        throw 'The benchmark only permits plain HTTP loopback endpoints; remote hosts are blocked.'
    }
    return $parsed
}

function Invoke-LocalJsonGet {
    param([Parameter(Mandatory)][System.Net.Http.HttpClient] $Client, [Parameter(Mandatory)][string] $Url)
    $response = $Client.GetAsync($Url).GetAwaiter().GetResult()
    try {
        $body = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
        if (-not $response.IsSuccessStatusCode) {
            throw "Local service returned HTTP $([int]$response.StatusCode)."
        }
        return ($body | ConvertFrom-Json -ErrorAction Stop)
    }
    finally { $response.Dispose() }
}

function Get-MachineSnapshot {
    try {
        $os = Get-CimInstance -ClassName Win32_OperatingSystem -ErrorAction Stop
        $processors = @(Get-CimInstance -ClassName Win32_Processor -ErrorAction Stop)
        $video = @(Get-CimInstance -ClassName Win32_VideoController -ErrorAction SilentlyContinue)
        $cpuLoads = @($processors | Where-Object { $null -ne $_.LoadPercentage } | ForEach-Object { [double]$_.LoadPercentage })
        $gpuDetails = @($video | ForEach-Object {
            [pscustomobject]@{
                name = [string]$_.Name
                adapter_memory_bytes_reported = if ($null -ne $_.AdapterRAM) { [double]$_.AdapterRAM } else { $null }
            }
        })
        return [pscustomobject]@{
            os = [string]$os.Caption
            os_version = [string]$os.Version
            cpu = @($processors | ForEach-Object { [string]$_.Name } | Select-Object -Unique)
            physical_cores = [int](($processors | Measure-Object -Property NumberOfCores -Sum).Sum)
            logical_processors = [int](($processors | Measure-Object -Property NumberOfLogicalProcessors -Sum).Sum)
            cpu_load_percent = if ($cpuLoads.Count -gt 0) { [Math]::Round(($cpuLoads | Measure-Object -Average).Average, 1) } else { $null }
            total_ram_gib = [Math]::Round(([double]$os.TotalVisibleMemorySize / 1MB), 2)
            free_ram_gib = [Math]::Round(([double]$os.FreePhysicalMemory / 1MB), 2)
            gpu = $gpuDetails
        }
    }
    catch {
        return [pscustomobject]@{ collection_error = 'Windows hardware inventory is unavailable.' }
    }
}

function Get-Percentile {
    param([double[]] $Values, [ValidateRange(0.01, 1.0)][double] $Percentile)
    if ($null -eq $Values -or $Values.Count -eq 0) { return $null }
    $sorted = @($Values | Sort-Object)
    $rank = [int][Math]::Ceiling($Percentile * $sorted.Count)
    $rank = [Math]::Max(1, [Math]::Min($sorted.Count, $rank))
    return [Math]::Round([double]$sorted[$rank - 1], 2)
}

function Invoke-OllamaStreamBenchmark {
    param(
        [Parameter(Mandatory)][System.Net.Http.HttpClient] $Client,
        [Parameter(Mandatory)][string] $Endpoint,
        [Parameter(Mandatory)][string] $SelectedModel,
        [Parameter(Mandatory)][string] $UserPrompt,
        [Parameter(Mandatory)][int] $Tokens,
        [Parameter(Mandatory)][int] $Context,
        [Parameter(Mandatory)][int] $Timeout
    )
    $payload = @{
        model = $SelectedModel
        stream = $true
        messages = @(
            @{ role = 'system'; content = 'به زبان فارسی، دقیق و کوتاه پاسخ بده. داده‌ای را حدس نزن.' },
            @{ role = 'user'; content = $UserPrompt }
        )
        options = @{ temperature = 0; num_predict = $Tokens; num_ctx = $Context }
    } | ConvertTo-Json -Depth 8 -Compress

    $request = [System.Net.Http.HttpRequestMessage]::new([System.Net.Http.HttpMethod]::Post, $Endpoint)
    $request.Content = [System.Net.Http.StringContent]::new($payload, [System.Text.Encoding]::UTF8, 'application/json')
    $cancellation = [System.Threading.CancellationTokenSource]::new()
    $cancellation.CancelAfter([TimeSpan]::FromSeconds($Timeout))
    $response = $null
    $reader = $null
    $watch = [System.Diagnostics.Stopwatch]::StartNew()
    $firstTokenMs = $null
    $characterCount = 0
    $terminal = $null

    try {
        $response = $Client.SendAsync($request, [System.Net.Http.HttpCompletionOption]::ResponseHeadersRead, $cancellation.Token).GetAwaiter().GetResult()
        if (-not $response.IsSuccessStatusCode) {
            $errorBody = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
            if ($errorBody.Length -gt 400) { $errorBody = $errorBody.Substring(0, 400) }
            throw "Ollama chat returned HTTP $([int]$response.StatusCode): $errorBody"
        }
        $stream = $response.Content.ReadAsStreamAsync().GetAwaiter().GetResult()
        $reader = [System.IO.StreamReader]::new($stream)
        while ($true) {
            $lineTask = $reader.ReadLineAsync()
            if (-not $lineTask.Wait($Timeout * 1000)) {
                $cancellation.Cancel()
                throw "Ollama stream exceeded the $Timeout second timeout."
            }
            $line = $lineTask.GetAwaiter().GetResult()
            if ($null -eq $line) { break }
            if ([string]::IsNullOrWhiteSpace($line)) { continue }
            $event = $line | ConvertFrom-Json -ErrorAction Stop
            $text = [string]$event.message.content
            if ($text.Length -gt 0) {
                if ($null -eq $firstTokenMs) { $firstTokenMs = [Math]::Round($watch.Elapsed.TotalMilliseconds, 2) }
                $characterCount += $text.Length
            }
            if ($event.PSObject.Properties.Name -contains 'error' -and $event.error) { throw 'Ollama reported a generation error.' }
            if ($event.done -eq $true) {
                $terminal = $event
                break
            }
        }
    }
    finally {
        $watch.Stop()
        if ($null -ne $reader) { $reader.Dispose() }
        if ($null -ne $response) { $response.Dispose() }
        $request.Dispose()
        $cancellation.Dispose()
    }

    if ($null -eq $terminal) { throw 'Ollama closed the stream without its terminal done marker.' }
    $evalDuration = if ($terminal.eval_duration) { [double]$terminal.eval_duration / 1e9 } else { 0.0 }
    $promptDuration = if ($terminal.prompt_eval_duration) { [double]$terminal.prompt_eval_duration / 1e9 } else { 0.0 }
    $tokensPerSecond = if ($evalDuration -gt 0 -and $terminal.eval_count) { [Math]::Round(([double]$terminal.eval_count / $evalDuration), 2) } else { $null }

    return [pscustomobject]@{
        first_token_ms = $firstTokenMs
        total_ms = [Math]::Round($watch.Elapsed.TotalMilliseconds, 2)
        generated_characters = $characterCount
        prompt_tokens = if ($terminal.prompt_eval_count) { [int]$terminal.prompt_eval_count } else { $null }
        generated_tokens = if ($terminal.eval_count) { [int]$terminal.eval_count } else { 0 }
        tokens_per_second = $tokensPerSecond
        load_ms = if ($terminal.load_duration) { [Math]::Round([double]$terminal.load_duration / 1e6, 2) } else { $null }
        prompt_eval_ms = [Math]::Round($promptDuration * 1000, 2)
        generation_ms = [Math]::Round($evalDuration * 1000, 2)
        ollama_total_ms = if ($terminal.total_duration) { [Math]::Round([double]$terminal.total_duration / 1e6, 2) } else { $null }
    }
}

function Normalize-PersianText {
    param([string] $Value)
    $normalized = $Value.Replace('ي', 'ی').Replace('ى', 'ی').Replace('ك', 'ک')
    $normalized = $normalized.Replace([string][char]0x200c, ' ')
    $normalized = $normalized.Replace([string][char]0x200f, '').Replace([string][char]0x200e, '')
    $normalized = [regex]::Replace($normalized, '[^\p{L}\p{N}\s]', ' ')
    $normalized = [regex]::Replace($normalized, '\s+', ' ')
    return $normalized.Trim().ToLowerInvariant()
}

function Get-WordErrorRate {
    param([string] $Reference, [string] $Hypothesis)
    $referenceText = Normalize-PersianText -Value $Reference
    $hypothesisText = Normalize-PersianText -Value $Hypothesis
    $referenceWords = if ($referenceText) { @($referenceText -split '\s+') } else { @() }
    $hypothesisWords = if ($hypothesisText) { @($hypothesisText -split '\s+') } else { @() }
    if ($referenceWords.Count -eq 0) { return $null }

    $previous = New-Object int[] ($hypothesisWords.Count + 1)
    for ($column = 0; $column -le $hypothesisWords.Count; $column++) { $previous[$column] = $column }
    for ($row = 1; $row -le $referenceWords.Count; $row++) {
        $current = New-Object int[] ($hypothesisWords.Count + 1)
        $current[0] = $row
        for ($column = 1; $column -le $hypothesisWords.Count; $column++) {
            $cost = if ($referenceWords[$row - 1] -eq $hypothesisWords[$column - 1]) { 0 } else { 1 }
            $substitution = $previous[$column - 1] + $cost
            $insertion = $current[$column - 1] + 1
            $deletion = $previous[$column] + 1
            $current[$column] = [Math]::Min($substitution, [Math]::Min($insertion, $deletion))
        }
        $previous = $current
    }
    return [Math]::Round(([double]$previous[$hypothesisWords.Count] / $referenceWords.Count), 4)
}

function Invoke-LocalVoiceRoundTrip {
    param([Parameter(Mandatory)][System.Net.Http.HttpClient] $Client, [Parameter(Mandatory)][string] $VoiceUrl)
    $base = Assert-LoopbackUrl -Url $VoiceUrl
    $health = Invoke-LocalJsonGet -Client $Client -Url ($base.AbsoluteUri.TrimEnd('/') + '/health')
    if ($health.status -ne 'ready') { throw 'The local Voice service is not ready.' }

    $phrase = 'سلام، گزارش فروش امروز را با دقت بررسی کن.'
    $ttsBody = @{ input = $phrase; language = 'fa'; format = 'wav' } | ConvertTo-Json -Compress
    $ttsContent = [System.Net.Http.StringContent]::new($ttsBody, [System.Text.Encoding]::UTF8, 'application/json')
    $ttsWatch = [System.Diagnostics.Stopwatch]::StartNew()
    $ttsResponse = $Client.PostAsync(($base.AbsoluteUri.TrimEnd('/') + '/tts/synthesize'), $ttsContent).GetAwaiter().GetResult()
    try {
        if (-not $ttsResponse.IsSuccessStatusCode) { throw "Local Piper TTS returned HTTP $([int]$ttsResponse.StatusCode)." }
        $wav = $ttsResponse.Content.ReadAsByteArrayAsync().GetAwaiter().GetResult()
    }
    finally {
        $ttsWatch.Stop()
        $ttsResponse.Dispose()
        $ttsContent.Dispose()
    }
    if ($wav.Length -lt 44 -or [System.Text.Encoding]::ASCII.GetString($wav, 0, 4) -ne 'RIFF' -or [System.Text.Encoding]::ASCII.GetString($wav, 8, 4) -ne 'WAVE') {
        throw 'The local Piper service returned an invalid WAV payload.'
    }

    $multipart = [System.Net.Http.MultipartFormDataContent]::new()
    $audioContent = [System.Net.Http.ByteArrayContent]::new($wav)
    $audioContent.Headers.ContentType = [System.Net.Http.Headers.MediaTypeHeaderValue]::new('audio/wav')
    $multipart.Add($audioContent, 'file', 'lenya-wamp-benchmark.wav')
    $asrWatch = [System.Diagnostics.Stopwatch]::StartNew()
    $asrResponse = $Client.PostAsync(($base.AbsoluteUri.TrimEnd('/') + '/asr/transcribe'), $multipart).GetAwaiter().GetResult()
    try {
        if (-not $asrResponse.IsSuccessStatusCode) { throw "Local Faster-Whisper ASR returned HTTP $([int]$asrResponse.StatusCode)." }
        $asrResult = $asrResponse.Content.ReadAsStringAsync().GetAwaiter().GetResult() | ConvertFrom-Json -ErrorAction Stop
    }
    finally {
        $asrWatch.Stop()
        $asrResponse.Dispose()
        $multipart.Dispose()
        $audioContent.Dispose()
    }

    return [pscustomobject]@{
        asr_model = [string]$health.asr.model
        tts_model = [string]$health.tts.model
        tts_ms = [Math]::Round($ttsWatch.Elapsed.TotalMilliseconds, 2)
        asr_ms = [Math]::Round($asrWatch.Elapsed.TotalMilliseconds, 2)
        wav_bytes = $wav.Length
        reference_word_error_rate = Get-WordErrorRate -Reference $phrase -Hypothesis ([string]$asrResult.text)
        recognized_characters = ([string]$asrResult.text).Length
        microphone_loopback = 'not_measured'
    }
}

$ollama = Assert-LoopbackUrl -Url $OllamaUrl
if ([string]::IsNullOrWhiteSpace($Prompt) -or $Prompt.Length -gt 2000) {
    throw 'The benchmark prompt must contain between 1 and 2,000 characters.'
}

$client = [System.Net.Http.HttpClient]::new()
$client.Timeout = [TimeSpan]::FromSeconds($TimeoutSeconds + 15)

try {
    $base = $ollama.AbsoluteUri.TrimEnd('/')
    $version = Invoke-LocalJsonGet -Client $client -Url ($base + '/api/version')
    $tags = Invoke-LocalJsonGet -Client $client -Url ($base + '/api/tags')
    $installed = @($tags.models | Where-Object { $_.name -and ([string]$_.name -notmatch ':cloud$') })

    if ([string]::IsNullOrWhiteSpace($Model)) {
        foreach ($candidate in @('qwen3.5:4b', 'qwen3.5:2b', 'qwen3:4b')) {
            $match = $installed | Where-Object { [string]$_.name -eq $candidate } | Select-Object -First 1
            if ($null -ne $match) { $Model = [string]$match.name; break }
        }
        if ([string]::IsNullOrWhiteSpace($Model)) {
            $qwen = $installed | Where-Object {
                ([string]$_.name -match '^qwen') -or ([string]$_.details.family -match 'qwen')
            } | Sort-Object -Property name | Select-Object -First 1
            if ($null -ne $qwen) { $Model = [string]$qwen.name }
        }
    }

    if ([string]::IsNullOrWhiteSpace($Model)) {
        throw 'No local Qwen model is installed. Install one locally or pass -Model with an exact installed local model name.'
    }
    $modelInfo = $installed | Where-Object { [string]$_.name -eq $Model } | Select-Object -First 1
    if ($null -eq $modelInfo) { throw 'The selected model is not present in the local Ollama model inventory.' }

    $machineBefore = Get-MachineSnapshot
    $runningBefore = Invoke-LocalJsonGet -Client $client -Url ($base + '/api/ps')
    $warmup = $null
    if (-not $SkipWarmup) {
        Write-Host "Warm-up: $Model" -ForegroundColor Cyan
        $warmup = Invoke-OllamaStreamBenchmark -Client $client -Endpoint ($base + '/api/chat') -SelectedModel $Model -UserPrompt $Prompt -Tokens $MaxTokens -Context $ContextTokens -Timeout $TimeoutSeconds
    }

    $samples = New-Object System.Collections.Generic.List[object]
    for ($index = 1; $index -le $Iterations; $index++) {
        Write-Host ("Measured run {0}/{1}: {2}" -f $index, $Iterations, $Model) -ForegroundColor Cyan
        $sample = Invoke-OllamaStreamBenchmark -Client $client -Endpoint ($base + '/api/chat') -SelectedModel $Model -UserPrompt $Prompt -Tokens $MaxTokens -Context $ContextTokens -Timeout $TimeoutSeconds
        $samples.Add($sample)
        Write-Host ("  TTFT {0} ms | total {1} ms | {2} tokens/s" -f $sample.first_token_ms, $sample.total_ms, $sample.tokens_per_second)
    }

    $runningAfter = Invoke-LocalJsonGet -Client $client -Url ($base + '/api/ps')
    $machineAfter = Get-MachineSnapshot
    $voiceResult = $null
    if ($IncludeVoice) {
        Write-Host 'Running local Piper -> Faster-Whisper synthetic round trip...' -ForegroundColor Cyan
        $voiceResult = Invoke-LocalVoiceRoundTrip -Client $client -VoiceUrl 'http://127.0.0.1:8090'
    }

    $ttft = @($samples | Where-Object { $null -ne $_.first_token_ms } | ForEach-Object { [double]$_.first_token_ms })
    $total = @($samples | ForEach-Object { [double]$_.total_ms })
    $throughput = @($samples | Where-Object { $null -ne $_.tokens_per_second } | ForEach-Object { [double]$_.tokens_per_second })

    $report = [pscustomobject]@{
        generated_at_utc = [DateTime]::UtcNow.ToString('o')
        benchmark_type = 'local_wamp_ollama_streaming'
        remote_requests = $false
        prompt_content_saved = $false
        ollama = [pscustomobject]@{
            version = [string]$version.version
            url = $base
            model = $Model
            family = [string]$modelInfo.details.family
            parameter_size = [string]$modelInfo.details.parameter_size
            quantization = [string]$modelInfo.details.quantization_level
            model_size_bytes = if ($modelInfo.size) { [double]$modelInfo.size } else { $null }
            context_tokens = $ContextTokens
            max_output_tokens = $MaxTokens
        }
        hardware_before = $machineBefore
        hardware_after = $machineAfter
        running_models_before = $runningBefore.models
        running_models_after = $runningAfter.models
        warmup = $warmup
        sample_count = $samples.Count
        samples = @($samples)
        latency_summary_ms = [pscustomobject]@{
            ttft_p50 = Get-Percentile -Values $ttft -Percentile 0.50
            ttft_p95 = Get-Percentile -Values $ttft -Percentile 0.95
            ttft_p99 = Get-Percentile -Values $ttft -Percentile 0.99
            completion_p50 = Get-Percentile -Values $total -Percentile 0.50
            completion_p95 = Get-Percentile -Values $total -Percentile 0.95
            completion_p99 = Get-Percentile -Values $total -Percentile 0.99
        }
        average_tokens_per_second = if ($throughput.Count -gt 0) { [Math]::Round(($throughput | Measure-Object -Average).Average, 2) } else { $null }
        voice_synthetic_round_trip = $voiceResult
        limitations = @(
            'This is a local single-user benchmark, not a concurrency or production-capacity test.',
            'The optional voice test is Piper-generated audio fed back to ASR; it does not measure microphone or speaker loopback.',
            'GPU memory and CPU/RAM samples are host inventory snapshots, not continuous telemetry.'
        )
    }

    if ([string]::IsNullOrWhiteSpace($OutputPath)) {
        $fileName = 'ai-wamp-benchmark-{0}.json' -f (Get-Date -Format 'yyyyMMdd-HHmmss')
        $OutputPath = Join-Path $PSScriptRoot ('..\storage\logs\' + $fileName)
    }
    if ([System.IO.Path]::IsPathRooted($OutputPath)) {
        $resolvedOutput = [System.IO.Path]::GetFullPath($OutputPath)
    }
    else {
        $resolvedOutput = [System.IO.Path]::GetFullPath((Join-Path (Get-Location).Path $OutputPath))
    }
    $outputDirectory = Split-Path -Parent $resolvedOutput
    if (-not (Test-Path -LiteralPath $outputDirectory -PathType Container)) {
        New-Item -ItemType Directory -Force -Path $outputDirectory | Out-Null
    }
    $jsonReport = $report | ConvertTo-Json -Depth 12
    [System.IO.File]::WriteAllText($resolvedOutput, $jsonReport, (New-Object System.Text.UTF8Encoding($false)))

    Write-Host ''
    Write-Host ("Benchmark completed. Model: {0}" -f $Model) -ForegroundColor Green
    Write-Host ("TTFT P50/P95/P99: {0} / {1} / {2} ms" -f $report.latency_summary_ms.ttft_p50, $report.latency_summary_ms.ttft_p95, $report.latency_summary_ms.ttft_p99)
    Write-Host ("Completion P50/P95/P99: {0} / {1} / {2} ms" -f $report.latency_summary_ms.completion_p50, $report.latency_summary_ms.completion_p95, $report.latency_summary_ms.completion_p99)
    Write-Host ("Average generation speed: {0} tokens/s" -f $report.average_tokens_per_second)
    Write-Host ("Report: {0}" -f $resolvedOutput) -ForegroundColor Green
}
finally {
    $client.Dispose()
}
