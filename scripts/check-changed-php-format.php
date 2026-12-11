<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$run = static function (array $command): string {
    $escaped = implode(' ', array_map('escapeshellarg', $command));
    $output = [];
    exec($escaped.' 2>&1', $output, $exitCode);

    $result = implode(PHP_EOL, $output);
    if ($result !== '') {
        fwrite($exitCode === 0 ? STDOUT : STDERR, $result.PHP_EOL);
    }

    if ($exitCode !== 0) {
        exit($exitCode);
    }

    return trim($result);
};

$baseRef = trim((string) getenv('GITHUB_BASE_REF'));
$eventPath = trim((string) getenv('GITHUB_EVENT_PATH'));
$eventBefore = '';

if ($eventPath !== '' && is_file($eventPath)) {
    $event = json_decode((string) file_get_contents($eventPath), true);
    $eventBefore = is_array($event) ? trim((string) ($event['before'] ?? '')) : '';
}

if ($baseRef !== '') {
    $run(['git', 'fetch', '--no-tags', 'origin', $baseRef]);
    $baseSha = $run(['git', 'rev-parse', 'FETCH_HEAD']);
} elseif ($eventBefore !== '' && preg_match('/^0+$/', $eventBefore) !== 1) {
    $run(['git', 'fetch', '--no-tags', 'origin', $eventBefore]);
    $baseSha = $eventBefore;
} else {
    fwrite(STDOUT, "Skipping changed-file Pint check outside a pull request or push event.\n");

    exit(0);
}

$changedFiles = $run([
    'git',
    'diff',
    '--name-only',
    '--diff-filter=ACMR',
    $baseSha,
    'HEAD',
    '--',
    '*.php',
]);

$files = array_values(array_filter(
    array_map('trim', explode("\n", $changedFiles)),
    static fn (string $file): bool => $file !== ''
        && is_file($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file)),
));

$pintScope = trim((string) getenv('LENYA_PINT_SCOPE'));

if ($pintScope === 'assistant-2') {
    $files = array_values(array_filter(
        $files,
        static fn (string $file): bool => str_starts_with($file, 'app/Ai/Actions/')
            || str_starts_with($file, 'app/Ai/Forms/')
            || str_starts_with($file, 'app/Http/Controllers/Ai/Actions/')
            || str_starts_with($file, 'app/Http/Controllers/Ai/Forms/')
            || str_starts_with($file, 'tests/Unit/Ai/Actions/')
            || str_starts_with($file, 'tests/Feature/Ai/Actions/')
            || str_starts_with($file, 'tests/Feature/Ai/Forms/')
            || $file === 'tests/Support/AiActionConcurrencyWorker.php'
            || preg_match('/^database\/migrations\/[0-9_]+_create_ai_(action|form)_/', $file) === 1,
    ));
}

if ($files === []) {
    fwrite(STDOUT, "No changed PHP files require Pint verification.\n");

    exit(0);
}

$run(array_merge([PHP_BINARY, $root.'/vendor/bin/pint', '--test', '-v'], $files));
