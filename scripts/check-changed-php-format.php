<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

$root = dirname(__DIR__);

$run = static function (array $command) use ($root): string {
    $process = new Process($command, $root);
    $process->run();

    if (! $process->isSuccessful()) {
        fwrite(STDERR, $process->getOutput());
        fwrite(STDERR, $process->getErrorOutput());

        exit($process->getExitCode() ?? 1);
    }

    return trim($process->getOutput());
};

$baseRef = trim((string) getenv('GITHUB_BASE_REF'));
$eventBefore = trim((string) getenv('GITHUB_EVENT_BEFORE'));

if ($baseRef !== '') {
    $run(['git', 'fetch', '--no-tags', 'origin', $baseRef]);
    $baseSha = $run(['git', 'merge-base', 'HEAD', 'FETCH_HEAD']);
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

if ($files === []) {
    fwrite(STDOUT, "No changed PHP files require Pint verification.\n");

    exit(0);
}

$process = new Process(
    array_merge([PHP_BINARY, $root.'/vendor/bin/pint', '--test'], $files),
    $root,
);
$process->run();

fwrite(STDOUT, $process->getOutput());
fwrite(STDERR, $process->getErrorOutput());

exit($process->getExitCode() ?? 1);
