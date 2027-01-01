import type { AiApiEnvelope, AiScope, AiStreamEvent } from '@/lib/ai/types';

export type AiLiveVoiceSession = {
    session_id: string;
    websocket_url: string;
    ticket: string;
    expires_at: number;
    max_session_seconds: number;
    audio: {
        encoding: 'pcm_s16le';
        sample_rate: 16000;
        channels: 1;
        frame_samples: 320;
    };
};

export class AiApiError extends Error {
    readonly status: number;
    readonly code: string;
    readonly fieldErrors: Record<string, string>;

    constructor(
        message: string,
        status = 0,
        code = 'request_failed',
        fieldErrors: Record<string, string> = {},
    ) {
        super(message);
        this.name = 'AiApiError';
        this.status = status;
        this.code = code;
        this.fieldErrors = fieldErrors;
    }
}

function csrfHeaders(): Headers {
    const headers = new Headers({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    });

    if (typeof document === 'undefined') {
        return headers;
    }

    const metaToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    if (metaToken) {
        headers.set('X-CSRF-TOKEN', metaToken);
        return headers;
    }

    const cookie = document.cookie
        .split(';')
        .map((item) => item.trim())
        .find((item) => item.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    if (cookie) {
        try {
            headers.set('X-XSRF-TOKEN', decodeURIComponent(cookie));
        } catch {
            // An invalid cookie must not prevent the request from being made.
        }
    }

    return headers;
}

function resolveAiApiBasePath(): string {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
        return '/api/ai/v1';
    }

    const configured = document
        .querySelector<HTMLMetaElement>('meta[name="ai-api-base"]')
        ?.content.trim();

    if (!configured) {
        return '/api/ai/v1';
    }

    try {
        const url = new URL(configured, window.location.href);

        // Only use a server-rendered same-origin path. Never send authenticated
        // AI requests or session cookies to a cross-origin URL from page markup.
        if (url.origin !== window.location.origin) {
            return '/api/ai/v1';
        }

        return url.pathname.replace(/\/+$/, '') || '/api/ai/v1';
    } catch {
        return '/api/ai/v1';
    }
}

function responseFailure(status: number): { code: string; message: string } {
    if (status === 401) {
        return {
            code: 'authentication_required',
            message: 'نشست ورود معتبر نیست؛ دوباره وارد حساب کاربری شوید.',
        };
    }

    if (status === 403) {
        return {
            code: 'forbidden',
            message: 'دسترسی لازم برای ارسال پیام وجود ندارد.',
        };
    }

    if (status === 404) {
        return {
            code: 'api_route_not_found',
            message:
                'مسیر API دستیار پیدا نشد. نشانی پایه برنامه و تنظیم WAMP را بررسی کنید.',
        };
    }

    if (status === 419) {
        return {
            code: 'csrf_token_mismatch',
            message:
                'نشست امنیتی منقضی شده است؛ صفحه را تازه‌سازی و دوباره وارد شوید.',
        };
    }

    if (status === 429) {
        return {
            code: 'rate_limited',
            message:
                'تعداد درخواست‌ها بیش از حد مجاز است؛ کمی بعد دوباره تلاش کنید.',
        };
    }

    if (status >= 500) {
        return {
            code: 'server_error',
            message:
                'سرور Lenya هنگام پردازش درخواست خطا داد؛ گزارش سرور را بررسی کنید.',
        };
    }

    return {
        code: 'invalid_api_response',
        message:
            'پاسخ معتبر از API دستیار دریافت نشد؛ مسیر API و پاسخ سرور را بررسی کنید.',
    };
}

function readEnvelopeData<T>(payload: unknown, status: number): T {
    const envelope = payload as AiApiEnvelope<T> | null;
    const errors = Array.isArray(envelope?.errors) ? envelope.errors : [];
    const firstError = errors[0];
    const fieldErrors = Object.create(null) as Record<string, string>;

    for (const item of errors) {
        if (
            typeof item.field !== 'string' ||
            typeof item.message !== 'string'
        ) {
            continue;
        }

        const previous = Object.hasOwn(fieldErrors, item.field)
            ? fieldErrors[item.field]
            : undefined;

        fieldErrors[item.field] = previous
            ? `${previous} ${item.message}`
            : item.message;
    }

    if (status < 200 || status >= 300 || errors.length > 0 || !envelope) {
        const fallback = responseFailure(status);

        throw new AiApiError(
            firstError?.message || fallback.message,
            status,
            firstError?.code || fallback.code,
            fieldErrors,
        );
    }

    if (envelope.data === null || envelope.data === undefined) {
        return {} as T;
    }

    return envelope.data;
}

async function parseJson<T>(response: Response): Promise<T> {
    const payload = await response.json().catch(() => null);
    return readEnvelopeData<T>(payload, response.status);
}

class AiClient {
    private get basePath(): string {
        return resolveAiApiBasePath();
    }

    private async request<T>(path: string, init: RequestInit = {}): Promise<T> {
        const headers = csrfHeaders();
        new Headers(init.headers).forEach((value, key) =>
            headers.set(key, value),
        );

        const isFormData =
            typeof FormData !== 'undefined' && init.body instanceof FormData;

        if (init.body && !isFormData && !headers.has('Content-Type')) {
            headers.set('Content-Type', 'application/json');
        }

        let response: Response;

        try {
            response = await fetch(`${this.basePath}${path}`, {
                ...init,
                headers,
                credentials: 'same-origin',
            });
        } catch (reason) {
            if (
                reason instanceof DOMException &&
                reason.name === 'AbortError'
            ) {
                throw reason;
            }

            throw new AiApiError(
                'به سرور Lenya دسترسی برقرار نشد؛ اجرای برنامه و نشانی محلی را بررسی کنید.',
                0,
                'network_unavailable',
            );
        }

        return parseJson<T>(response);
    }

    bootstrap<T = Record<string, unknown>>(): Promise<T> {
        return this.request<T>('/bootstrap');
    }

    listConversations<T = unknown>(search = ''): Promise<T> {
        const query = search.trim();

        return this.request<T>(
            query
                ? `/conversations?search=${encodeURIComponent(query)}`
                : '/conversations',
        );
    }

    createConversation<T = unknown>(scope: AiScope): Promise<T> {
        return this.request<T>('/conversations', {
            method: 'POST',
            body: JSON.stringify({ scope }),
        });
    }

    getConversation<T = unknown>(id: string): Promise<T> {
        return this.request<T>(`/conversations/${encodeURIComponent(id)}`);
    }

    deleteConversation<T = unknown>(id: string): Promise<T> {
        return this.request<T>(`/conversations/${encodeURIComponent(id)}`, {
            method: 'DELETE',
        });
    }

    listNavigationTargets<T = unknown>(): Promise<T> {
        return this.request<T>('/navigation/targets');
    }

    listMemories<T = unknown>(scope: AiScope): Promise<T> {
        return this.request<T>(`/memory?scope=${encodeURIComponent(scope)}`);
    }

    createMemory<T = unknown>(payload: {
        scope: AiScope;
        title: string;
        content: string;
        consent: true;
        source_type: 'manual';
        sensitivity: 'normal';
    }): Promise<T> {
        return this.request<T>('/memory', {
            method: 'POST',
            body: JSON.stringify(payload),
        });
    }

    updateMemory<T = unknown>(
        id: string,
        payload: {
            scope: AiScope;
            title: string;
            content: string;
            consent: true;
        },
    ): Promise<T> {
        return this.request<T>(`/memory/${encodeURIComponent(id)}`, {
            method: 'PATCH',
            body: JSON.stringify(payload),
        });
    }

    deleteMemory<T = unknown>(id: string, scope: AiScope): Promise<T> {
        return this.request<T>(
            `/memory/${encodeURIComponent(id)}?scope=${encodeURIComponent(scope)}`,
            { method: 'DELETE' },
        );
    }

    listKnowledgeSources<T = unknown>(): Promise<T> {
        return this.request<T>('/knowledge/sources');
    }

    uploadKnowledgeSource<T = unknown>(file: File, title: string): Promise<T> {
        const form = new FormData();
        form.append('file', file);
        form.append('title', title);
        form.append('consent', '1');

        return this.request<T>('/knowledge/sources', {
            method: 'POST',
            body: form,
        });
    }

    deleteKnowledgeSource<T = unknown>(id: string): Promise<T> {
        return this.request<T>(`/knowledge/sources/${encodeURIComponent(id)}`, {
            method: 'DELETE',
        });
    }

    queryKnowledge<T = unknown>(query: string, limit = 5): Promise<T> {
        return this.request<T>('/knowledge/query', {
            method: 'POST',
            body: JSON.stringify({ query, limit }),
        });
    }

    listForms<T = unknown>(): Promise<T> {
        return this.request<T>('/forms');
    }

    listTools<T = unknown>(): Promise<T> {
        return this.request<T>('/tools');
    }

    getFormDefinition<T = unknown>(formKey: string): Promise<T> {
        return this.request<T>(`/forms/${encodeURIComponent(formKey)}`);
    }

    createFormDraft<T = unknown>(
        formKey: string,
        idempotencyKey: string,
        fields: Record<string, string | number | boolean> = {},
    ): Promise<T> {
        if (idempotencyKey.length < 16 || idempotencyKey.length > 128) {
            throw new AiApiError(
                'شناسه جلوگیری از ثبت تکراری پیش‌نویس معتبر نیست.',
                0,
                'invalid_idempotency_key',
            );
        }

        return this.request<T>(`/forms/${encodeURIComponent(formKey)}/drafts`, {
            method: 'POST',
            body: JSON.stringify({
                idempotency_key: idempotencyKey,
                fields,
            }),
        });
    }

    prefetchToolCatalog<T = { prefetch_id: string | null }>(
        content: string,
        scope: AiScope,
        conversationId: string | null,
        signal: AbortSignal,
    ): Promise<T> {
        return this.request<T>('/prefetch', {
            method: 'POST',
            signal,
            body: JSON.stringify({
                content,
                scope,
                ...(conversationId ? { conversation_id: conversationId } : {}),
            }),
        });
    }

    async streamMessage(
        conversationId: string,
        content: string,
        clientRequestId: string,
        signal: AbortSignal,
        onEvent: (event: AiStreamEvent) => void,
        prefetchId?: string,
    ): Promise<void> {
        const headers = csrfHeaders();
        headers.set('Accept', 'text/event-stream, application/json');
        headers.set('Content-Type', 'application/json');

        const response = await fetch(
            `${this.basePath}/conversations/${encodeURIComponent(conversationId)}/messages`,
            {
                method: 'POST',
                credentials: 'same-origin',
                signal,
                headers,
                body: JSON.stringify({
                    content,
                    client_request_id: clientRequestId,
                    ...(prefetchId ? { prefetch_id: prefetchId } : {}),
                }),
            },
        );

        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            readEnvelopeData(payload, response.status);
            return;
        }

        const contentType = response.headers.get('content-type') || '';

        if (contentType.includes('application/json')) {
            const payload = await parseJson<unknown>(response);
            onEvent({ type: 'message.completed', data: payload });
            return;
        }

        if (!response.body) {
            throw new AiApiError(
                'جریان پاسخ از سرور دریافت نشد.',
                response.status,
            );
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let eventName = '';
        let dataLines: string[] = [];
        let terminalEventReceived = false;

        const dispatch = () => {
            if (dataLines.length === 0) {
                eventName = '';
                return;
            }

            const raw = dataLines.join('\n');
            let data: unknown = raw;

            try {
                data = JSON.parse(raw);
            } catch {
                data = { text: raw };
            }

            const type = eventName || 'message';

            if (type === 'message.completed' || type === 'error') {
                terminalEventReceived = true;
            }

            onEvent({ type, data });
            eventName = '';
            dataLines = [];
        };

        const processLine = (line: string) => {
            if (line === '') {
                dispatch();
                return;
            }

            if (line.startsWith(':')) {
                return;
            }

            const separator = line.indexOf(':');
            const field = separator === -1 ? line : line.slice(0, separator);
            const value =
                separator === -1
                    ? ''
                    : line.slice(separator + 1).replace(/^ /, '');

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

            if (!terminalEventReceived) {
                throw new AiApiError(
                    'جریان پاسخ پیش از دریافت رویداد پایان، قطع شد. برای بازیابی دوباره تلاش کنید.',
                    response.status,
                    'stream_incomplete',
                );
            }
        } finally {
            reader.releaseLock();
        }
    }

    createLiveVoiceSession(): Promise<AiLiveVoiceSession> {
        return this.request<AiLiveVoiceSession>('/voice/sessions', {
            method: 'POST',
            body: JSON.stringify({}),
        });
    }

    async transcribeAudio(
        audio: Blob,
        signal?: AbortSignal,
    ): Promise<{ transcript: string }> {
        const form = new FormData();
        const extension = audio.type.includes('ogg')
            ? 'ogg'
            : audio.type.includes('mp4')
              ? 'm4a'
              : 'webm';
        form.append('audio', audio, `voice-message.${extension}`);

        return this.request<{ transcript: string }>('/voice/transcriptions', {
            method: 'POST',
            body: form,
            signal,
        });
    }

    async synthesizeSpeech(text: string, signal?: AbortSignal): Promise<Blob> {
        const headers = csrfHeaders();
        headers.set('Accept', 'audio/wav');
        headers.set('Content-Type', 'application/json');

        const response = await fetch(`${this.basePath}/voice/speech`, {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify({ text }),
            signal,
        });

        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            readEnvelopeData(payload, response.status);
            throw new AiApiError('تولید گفتار انجام نشد.', response.status);
        }

        return response.blob();
    }

    storeVoiceMessageAudio(
        conversationId: string,
        messageId: string,
        audio: Blob,
    ): Promise<{ message_id: string; audio_available: boolean }> {
        const form = new FormData();
        form.append('audio', audio, 'assistant-response.wav');

        return this.request(
            `/conversations/${encodeURIComponent(conversationId)}/messages/${encodeURIComponent(messageId)}/voice-audio`,
            {
                method: 'POST',
                body: form,
            },
        );
    }

    async getVoiceMessageAudio(
        conversationId: string,
        messageId: string,
        signal?: AbortSignal,
    ): Promise<Blob> {
        const headers = csrfHeaders();
        headers.set('Accept', 'audio/wav');

        let response: Response;
        try {
            response = await fetch(
                `${this.basePath}/conversations/${encodeURIComponent(conversationId)}/messages/${encodeURIComponent(messageId)}/voice-audio`,
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers,
                    signal,
                },
            );
        } catch (reason) {
            if (
                reason instanceof DOMException &&
                reason.name === 'AbortError'
            ) {
                throw reason;
            }
            throw new AiApiError(
                'به فایل صوتی ذخیره‌شده دسترسی برقرار نشد.',
                0,
                'network_unavailable',
            );
        }

        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            readEnvelopeData(payload, response.status);
            throw new AiApiError(
                'پخش صدای ذخیره‌شده انجام نشد.',
                response.status,
            );
        }

        const audio = await response.blob();
        if (
            audio.size === 0 ||
            !audio.type.toLowerCase().includes('audio/wav')
        ) {
            throw new AiApiError(
                'فایل صوتی ذخیره‌شده معتبر نیست.',
                response.status,
                'invalid_voice_audio',
            );
        }

        return audio;
    }

    approveAction<T = unknown>(id: string, snapshotHash: string): Promise<T> {
        this.assertSnapshotHash(snapshotHash);

        return this.request<T>(`/actions/${encodeURIComponent(id)}/approve`, {
            method: 'POST',
            body: JSON.stringify({ snapshot_hash: snapshotHash }),
        });
    }

    executeAction<T = unknown>(id: string, snapshotHash: string): Promise<T> {
        this.assertSnapshotHash(snapshotHash);

        return this.request<T>(`/actions/${encodeURIComponent(id)}/execute`, {
            method: 'POST',
            body: JSON.stringify({ snapshot_hash: snapshotHash }),
        });
    }

    getAction<T = unknown>(id: string): Promise<T> {
        return this.request<T>(`/actions/${encodeURIComponent(id)}`);
    }

    getWorkflow<T = unknown>(id: string): Promise<T> {
        return this.request<T>(`/workflows/${encodeURIComponent(id)}`);
    }

    approveWorkflowStep<T = unknown>(
        workflowId: string,
        stepId: string,
        snapshotHash: string,
    ): Promise<T> {
        this.assertSnapshotHash(snapshotHash);

        return this.request<T>(
            `/workflows/${encodeURIComponent(workflowId)}/steps/${encodeURIComponent(stepId)}/approve`,
            {
                method: 'POST',
                body: JSON.stringify({ snapshot_hash: snapshotHash }),
            },
        );
    }

    executeWorkflowStep<T = unknown>(
        workflowId: string,
        stepId: string,
    ): Promise<T> {
        return this.request<T>(
            `/workflows/${encodeURIComponent(workflowId)}/steps/${encodeURIComponent(stepId)}/execute`,
            { method: 'POST', body: JSON.stringify({}) },
        );
    }

    cancelWorkflow<T = unknown>(workflowId: string): Promise<T> {
        return this.request<T>(
            `/workflows/${encodeURIComponent(workflowId)}/cancel`,
            { method: 'POST', body: JSON.stringify({}) },
        );
    }

    private assertSnapshotHash(snapshotHash: string): void {
        if (!/^[a-f0-9]{64}$/.test(snapshotHash)) {
            throw new AiApiError(
                'نسخه پیش‌نمایش برای تأیید معتبر نیست؛ پیش‌نمایش تازه دریافت کنید.',
                0,
                'invalid_snapshot_hash',
            );
        }
    }

    updateFormDraft<T = unknown>(
        id: string,
        fields: Record<string, string | number | boolean | null>,
    ): Promise<T> {
        return this.request<T>(`/form-drafts/${encodeURIComponent(id)}`, {
            method: 'PATCH',
            body: JSON.stringify({ fields }),
        });
    }

    previewFormDraft<T = unknown>(id: string): Promise<T> {
        return this.request<T>(
            `/form-drafts/${encodeURIComponent(id)}/preview`,
            { method: 'POST', body: JSON.stringify({}) },
        );
    }
}

export const aiClient = new AiClient();
