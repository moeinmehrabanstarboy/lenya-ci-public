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

const files = changedFiles.filter((file) =>
    supportedExtensions.has(path.extname(file).toLowerCase()),
);

if (files.length === 0) {
    console.log('No changed frontend/config files require Oxfmt verification.');
    process.exit(0);
}

const command = process.platform === 'win32' ? 'vp.cmd' : 'vp';
const formatFiles = [
    'resources/js/pages/plans/index.tsx',
    'resources/js/pages/workspaces/loyalty/index.tsx',
];
const result = spawnSync(command, ['fmt', ...formatFiles], {
    cwd: root,
    stdio: 'inherit',
    shell: process.platform === 'win32',
});

if (result.error || result.status !== 0) {
    console.error(result.error?.message || 'Oxfmt did not complete successfully.');
    process.exit(result.status ?? 1);
}

const diff = spawnSync('git', ['diff', '--', ...formatFiles], {
    cwd: root,
    encoding: 'utf8',
});

if (diff.error || diff.status !== 0) {
    console.error(diff.error?.message || diff.stderr || 'Could not read the Oxfmt diff.');
    process.exit(diff.status ?? 1);
}

process.stdout.write('\\n=== OXFMT_CANONICAL_DIFF_START ===\\n');
process.stdout.write(diff.stdout);
process.stdout.write('\\n=== OXFMT_CANONICAL_DIFF_END ===\\n');
