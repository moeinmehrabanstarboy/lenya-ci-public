import { spawnSync } from 'node:child_process';
import path from 'node:path';
import process from 'node:process';

const root = process.cwd();

function runGit(args) {
    const result = spawnSync('git', args, {
        cwd: root,
        encoding: 'utf8',
    });

    if (result.error) {
        console.error(result.error.message);
        process.exit(1);
    }

    if (result.status !== 0) {
        process.stderr.write(result.stderr || 'Git command failed.\n');
        process.exit(result.status || 1);
    }

    return result.stdout.trim();
}

const baseRef = (
    process.env.LENYA_BASE_REF ||
    process.env.GITHUB_BASE_REF ||
    ''
).trim();
const eventPath = (process.env.GITHUB_EVENT_PATH || '').trim();
let eventBefore = '';

if (eventPath) {
    try {
        const event = JSON.parse(
            await (
                await import('node:fs/promises')
            ).readFile(eventPath, 'utf8'),
        );
        eventBefore =
            typeof event.before === 'string' ? event.before.trim() : '';
    } catch {
        // Pull-request builds use GITHUB_BASE_REF; a missing event file is harmless.
    }
}

let baseSha = '';

if (baseRef) {
    runGit(['fetch', '--no-tags', 'origin', baseRef]);
    baseSha = runGit(['rev-parse', 'FETCH_HEAD']);
} else if (eventBefore && !/^0+$/.test(eventBefore)) {
    runGit(['fetch', '--no-tags', 'origin', eventBefore]);
    baseSha = eventBefore;
} else {
    console.log(
        'Skipping changed-file frontend formatting outside a pull request or push event.',
    );
    process.exit(0);
}

const changedFiles = runGit([
    'diff',
    '--name-only',
    '--diff-filter=ACMR',
    baseSha,
    'HEAD',
])
    .split('\n')
    .filter(Boolean);

const supportedExtensions = new Set([
    '.js',
    '.jsx',
    '.ts',
    '.tsx',
    '.mjs',
    '.cjs',
    '.json',
    '.jsonc',
    '.css',
    '.html',
]);

// Keep these exclusions aligned with fmt.ignorePatterns in vite.config.ts.
const formatterIgnoredPaths = [
    '.github/',
    'composer.json',
    'resources/js/components/ui/',
    'resources/views/mail/',
];

const files = changedFiles.filter((file) => {
    const supported = supportedExtensions.has(
        path.extname(file).toLowerCase(),
    );
    const ignored = formatterIgnoredPaths.some((pattern) =>
        pattern.endsWith('/')
            ? file.startsWith(pattern)
            : file === pattern,
    );

    return supported && !ignored;
});

if (files.length === 0) {
    console.log('No changed frontend/config files require Oxfmt verification.');
    process.exit(0);
}

const command = process.platform === 'win32' ? 'vp.cmd' : 'vp';
const result = spawnSync(command, ['fmt', '--check', ...files], {
    cwd: root,
    encoding: 'utf8',
    shell: process.platform === 'win32',
});

if (result.error) {
    console.error(result.error.message);
    process.exit(1);
}

const stdout = result.stdout || '';
const stderr = result.stderr || '';
const output = stdout + stderr;

if (stdout) {
    process.stdout.write(stdout);
}

if (stderr) {
    process.stderr.write(stderr);
}

const outputLines = output
    .split('\n')
    .map((line) => line.replace(/\r$/, '').trim())
    .filter(Boolean);
const ignoredOnlyMessage =
    'Expected at least one target file. All matched files may have been excluded by ignore rules.';
const hasOnlyIgnoredTargets =
    outputLines.includes(ignoredOnlyMessage) &&
    outputLines.every(
        (line) => line === ignoredOnlyMessage || line === 'Checking formatting...',
    );

if (hasOnlyIgnoredTargets) {
    console.log(
        'No changed frontend files remain after Oxfmt ignore rules; formatting check skipped.',
    );
    process.exit(0);
}

process.exit(result.status ?? 1);
