import { useCallback, useEffect, useRef, useState } from 'react';

import { aiClient } from '@/lib/ai/client';

export type PushToTalkStatus =
    | 'idle'
    | 'requesting'
    | 'recording'
    | 'transcribing'
    | 'error';

const messages = {
    unsupported: 'ضبط صدا در این مرورگر پشتیبانی نمی‌شود.',
    denied: 'اجازه میکروفون داده نشد. تنظیمات مرورگر را بررسی کنید.',
    empty: 'صدایی دریافت نشد؛ دوباره تلاش کنید.',
    failed: 'تبدیل صدای محلی انجام نشد.',
};

export function usePushToTalk(onTranscript: (transcript: string) => void) {
    const [status, setStatus] = useState<PushToTalkStatus>('idle');
    const [error, setError] = useState<string | null>(null);
    const statusRef = useRef<PushToTalkStatus>('idle');
    const onTranscriptRef = useRef(onTranscript);
    const streamRef = useRef<MediaStream | null>(null);
    const recorderRef = useRef<MediaRecorder | null>(null);
    const transcriptionControllerRef = useRef<AbortController | null>(null);
    const chunksRef = useRef<Blob[]>([]);
    const releaseRequestedRef = useRef(false);
    const cancelRequestedRef = useRef(false);

    useEffect(() => {
        onTranscriptRef.current = onTranscript;
    }, [onTranscript]);

    const updateStatus = useCallback((next: PushToTalkStatus) => {
        statusRef.current = next;
        setStatus(next);
    }, []);

    const releaseMedia = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        recorderRef.current = null;
    }, []);

    const stopRecording = useCallback(() => {
        if (statusRef.current === 'requesting') {
            releaseRequestedRef.current = true;
            return;
        }

        const recorder = recorderRef.current;
        if (recorder?.state === 'recording') {
            recorder.stop();
        }
    }, []);

    const cancelRecording = useCallback(() => {
        cancelRequestedRef.current = true;
        chunksRef.current = [];

        if (statusRef.current === 'transcribing') {
            transcriptionControllerRef.current?.abort();
            transcriptionControllerRef.current = null;
            updateStatus('idle');
            return;
        }

        if (statusRef.current === 'requesting') {
            // Keep the pending permission request locked until getUserMedia settles.
            releaseRequestedRef.current = true;
            return;
        }

        const recorder = recorderRef.current;
        if (recorder?.state === 'recording') {
            recorder.stop();
        } else {
            releaseMedia();
            updateStatus('idle');
        }
    }, [releaseMedia, updateStatus]);

    const startRecording = useCallback(async () => {
        if (
            statusRef.current === 'requesting' ||
            statusRef.current === 'recording' ||
            statusRef.current === 'transcribing'
        ) {
            return;
        }

        setError(null);
        releaseRequestedRef.current = false;
        cancelRequestedRef.current = false;

        if (
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices?.getUserMedia ||
            typeof MediaRecorder === 'undefined'
        ) {
            setError(messages.unsupported);
            updateStatus('error');
            return;
        }

        updateStatus('requesting');

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: true,
            });
            streamRef.current = stream;

            if (releaseRequestedRef.current || cancelRequestedRef.current) {
                releaseMedia();
                updateStatus('idle');
                return;
            }

            const mimeType = [
                'audio/webm;codecs=opus',
                'audio/webm',
                'audio/ogg;codecs=opus',
            ].find((candidate) => MediaRecorder.isTypeSupported(candidate));

            const recorder = mimeType
                ? new MediaRecorder(stream, { mimeType })
                : new MediaRecorder(stream);

            recorderRef.current = recorder;
            chunksRef.current = [];

            recorder.ondataavailable = (event) => {
                if (event.data.size > 0) {
                    chunksRef.current.push(event.data);
                }
            };

            recorder.onerror = () => {
                cancelRequestedRef.current = true;
                releaseMedia();
                updateStatus('error');
                setError(messages.failed);
            };

            recorder.onstop = () => {
                const blob = new Blob(chunksRef.current, {
                    type: recorder.mimeType || 'audio/webm',
                });
                chunksRef.current = [];
                releaseMedia();

                if (cancelRequestedRef.current) {
                    updateStatus('idle');
                    return;
                }

                if (blob.size === 0) {
                    setError(messages.empty);
                    updateStatus('error');
                    return;
                }

                updateStatus('transcribing');
                const controller = new AbortController();
                transcriptionControllerRef.current = controller;

                void aiClient
                    .transcribeAudio(blob, controller.signal)
                    .then(({ transcript }) => {
                        if (
                            controller.signal.aborted ||
                            cancelRequestedRef.current
                        ) {
                            updateStatus('idle');
                            return;
                        }

                        const cleanTranscript = transcript.trim();
                        if (!cleanTranscript) {
                            setError(messages.empty);
                            updateStatus('error');
                            return;
                        }

                        onTranscriptRef.current(cleanTranscript);
                        updateStatus('idle');
                    })
                    .catch((reason: unknown) => {
                        if (
                            controller.signal.aborted ||
                            (reason instanceof DOMException &&
                                reason.name === 'AbortError')
                        ) {
                            updateStatus('idle');
                            return;
                        }

                        setError(
                            reason instanceof Error
                                ? reason.message
                                : messages.failed,
                        );
                        updateStatus('error');
                    })
                    .finally(() => {
                        if (transcriptionControllerRef.current === controller) {
                            transcriptionControllerRef.current = null;
                        }
                    });
            };

            recorder.start(250);
            updateStatus('recording');

            if (releaseRequestedRef.current) {
                recorder.stop();
            }
        } catch (reason) {
            releaseMedia();

            if (releaseRequestedRef.current || cancelRequestedRef.current) {
                updateStatus('idle');
                return;
            }

            updateStatus('error');
            setError(
                reason instanceof DOMException &&
                    (reason.name === 'NotAllowedError' ||
                        reason.name === 'PermissionDeniedError')
                    ? messages.denied
                    : messages.failed,
            );
        }
    }, [releaseMedia, updateStatus]);

    useEffect(
        () => () => {
            cancelRequestedRef.current = true;
            releaseRequestedRef.current = true;
            transcriptionControllerRef.current?.abort();

            const recorder = recorderRef.current;
            if (recorder?.state === 'recording') {
                recorder.stop();
            } else {
                releaseMedia();
            }
        },
        [releaseMedia],
    );

    return {
        status,
        error,
        startRecording,
        stopRecording,
        cancelRecording,
    };
}
