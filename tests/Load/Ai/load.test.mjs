import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const loadRunner = fileURLToPath(new URL('./load.js', import.meta.url));

function writeJson(response, status, value) {
    response.writeHead(status, {
        'Content-Type': 'application/json',
        'Cache-Control': 'no-store',
    });
    response.end(JSON.stringify(value));
}

async function createFixture(maxConcurrency = 2, options = {}) {
    const state = {
        bootstrapRequests: 0,
        conversationsCreated: 0,
        conversationsDeleted: 0,
        messageRequests: 0,
        messageCookies: new Set(),
        csrfValidatedRequests: 0,
        csrfFailures: 0,
    };

    const server = createServer((request, response) => {
        const url = new URL(request.url ?? '/', 'http://127.0.0.1');
        request.resume();

        if (request.method === 'POST' || request.method === 'DELETE') {
            const xsrfCookie = String(request.headers.cookie ?? '')
                .split(';')
                .map((value) => value.trim())
                .find((value) => value.startsWith('XSRF-TOKEN='));
            let xsrfValue = null;

            try {
                xsrfValue = xsrfCookie
                    ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length))
                    : null;
            } catch {
                xsrfValue = null;
            }

            if (
                !xsrfValue ||
                request.headers['x-xsrf-token'] !== xsrfValue ||
                request.headers['x-csrf-token'] !== undefined
            ) {
                state.csrfFailures += 1;
                writeJson(response, 419, {
                    errors: [{ code: 'csrf_mismatch' }],
                });
                return;
            }

            state.csrfValidatedRequests += 1;
        }

        if (
            request.method === 'GET' &&
            url.pathname === '/api/ai/v1/bootstrap'
        ) {
            state.bootstrapRequests += 1;
            writeJson(response, 200, {
                data: {
                    limits: {
                        max_concurrent_requests: maxConcurrency,
                    },
                },
            });
            return;
        }

        if (
            request.method === 'POST' &&
            url.pathname === '/api/ai/v1/conversations'
        ) {
            state.conversationsCreated += 1;

            if (options.dropCreateResponse) {
                response.destroy();
                return;
            }

            const createStatus = options.conversationCreateStatus ?? 201;

            if (createStatus !== 201) {
                writeJson(response, createStatus, {
                    errors: [{ code: 'conversation_create_failed' }],
                });
                return;
            }

            writeJson(response, 201, {
                data: {
                    conversation: {
                        id: 'conversation-' + state.conversationsCreated,
                    },
                },
            });
            return;
        }

        const messageMatch =
            /^\/api\/ai\/v1\/conversations\/([^/]+)\/messages$/.exec(
                url.pathname,
            );

        if (request.method === 'POST' && messageMatch) {
            state.messageRequests += 1;
            state.messageCookies.add(String(request.headers.cookie ?? ''));
            response.writeHead(200, {
                'Content-Type': 'text/event-stream; charset=utf-8',
                'Cache-Control': 'no-cache',
                Connection: 'keep-alive',
            });
            const events = options.missingStartEvent
                ? [
                      'event: message.delta',
                      'data: {"content":"پاسخ آزمایشی"}',
                      '',
                      'event: message.completed',
                      'data: {"status":"completed"}',
                      '',
                      '',
                  ]
                : [
                      'event: message.started',
                      'data: {"status":"started"}',
                      '',
                      'event: message.delta',
                      'data: {"content":"پاسخ آزمایشی"}',
                      '',
                      'event: message.completed',
                      'data: {"status":"completed"}',
                      '',
                      '',
                  ];

            response.end(events.join('\n'));
            return;
        }

        const conversationMatch =
            /^\/api\/ai\/v1\/conversations\/([^/]+)$/.exec(url.pathname);

        if (request.method === 'DELETE' && conversationMatch) {
            state.conversationsDeleted += 1;
            const deleteStatus = options.deleteStatus ?? 200;
            writeJson(response, deleteStatus, {
                data: { deleted: deleteStatus === 200 },
            });
            return;
        }

        writeJson(response, 404, { errors: [{ code: 'not_found' }] });
    });

    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });

    const address = server.address();
    assert.ok(address && typeof address === 'object');

    return {
        state,
        baseUrl: 'http://127.0.0.1:' + address.port,
        close: async () => {
            server.closeAllConnections?.();
            await new Promise((resolve, reject) => {
                server.close((error) => (error ? reject(error) : resolve()));
            });
        },
    };
}

async function runLoadRunner(fixture, sessionData, overrides = {}) {
    const directory = await mkdtemp(path.join(tmpdir(), 'lenya-ai-load-test-'));
    const sessionsFile = path.join(directory, 'sessions.json');

    await writeFile(sessionsFile, JSON.stringify(sessionData), 'utf8');

    try {
        const child = spawn(process.execPath, [loadRunner], {
            env: {
                ...process.env,
                AI_LOAD_TEST_BASE_URL: fixture.baseUrl,
                AI_LOAD_TEST_SESSIONS_FILE: sessionsFile,
                AI_LOAD_TEST_TARGET_VUS: '2',
                AI_LOAD_TEST_DURATION_SECONDS: '1',
                AI_LOAD_TEST_RAMP_UP_SECONDS: '0',
                AI_LOAD_TEST_THINK_TIME_MS: '100',
                AI_LOAD_TEST_MAX_ERRORS: '0',
                AI_LOAD_TEST_MESSAGE: 'یک پاسخ آزمایشی کوتاه بده.',
                ...overrides,
            },
            stdio: ['ignore', 'pipe', 'pipe'],
        });

        let stdout = '';
        let stderr = '';
        child.stdout.setEncoding('utf8');
        child.stderr.setEncoding('utf8');
        child.stdout.on('data', (chunk) => {
            stdout += chunk;
        });
        child.stderr.on('data', (chunk) => {
            stderr += chunk;
        });

        const exitCode = await new Promise((resolve, reject) => {
            child.once('error', reject);
            child.once('close', resolve);
        });

        return { exitCode, stdout, stderr };
    } finally {
        await rm(directory, { recursive: true, force: true });
    }
}

function createSessions(count = 2) {
    return Array.from({ length: count }, (_, index) => ({
        cookie:
            'laravel_session=virtual-user-' +
            (index + 1) +
            '; XSRF-TOKEN=csrf-token-for-virtual-user-' +
            (index + 1),
        csrfToken: 'csrf-token-for-virtual-user-' + (index + 1),
    }));
}

void test('AI load runner streams for independent sessions and cleans up conversations', async () => {
    const fixture = await createFixture(2);

    try {
        const result = await runLoadRunner(fixture, createSessions());
        assert.equal(
            result.exitCode,
            0,
            'Load runner failed.\nSTDERR:\n' +
                result.stderr +
                '\nSTDOUT:\n' +
                result.stdout,
        );

        const report = JSON.parse(result.stdout);
        assert.equal(report.target_vus, 2);
        assert.equal(report.started_vus, 2);
        assert.equal(report.configured_concurrency, 2);
        assert.equal(report.failed_streams, 0);
        assert.equal(report.conversation_create_failures, 0);
        assert.equal(report.conversation_cleanup_failures, 0);
        assert.ok(report.successful_streams >= 2);
        assert.ok(report.ttft_ms.p50 >= 0);
        assert.ok(report.completion_ms.p50 >= report.ttft_ms.p50);

        assert.equal(fixture.state.bootstrapRequests, 1);
        assert.equal(fixture.state.conversationsCreated, 2);
        assert.equal(fixture.state.conversationsDeleted, 2);
        assert.ok(fixture.state.messageRequests >= 2);
        assert.equal(fixture.state.messageCookies.size, 2);
        assert.equal(
            fixture.state.csrfValidatedRequests,
            fixture.state.conversationsCreated +
                fixture.state.messageRequests +
                fixture.state.conversationsDeleted,
        );
        assert.equal(fixture.state.csrfFailures, 0);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner rejects a duplicated authenticated session before sending requests', async () => {
    const fixture = await createFixture(2);
    const duplicateSessions = createSessions();
    duplicateSessions[1] = {
        ...duplicateSessions[1],
        cookie: duplicateSessions[0].cookie,
    };

    try {
        const result = await runLoadRunner(fixture, duplicateSessions);
        assert.equal(result.exitCode, 1);
        assert.match(result.stderr, /distinct authenticated session/i);
        assert.equal(fixture.state.bootstrapRequests, 0);
        assert.equal(fixture.state.conversationsCreated, 0);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner refuses a stage above the configured concurrency ceiling', async () => {
    const fixture = await createFixture(1);

    try {
        const result = await runLoadRunner(fixture, createSessions());
        assert.equal(result.exitCode, 1);
        assert.match(result.stderr, /Configured AI concurrency is 1/i);
        assert.equal(fixture.state.bootstrapRequests, 1);
        assert.equal(fixture.state.conversationsCreated, 0);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner reports per-user conversation creation failures without aborting other virtual users', async () => {
    const fixture = await createFixture(2, { dropCreateResponse: true });

    try {
        const result = await runLoadRunner(fixture, createSessions());
        assert.equal(result.exitCode, 1);

        const report = JSON.parse(result.stdout);
        assert.equal(report.started_vus, 2);
        assert.equal(report.conversation_create_failures, 2);
        assert.equal(report.failed_streams, 0);
        assert.equal(report.failure_codes.conversation_create_exception, 2);
        assert.equal(fixture.state.messageRequests, 0);
        assert.equal(fixture.state.conversationsDeleted, 0);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner rejects an SSE response missing its started event and still cleans up', async () => {
    const fixture = await createFixture(2, { missingStartEvent: true });

    try {
        const result = await runLoadRunner(fixture, createSessions());
        assert.equal(result.exitCode, 1);

        const report = JSON.parse(result.stdout);
        assert.equal(report.successful_streams, 0);
        assert.equal(report.failed_streams, 2);
        assert.equal(report.failure_codes.invalid_sse_event_order, 2);
        assert.equal(report.conversation_cleanup_failures, 0);
        assert.equal(fixture.state.conversationsDeleted, 2);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner fails the stage when conversation cleanup cannot be confirmed', async () => {
    const fixture = await createFixture(2, { deleteStatus: 503 });

    try {
        const result = await runLoadRunner(fixture, createSessions());
        assert.equal(result.exitCode, 1);

        const report = JSON.parse(result.stdout);
        assert.ok(report.successful_streams >= 2);
        assert.equal(report.failed_streams, 0);
        assert.equal(report.conversation_cleanup_failures, 2);
        assert.equal(fixture.state.conversationsDeleted, 2);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner can drive 1000 isolated virtual sessions against a local mock API', async () => {
    const targetVus = 1000;
    const fixture = await createFixture(targetVus);

    try {
        const result = await runLoadRunner(fixture, createSessions(targetVus), {
            AI_LOAD_TEST_TARGET_VUS: String(targetVus),
            AI_LOAD_TEST_DURATION_SECONDS: '5',
            AI_LOAD_TEST_RAMP_UP_SECONDS: '0',
            AI_LOAD_TEST_THINK_TIME_MS: '1000',
            AI_LOAD_TEST_MAX_ERRORS: '0',
        });

        assert.equal(
            result.exitCode,
            0,
            '1000-VU harness validation failed.\\nSTDERR:\\n' +
                result.stderr +
                '\\nSTDOUT:\\n' +
                result.stdout,
        );

        const report = JSON.parse(result.stdout);
        assert.equal(report.target_vus, targetVus);
        assert.equal(report.started_vus, targetVus);
        assert.equal(report.configured_concurrency, targetVus);
        assert.equal(report.failed_streams, 0);
        assert.equal(report.conversation_create_failures, 0);
        assert.equal(report.conversation_cleanup_failures, 0);
        assert.ok(report.successful_streams >= targetVus);
        assert.equal(fixture.state.conversationsCreated, targetVus);
        assert.equal(fixture.state.conversationsDeleted, targetVus);
        assert.equal(fixture.state.messageCookies.size, targetVus);
    } finally {
        await fixture.close();
    }
});

void test('AI load runner refuses remote hosts outside the exact staging allowlist', async () => {
    const fixture = await createFixture(1);

    try {
        const result = await runLoadRunner(fixture, createSessions(1), {
            AI_LOAD_TEST_BASE_URL: 'https://unexpected.example.test',
            AI_LOAD_TEST_ALLOWED_HOST: 'staging.example.test',
            AI_LOAD_TEST_TARGET_ENV: 'staging',
            AI_LOAD_TEST_ALLOW_REMOTE: 'true',
            AI_LOAD_TEST_TARGET_VUS: '1',
        });

        assert.equal(result.exitCode, 1);
        assert.match(result.stderr, /AI_LOAD_TEST_ALLOWED_HOST/i);
        assert.equal(fixture.state.bootstrapRequests, 0);
        assert.equal(fixture.state.conversationsCreated, 0);
    } finally {
        await fixture.close();
    }
});
