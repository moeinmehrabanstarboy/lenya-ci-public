import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm, stat } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const generator = fileURLToPath(
    new URL('./create-sessions.mjs', import.meta.url),
);

async function fixture() {
    const authenticated = new Set();
    let nextSession = 0;
    const server = createServer(async (request, response) => {
        const chunks = [];
        for await (const chunk of request) chunks.push(chunk);
        const body = Buffer.concat(chunks).toString('utf8');
        const url = new URL(request.url ?? '/', 'http://127.0.0.1');

        if (request.method === 'GET' && url.pathname === '/login') {
            nextSession++;
            response.writeHead(200, {
                'Set-Cookie': [
                    'laravel_session=guest-' +
                        nextSession +
                        '; Path=/; HttpOnly',
                    'XSRF-TOKEN=csrf-' + nextSession + '; Path=/; SameSite=Lax',
                ],
            });
            response.end('login');
            return;
        }

        if (request.method === 'POST' && url.pathname === '/login') {
            const payload = JSON.parse(body);
            const suffix = String(
                payload.email.match(/(\d{4})@example\.test$/)?.[1] ?? '',
            );
            const cookies = String(request.headers.cookie ?? '');
            const xsrfHeader = request.headers['x-xsrf-token'];
            const guestSession = cookies.match(/laravel_session=guest-(\d+)/);
            const xsrfCookie = cookies.match(/XSRF-TOKEN=([^;]+)/);

            assert.ok(suffix);
            assert.equal(
                payload.password,
                'test-load-secret-that-is-long-enough:' + suffix,
            );
            assert.ok(guestSession);
            assert.ok(xsrfCookie);
            assert.equal(xsrfHeader, decodeURIComponent(xsrfCookie[1]));
            assert.equal(request.headers['x-csrf-token'], undefined);

            authenticated.add('auth-' + suffix);
            response.writeHead(204, {
                'Set-Cookie':
                    'laravel_session=auth-' + suffix + '; Path=/; HttpOnly',
            });
            response.end();
            return;
        }

        if (
            request.method === 'GET' &&
            url.pathname === '/api/ai/v1/bootstrap'
        ) {
            const session = String(request.headers.cookie ?? '').match(
                /laravel_session=(auth-\d{4})/,
            );
            if (!session || !authenticated.has(session[1])) {
                response.writeHead(401);
                response.end('{}');
                return;
            }

            response.writeHead(200, { 'Content-Type': 'application/json' });
            response.end(
                JSON.stringify({
                    data: { limits: { max_concurrent_requests: 1000 } },
                }),
            );
            return;
        }

        response.writeHead(404);
        response.end('{}');
    });

    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = server.address();
    return {
        baseUrl: 'http://127.0.0.1:' + address.port,
        close: async () => {
            server.closeAllConnections?.();
            await new Promise((resolve) => server.close(resolve));
        },
    };
}

void test('session generator creates unique authenticated sessions without exposing credentials', async () => {
    const server = await fixture();
    const directory = await mkdtemp(
        path.join(tmpdir(), 'lenya-ai-session-test-'),
    );
    const output = path.join(directory, 'sessions.json');

    try {
        const child = spawn(process.execPath, [generator], {
            env: {
                ...process.env,
                AI_LOAD_TEST_BASE_URL: server.baseUrl,
                AI_LOAD_TEST_SESSIONS_FILE: output,
                AI_LOAD_TEST_PASSWORD: 'test-load-secret-that-is-long-enough',
                AI_LOAD_TEST_TARGET_VUS: '12',
                AI_LOAD_TEST_LOGIN_CONCURRENCY: '3',
                AI_LOAD_TEST_TARGET_ENV: 'testing',
                AI_LOAD_TEST_ALLOW_REMOTE: 'false',
            },
            stdio: ['ignore', 'pipe', 'pipe'],
        });

        let stdout = '';
        let stderr = '';
        child.stdout.setEncoding('utf8');
        child.stderr.setEncoding('utf8');
        child.stdout.on('data', (value) => (stdout += value));
        child.stderr.on('data', (value) => (stderr += value));

        const exitCode = await new Promise((resolve, reject) => {
            child.once('error', reject);
            child.once('close', resolve);
        });

        assert.equal(
            exitCode,
            0,
            'Session generator failed.\n' + stderr + '\n' + stdout,
        );
        const sessions = JSON.parse(await readFile(output, 'utf8'));
        const outputStats = await stat(output);
        assert.equal(outputStats.mode & 0o777, 0o600);
        assert.equal(sessions.length, 12);
        assert.equal(new Set(sessions.map((item) => item.cookie)).size, 12);
        assert.ok(
            sessions.every((item) =>
                item.cookie.includes('laravel_session=auth-'),
            ),
        );
        assert.ok(sessions.every((item) => item.csrfToken.startsWith('csrf-')));
        assert.equal(
            stdout.includes('test-load-secret-that-is-long-enough'),
            false,
        );
        assert.equal(stdout.includes('auth-0001'), false);
        assert.equal(
            stderr.includes('test-load-secret-that-is-long-enough'),
            false,
        );
    } finally {
        await server.close();
        await rm(directory, { recursive: true, force: true });
    }
});

void test('session generator rejects remote targets without staging confirmation', async () => {
    const child = spawn(process.execPath, [generator], {
        env: {
            ...process.env,
            AI_LOAD_TEST_BASE_URL: 'https://lenya.example.test',
            AI_LOAD_TEST_SESSIONS_FILE: path.join(
                tmpdir(),
                'never-created-sessions.json',
            ),
            AI_LOAD_TEST_PASSWORD: 'test-load-secret-that-is-long-enough',
            AI_LOAD_TEST_TARGET_VUS: '1',
            AI_LOAD_TEST_TARGET_ENV: 'production',
            AI_LOAD_TEST_ALLOW_REMOTE: 'true',
        },
        stdio: ['ignore', 'pipe', 'pipe'],
    });

    let stderr = '';
    child.stderr.setEncoding('utf8');
    child.stderr.on('data', (value) => (stderr += value));
    const exitCode = await new Promise((resolve, reject) => {
        child.once('error', reject);
        child.once('close', resolve);
    });

    assert.equal(exitCode, 1);
    assert.match(stderr, /staging target/i);
});

void test('session generator refuses remote hosts outside the exact staging allowlist', async () => {
    const child = spawn(process.execPath, [generator], {
        env: {
            ...process.env,
            AI_LOAD_TEST_BASE_URL: 'https://unexpected.example.test',
            AI_LOAD_TEST_ALLOWED_HOST: 'staging.example.test',
            AI_LOAD_TEST_SESSIONS_FILE: path.join(
                tmpdir(),
                'never-created-sessions-allowlist.json',
            ),
            AI_LOAD_TEST_PASSWORD: 'test-load-secret-that-is-long-enough',
            AI_LOAD_TEST_TARGET_VUS: '1',
            AI_LOAD_TEST_TARGET_ENV: 'staging',
            AI_LOAD_TEST_ALLOW_REMOTE: 'true',
        },
        stdio: ['ignore', 'pipe', 'pipe'],
    });

    let stderr = '';
    child.stderr.setEncoding('utf8');
    child.stderr.on('data', (value) => (stderr += value));
    const exitCode = await new Promise((resolve, reject) => {
        child.once('error', reject);
        child.once('close', resolve);
    });

    assert.equal(exitCode, 1);
    assert.match(stderr, /AI_LOAD_TEST_ALLOWED_HOST/i);
});
