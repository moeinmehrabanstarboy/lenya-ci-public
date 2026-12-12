import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import { performance } from 'node:perf_hooks';
import path from 'node:path';

const baseUrl = process.env.AI_LOAD_TEST_BASE_URL;
const sessionsFile = process.env.AI_LOAD_TEST_SESSIONS_FILE;
const allowedHostValue = process.env.AI_LOAD_TEST_ALLOWED_HOST;
const targetVus = Number(process.env.AI_LOAD_TEST_TARGET_VUS ?? 1);
const durationSeconds = Number(
    process.env.AI_LOAD_TEST_DURATION_SECONDS ?? 900,
);
const rampUpSeconds = Number(process.env.AI_LOAD_TEST_RAMP_UP_SECONDS ?? 0);
const thinkTimeMs = Number(process.env.AI_LOAD_TEST_THINK_TIME_MS ?? 30000);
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

    if (
        !local &&
        (process.env.AI_LOAD_TEST_TARGET_ENV !== 'staging' ||
            process.env.AI_LOAD_TEST_ALLOW_REMOTE !== 'true' ||
            /(^|[.-])(prod|production)([.-]|$)/i.test(parsed.hostname))
    ) {
        throw new Error(
            'Remote load tests require an explicitly confirmed non-production staging target.',
        );
    }

    if (
        !local &&
        (!allowedHostValue ||
            parsed.hostname.toLowerCase() !==
                allowedHostValue.trim().toLowerCase())
    ) {
        throw new Error(
            'Remote AI load-test host must exactly match AI_LOAD_TEST_ALLOWED_HOST.',
        );
    }

    if (!local && !process.env.AI_LOAD_TEST_REPORT_FILE) {
        throw new Error(
            'Remote load tests must set AI_LOAD_TEST_REPORT_FILE to persist the P95/P99 report.',
        );
    }

    if (!Number.isInteger(targetVus) || targetVus < 1 || targetVus > 1000) {
        throw new Error(
            'AI_LOAD_TEST_TARGET_VUS must be an integer from 1 to 1000.',
        );
    }

    if (
        !Number.isInteger(durationSeconds) ||
        durationSeconds < 1 ||
        durationSeconds > 3600
    ) {
        throw new Error(
            'AI_LOAD_TEST_DURATION_SECONDS must be an integer from 1 to 3600.',
        );
    }

    if (
        !Number.isInteger(rampUpSeconds) ||
        rampUpSeconds < 0 ||
        rampUpSeconds > 600
    ) {
        throw new Error(
            'AI_LOAD_TEST_RAMP_UP_SECONDS must be an integer from 0 to 600.',
        );
    }

    if (
        !Number.isInteger(thinkTimeMs) ||
        thinkTimeMs < 0 ||
        thinkTimeMs > 30000
    ) {
        throw new Error(
            'AI_LOAD_TEST_THINK_TIME_MS must be an integer from 0 to 30000.',
        );
    }

    if (!Number.isInteger(maxErrors) || maxErrors < 0) {
        throw new Error(
            'AI_LOAD_TEST_MAX_ERRORS must be a non-negative integer.',
        );
    }

    if (!message.trim() || message.length > 2000) {
        throw new Error(
            'AI_LOAD_TEST_MESSAGE must contain between 1 and 2000 characters.',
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

function sleep(milliseconds) {
    if (milliseconds <= 0) {
        return Promise.resolve();
    }

    return new Promise((resolve) => setTimeout(resolve, milliseconds));
}

function headersFor(session, accept = 'application/json') {
    return {
        Accept: accept,
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': session.csrfToken,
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
            'Authenticated AI bootstrap failed with HTTP ' +
                response.status +
                '.',
        );
    }

    const payload = await parseJson(response);
    const configured = Number(
        payload?.data?.limits?.max_concurrent_requests ?? 0,
    );

    if (!Number.isInteger(configured) || configured < targetVus) {
        throw new Error(
            'Configured AI concurrency is ' +
                configured +
                '; target is ' +
                targetVus +
                '. Configure and validate shared capacity before running this stage.',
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
    let started = false;
    let completed = false;
    let streamError = false;
    let invalidOrder = false;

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

        if (eventName === 'message.started') {
            if (started || completed) {
                invalidOrder = true;
            }
            started = true;
        }

        if (eventName === 'message.delta') {
            if (!started || completed) {
                invalidOrder = true;
            }
            if (firstTokenMs === null) {
                firstTokenMs = performance.now() - startedAt;
            }
        }

        if (eventName === 'message.completed') {
            if (!started || completed) {
                invalidOrder = true;
            }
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

    return {
        firstTokenMs,
        started,
        completed,
        streamError,
        invalidOrder,
    };
}

async function createConversation(session) {
    try {
        const response = await apiRequest(session, '/api/ai/v1/conversations', {
            method: 'POST',
            body: JSON.stringify({ scope: 'private' }),
        });

        if (response.status !== 201) {
            return {
                id: null,
                status: response.status,
                code: 'conversation_create_failed',
            };
        }

        const payload = await parseJson(response);
        const id = payload?.data?.conversation?.id;

        return id
            ? { id, status: response.status, code: null }
            : {
                  id: null,
                  status: response.status,
                  code: 'conversation_id_missing',
              };
    } catch {
        return {
            id: null,
            status: 0,
            code: 'conversation_create_exception',
        };
    }
}

function retryAfterMilliseconds(response) {
    const retryAfter = response.headers.get('retry-after');

    if (!retryAfter) {
        return 0;
    }

    const seconds = Number(retryAfter);
    if (Number.isFinite(seconds) && seconds >= 0) {
        return Math.min(seconds * 1000, 180000);
    }

    const timestamp = Date.parse(retryAfter);
    return Number.isNaN(timestamp)
        ? 0
        : Math.min(Math.max(0, timestamp - Date.now()), 180000);
}

async function sendMessage(session, conversationId) {
    const startedAt = performance.now();

    try {
        const response = await apiRequest(
            session,
            '/api/ai/v1/conversations/' +
                encodeURIComponent(conversationId) +
                '/messages',
            {
                method: 'POST',
                headers: { Accept: 'text/event-stream, application/json' },
                body: JSON.stringify({
                    content: message,
                    client_request_id: randomUUID(),
                }),
            },
        );

        if (!response.ok) {
            return {
                ok: false,
                status: response.status,
                code:
                    response.status === 429
                        ? 'rate_or_capacity_limited'
                        : 'message_request_failed',
                retryAfterMs: retryAfterMilliseconds(response),
                completionMs: performance.now() - startedAt,
                firstTokenMs: null,
                fatalClientError:
                    response.status >= 400 &&
                    response.status < 500 &&
                    response.status !== 429,
            };
        }

        const contentType = response.headers.get('content-type') ?? '';
        if (!contentType.includes('text/event-stream')) {
            return {
                ok: false,
                status: response.status,
                code: 'unexpected_response_content_type',
                completionMs: performance.now() - startedAt,
                firstTokenMs: null,
                fatalClientError: true,
            };
        }

        const result = await readSse(response, startedAt);
        const completionMs = performance.now() - startedAt;
        const ok =
            result.started &&
            result.completed &&
            !result.streamError &&
            !result.invalidOrder;

        return {
            ok,
            status: response.status,
            code: result.streamError
                ? 'stream_error'
                : result.invalidOrder
                  ? 'invalid_sse_event_order'
                  : result.completed
                    ? null
                    : 'stream_incomplete',
            completionMs,
            firstTokenMs: result.firstTokenMs,
            fatalClientError: false,
        };
    } catch {
        return {
            ok: false,
            status: 0,
            code: 'network_or_stream_exception',
            completionMs: performance.now() - startedAt,
            firstTokenMs: null,
            fatalClientError: false,
        };
    }
}

async function deleteConversation(session, conversationId) {
    try {
        const response = await apiRequest(
            session,
            '/api/ai/v1/conversations/' + encodeURIComponent(conversationId),
            { method: 'DELETE' },
        );

        return {
            ok: response.ok,
            status: response.status,
        };
    } catch {
        return { ok: false, status: 0 };
    }
}

async function runVirtualUser(
    session,
    index,
    stageStartedAt,
    stageEndsAt,
    rampUpMs,
) {
    const rampOffset =
        targetVus <= 1 ? 0 : (rampUpMs * (index - 1)) / (targetVus - 1);
    await sleep(stageStartedAt + rampOffset - performance.now());

    const created = await createConversation(session);
    const result = {
        index,
        conversationCreated: Boolean(created.id),
        conversationCreateStatus: created.status,
        conversationCreateCode: created.code,
        conversationCleanupOk: null,
        conversationCleanupStatus: null,
        messages: [],
    };

    if (!created.id) {
        return result;
    }

    while (performance.now() < stageEndsAt) {
        const messageResult = await sendMessage(session, created.id);
        result.messages.push(messageResult);

        if (messageResult.fatalClientError) {
            break;
        }

        const delay = messageResult.ok
            ? thinkTimeMs
            : Math.max(1000, thinkTimeMs, messageResult.retryAfterMs ?? 0);
        await sleep(delay);
    }

    const cleanup = await deleteConversation(session, created.id);
    result.conversationCleanupOk = cleanup.ok;
    result.conversationCleanupStatus = cleanup.status;

    return result;
}

function summarize(results, configuredConcurrency, actualDurationMs) {
    const messages = results.flatMap((result) => result.messages);
    const successful = messages.filter((result) => result.ok);
    const failures = messages.filter((result) => !result.ok);
    const statuses = {};
    const createStatuses = {};
    const failureCodes = {};
    const createFailures = results.filter(
        (result) => !result.conversationCreated,
    );

    for (const result of messages) {
        const status = String(result.status ?? 0);
        statuses[status] = (statuses[status] ?? 0) + 1;

        if (!result.ok && result.code) {
            failureCodes[result.code] = (failureCodes[result.code] ?? 0) + 1;
        }
    }

    for (const result of results) {
        const status = String(result.conversationCreateStatus ?? 0);
        createStatuses[status] = (createStatuses[status] ?? 0) + 1;

        if (!result.conversationCreated && result.conversationCreateCode) {
            failureCodes[result.conversationCreateCode] =
                (failureCodes[result.conversationCreateCode] ?? 0) + 1;
        }
    }

    const ttft = successful
        .map((result) => result.firstTokenMs)
        .filter((value) => Number.isFinite(value));
    const completion = successful
        .map((result) => result.completionMs)
        .filter((value) => Number.isFinite(value));
    const cleanupFailures = results.filter(
        (result) => result.conversationCreated && !result.conversationCleanupOk,
    );

    return {
        target_vus: targetVus,
        started_vus: results.length,
        configured_concurrency: configuredConcurrency,
        requested_duration_seconds: durationSeconds,
        ramp_up_seconds: rampUpSeconds,
        think_time_ms: thinkTimeMs,
        observed_wall_time_ms: Number(actualDurationMs.toFixed(1)),
        successful_streams: successful.length,
        failed_streams: failures.length,
        message_attempts: messages.length,
        conversation_create_failures: createFailures.length,
        conversation_create_status_counts: createStatuses,
        conversation_cleanup_failures: cleanupFailures.length,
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
        throughput_successful_streams_per_second: Number(
            (
                successful.length / Math.max(actualDurationMs / 1000, 0.001)
            ).toFixed(2),
        ),
        failure_codes: failureCodes,
    };
}

async function main() {
    assertConfiguration();

    const sessionData = JSON.parse(await readFile(sessionsFile, 'utf8'));
    if (!Array.isArray(sessionData) || sessionData.length < targetVus) {
        throw new Error(
            'The session file must contain at least ' +
                targetVus +
                ' independent authenticated sessions.',
        );
    }

    const sessions = sessionData.slice(0, targetVus);
    const distinctSessions = new Set();

    for (const [index, session] of sessions.entries()) {
        if (
            !session ||
            typeof session.cookie !== 'string' ||
            !session.cookie.includes('=') ||
            typeof session.csrfToken !== 'string' ||
            session.csrfToken.length < 16
        ) {
            throw new Error(
                'Session entry ' +
                    (index + 1) +
                    ' is missing cookie or CSRF data.',
            );
        }

        if (distinctSessions.has(session.cookie)) {
            throw new Error(
                'Each virtual user must use a distinct authenticated session.',
            );
        }

        distinctSessions.add(session.cookie);
    }

    const configuredConcurrency = await verifyRuntimeCapacity(sessions[0]);
    const rampUpMs = rampUpSeconds * 1000;
    const stageStartedAt = performance.now();
    const stageEndsAt = stageStartedAt + rampUpMs + durationSeconds * 1000;
    const results = await Promise.all(
        sessions.map((session, index) =>
            runVirtualUser(
                session,
                index + 1,
                stageStartedAt,
                stageEndsAt,
                rampUpMs,
            ),
        ),
    );
    const wallTimeMs = performance.now() - stageStartedAt;
    const report = summarize(results, configuredConcurrency, wallTimeMs);
    report.generated_at = new Date().toISOString();
    report.target_origin = new URL(baseUrl).origin;

    const serializedReport = JSON.stringify(report, null, 2);
    process.stdout.write(serializedReport + '\n');

    const reportFile = process.env.AI_LOAD_TEST_REPORT_FILE;
    if (reportFile) {
        await mkdir(path.dirname(reportFile), { recursive: true });
        await writeFile(reportFile, serializedReport + '\n', {
            encoding: 'utf8',
            mode: 0o600,
        });
        process.stdout.write('Load-test metrics saved to ' + reportFile + '\n');
    }

    const failures =
        report.failed_streams + report.conversation_create_failures;
    const cleanupFailures = report.conversation_cleanup_failures;

    if (failures > maxErrors || cleanupFailures > 0) {
        process.exitCode = 1;
    }
}

main().catch((error) => {
    process.stderr.write('AI load test aborted: ' + error.message + '\n');
    process.exitCode = 1;
});
