import { useCallback, useEffect, useRef, useState } from 'react';

import { aiClient } from '@/lib/ai/client';

export type LiveVoiceStatus =
    | 'idle'
    | 'requesting'
    | 'listening'
    | 'recording'
    | 'transcribing'
    | 'thinking'
    | 'speaking'
    | 'error';

const SILENCE_END_MS = 1000;
const MIN_UTTERANCE_MS = 450;
const MAX_UTTERANCE_MS = 15000;
const SPEECH_RMS_THRESHOLD = 0.02;
const BARGE_IN_RMS_THRESHOLD = 0.035;
const BARGE_IN_CONFIRMATION_FRAMES = 10;
const MAX_TTS_CHARACTERS = 6000;

const messages = {
    unsupported: 'مکالمه صوتی در این مرورگر پشتیبانی نمی‌شود.',
    denied: 'اجازه میکروفون داده نشد. تنظیمات مرورگر را بررسی کنید.',
    empty: 'گفتاری شناسایی نشد؛ دوباره صحبت کنید.',
    transcriptionFailed: 'تبدیل گفتار محلی انجام نشد. جلسه فعال می‌ماند.',
    responseFailed: 'پاسخ دستیار دریافت نشد. دوباره صحبت کنید.',
    speechTooLong:
        'پاسخ برای پخش خودکار طولانی است؛ متن کامل در گفتگو باقی مانده است.',
    playbackFailed:
        'پخش خودکار صوت ممکن نشد. برای ادامه، جلسه را متوقف و از کنترل صوت پیام استفاده کنید.',
    recorderFailed: 'ضبط صوت با خطا متوقف شد.',
};

type SubmitVoiceMessage = (content: string) => Promise<string | null>;

export function useLiveVoice(onSubmit: SubmitVoiceMessage, onStop: () => void) {
    const [status, setStatus] = useState<LiveVoiceStatus>('idle');
    const [error, setError] = useState<string | null>(null);
    const statusRef = useRef<LiveVoiceStatus>('idle');
    const onSubmitRef = useRef(onSubmit);
    const onStopRef = useRef(onStop);
    const sessionActiveRef = useRef(false);
    const processingRef = useRef(false);
    const sessionTokenRef = useRef(0);
    const streamRef = useRef<MediaStream | null>(null);
    const audioContextRef = useRef<AudioContext | null>(null);
    const analyserRef = useRef<AnalyserNode | null>(null);
    const recorderRef = useRef<MediaRecorder | null>(null);
    const chunksRef = useRef<Blob[]>([]);
    const frameRef = useRef<number | null>(null);
    const audioRef = useRef<HTMLAudioElement | null>(null);
    const audioUrlRef = useRef<string | null>(null);
    const transcriptionControllerRef = useRef<AbortController | null>(null);
    const speechControllerRef = useRef<AbortController | null>(null);
    const samplesRef = useRef<Float32Array<ArrayBuffer> | null>(null);
    const utteranceStartedAtRef = useRef(0);
    const lastSpeechAtRef = useRef(0);
    const detectorRef = useRef<(() => void) | null>(null);
    const bargeInFramesRef = useRef(0);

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

    const stopFrame = useCallback(() => {
        if (frameRef.current !== null) {
            window.cancelAnimationFrame(frameRef.current);
            frameRef.current = null;
        }
    }, []);

    const releasePlayback = useCallback(() => {
        const audio = audioRef.current;
        audioRef.current = null;

        if (audio) {
            audio.onended = null;
            audio.onerror = null;
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
        }

        const url = audioUrlRef.current;
        audioUrlRef.current = null;

        if (url) {
            URL.revokeObjectURL(url);
        }
    }, []);

    const releaseMedia = useCallback(() => {
        const recorder = recorderRef.current;
        recorderRef.current = null;

        if (recorder?.state === 'recording') {
            recorder.ondataavailable = null;
            recorder.onstop = null;
            recorder.onerror = null;

            try {
                recorder.stop();
            } catch {
                // A recorder that has already stopped needs no further cleanup.
            }
        }

        chunksRef.current = [];
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        analyserRef.current = null;
        samplesRef.current = null;

        const context = audioContextRef.current;
        audioContextRef.current = null;

        if (context && context.state !== 'closed') {
            void context.close().catch(() => undefined);
        }
    }, []);

    const stopSession = useCallback(() => {
        const previousStatus = statusRef.current;
        sessionTokenRef.current += 1;
        sessionActiveRef.current = false;
        processingRef.current = true;
        bargeInFramesRef.current = 0;
        detectorRef.current = null;
        stopFrame();
        transcriptionControllerRef.current?.abort();
        transcriptionControllerRef.current = null;
        speechControllerRef.current?.abort();
        speechControllerRef.current = null;
        releasePlayback();
        releaseMedia();

        if (previousStatus === 'thinking') {
            onStopRef.current();
        }

        chunksRef.current = [];
        processingRef.current = false;
        setError(null);
        updateStatus('idle');
    }, [releaseMedia, releasePlayback, stopFrame, updateStatus]);

    const failSession = useCallback(
        (message: string) => {
            stopSession();
            setError(message);
            updateStatus('error');
        },
        [stopSession, updateStatus],
    );

    const startSession = useCallback(async () => {
        if (sessionActiveRef.current) {
            return;
        }

        setError(null);
        processingRef.current = true;
        bargeInFramesRef.current = 0;
        sessionActiveRef.current = true;
        const token = ++sessionTokenRef.current;
        updateStatus('requesting');

        if (
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices?.getUserMedia ||
            typeof MediaRecorder === 'undefined' ||
            typeof window === 'undefined' ||
            typeof window.AudioContext === 'undefined'
        ) {
            sessionActiveRef.current = false;
            processingRef.current = false;
            updateStatus('error');
            setError(messages.unsupported);
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });

            if (
                !sessionActiveRef.current ||
                token !== sessionTokenRef.current
            ) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            streamRef.current = stream;
            const context = new window.AudioContext();
            audioContextRef.current = context;
            await context.resume();

            if (
                !sessionActiveRef.current ||
                token !== sessionTokenRef.current
            ) {
                stream.getTracks().forEach((track) => track.stop());
                if (context.state !== 'closed') {
                    void context.close().catch(() => undefined);
                }
                return;
            }

            const source = context.createMediaStreamSource(stream);
            const analyser = context.createAnalyser();
            analyser.fftSize = 2048;
            analyser.smoothingTimeConstant = 0.15;
            source.connect(analyser);

            streamRef.current = stream;
            analyserRef.current = analyser;
            samplesRef.current = new Float32Array(
                new ArrayBuffer(
                    analyser.fftSize * Float32Array.BYTES_PER_ELEMENT,
                ),
            );

            const resumeListening = () => {
                if (
                    !sessionActiveRef.current ||
                    token !== sessionTokenRef.current
                ) {
                    return;
                }

                processingRef.current = false;
                bargeInFramesRef.current = 0;
                updateStatus('listening');

                if (frameRef.current === null && detectorRef.current) {
                    frameRef.current = window.requestAnimationFrame(() => {
                        frameRef.current = null;
                        detectorRef.current?.();
                    });
                }
            };

            const processUtterance = async (blob: Blob) => {
                if (
                    !sessionActiveRef.current ||
                    token !== sessionTokenRef.current
                ) {
                    return;
                }

                const controller = new AbortController();
                let speechController: AbortController | null = null;
                transcriptionControllerRef.current = controller;

                try {
                    const result = await aiClient.transcribeAudio(
                        blob,
                        controller.signal,
                    );

                    if (
                        !sessionActiveRef.current ||
                        token !== sessionTokenRef.current ||
                        controller.signal.aborted
                    ) {
                        return;
                    }

                    const transcript = result.transcript.trim();

                    if (!transcript) {
                        setError(messages.empty);
                        resumeListening();
                        return;
                    }

                    updateStatus('thinking');
                    const answer = await onSubmitRef.current(transcript);

                    if (
                        !sessionActiveRef.current ||
                        token !== sessionTokenRef.current
                    ) {
                        return;
                    }

                    if (answer === null || answer.trim() === '') {
                        setError(messages.responseFailed);
                        resumeListening();
                        return;
                    }

                    if (answer.length > MAX_TTS_CHARACTERS) {
                        setError(messages.speechTooLong);
                        resumeListening();
                        return;
                    }

                    speechController = new AbortController();
                    speechControllerRef.current = speechController;
                    const speech = await aiClient.synthesizeSpeech(
                        answer,
                        speechController.signal,
                    );

                    if (
                        !sessionActiveRef.current ||
                        token !== sessionTokenRef.current
                    ) {
                        return;
                    }

                    if (speech.size === 0) {
                        throw new Error('فایل صوتی پاسخ خالی است.');
                    }

                    const url = URL.createObjectURL(speech);
                    audioUrlRef.current = url;
                    const audio = new Audio(url);
                    audio.preload = 'auto';
                    audioRef.current = audio;
                    bargeInFramesRef.current = 0;
                    updateStatus('speaking');

                    if (frameRef.current === null && detectorRef.current) {
                        frameRef.current = window.requestAnimationFrame(() => {
                            frameRef.current = null;
                            detectorRef.current?.();
                        });
                    }

                    const finishPlayback = () => {
                        if (audioRef.current !== audio) {
                            return;
                        }

                        releasePlayback();
                        resumeListening();
                    };

                    audio.onended = finishPlayback;
                    audio.onerror = () => {
                        if (
                            !sessionActiveRef.current ||
                            token !== sessionTokenRef.current
                        ) {
                            return;
                        }

                        setError(messages.playbackFailed);
                        finishPlayback();
                    };

                    try {
                        await audio.play();
                    } catch {
                        if (
                            sessionActiveRef.current &&
                            token === sessionTokenRef.current
                        ) {
                            setError(messages.playbackFailed);
                            finishPlayback();
                        }
                    }
                } catch (reason) {
                    if (
                        controller.signal.aborted ||
                        (speechController?.signal.aborted ?? false) ||
                        (reason instanceof DOMException &&
                            reason.name === 'AbortError') ||
                        !sessionActiveRef.current ||
                        token !== sessionTokenRef.current
                    ) {
                        return;
                    }

                    setError(
                        reason instanceof Error
                            ? reason.message
                            : messages.transcriptionFailed,
                    );
                    resumeListening();
                } finally {
                    if (transcriptionControllerRef.current === controller) {
                        transcriptionControllerRef.current = null;
                    }

                    if (speechControllerRef.current === speechController) {
                        speechControllerRef.current = null;
                    }
                }
            };

            const beginUtterance = (now: number) => {
                const currentStream = streamRef.current;

                if (!currentStream || recorderRef.current) {
                    return;
                }

                try {
                    const mimeType = [
                        'audio/webm;codecs=opus',
                        'audio/webm',
                        'audio/ogg;codecs=opus',
                    ].find((candidate) =>
                        MediaRecorder.isTypeSupported(candidate),
                    );
                    const recorder = mimeType
                        ? new MediaRecorder(currentStream, { mimeType })
                        : new MediaRecorder(currentStream);

                    recorderRef.current = recorder;
                    chunksRef.current = [];
                    utteranceStartedAtRef.current = now;
                    lastSpeechAtRef.current = now;

                    recorder.ondataavailable = (event) => {
                        if (event.data.size > 0) {
                            chunksRef.current.push(event.data);
                        }
                    };

                    recorder.onerror = () => {
                        failSession(messages.recorderFailed);
                    };

                    recorder.onstop = () => {
                        if (recorderRef.current === recorder) {
                            recorderRef.current = null;
                        }

                        const blob = new Blob(chunksRef.current, {
                            type: recorder.mimeType || 'audio/webm',
                        });
                        chunksRef.current = [];

                        if (
                            !sessionActiveRef.current ||
                            token !== sessionTokenRef.current
                        ) {
                            return;
                        }

                        const duration =
                            performance.now() - utteranceStartedAtRef.current;

                        if (duration < MIN_UTTERANCE_MS || blob.size < 1024) {
                            resumeListening();
                            return;
                        }

                        processingRef.current = true;
                        stopFrame();
                        updateStatus('transcribing');
                        void processUtterance(blob);
                    };

                    recorder.start(250);
                    updateStatus('recording');
                } catch (reason) {
                    failSession(
                        reason instanceof Error
                            ? reason.message
                            : messages.recorderFailed,
                    );
                }
            };

            detectorRef.current = () => {
                const speaking = statusRef.current === 'speaking';

                if (
                    !sessionActiveRef.current ||
                    token !== sessionTokenRef.current ||
                    (processingRef.current && !speaking)
                ) {
                    return;
                }

                const currentAnalyser = analyserRef.current;
                const samples = samplesRef.current;

                if (!currentAnalyser || !samples) {
                    return;
                }

                currentAnalyser.getFloatTimeDomainData(samples);
                let sum = 0;

                for (let index = 0; index < samples.length; index += 1) {
                    const sample = samples[index];
                    sum += sample * sample;
                }

                const rms = Math.sqrt(sum / samples.length);
                const now = performance.now();

                if (speaking) {
                    if (rms >= BARGE_IN_RMS_THRESHOLD) {
                        bargeInFramesRef.current += 1;
                    } else {
                        bargeInFramesRef.current = 0;
                    }

                    if (
                        bargeInFramesRef.current >=
                        BARGE_IN_CONFIRMATION_FRAMES
                    ) {
                        bargeInFramesRef.current = 0;
                        releasePlayback();
                        speechControllerRef.current?.abort();
                        speechControllerRef.current = null;
                        processingRef.current = false;
                        updateStatus('listening');
                        beginUtterance(now);
                    }
                } else {
                    bargeInFramesRef.current = 0;

                    if (rms >= SPEECH_RMS_THRESHOLD) {
                        if (!recorderRef.current) {
                            beginUtterance(now);
                        }

                        lastSpeechAtRef.current = now;
                    }
                }

                const recorder = recorderRef.current;

                if (recorder?.state === 'recording') {
                    const utteranceDuration =
                        now - utteranceStartedAtRef.current;
                    const silenceDuration = now - lastSpeechAtRef.current;

                    if (
                        silenceDuration >= SILENCE_END_MS ||
                        utteranceDuration >= MAX_UTTERANCE_MS
                    ) {
                        recorder.stop();
                    }
                }

                if (
                    sessionActiveRef.current &&
                    token === sessionTokenRef.current &&
                    (!processingRef.current || statusRef.current === 'speaking')
                ) {
                    frameRef.current = window.requestAnimationFrame(() => {
                        frameRef.current = null;
                        detectorRef.current?.();
                    });
                }
            };

            processingRef.current = false;
            updateStatus('listening');
            frameRef.current = window.requestAnimationFrame(() => {
                frameRef.current = null;
                detectorRef.current?.();
            });
        } catch (reason) {
            if (
                !sessionActiveRef.current ||
                token !== sessionTokenRef.current
            ) {
                return;
            }

            sessionActiveRef.current = false;
            processingRef.current = false;
            releaseMedia();
            updateStatus('error');
            setError(
                reason instanceof DOMException &&
                    (reason.name === 'NotAllowedError' ||
                        reason.name === 'PermissionDeniedError')
                    ? messages.denied
                    : reason instanceof Error
                      ? reason.message
                      : messages.unsupported,
            );
        }
    }, [failSession, releaseMedia, releasePlayback, stopFrame, updateStatus]);

    useEffect(
        () => () => {
            sessionTokenRef.current += 1;
            sessionActiveRef.current = false;
            processingRef.current = true;
            bargeInFramesRef.current = 0;
            stopFrame();
            transcriptionControllerRef.current?.abort();
            transcriptionControllerRef.current = null;
            speechControllerRef.current?.abort();
            speechControllerRef.current = null;
            releasePlayback();
            releaseMedia();
        },
        [releaseMedia, releasePlayback, stopFrame],
    );

    return {
        status,
        error,
        active: sessionActiveRef.current,
        startSession,
        stopSession,
    };
}
