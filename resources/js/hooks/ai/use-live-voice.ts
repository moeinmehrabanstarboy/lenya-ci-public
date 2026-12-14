import { useCallback, useEffect, useRef, useState } from 'react';

import { aiClient } from '@/lib/ai/client';

export type LiveVoiceStatus =
    | 'idle'
    | 'requesting'
    | 'connecting'
    | 'listening'
    | 'recording'
    | 'transcribing'
    | 'reviewing'
    | 'thinking'
    | 'speaking'
    | 'error';

type SubmitVoiceMessage = (
    content: string,
    onDelta?: (delta: string) => void,
) => Promise<string | null>;

type TtsRequest = {
    id: string;
    hasAudio: boolean;
    serverDone: boolean;
    audioFinished: boolean;
};

const TTS_CHUNK_CHARACTERS = 1000;
const TTS_SESSION_CHARACTERS = 12000;
const SOCKET_BUFFER_LIMIT = 64 * 1024;

const messages = {
    unsupported: 'مکالمه صوتی زنده در این مرورگر پشتیبانی نمی‌شود.',
    denied: 'اجازه میکروفون داده نشد. تنظیمات مرورگر را بررسی کنید.',
    connecting: 'اتصال امن صوتی برقرار نشد. سرویس محلی را بررسی کنید.',
    empty: 'گفتاری شناسایی نشد؛ دوباره صحبت کنید.',
    responseFailed: 'پاسخ دستیار دریافت نشد. دوباره صحبت کنید.',
    audioLimit: 'محدودیت صوت این جلسه تکمیل شد؛ متن گفتگو همچنان در دسترس است.',
    playbackFailed: 'پخش صدای پاسخ انجام نشد. خروجی صوت مرورگر را بررسی کنید.',
    streamFailed: 'ارتباط صوتی زنده قطع شد. جلسه را دوباره شروع کنید.',
};

function newRequestId(): string {
    return crypto.randomUUID();
}

function validateWebSocketUrl(value: string): string {
    const url = new URL(value, window.location.href);

    if (
        !['ws:', 'wss:'].includes(url.protocol) ||
        url.username ||
        url.password ||
        url.search ||
        url.hash ||
        url.pathname !== '/live'
    ) {
        throw new Error(messages.connecting);
    }

    if (window.location.protocol === 'https:' && url.protocol !== 'wss:') {
        throw new Error(messages.connecting);
    }

    return url.toString();
}

function splitReadyText(value: string, force: boolean): [string, string] {
    const punctuation = /[.!?؟؛。]\s*/u.exec(value);
    if (punctuation && punctuation.index !== undefined) {
        const end = punctuation.index + punctuation[0].length;
        return [value.slice(0, end).trim(), value.slice(end)];
    }

    if (value.length > TTS_CHUNK_CHARACTERS) {
        const splitAt = value.lastIndexOf(' ', TTS_CHUNK_CHARACTERS);
        const end =
            splitAt > TTS_CHUNK_CHARACTERS / 2 ? splitAt : TTS_CHUNK_CHARACTERS;
        return [value.slice(0, end).trim(), value.slice(end)];
    }

    return force ? [value.trim(), ''] : ['', value];
}

export function useLiveVoice(
    onSubmit: SubmitVoiceMessage,
    onStop: () => void,
    autoSubmitTranscripts = false,
) {
    const [status, setStatus] = useState<LiveVoiceStatus>('idle');
    const [error, setError] = useState<string | null>(null);
    const [active, setActive] = useState(false);
    const [partialTranscript, setPartialTranscript] = useState('');
    const [pendingTranscript, setPendingTranscript] = useState('');
    const [audioLevel, setAudioLevel] = useState(0);

    const statusRef = useRef<LiveVoiceStatus>('idle');
    const onSubmitRef = useRef(onSubmit);
    const onStopRef = useRef(onStop);
    const activeRef = useRef(false);
    const generationRef = useRef(0);
    const turnRef = useRef(0);
    const turnActiveRef = useRef(false);
    const chatFinishedRef = useRef(false);
    const deltaCharactersRef = useRef(0);
    const sessionTtsCharactersRef = useRef(0);
    const latestUtteranceIdRef = useRef<string | null>(null);
    const handledUtteranceIdsRef = useRef<Set<string>>(new Set());
    const seenUtteranceIdsRef = useRef<Set<string>>(new Set());
    const pendingTranscriptRef = useRef('');
    // Track-level mute is the privacy boundary; this ref gates PCM transport.
    const captureEnabledRef = useRef(false);
    const finishRequestedRef = useRef(false);

    const socketRef = useRef<WebSocket | null>(null);
    const heartbeatRef = useRef<number | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const audioContextRef = useRef<AudioContext | null>(null);
    const sourceRef = useRef<MediaStreamAudioSourceNode | null>(null);
    const workletRef = useRef<AudioWorkletNode | null>(null);
    const audioRef = useRef<HTMLAudioElement | null>(null);
    const audioUrlRef = useRef<string | null>(null);
    const outputSourceRef = useRef<MediaElementAudioSourceNode | null>(null);
    const outputAnalyserRef = useRef<AnalyserNode | null>(null);
    const outputFrameRef = useRef<number | null>(null);
    const lastAudioLevelRef = useRef(0);
    const ttsQueueRef = useRef<string[]>([]);
    const pendingTtsTextRef = useRef('');
    const currentTtsRef = useRef<TtsRequest | null>(null);
    const intentionalCloseRef = useRef(false);
    const readyResolveRef = useRef<(() => void) | null>(null);
    const readyRejectRef = useRef<((reason: Error) => void) | null>(null);

    useEffect(() => {
        onSubmitRef.current = onSubmit;
    }, [onSubmit]);

    useEffect(() => {
        onStopRef.current = onStop;
    }, [onStop]);

    const updateStatus = useCallback((next: LiveVoiceStatus) => {
        statusRef.current = next;
        setStatus(next);
    }, []);

    const updatePendingTranscript = useCallback((next: string) => {
        pendingTranscriptRef.current = next;
        setPendingTranscript(next);
    }, []);

    const appendPendingTranscript = useCallback(
        (addition: string) => {
            const clean = addition.trim();
            if (!clean) {
                return;
            }

            const current = pendingTranscriptRef.current.trim();
            updatePendingTranscript(current ? current + ' ' + clean : clean);
        },
        [updatePendingTranscript],
    );

    const clearHeartbeat = useCallback(() => {
        if (heartbeatRef.current !== null) {
            if (typeof window !== 'undefined') {
                window.clearInterval(heartbeatRef.current);
            }
            heartbeatRef.current = null;
        }
    }, []);

    const releasePlayback = useCallback(() => {
        const audio = audioRef.current;
        audioRef.current = null;

        if (audio) {
            audio.onended = null;
            audio.onerror = null;
            audio.onplay = null;
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
        }

        if (outputFrameRef.current !== null && typeof window !== 'undefined') {
            window.cancelAnimationFrame(outputFrameRef.current);
            outputFrameRef.current = null;
        }

        try {
            outputSourceRef.current?.disconnect();
        } catch {
            // Continue releasing output audio if the source is already disconnected.
        }
        outputSourceRef.current = null;

        try {
            outputAnalyserRef.current?.disconnect();
        } catch {
            // Continue releasing output analysis if the analyser is disconnected.
        }
        outputAnalyserRef.current = null;
        lastAudioLevelRef.current = 0;
        setAudioLevel(0);

        const url = audioUrlRef.current;
        audioUrlRef.current = null;
        if (url) {
            URL.revokeObjectURL(url);
        }
    }, []);

    const releaseMedia = useCallback(() => {
        try {
            sourceRef.current?.disconnect();
        } catch {
            // Continue releasing media if the source is already disconnected.
        }
        sourceRef.current = null;

        if (workletRef.current) {
            workletRef.current.port.onmessage = null;
            try {
                workletRef.current.disconnect();
            } catch {
                // Continue cleanup when the worklet is already disconnected.
            }
        }
        workletRef.current = null;

        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;

        const context = audioContextRef.current;
        audioContextRef.current = null;
        if (context && context.state !== 'closed') {
            void context.close().catch(() => undefined);
        }
    }, []);

    const finalizeTurn = useCallback(() => {
        if (
            !turnActiveRef.current ||
            !chatFinishedRef.current ||
            ttsQueueRef.current.length > 0 ||
            currentTtsRef.current !== null
        ) {
            return;
        }

        turnActiveRef.current = false;
        pendingTtsTextRef.current = '';
        if (activeRef.current) {
            updateStatus('listening');
        }
    }, [updateStatus]);

    const pumpTts = useCallback(() => {
        if (!activeRef.current) {
            return;
        }

        const socket = socketRef.current;
        if (
            !socket ||
            socket.readyState !== WebSocket.OPEN ||
            currentTtsRef.current
        ) {
            return;
        }

        const text = ttsQueueRef.current.shift();
        if (!text) {
            finalizeTurn();
            return;
        }

        const requestId = newRequestId();
        currentTtsRef.current = {
            id: requestId,
            hasAudio: false,
            serverDone: false,
            audioFinished: false,
        };

        try {
            socket.send(
                JSON.stringify({
                    type: 'tts.synthesize',
                    request_id: requestId,
                    text,
                }),
            );
        } catch {
            currentTtsRef.current = null;
            setError(messages.streamFailed);
            finalizeTurn();
        }
    }, [finalizeTurn]);

    const maybeFinishTtsRequest = useCallback(() => {
        const request = currentTtsRef.current;
        if (!request || !request.serverDone || !request.audioFinished) {
            return;
        }

        currentTtsRef.current = null;
        pumpTts();
    }, [pumpTts]);

    const clearTts = useCallback(() => {
        const socket = socketRef.current;
        const request = currentTtsRef.current;

        if (socket?.readyState === WebSocket.OPEN && request) {
            try {
                socket.send(
                    JSON.stringify({
                        type: 'tts.cancel',
                        request_id: request.id,
                    }),
                );
            } catch {
                // The socket may be closing while the user interrupts playback.
            }
        }

        currentTtsRef.current = null;
        ttsQueueRef.current = [];
        pendingTtsTextRef.current = '';
        releasePlayback();
    }, [releasePlayback]);

    const queueTtsText = useCallback(
        (text: string) => {
            const clean = text.trim();
            if (!clean || !activeRef.current) {
                return;
            }

            if (
                sessionTtsCharactersRef.current + clean.length >
                TTS_SESSION_CHARACTERS
            ) {
                setError(messages.audioLimit);
                chatFinishedRef.current = true;
                ttsQueueRef.current = [];
                pendingTtsTextRef.current = '';
                finalizeTurn();
                return;
            }

            sessionTtsCharactersRef.current += clean.length;
            ttsQueueRef.current.push(clean);
            pumpTts();
        },
        [finalizeTurn, pumpTts],
    );

    const flushPendingTtsText = useCallback(
        (force: boolean) => {
            let pending = pendingTtsTextRef.current;

            while (pending.trim()) {
                const [chunk, remainder] = splitReadyText(pending, force);
                if (!chunk) {
                    break;
                }
                queueTtsText(chunk);
                pending = remainder;
            }

            pendingTtsTextRef.current = pending;
        },
        [queueTtsText],
    );

    const interruptTurn = useCallback(() => {
        if (!turnActiveRef.current) {
            return;
        }

        turnRef.current += 1;
        turnActiveRef.current = false;
        chatFinishedRef.current = false;
        onStopRef.current();
        clearTts();
        updateStatus('recording');
    }, [clearTts, updateStatus]);

    const failSession = useCallback(
        (message: string) => {
            if (!activeRef.current) {
                setError(message);
                updateStatus('error');
                return;
            }

            const socket = socketRef.current;
            activeRef.current = false;
            setActive(false);
            generationRef.current += 1;
            turnRef.current += 1;
            captureEnabledRef.current = false;
            finishRequestedRef.current = false;

            if (turnActiveRef.current) {
                onStopRef.current();
            }

            turnActiveRef.current = false;
            chatFinishedRef.current = false;
            intentionalCloseRef.current = true;
            socketRef.current = null;
            clearHeartbeat();

            clearTts();
            try {
                if (socket?.readyState === WebSocket.OPEN) {
                    socket.send(JSON.stringify({ type: 'session.stop' }));
                }
                socket?.close(1000, 'voice session stopped');
            } catch {
                // Release media even if the socket has already closed.
            }

            releaseMedia();
            setPartialTranscript('');
            updatePendingTranscript('');
            latestUtteranceIdRef.current = null;
            handledUtteranceIdsRef.current.clear();
            seenUtteranceIdsRef.current.clear();
            setError(message);
            updateStatus('error');
        },
        [
            clearHeartbeat,
            clearTts,
            releaseMedia,
            updatePendingTranscript,
            updateStatus,
        ],
    );

    const finishTtsRequest = useCallback(
        (requestId: string, failed = false) => {
            const request = currentTtsRef.current;
            if (!request || request.id !== requestId) {
                return;
            }

            if (failed) {
                setError(messages.playbackFailed);
                releasePlayback();
                request.audioFinished = true;
            }

            request.serverDone = true;
            if (!request.hasAudio) {
                request.audioFinished = true;
            }

            maybeFinishTtsRequest();
        },
        [maybeFinishTtsRequest, releasePlayback],
    );

    const handleBinaryAudio = useCallback(
        (data: ArrayBuffer) => {
            if (!activeRef.current) {
                return;
            }

            const request = currentTtsRef.current;
            if (!request || !request.hasAudio || audioRef.current) {
                return;
            }

            const blob = new Blob([data], { type: 'audio/wav' });
            if (blob.size < 44) {
                finishTtsRequest(request.id, true);
                return;
            }

            const url = URL.createObjectURL(blob);
            audioUrlRef.current = url;
            const audio = new Audio(url);
            audio.preload = 'auto';
            audioRef.current = audio;
            updateStatus('speaking');

            audio.onplay = () => {
                const context = audioContextRef.current;
                if (
                    !context ||
                    context.state === 'closed' ||
                    audioRef.current !== audio ||
                    outputSourceRef.current
                ) {
                    return;
                }

                try {
                    const analyser = context.createAnalyser();
                    analyser.fftSize = 256;
                    analyser.smoothingTimeConstant = 0.78;
                    const source = context.createMediaElementSource(audio);
                    source.connect(analyser);
                    analyser.connect(context.destination);

                    outputSourceRef.current = source;
                    outputAnalyserRef.current = analyser;

                    const samples = new Uint8Array(analyser.fftSize);
                    const sampleOutputLevel = () => {
                        if (
                            audioRef.current !== audio ||
                            audio.paused ||
                            audio.ended ||
                            outputAnalyserRef.current !== analyser
                        ) {
                            outputFrameRef.current = null;
                            lastAudioLevelRef.current = 0;
                            setAudioLevel(0);
                            return;
                        }

                        analyser.getByteTimeDomainData(samples);
                        let energy = 0;
                        for (const sample of samples) {
                            const normalized = (sample - 128) / 128;
                            energy += normalized * normalized;
                        }

                        const rms = Math.sqrt(energy / samples.length);
                        const nextLevel = Math.min(
                            1,
                            Math.max(0, (rms - 0.012) * 11),
                        );

                        if (
                            Math.abs(nextLevel - lastAudioLevelRef.current) >=
                            0.035
                        ) {
                            lastAudioLevelRef.current = nextLevel;
                            setAudioLevel(nextLevel);
                        }

                        outputFrameRef.current =
                            window.requestAnimationFrame(sampleOutputLevel);
                    };

                    void context.resume().then(() => {
                        if (
                            audioRef.current === audio &&
                            !audio.paused &&
                            outputAnalyserRef.current === analyser
                        ) {
                            outputFrameRef.current =
                                window.requestAnimationFrame(sampleOutputLevel);
                        }
                    });
                } catch {
                    lastAudioLevelRef.current = 0;
                    setAudioLevel(0);
                }
            };

            audio.onended = () => {
                if (audioRef.current !== audio) {
                    return;
                }

                releasePlayback();
                const current = currentTtsRef.current;
                if (current?.id === request.id) {
                    current.audioFinished = true;
                    maybeFinishTtsRequest();
                }
            };

            audio.onerror = () => finishTtsRequest(request.id, true);
            void audio.play().catch(() => finishTtsRequest(request.id, true));
        },
        [
            finishTtsRequest,
            maybeFinishTtsRequest,
            releasePlayback,
            updateStatus,
        ],
    );

    const startTurn = useCallback(
        (transcript: string) => {
            if (!activeRef.current || turnActiveRef.current) {
                return;
            }

            const cleanTranscript = transcript.trim();
            if (!cleanTranscript) {
                return;
            }

            const turnId = ++turnRef.current;
            turnActiveRef.current = true;
            chatFinishedRef.current = false;
            deltaCharactersRef.current = 0;
            pendingTtsTextRef.current = '';
            ttsQueueRef.current = [];
            updateStatus('thinking');

            const onDelta = (delta: string) => {
                if (
                    !activeRef.current ||
                    turnRef.current !== turnId ||
                    !turnActiveRef.current ||
                    !delta
                ) {
                    return;
                }

                deltaCharactersRef.current += delta.length;
                pendingTtsTextRef.current += delta;
                flushPendingTtsText(false);
            };
            const submit = () => onSubmitRef.current(cleanTranscript, onDelta);

            void (async () => {
                try {
                    const answer = await submit();
                    if (
                        !activeRef.current ||
                        turnRef.current !== turnId ||
                        !turnActiveRef.current
                    ) {
                        return;
                    }

                    if (answer === null || answer.trim() === '') {
                        chatFinishedRef.current = true;
                        if (deltaCharactersRef.current === 0) {
                            setError(messages.responseFailed);
                        }
                    } else if (deltaCharactersRef.current === 0) {
                        pendingTtsTextRef.current += answer;
                    }

                    flushPendingTtsText(true);
                    chatFinishedRef.current = true;
                    finalizeTurn();
                } catch (reason) {
                    if (!activeRef.current || turnRef.current !== turnId) {
                        return;
                    }

                    chatFinishedRef.current = true;
                    setError(
                        reason instanceof Error
                            ? reason.message
                            : messages.responseFailed,
                    );
                    clearTts();
                    finalizeTurn();
                }
            })();
        },
        [clearTts, finalizeTurn, flushPendingTtsText, updateStatus],
    );

    const stopResponse = useCallback(() => {
        if (!turnActiveRef.current) {
            return;
        }

        turnRef.current += 1;
        turnActiveRef.current = false;
        chatFinishedRef.current = false;
        onStopRef.current();
        clearTts();
        updateStatus('listening');
    }, [clearTts, updateStatus]);

    const startSpeaking = useCallback(() => {
        if (!activeRef.current || captureEnabledRef.current) {
            return;
        }

        if (turnActiveRef.current) {
            interruptTurn();
        }

        finishRequestedRef.current = false;
        streamRef.current?.getAudioTracks().forEach((track) => {
            track.enabled = true;
        });
        captureEnabledRef.current = true;
        latestUtteranceIdRef.current = null;
        setPartialTranscript('');
        setError(null);
        updateStatus('recording');
    }, [interruptTurn, updateStatus]);

    const finishSpeaking = useCallback(() => {
        if (!activeRef.current || !captureEnabledRef.current) {
            return;
        }

        captureEnabledRef.current = false;
        streamRef.current?.getAudioTracks().forEach((track) => {
            track.enabled = false;
        });
        finishRequestedRef.current = true;
        updateStatus('transcribing');

        const socket = socketRef.current;
        if (!socket || socket.readyState !== WebSocket.OPEN) {
            failSession(messages.streamFailed);
            return;
        }

        try {
            socket.send(JSON.stringify({ type: 'utterance.finish' }));
        } catch {
            failSession(messages.streamFailed);
        }
    }, [failSession, updateStatus]);

    const submitPendingTranscript = useCallback(() => {
        const transcript = pendingTranscriptRef.current.trim();
        if (!activeRef.current || !transcript || turnActiveRef.current) {
            return;
        }

        updatePendingTranscript('');
        setPartialTranscript('');
        startTurn(transcript);
    }, [startTurn, updatePendingTranscript]);

    const discardPendingTranscript = useCallback(() => {
        updatePendingTranscript('');
        setPartialTranscript('');
        setError(null);
        if (activeRef.current && !turnActiveRef.current) {
            updateStatus('listening');
        }
    }, [updatePendingTranscript, updateStatus]);

    const handleSocketMessage = useCallback(
        (event: MessageEvent) => {
            if (event.data instanceof ArrayBuffer) {
                handleBinaryAudio(event.data);
                return;
            }

            if (event.data instanceof Blob) {
                void event.data.arrayBuffer().then(handleBinaryAudio);
                return;
            }

            if (typeof event.data !== 'string') {
                return;
            }

            let payload: Record<string, unknown>;
            try {
                const parsed: unknown = JSON.parse(event.data);
                if (
                    typeof parsed !== 'object' ||
                    parsed === null ||
                    Array.isArray(parsed)
                ) {
                    return;
                }
                payload = parsed as Record<string, unknown>;
            } catch {
                return;
            }

            const type = payload.type;
            const utteranceId =
                typeof payload.utterance_id === 'string'
                    ? payload.utterance_id
                    : null;

            if (type === 'pong') {
                return;
            }

            if (type === 'session.ready') {
                readyResolveRef.current?.();
                readyResolveRef.current = null;
                readyRejectRef.current = null;
                updateStatus('listening');
                return;
            }

            if (type === 'speech.started') {
                if (utteranceId) {
                    latestUtteranceIdRef.current = utteranceId;
                    seenUtteranceIdsRef.current.add(utteranceId);
                }
                setPartialTranscript('');
                if (turnActiveRef.current) {
                    interruptTurn();
                } else {
                    updateStatus('recording');
                }
                return;
            }

            if (type === 'transcript.partial') {
                if (
                    utteranceId &&
                    utteranceId === latestUtteranceIdRef.current &&
                    typeof payload.text === 'string'
                ) {
                    setPartialTranscript(payload.text);
                    if (!turnActiveRef.current) {
                        updateStatus('recording');
                    }
                }
                return;
            }

            if (type === 'transcript.final') {
                if (
                    !utteranceId ||
                    !seenUtteranceIdsRef.current.has(utteranceId) ||
                    handledUtteranceIdsRef.current.has(utteranceId)
                ) {
                    return;
                }

                handledUtteranceIdsRef.current.add(utteranceId);
                if (handledUtteranceIdsRef.current.size > 64) {
                    const first = handledUtteranceIdsRef.current
                        .values()
                        .next().value;
                    if (first) {
                        handledUtteranceIdsRef.current.delete(first);
                    }
                }

                if (latestUtteranceIdRef.current === utteranceId) {
                    latestUtteranceIdRef.current = null;
                    setPartialTranscript('');
                }

                if (typeof payload.text === 'string') {
                    appendPendingTranscript(payload.text);
                }

                if (captureEnabledRef.current) {
                    updateStatus('recording');
                } else if (finishRequestedRef.current) {
                    updateStatus('transcribing');
                }
                return;
            }

            if (type === 'utterance.finished') {
                finishRequestedRef.current = false;
                latestUtteranceIdRef.current = null;
                setPartialTranscript('');

                if (pendingTranscriptRef.current.trim()) {
                    setError(null);
                    if (autoSubmitTranscripts) {
                        submitPendingTranscript();
                    } else {
                        updateStatus('reviewing');
                    }
                } else {
                    setError(messages.empty);
                    updateStatus('listening');
                }
                return;
            }

            if (type === 'transcript.empty') {
                if (
                    !utteranceId ||
                    utteranceId === latestUtteranceIdRef.current
                ) {
                    latestUtteranceIdRef.current = null;
                    setPartialTranscript('');
                    if (
                        !finishRequestedRef.current &&
                        !captureEnabledRef.current &&
                        !turnActiveRef.current
                    ) {
                        updateStatus('listening');
                    }
                }
                return;
            }

            if (type === 'tts.audio') {
                const request = currentTtsRef.current;
                if (
                    request &&
                    request.id === payload.request_id &&
                    payload.mime_type === 'audio/wav'
                ) {
                    request.hasAudio = true;
                }
                return;
            }

            if (type === 'tts.done') {
                if (typeof payload.request_id === 'string') {
                    finishTtsRequest(payload.request_id);
                }
                return;
            }

            if (type === 'voice.error') {
                const code =
                    typeof payload.code === 'string' ? payload.code : '';
                const requestId =
                    typeof payload.request_id === 'string'
                        ? payload.request_id
                        : null;

                if (requestId && currentTtsRef.current?.id === requestId) {
                    finishTtsRequest(requestId, true);
                } else if (code === 'asr_queue_full') {
                    setError(
                        'صف تبدیل گفتار شلوغ است؛ پس از مکث دوباره صحبت کنید.',
                    );
                } else if (code === 'idle_timeout') {
                    failSession(messages.streamFailed);
                } else if (code === 'tts_session_limit') {
                    setError(messages.audioLimit);
                    chatFinishedRef.current = true;
                    ttsQueueRef.current = [];
                    finalizeTurn();
                } else {
                    setError('سرویس صوتی محلی نتوانست این بخش را پردازش کند.');
                }
                return;
            }

            if (type === 'session.expiring') {
                failSession(
                    'زمان مجاز مکالمه صوتی پایان یافت؛ جلسه را دوباره شروع کنید.',
                );
            }
        },
        [
            appendPendingTranscript,
            autoSubmitTranscripts,
            failSession,
            finalizeTurn,
            finishTtsRequest,
            handleBinaryAudio,
            interruptTurn,
            updateStatus,
            submitPendingTranscript,
        ],
    );

    const stopSession = useCallback(() => {
        if (!activeRef.current) {
            return;
        }

        activeRef.current = false;
        setActive(false);
        generationRef.current += 1;
        turnRef.current += 1;
        captureEnabledRef.current = false;
        finishRequestedRef.current = false;

        if (turnActiveRef.current) {
            onStopRef.current();
        }
        turnActiveRef.current = false;
        chatFinishedRef.current = false;

        const socket = socketRef.current;
        socketRef.current = null;
        intentionalCloseRef.current = true;
        clearHeartbeat();

        clearTts();
        try {
            if (socket?.readyState === WebSocket.OPEN) {
                socket.send(JSON.stringify({ type: 'session.stop' }));
            }
            socket?.close(1000, 'voice session stopped');
        } catch {
            // Local media must still be released after a socket close error.
        }

        readyResolveRef.current = null;
        readyRejectRef.current = null;
        releaseMedia();
        latestUtteranceIdRef.current = null;
        handledUtteranceIdsRef.current.clear();
        seenUtteranceIdsRef.current.clear();
        setPartialTranscript('');
        updatePendingTranscript('');
        setError(null);
        updateStatus('idle');
    }, [
        clearHeartbeat,
        clearTts,
        releaseMedia,
        updatePendingTranscript,
        updateStatus,
    ]);

    const startSession = useCallback(async () => {
        if (activeRef.current) {
            return;
        }

        if (
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices?.getUserMedia ||
            typeof window === 'undefined' ||
            typeof window.AudioContext === 'undefined' ||
            typeof AudioWorkletNode === 'undefined' ||
            typeof WebSocket === 'undefined'
        ) {
            setError(messages.unsupported);
            updateStatus('error');
            return;
        }

        const generation = generationRef.current + 1;
        generationRef.current = generation;
        activeRef.current = true;
        setActive(true);
        captureEnabledRef.current = false;
        finishRequestedRef.current = false;
        setError(null);
        setPartialTranscript('');
        updatePendingTranscript('');
        latestUtteranceIdRef.current = null;
        handledUtteranceIdsRef.current.clear();
        seenUtteranceIdsRef.current.clear();
        intentionalCloseRef.current = false;
        clearHeartbeat();
        sessionTtsCharactersRef.current = 0;
        updateStatus('requesting');

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    channelCount: 1,
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });

            if (!activeRef.current || generation !== generationRef.current) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            streamRef.current = stream;
            stream.getAudioTracks().forEach((track) => {
                track.enabled = false;
            });
            const context = new window.AudioContext();
            audioContextRef.current = context;

            await context.audioWorklet.addModule(
                '/audio/voice-capture-processor.js',
            );

            if (!activeRef.current || generation !== generationRef.current) {
                releaseMedia();
                return;
            }

            const source = context.createMediaStreamSource(stream);
            sourceRef.current = source;
            const worklet = new AudioWorkletNode(
                context,
                'lenya-voice-capture',
                {
                    numberOfInputs: 1,
                    numberOfOutputs: 1,
                    outputChannelCount: [1],
                    processorOptions: {
                        targetSampleRate: 16000,
                        frameSamples: 320,
                    },
                },
            );
            workletRef.current = worklet;
            source.connect(worklet);
            worklet.connect(context.destination);
            worklet.port.onmessage = (event: MessageEvent<ArrayBuffer>) => {
                const socket = socketRef.current;
                if (
                    !activeRef.current ||
                    !captureEnabledRef.current ||
                    !(event.data instanceof ArrayBuffer) ||
                    socket?.readyState !== WebSocket.OPEN ||
                    socket.bufferedAmount > SOCKET_BUFFER_LIMIT
                ) {
                    return;
                }

                try {
                    socket.send(event.data);
                } catch {
                    failSession(messages.streamFailed);
                }
            };

            await context.resume();
            updateStatus('connecting');

            const session = await aiClient.createLiveVoiceSession();
            if (!activeRef.current || generation !== generationRef.current) {
                releaseMedia();
                return;
            }

            if (
                !session.ticket ||
                !session.session_id ||
                session.audio.encoding !== 'pcm_s16le' ||
                session.audio.sample_rate !== 16000 ||
                session.audio.frame_samples !== 320
            ) {
                throw new Error(messages.connecting);
            }

            const socket = new WebSocket(
                validateWebSocketUrl(session.websocket_url),
            );
            socket.binaryType = 'arraybuffer';
            socketRef.current = socket;

            const ready = new Promise<void>((resolve, reject) => {
                readyResolveRef.current = resolve;
                readyRejectRef.current = reject;
            });

            socket.onopen = () => {
                if (
                    !activeRef.current ||
                    generation !== generationRef.current
                ) {
                    socket.close(1000, 'stale voice session');
                    return;
                }

                try {
                    socket.send(
                        JSON.stringify({
                            type: 'auth',
                            ticket: session.ticket,
                        }),
                    );
                } catch {
                    readyRejectRef.current?.(new Error(messages.connecting));
                    return;
                }

                clearHeartbeat();
                heartbeatRef.current = window.setInterval(() => {
                    if (
                        !activeRef.current ||
                        socket.readyState !== WebSocket.OPEN
                    ) {
                        clearHeartbeat();
                        return;
                    }

                    if (socket.bufferedAmount > SOCKET_BUFFER_LIMIT) {
                        return;
                    }

                    try {
                        socket.send(JSON.stringify({ type: 'ping' }));
                    } catch {
                        failSession(messages.streamFailed);
                    }
                }, 15000);
            };

            socket.onmessage = handleSocketMessage;
            socket.onerror = () => {
                readyRejectRef.current?.(new Error(messages.connecting));
            };
            socket.onclose = () => {
                clearHeartbeat();
                readyRejectRef.current?.(new Error(messages.connecting));
                if (
                    activeRef.current &&
                    generation === generationRef.current &&
                    !intentionalCloseRef.current
                ) {
                    failSession(messages.streamFailed);
                }
            };

            let timeoutId = 0;
            try {
                await Promise.race([
                    ready,
                    new Promise<never>((_, reject) => {
                        timeoutId = window.setTimeout(
                            () => reject(new Error(messages.connecting)),
                            12000,
                        );
                    }),
                ]);
            } finally {
                window.clearTimeout(timeoutId);
            }

            if (activeRef.current && generation === generationRef.current) {
                updateStatus('listening');
            }
        } catch (reason) {
            if (!activeRef.current || generation !== generationRef.current) {
                return;
            }

            stopSession();
            setError(
                reason instanceof DOMException &&
                    (reason.name === 'NotAllowedError' ||
                        reason.name === 'PermissionDeniedError')
                    ? messages.denied
                    : reason instanceof Error
                      ? reason.message
                      : messages.connecting,
            );
            updateStatus('error');
        }
    }, [
        clearHeartbeat,
        failSession,
        handleSocketMessage,
        releaseMedia,
        stopSession,
        updatePendingTranscript,
        updateStatus,
    ]);

    useEffect(
        () => () => {
            activeRef.current = false;
            captureEnabledRef.current = false;
            finishRequestedRef.current = false;
            generationRef.current += 1;
            turnRef.current += 1;
            if (turnActiveRef.current) {
                onStopRef.current();
            }
            turnActiveRef.current = false;

            const socket = socketRef.current;
            socketRef.current = null;
            intentionalCloseRef.current = true;
            clearHeartbeat();
            try {
                if (socket?.readyState === WebSocket.OPEN) {
                    socket.send(JSON.stringify({ type: 'session.stop' }));
                }
                socket?.close(1000, 'voice component unmounted');
            } catch {
                // Continue cleanup even when the socket has already closed.
            }

            releasePlayback();
            releaseMedia();
        },
        [clearHeartbeat, releaseMedia, releasePlayback],
    );

    return {
        status,
        error,
        active,
        audioLevel,
        partialTranscript,
        pendingTranscript,
        setPendingTranscript: updatePendingTranscript,
        startSession,
        stopSession,
        startSpeaking,
        finishSpeaking,
        submitPendingTranscript,
        discardPendingTranscript,
        stopResponse,
    };
}
