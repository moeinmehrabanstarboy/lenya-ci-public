import { readFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import { performance } from 'node:perf_hooks';

const baseUrl = process.env.AI_LOAD_TEST_BASE_URL;
const sessionsFile = process.env.AI_LOAD_TEST_SESSIONS_FILE;
const targetVus = Number(process.env.AI_LOAD_TEST_TARGET_VUS ?? 1);
const maxErrors = Number(process.env.AI_LOAD_TEST_MAX_ERRORS ?? 0);
const message =
    process.env.AI_LOAD_TEST_MESSAGE ??
    'برای آزمون ظرفیت، فقط یک پاسخ کوتاه آزمایشی ارائه کن.';

function assertConfiguration() {
    if (!baseUrl || !sessionsFile) {
        throw new Error(
            'Set AI_LOAD_TEST_BASE_URL and AI_LOAD_TEST_SESSIONS_FILE before running the AI load test.',
        );
    }

    const parsed = new URL(baseUrl);
    const local =
        parsed.hostname === 'localhost' ||
        parsed.hostname === '127.0.0.1' ||
        parsed.hostname === '::1';

    if (parsed.protocol !== 'https:' && !local) {
        throw new Error(
            'AI load-test credentials may only be sent over HTTPS.',
        );
    }

    if (!Number.isInteger(targetVus) || targetVus < 1 || targetVus > 1000) {
        throw new Error(
            'AI_LOAD_TEST_TARGET_VUS must be an integer from 1 to 1000.',
        );
    }

    if (!Number.isInteger(maxErrors) || maxErrors < 0) {
        throw new Error(
            'AI_LOAD_TEST_MAX_ERRORS must be a non-negative integer.',
        );
    }
}

function percentile(values, fraction) {
    if (values.length === 0) {
        return null;
    }

    const sorted = [...values].sort((a, b) => a - b);
    const index = Math.min(
        sorted.length - 1,
        Math.max(0, Math.ceil(fraction * sorted.length) - 1),
    );

    return Number(sorted[index].toFixed(1));
}

function headersFor(session, accept = 'application/json') {
    return {
        Accept: accept,
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': session.csrfToken,
        Cookie: session.cookie,
    };
}

async function apiRequest(session, path, init = {}) {
    return fetch(new URL(path, baseUrl), {
        ...init,
        headers: {
            ...headersFor(session, init.headers?.Accept),
            ...init.headers,
        },
        redirect: 'manual',
        signal: AbortSignal.timeout(180000),
    });
}

async function parseJson(response) {
    return response.json().catch(() => null);
}

async function verifyRuntimeCapacity(session) {
    const response = await apiRequest(session, '/api/ai/v1/bootstrap', {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(
            `Authenticated AI bootstrap failed with HTTP ${response.status}.`,
        );
    }

    const payload = await parseJson(response);
    const configured = Number(
        payload?.data?.limits?.max_concurrent_requests ?? 0,
    );

    if (!Number.isInteger(configured) || configured < targetVus) {
        throw new Error(
            `Configured AI concurrency is ${configured}; target is ${targetVus}. Configure and validate shared capacity before running this stage.`,
        );
    }

    return configured;
}

async function readSse(response, startedAt) {
    if (!response.body) {
        throw new Error('AI message response did not contain a stream body.');
    }

    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let eventName = '';
    let dataLines = [];
    let firstTokenMs = null;
    let completed = false;
    let streamError = false;

    const dispatch = () => {
        if (dataLines.length === 0) {
            eventName = '';
            return;
        }

        try {
            JSON.parse(dataLines.join('\n'));
        } catch {
            streamError = true;
        }

        if (eventName === 'message.delta' && firstTokenMs === null) {
            firstTokenMs = performance.now() - startedAt;
        }

        if (eventName === 'message.completed') {
            completed = true;
        }

        if (eventName === 'error') {
            streamError = true;
        }

        eventName = '';
        dataLines = [];
    };

    const processLine = (line) => {
        if (line === '') {
            dispatch();
            return;
        }

        if (line.startsWith(':')) {
            return;
        }

        const separator = line.indexOf(':');
        const field = separator < 0 ? line : line.slice(0, separator);
        const value =
            separator < 0 ? '' : line.slice(separator + 1).replace(/^ /, '');

        if (field === 'event') {
            eventName = value;
        } else if (field === 'data') {
            dataLines.push(value);
        }
    };

    try {
        while (true) {
            const { done, value } = await reader.read();
            if (done) {
                break;
            }

            buffer += decoder.decode(value, { stream: true });
            let newline = buffer.indexOf('\n');

            while (newline !== -1) {
                processLine(buffer.slice(0, newline).replace(/\r$/, ''));
                buffer = buffer.slice(newline + 1);
                newline = buffer.indexOf('\n');
            }
        }

        buffer += decoder.decode();
        if (buffer.length > 0) {
            processLine(buffer.replace(/\r$/, ''));
        }
        dispatch();
    } finally {
        reader.releaseLock();
    }

    return { firstTokenMs, completed, streamError };
}

async function runVirtualUser(session, index) {
    const conversationResponse = await apiRequest(
        session,
        '/api/ai/v1/conversations',
        {
            method: 'POST',
            body: JSON.stringify({ scope: 'private' }),
        },
    );

    if (conversationResponse.status !== 201) {
        return {
            index,
            ok: false,
            status: conversationResponse.status,
            code: 'conversation_create_failed',
        };
    }

    const created = await parseJson(conversationResponse);
    const conversationId = created?.data?.conversation?.id;

    if (!conversationId) {
        return {
            index,
            ok: false,
            status: conversationResponse.status,
            code: 'conversation_id_missing',
        };
    }

    const startedAt = performance.now();
    const messageResponse = await apiRequest(
        session,
        `/api/ai/v1/conversations/${encodeURIComponent(conversationId)}/messages`,
        {
            method: 'POST',
            headers: { Accept: 'text/event-stream, application/json' },
            body: JSON.stringify({
                content: message,
                client_request_id: randomUUID(),
            }),
        },
    );

    if (!messageResponse.ok) {
        return {
            index,
            ok: false,
            status: messageResponse.status,
            code:
                messageResponse.status === 429
                    ? 'rate_or_capacity_limited'
                    : 'message_request_failed',
        };
    }

    const contentType = messageResponse.headers.get('content-type') ?? '';
    if (!contentType.includes('text/event-stream')) {
        return {
            index,
            ok: false,
            status: messageResponse.status,
            code: 'unexpected_response_content_type',
        };
    }

    const result = await readSse(messageResponse, startedAt);
    const completionMs = performance.now() - startedAt;

    return {
        index,
        ok: result.completed && !result.streamError,
        status: messageResponse.status,
        firstTokenMs: result.firstTokenMs,
        completionMs,
        code: result.streamError
            ? 'stream_error'
            : result.completed
              ? null
              : 'stream_incomplete',
    };
}

async function main() {
    assertConfiguration();

    const sessionData = JSON.parse(await readFile(sessionsFile, 'utf8'));
    if (!Array.isArray(sessionData) || sessionData.length < targetVus) {
        throw new Error(
            `The session file must contain at least ${targetVus} independent authenticated sessions.`,
        );
    }

    const sessions = sessionData.slice(0, targetVus);
    for (const [index, session] of sessions.entries()) {
        if (
            !session ||
            typeof session.cookie !== 'string' ||
            !session.cookie.includes('=') ||
            typeof session.csrfToken !== 'string' ||
            session.csrfToken.length < 16
        ) {
            throw new Error(
                `Session entry ${index + 1} is missing cookie or CSRF data.`,
            );
        }
    }

    const configuredConcurrency = await verifyRuntimeCapacity(sessions[0]);
    const start = performance.now();
    const results = await Promise.all(
        sessions.map((session, index) => runVirtualUser(session, index + 1)),
    );
    const wallTimeMs = performance.now() - start;

    const completed = results.filter((result) => result.ok);
    const failures = results.filter((result) => !result.ok);
    const statuses = {};
    for (const result of results) {
        const key = String(result.status);
        statuses[key] = (statuses[key] ?? 0) + 1;
    }

    const ttft = completed
        .map((result) => result.firstTokenMs)
        .filter((value) => Number.isFinite(value));
    const completion = completed
        .map((result) => result.completionMs)
        .filter((value) => Number.isFinite(value));

    const report = {
        target_vus: targetVus,
        configured_concurrency: configuredConcurrency,
        successful_streams: completed.length,
        failed_streams: failures.length,
        http_status_counts: statuses,
        ttft_ms: {
            p50: percentile(ttft, 0.5),
            p95: percentile(ttft, 0.95),
            p99: percentile(ttft, 0.99),
        },
        completion_ms: {
            p50: percentile(completion, 0.5),
            p95: percentile(completion, 0.95),
            p99: percentile(completion, 0.99),
        },
        wall_time_ms: Number(wallTimeMs.toFixed(1)),
        throughput_streams_per_second: Number(
            (completed.length / Math.max(wallTimeMs / 1000, 0.001)).toFixed(2),
        ),
        failure_codes: failures.reduce((counts, result) => {
            counts[result.code] = (counts[result.code] ?? 0) + 1;
            return counts;
        }, {}),
    };

    process.stdout.write(`${JSON.stringify(report, null, 2)}\n`);

    if (failures.length > maxErrors) {
        process.exitCode = 1;
    }
}

main().catch((error) => {
    process.stderr.write(`AI load test aborted: ${error.message}\n`);
    process.exitCode = 1;
});

