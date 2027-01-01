import { useCallback, useEffect, useRef, useState } from 'react';
import {
    ArrowUp,
    AudioLines,
    LoaderCircle,
    Mic,
    Send,
    Square,
    Trash2,
    XCircle,
} from 'lucide-react';

import { useLiveVoice, type LiveVoiceStatus } from '@/hooks/ai/use-live-voice';
import { usePushToTalk } from '@/hooks/ai/use-push-to-talk';
import { aiClient } from '@/lib/ai/client';
import type { AiExperienceMode, AiScope } from '@/lib/ai/types';
import type { FlameAssistantStatus } from '@/components/ai/flame-assistant-visual';

const liveStatusText: Record<LiveVoiceStatus, string> = {
    idle: 'جلسه صوتی متوقف است.',
    requesting: 'در انتظار اجازه میکروفون…',
    connecting: 'در حال اتصال امن به سرویس صوتی محلی…',
    listening: 'نوبت شماست؛ برای شروع صحبت دکمه را بزنید.',
    recording: 'در حال شنیدن صدای شما؛ برای پایان صحبت دکمه را بزنید.',
    transcribing:
        'گفتار شما در حال تبدیل به متن است؛ هنوز چیزی ارسال نشده است.',
    reviewing: 'متن آماده است؛ آن را بررسی کنید و سپس برای دستیار بفرستید.',
    thinking: 'نوبت فاکیست؛ در حال آماده‌سازی پاسخ…',
    speaking: 'فاکی در حال پاسخ‌دادن است؛ برای قطع پاسخ و صحبت، دکمه را بزنید.',
    error: 'جلسه صوتی متوقف شد.',
};

export default function AssistantComposer({
    disabled,
    sending,
    onSubmit,
    onVoiceSubmit,
    onBeforeVoiceSubmit,
    onVoiceAudioReady,
    onAudioLevel,
    onLiveVoiceActiveChange,
    onAssistantStatusChange,
    experienceMode = 'text',
    scope = 'private',
    conversationId = null,
    onStop,
}: {
    disabled?: boolean;
    sending: boolean;
    onSubmit: (content: string, prefetchId?: string) => Promise<boolean>;
    scope?: AiScope;
    conversationId?: string | null;
    onVoiceSubmit: (
        content: string,
        onDelta?: (delta: string) => void,
        onComplete?: (serverMessageId: string) => void,
    ) => Promise<string | null>;
    onBeforeVoiceSubmit?: () => Promise<boolean>;
    onVoiceAudioReady?: (serverMessageId: string, audio: Blob) => Promise<void>;
    onAudioLevel?: (level: number) => void;
    onLiveVoiceActiveChange?: (active: boolean) => void;
    onAssistantStatusChange?: (status: FlameAssistantStatus) => void;
    experienceMode?: AiExperienceMode;
    onStop: () => void;
}) {
    const [draft, setDraft] = useState('');
    const prefetchRef = useRef<{ content: string; token: string } | null>(null);
    const lastPrefetchAtRef = useRef(0);

    useEffect(() => {
        if (sending) {
            return;
        }

        const content = draft.trim();
        if (
            disabled ||
            experienceMode !== 'text' ||
            content.length < 12 ||
            content.split(/\s+/u).length < 2
        ) {
            prefetchRef.current = null;
            return;
        }

        prefetchRef.current = null;
        const controller = new AbortController();
        const delay = Math.max(
            560,
            1400 - (Date.now() - lastPrefetchAtRef.current),
        );
        const timeout = window.setTimeout(() => {
            lastPrefetchAtRef.current = Date.now();
            void aiClient
                .prefetchToolCatalog<{ prefetch_id?: unknown }>(
                    content,
                    scope,
                    conversationId,
                    controller.signal,
                )
                .then((result) => {
                    const token =
                        typeof result === 'object' && result !== null
                            ? (result as { prefetch_id?: unknown }).prefetch_id
                            : null;

                    if (
                        !controller.signal.aborted &&
                        typeof token === 'string' &&
                        /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(
                            token,
                        )
                    ) {
                        prefetchRef.current = { content, token };
                    }
                })
                .catch(() => {
                    // Prefetch is best-effort and must never interrupt typing.
                });
        }, delay);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [conversationId, disabled, draft, experienceMode, scope, sending]);

    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const experienceModeRef = useRef(experienceMode);
    experienceModeRef.current = experienceMode;
    const [voiceMessageStatus, setVoiceMessageStatus] = useState<
        'idle' | 'sending' | 'synthesizing' | 'saving' | 'complete' | 'error'
    >('idle');
    const [voiceMessageError, setVoiceMessageError] = useState<string | null>(
        null,
    );

    const guardedVoiceSubmit = useCallback(
        async (
            content: string,
            onDelta?: (delta: string) => void,
            onComplete?: (serverMessageId: string) => void,
        ): Promise<string | null> => {
            if (onBeforeVoiceSubmit && !(await onBeforeVoiceSubmit())) {
                return null;
            }

            return onVoiceSubmit(content, onDelta, onComplete);
        },
        [onBeforeVoiceSubmit, onVoiceSubmit],
    );

    const submitRecordedVoiceMessage = useCallback(
        async (transcript: string) => {
            const cleanTranscript = transcript.trim();
            if (!cleanTranscript) {
                return;
            }

            setVoiceMessageStatus('sending');
            setVoiceMessageError(null);
            let serverMessageId: string | null = null;

            try {
                const answer = await guardedVoiceSubmit(
                    cleanTranscript,
                    undefined,
                    (id) => {
                        serverMessageId = id;
                    },
                );

                if (!answer?.trim() || !serverMessageId) {
                    throw new Error('پاسخ صوتی کامل دریافت نشد.');
                }

                setVoiceMessageStatus('synthesizing');
                const audio = await aiClient.synthesizeSpeech(answer);
                if (audio.size === 0) {
                    throw new Error('فایل صوتی پاسخ خالی است.');
                }

                if (!onVoiceAudioReady) {
                    throw new Error('ذخیره صدای پاسخ در این صفحه فعال نیست.');
                }

                setVoiceMessageStatus('saving');
                await onVoiceAudioReady(serverMessageId, audio);
                setVoiceMessageStatus('complete');
            } catch (reason) {
                setVoiceMessageStatus('error');
                setVoiceMessageError(
                    reason instanceof Error
                        ? reason.message
                        : 'ارسال پیام صوتی انجام نشد.',
                );
            }
        },
        [guardedVoiceSubmit, onVoiceAudioReady],
    );

    const addTranscript = useCallback((transcript: string) => {
        setDraft((current) =>
            current.trim() ? current.trim() + ' ' + transcript : transcript,
        );
        window.requestAnimationFrame(() => textareaRef.current?.focus());
    }, []);

    const handleTranscript = useCallback(
        (transcript: string) => {
            if (experienceModeRef.current === 'voice-message') {
                void submitRecordedVoiceMessage(transcript);
                return;
            }

            addTranscript(transcript);
        },
        [addTranscript, submitRecordedVoiceMessage],
    );

    const voice = usePushToTalk(handleTranscript);
    const liveVoice = useLiveVoice(
        guardedVoiceSubmit,
        onStop,
        experienceMode === 'live-voice',
    );

    useEffect(() => {
        const startFromFlame = () => {
            if (disabled || sending) return;
            experienceModeRef.current = 'voice-message';
            void voice.startRecording();
        };
        const stopFromFlame = () => voice.stopRecording();
        const cancelFromFlame = () => voice.cancelRecording();

        window.addEventListener('lenya-ai:flame-voice-start', startFromFlame);
        window.addEventListener('lenya-ai:flame-voice-stop', stopFromFlame);
        window.addEventListener('lenya-ai:flame-voice-cancel', cancelFromFlame);

        return () => {
            window.removeEventListener(
                'lenya-ai:flame-voice-start',
                startFromFlame,
            );
            window.removeEventListener(
                'lenya-ai:flame-voice-stop',
                stopFromFlame,
            );
            window.removeEventListener(
                'lenya-ai:flame-voice-cancel',
                cancelFromFlame,
            );
        };
    }, [
        disabled,
        sending,
        voice.cancelRecording,
        voice.startRecording,
        voice.stopRecording,
    ]);

    useEffect(() => {
        onAudioLevel?.(liveVoice.audioLevel);
    }, [liveVoice.audioLevel, onAudioLevel]);

    useEffect(() => {
        onLiveVoiceActiveChange?.(liveVoice.active);
    }, [liveVoice.active, onLiveVoiceActiveChange]);

    useEffect(() => {
        if (experienceMode !== 'live-voice' && liveVoice.active) {
            liveVoice.stopSession();
        }
    }, [experienceMode, liveVoice.active, liveVoice.stopSession]);

    useEffect(() => {
        if (
            !['text', 'voice-message'].includes(experienceMode) &&
            ['requesting', 'recording', 'transcribing'].includes(voice.status)
        ) {
            voice.cancelRecording();
        }
    }, [experienceMode, voice.status, voice.cancelRecording]);

    function handleMicPointerDown(
        event: React.PointerEvent<HTMLButtonElement>,
    ) {
        event.preventDefault();

        if (voice.status === 'transcribing') {
            voice.cancelRecording();
            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        void voice.startRecording();
    }

    function handleMicKeyDown(event: React.KeyboardEvent<HTMLButtonElement>) {
        if ((event.key !== ' ' && event.key !== 'Enter') || event.repeat) {
            return;
        }

        event.preventDefault();

        if (voice.status === 'transcribing') {
            voice.cancelRecording();
            return;
        }

        void voice.startRecording();
    }

    async function submit() {
        if (sending) {
            onStop();
            return;
        }

        const content = draft.trim();
        if (!content || disabled) {
            return;
        }

        const prefetched = prefetchRef.current;
        const prefetchId =
            prefetched?.content === content ? prefetched.token : undefined;
        prefetchRef.current = null;
        const sent = await onSubmit(content, prefetchId);
        if (sent) {
            setDraft('');
            if (textareaRef.current) {
                textareaRef.current.style.height = 'auto';
                textareaRef.current.style.overflowY = 'hidden';
            }
        }
    }

    const isTextMode = experienceMode === 'text';
    const isVoiceMessageMode = experienceMode === 'voice-message';
    const isLiveVoiceMode = experienceMode === 'live-voice';
    const liveModeLabel = liveVoice.active
        ? liveStatusText[liveVoice.status]
        : '';
    const isLiveBusy = [
        'requesting',
        'connecting',
        'transcribing',
        'thinking',
    ].includes(liveVoice.status);
    const liveStepLabels = isLiveVoiceMode
        ? ['اتصال', 'نوبت شما', 'پردازش', 'نوبت فاکی']
        : ['اتصال', 'نوبت شما', 'بازبینی', 'نوبت فاکی'];
    const liveStep = ['requesting', 'connecting'].includes(liveVoice.status)
        ? 0
        : ['listening', 'recording'].includes(liveVoice.status)
          ? 1
          : ['transcribing', 'reviewing'].includes(liveVoice.status)
            ? 2
            : 3;
    const liveStageHint =
        liveVoice.status === 'requesting'
            ? 'اجازهٔ میکروفون را در پنجرهٔ مرورگر تأیید کنید.'
            : liveVoice.status === 'connecting'
              ? 'در حال ساختن اتصال صوتی امن و محلی…'
              : liveVoice.status === 'listening'
                ? 'میکروفون فعلاً خاموش است. برای شروع، یک بار «شروع صحبت» را انتخاب کنید.'
                : liveVoice.status === 'recording'
                  ? 'حالا شما صحبت می‌کنید؛ وقتی تمام شد، «پایان صحبت» را انتخاب کنید.'
                  : liveVoice.status === 'transcribing'
                    ? isLiveVoiceMode
                        ? 'در حال پردازش گفتار و آماده‌سازی پاسخ صوتی…'
                        : 'گفتار در حال تبدیل به متن است؛ پس از آماده‌شدن، آن را بازبینی می‌کنید.'
                    : liveVoice.status === 'reviewing'
                      ? 'متن هنوز ارسال نشده؛ آن را اصلاح کنید و بعد «ارسال به دستیار» را بزنید.'
                      : liveVoice.status === 'thinking'
                        ? 'نوبت فاکیست؛ هنگام آماده‌سازی پاسخ، می‌توانید آن را متوقف کنید.'
                        : liveVoice.status === 'speaking'
                          ? 'حالا فاکی صحبت می‌کند؛ برای صحبت جدید، پاسخ را قطع کنید.'
                          : 'کنترل نوبت‌های صوتی در اختیار شماست.';
    const liveMicActive = liveVoice.status === 'recording';
    const liveWaveActive =
        liveVoice.status === 'recording' || liveVoice.status === 'speaking';
    const liveWaveTone =
        liveVoice.status === 'recording'
            ? 'bg-rose-500/80'
            : 'bg-violet-500/80';

    const assistantVisualStatus: FlameAssistantStatus =
        liveVoice.status === 'error' ||
        voice.status === 'error' ||
        voiceMessageStatus === 'error'
            ? 'error'
            : liveVoice.status === 'speaking'
              ? 'speaking'
              : liveVoice.status === 'recording' ||
                  liveVoice.status === 'listening' ||
                  voice.status === 'requesting' ||
                  voice.status === 'recording'
                ? 'listening'
                : liveVoice.status === 'thinking'
                  ? 'thinking'
                  : sending
                    ? 'responding'
                    : voice.status === 'transcribing' ||
                        ['sending', 'synthesizing', 'saving'].includes(
                            voiceMessageStatus,
                        )
                      ? 'processing'
                      : 'ready';

    useEffect(() => {
        onAssistantStatusChange?.(assistantVisualStatus);
    }, [assistantVisualStatus, onAssistantStatusChange]);

    return (
        <form
            data-lenya-tour-target="assistant-composer"
            data-experience-mode={experienceMode}
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
            className="border-t border-white/[0.06] bg-[#050d20]/90 px-2.5 py-2 sm:px-3 sm:py-2"
            dir="rtl"
        >
            {liveVoice.active ? (
                <section
                    id="lenya-live-voice-stage"
                    data-live-voice-status={liveVoice.status}
                    aria-label="گفت‌وگوی صوتی نوبت‌محور"
                    aria-describedby="lenya-live-voice-guidance"
                    className="relative mb-4 overflow-hidden rounded-[1.75rem] border border-primary/20 bg-gradient-to-br from-primary/10 via-card to-background p-3 shadow-sm sm:p-5"
                    dir="rtl"
                >
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-20 -left-16 size-48 rounded-full bg-primary/10 blur-3xl"
                    />
                    <div className="relative z-10">
                        <div className="flex items-center justify-between gap-3">
                            <div className="flex min-w-0 items-center gap-3">
                                <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl border border-primary/15 bg-background/80 text-primary shadow-sm">
                                    <AudioLines
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                                <div className="min-w-0">
                                    <p className="text-[10px] font-bold tracking-[0.22em] text-primary uppercase">
                                        FAKI / LIVE VOICE
                                    </p>
                                    <h2 className="mt-0.5 text-base font-bold tracking-tight">
                                        گفت‌وگوی زنده با فاکی
                                    </h2>
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        هر نوبت با انتخاب شما آغاز و پایان
                                        می‌یابد.
                                    </p>
                                </div>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <span className="rounded-full border bg-background/70 px-2.5 py-1 text-[10px] font-semibold text-muted-foreground tabular-nums">
                                    {liveStep + 1} از ۴
                                </span>
                                <button
                                    type="button"
                                    onClick={liveVoice.stopSession}
                                    className="flex size-9 items-center justify-center rounded-xl border bg-background/70 text-muted-foreground transition-colors hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    aria-label="پایان جلسه"
                                    title="پایان جلسه صوتی"
                                >
                                    <XCircle
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </button>
                            </div>
                        </div>

                        <div
                            role="list"
                            aria-label="مراحل گفت‌وگوی صوتی"
                            className="mt-4 grid grid-cols-4 gap-1.5 sm:gap-2"
                        >
                            {liveStepLabels.map((label, index) => (
                                <div
                                    key={label}
                                    role="listitem"
                                    aria-current={
                                        index === liveStep ? 'step' : undefined
                                    }
                                    className={
                                        'flex min-w-0 items-center justify-center gap-1.5 rounded-xl border px-1.5 py-2 text-[10px] font-semibold transition-colors sm:gap-2 sm:px-2 sm:text-xs ' +
                                        (index === liveStep
                                            ? 'border-primary/35 bg-primary/10 text-primary'
                                            : index < liveStep
                                              ? 'border-primary/15 bg-background/75 text-foreground'
                                              : 'border-transparent bg-background/45 text-muted-foreground')
                                    }
                                >
                                    <span
                                        className={
                                            'flex size-5 shrink-0 items-center justify-center rounded-full text-[10px] ' +
                                            (index <= liveStep
                                                ? 'bg-primary/10 text-primary'
                                                : 'bg-muted text-muted-foreground')
                                        }
                                    >
                                        {index + 1}
                                    </span>
                                    <span className="truncate">{label}</span>
                                </div>
                            ))}
                        </div>

                        <div className="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_15rem]">
                            <div className="min-w-0 rounded-3xl border border-border/70 bg-background/75 p-4 sm:p-5">
                                <div className="flex flex-col items-center text-center">
                                    <div
                                        className={
                                            'relative flex size-28 items-center justify-center rounded-full border ' +
                                            (liveVoice.status === 'recording'
                                                ? 'border-rose-500/35 bg-rose-500/5'
                                                : liveVoice.status ===
                                                    'speaking'
                                                  ? 'border-violet-500/35 bg-violet-500/5'
                                                  : 'border-primary/20 bg-primary/5')
                                        }
                                    >
                                        <span
                                            aria-hidden="true"
                                            className={
                                                'absolute inset-0 rounded-full border ' +
                                                (liveWaveActive
                                                    ? 'animate-ping border-primary/35 motion-reduce:animate-none'
                                                    : 'border-primary/10')
                                            }
                                        />
                                        <span
                                            aria-hidden="true"
                                            className="absolute inset-3 rounded-full border border-primary/15"
                                        />
                                        <span
                                            className={
                                                'relative z-10 flex size-16 items-center justify-center rounded-full shadow-sm ' +
                                                (liveVoice.status ===
                                                'recording'
                                                    ? 'bg-rose-500/10 text-rose-600'
                                                    : liveVoice.status ===
                                                        'speaking'
                                                      ? 'bg-violet-500/10 text-violet-600'
                                                      : 'bg-primary/10 text-primary')
                                            }
                                        >
                                            {isLiveBusy ? (
                                                <LoaderCircle
                                                    aria-hidden="true"
                                                    className="size-7 animate-spin motion-reduce:animate-none"
                                                />
                                            ) : liveVoice.status ===
                                              'recording' ? (
                                                <Mic
                                                    aria-hidden="true"
                                                    className="size-7"
                                                />
                                            ) : (
                                                <AudioLines
                                                    aria-hidden="true"
                                                    className="size-7"
                                                />
                                            )}
                                        </span>
                                    </div>

                                    <p
                                        className="mt-4 max-w-xl text-base leading-7 font-bold"
                                        role="status"
                                        aria-live="polite"
                                    >
                                        {liveModeLabel}
                                    </p>
                                    <p
                                        id="lenya-live-voice-guidance"
                                        className="mt-1 max-w-xl text-xs leading-6 text-muted-foreground"
                                    >
                                        {liveStageHint}
                                    </p>

                                    <div
                                        aria-hidden="true"
                                        className="mt-4 flex h-9 items-center justify-center gap-1"
                                    >
                                        {[
                                            12, 19, 28, 16, 34, 22, 38, 17, 29,
                                            13, 24, 35, 18, 27, 12,
                                        ].map((height, index) => (
                                            <span
                                                key={index}
                                                className={
                                                    'w-1 rounded-full transition-all ' +
                                                    (liveWaveActive
                                                        ? liveWaveTone +
                                                          ' animate-pulse motion-reduce:animate-none'
                                                        : 'bg-primary/20')
                                                }
                                                style={{
                                                    height: liveWaveActive
                                                        ? height
                                                        : 6,
                                                    animationDelay:
                                                        index * 75 + 'ms',
                                                }}
                                            />
                                        ))}
                                    </div>

                                    {isTextMode &&
                                    liveVoice.status === 'recording' &&
                                    liveVoice.partialTranscript ? (
                                        <p className="mt-3 w-full max-w-xl rounded-xl bg-muted/55 px-3 py-2 text-right text-xs leading-6 text-muted-foreground">
                                            <span className="mb-1 block font-semibold text-foreground">
                                                متن در حال تشخیص
                                            </span>
                                            <span className="break-words">
                                                {liveVoice.partialTranscript}
                                            </span>
                                        </p>
                                    ) : null}
                                    {isTextMode &&
                                    liveVoice.pendingTranscript &&
                                    liveVoice.status !== 'reviewing' ? (
                                        <p className="mt-2 w-full max-w-xl truncate rounded-lg bg-muted/40 px-3 py-2 text-right text-[11px] text-muted-foreground">
                                            متن ثبت‌شده برای بازبینی:{' '}
                                            {liveVoice.pendingTranscript}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="flex flex-col justify-center rounded-3xl border border-primary/10 bg-background/85 p-4">
                                <p className="text-[10px] font-bold tracking-wider text-muted-foreground">
                                    اکنون
                                </p>
                                <p className="mt-1 text-lg font-bold">
                                    {liveVoice.status === 'recording'
                                        ? 'صحبت شما'
                                        : liveVoice.status === 'speaking' ||
                                            liveVoice.status === 'thinking'
                                          ? 'نوبت فاکی'
                                          : liveVoice.status === 'reviewing' ||
                                              liveVoice.status ===
                                                  'transcribing'
                                            ? 'بازبینی پیام'
                                            : liveVoice.status === 'listening'
                                              ? 'آمادهٔ شنیدن'
                                              : 'آماده‌سازی جلسه'}
                                </p>
                                <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                    {liveStageHint}
                                </p>

                                {liveVoice.status === 'listening' ? (
                                    <button
                                        type="button"
                                        onClick={liveVoice.startSpeaking}
                                        className="mt-4 flex min-h-14 w-full items-center justify-center gap-3 rounded-2xl bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm transition-transform hover:-translate-y-0.5 hover:opacity-95 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        <Mic
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                        <span>شروع صحبت</span>
                                    </button>
                                ) : null}

                                {liveVoice.status === 'recording' ? (
                                    <button
                                        type="button"
                                        onClick={liveVoice.finishSpeaking}
                                        className="mt-4 flex min-h-14 w-full items-center justify-center gap-3 rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-bold text-rose-700 transition-colors hover:bg-rose-500/15 focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:text-rose-300"
                                    >
                                        <Square
                                            aria-hidden="true"
                                            className="size-4 fill-current"
                                        />
                                        <span>پایان صحبت</span>
                                    </button>
                                ) : null}

                                {liveVoice.status === 'transcribing' ? (
                                    <div
                                        className="mt-4 flex min-h-14 items-center justify-center gap-2 rounded-2xl border bg-muted/40 px-3 py-2 text-xs font-semibold text-muted-foreground"
                                        role="status"
                                    >
                                        <LoaderCircle
                                            aria-hidden="true"
                                            className="size-4 animate-spin motion-reduce:animate-none"
                                        />
                                        {isLiveVoiceMode
                                            ? 'در حال پردازش گفتار…'
                                            : 'در حال آماده‌سازی متن برای بازبینی'}
                                    </div>
                                ) : null}

                                {isTextMode &&
                                liveVoice.status === 'reviewing' ? (
                                    <p className="mt-4 rounded-2xl bg-primary/5 px-3 py-3 text-xs leading-6 text-primary">
                                        متن شما آماده است. در بخش بازبینی پایین
                                        می‌توانید آن را اصلاح و ارسال کنید.
                                    </p>
                                ) : null}

                                {liveVoice.status === 'thinking' ? (
                                    <button
                                        type="button"
                                        onClick={liveVoice.stopResponse}
                                        className="mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl border px-3 py-3 text-sm font-semibold transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <Square
                                            aria-hidden="true"
                                            className="size-3.5 fill-current"
                                        />
                                        توقف پاسخ
                                    </button>
                                ) : null}

                                {liveVoice.status === 'speaking' ? (
                                    <button
                                        type="button"
                                        onClick={liveVoice.startSpeaking}
                                        className="mt-4 flex min-h-14 w-full items-center justify-center gap-2 rounded-2xl bg-primary px-3 py-3 text-sm font-bold text-primary-foreground shadow-sm transition-transform hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        <Mic
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                        قطع پاسخ و صحبت جدید
                                    </button>
                                ) : null}

                                {['requesting', 'connecting'].includes(
                                    liveVoice.status,
                                ) ? (
                                    <div
                                        className="mt-4 flex min-h-14 items-center justify-center gap-2 rounded-2xl border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
                                        role="status"
                                    >
                                        <LoaderCircle
                                            aria-hidden="true"
                                            className="size-4 animate-spin motion-reduce:animate-none"
                                        />
                                        {liveModeLabel}
                                    </div>
                                ) : null}
                            </div>
                        </div>

                        {isTextMode && liveVoice.status === 'reviewing' ? (
                            <div className="mt-3 rounded-3xl border border-primary/20 bg-background/90 p-3 sm:p-4">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h3 className="text-sm font-bold">
                                            متن گفتار شما آماده است
                                        </h3>
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            قبل از ارسال می‌توانید متن را اصلاح
                                            کنید.
                                        </p>
                                    </div>
                                    <span className="rounded-full bg-primary/10 px-3 py-1 text-[10px] font-semibold text-primary">
                                        پیش‌نویس ارسال‌نشده
                                    </span>
                                </div>
                                <label
                                    htmlFor="ai-live-voice-transcript"
                                    className="mb-2 block text-xs font-semibold"
                                >
                                    متن تشخیص‌داده‌شده
                                </label>
                                <textarea
                                    id="ai-live-voice-transcript"
                                    value={liveVoice.pendingTranscript}
                                    onChange={(event) =>
                                        liveVoice.setPendingTranscript(
                                            event.target.value,
                                        )
                                    }
                                    rows={3}
                                    maxLength={12000}
                                    className="min-h-24 w-full resize-y rounded-2xl border bg-background px-3 py-3 text-sm leading-7 transition-shadow outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                                />
                                <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <button
                                        type="button"
                                        onClick={
                                            liveVoice.submitPendingTranscript
                                        }
                                        disabled={
                                            !liveVoice.pendingTranscript.trim()
                                        }
                                        className="flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary px-3 py-2 text-sm font-bold text-primary-foreground shadow-sm disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <Send
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        ارسال به دستیار
                                    </button>
                                    <button
                                        type="button"
                                        onClick={liveVoice.startSpeaking}
                                        className="min-h-11 rounded-xl border px-3 py-2 text-sm font-semibold transition-colors hover:bg-muted"
                                    >
                                        ادامه صحبت
                                    </button>
                                    <button
                                        type="button"
                                        onClick={
                                            liveVoice.discardPendingTranscript
                                        }
                                        className="flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm text-muted-foreground transition-colors hover:bg-muted"
                                    >
                                        <Trash2
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        پاک‌کردن متن
                                    </button>
                                </div>
                            </div>
                        ) : null}

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-border/60 bg-background/55 px-3 py-2">
                            <span
                                role="status"
                                aria-live="polite"
                                aria-atomic="true"
                                aria-label={
                                    liveMicActive
                                        ? 'میکروفون فعال'
                                        : 'میکروفون خاموش'
                                }
                                className="inline-flex items-center gap-2 text-[11px] font-semibold"
                            >
                                <span
                                    aria-hidden="true"
                                    className={
                                        'size-2 rounded-full ' +
                                        (liveMicActive
                                            ? 'bg-rose-500'
                                            : 'bg-emerald-500')
                                    }
                                />
                                {liveMicActive
                                    ? 'میکروفون فعال'
                                    : 'میکروفون خاموش'}
                            </span>
                            <span className="text-[11px] leading-5 text-muted-foreground">
                                مکث یا سکوت، پیام را ارسال نمی‌کند؛ ارسال فقط با
                                تأیید شما انجام می‌شود.
                            </span>
                        </div>

                        {liveVoice.error ? (
                            <div
                                className="mt-3 rounded-xl border border-destructive/20 bg-destructive/5 px-3 py-2 text-xs leading-6 text-destructive"
                                role="alert"
                            >
                                {liveVoice.error}
                            </div>
                        ) : null}
                    </div>
                </section>
            ) : null}

            {isTextMode ? (
                <label htmlFor="ai-message-composer" className="sr-only">
                    پیام خود را بنویسید
                </label>
            ) : null}
            <div className="flex items-end gap-1.5 rounded-[1.25rem] border border-white/10 bg-white/[0.035] p-1.5 shadow-[0_8px_24px_rgba(0,0,0,0.18)] backdrop-blur-xl transition-colors focus-within:border-sky-400/45 focus-within:ring-2 focus-within:ring-sky-400/15">
                {isTextMode ? (
                    <textarea
                        ref={textareaRef}
                        id="ai-message-composer"
                        value={draft}
                        onChange={(event) => {
                            const textarea = event.currentTarget;
                            setDraft(textarea.value);
                            textarea.style.height = 'auto';
                            const nextHeight = Math.min(
                                textarea.scrollHeight,
                                144,
                            );
                            textarea.style.height = `${nextHeight}px`;
                            textarea.style.overflowY =
                                textarea.scrollHeight > 144 ? 'auto' : 'hidden';
                        }}
                        onKeyDown={(event) => {
                            if (
                                event.key === 'Enter' &&
                                !event.shiftKey &&
                                !event.nativeEvent.isComposing
                            ) {
                                event.preventDefault();
                                void submit();
                            }
                            if (event.key === 'Escape' && sending) {
                                onStop();
                            }
                            if (
                                event.key === 'Escape' &&
                                [
                                    'requesting',
                                    'recording',
                                    'transcribing',
                                ].includes(voice.status)
                            ) {
                                voice.cancelRecording();
                            }
                        }}
                        rows={1}
                        maxLength={12000}
                        aria-label="نوشتن پیام برای فاکی"
                        placeholder="پیام خود را بنویسید…"
                        disabled={disabled || liveVoice.active}
                        className="max-h-36 min-h-11 flex-1 resize-none bg-transparent px-3 py-2 text-[13px] leading-5 text-slate-100 outline-none placeholder:text-slate-400 disabled:opacity-60"
                    />
                ) : null}

                {isTextMode || isVoiceMessageMode ? (
                    <button
                        type="button"
                        disabled={
                            disabled ||
                            sending ||
                            liveVoice.active ||
                            voiceMessageStatus === 'sending' ||
                            voiceMessageStatus === 'synthesizing' ||
                            voiceMessageStatus === 'saving'
                        }
                        onPointerDown={handleMicPointerDown}
                        onPointerUp={voice.stopRecording}
                        onPointerCancel={voice.cancelRecording}
                        onKeyDown={handleMicKeyDown}
                        onKeyUp={(event) => {
                            if (event.key === ' ' || event.key === 'Enter') {
                                event.preventDefault();
                                voice.stopRecording();
                            }
                        }}
                        aria-label={
                            voice.status === 'recording'
                                ? 'پایان ضبط و تبدیل گفتار'
                                : voice.status === 'transcribing'
                                  ? 'لغو تبدیل گفتار'
                                  : isVoiceMessageMode
                                    ? 'برای ضبط پیام صوتی، دکمه را نگه دارید'
                                    : 'برای تبدیل گفتار به متن، دکمه را نگه دارید'
                        }
                        aria-pressed={voice.status === 'recording'}
                        data-voice-control="message"
                        data-voice-status={voice.status}
                        title={
                            voice.status === 'transcribing'
                                ? 'برای لغو تبدیل گفتار لمس کنید'
                                : isVoiceMessageMode
                                  ? 'برای ارسال پیام صوتی، دکمه را نگه دارید و با رهاکردن آن ضبط تمام می‌شود.'
                                  : 'برای گفتار متنی، دکمه را نگه دارید و با رهاکردن آن ضبط تمام می‌شود.'
                        }
                        className={
                            'flex size-9 shrink-0 touch-none items-center justify-center rounded-xl border transition-colors disabled:cursor-not-allowed disabled:opacity-40 ' +
                            (voice.status === 'recording'
                                ? 'border-red-500 bg-red-500/10 text-red-600'
                                : 'hover:bg-muted')
                        }
                    >
                        {voice.status === 'requesting' ||
                        voice.status === 'transcribing' ? (
                            <LoaderCircle
                                aria-hidden="true"
                                className="size-4 animate-spin"
                            />
                        ) : voice.status === 'recording' ? (
                            <Square
                                aria-hidden="true"
                                className="size-4 fill-current"
                            />
                        ) : (
                            <Mic aria-hidden="true" className="size-4" />
                        )}
                    </button>
                ) : null}

                {isLiveVoiceMode && !liveVoice.active ? (
                    <button
                        type="button"
                        onClick={() => void liveVoice.startSession()}
                        disabled={
                            disabled ||
                            sending ||
                            !['idle', 'error'].includes(voice.status)
                        }
                        aria-label="شروع گفت‌وگوی زنده"
                        title="شروع جلسهٔ صوتی نوبت‌محور"
                        className="flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl border px-3 transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        {liveVoice.status === 'requesting' ||
                        liveVoice.status === 'connecting' ? (
                            <LoaderCircle
                                aria-hidden="true"
                                className="size-4 animate-spin"
                            />
                        ) : (
                            <AudioLines aria-hidden="true" className="size-4" />
                        )}
                        <span className="hidden text-xs font-medium sm:inline">
                            شروع گفت‌وگوی زنده
                        </span>
                    </button>
                ) : null}

                {isTextMode ? (
                    <button
                        type="button"
                        onClick={() => void submit()}
                        disabled={
                            !sending &&
                            (disabled || liveVoice.active || !draft.trim())
                        }
                        aria-label={sending ? 'توقف پاسخ' : 'ارسال پیام'}
                        className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-400 text-slate-950 shadow-[0_4px_14px_rgba(56,189,248,0.22)] transition-opacity disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        {sending ? (
                            <Square
                                aria-hidden="true"
                                className="size-4 fill-current"
                            />
                        ) : (
                            <ArrowUp aria-hidden="true" className="size-5" />
                        )}
                    </button>
                ) : null}
            </div>

            <div
                className="mt-1.5 flex flex-wrap items-center justify-between gap-1.5 px-1 text-[10px] leading-4 text-slate-400"
                data-voice-status-active={
                    voice.status !== 'idle' || voiceMessageStatus !== 'idle'
                        ? 'true'
                        : 'false'
                }
            >
                {isTextMode ? (
                    <>
                        <span>
                            Enter برای ارسال · Shift + Enter برای خط جدید
                        </span>
                        <span role="status" aria-live="polite">
                            {voice.status === 'requesting'
                                ? 'در انتظار اجازه میکروفون…'
                                : voice.status === 'recording'
                                  ? 'در حال ضبط؛ برای پایان، دکمه میکروفون را رها کنید.'
                                  : voice.status === 'transcribing'
                                    ? 'در حال تبدیل گفتار؛ برای لغو، دکمه میکروفون را لمس کنید.'
                                    : 'برای گفتار متنی، میکروفون را نگه دارید و رها کنید.'}
                        </span>
                    </>
                ) : isVoiceMessageMode ? (
                    <span role="status" aria-live="polite">
                        {voiceMessageStatus === 'sending'
                            ? 'در حال ارسال پیام صوتی…'
                            : voiceMessageStatus === 'synthesizing'
                              ? 'در حال تولید صدای پاسخ فاکی…'
                              : voiceMessageStatus === 'saving'
                                ? 'در حال ذخیره پاسخ صوتی در تاریخچه…'
                                : voiceMessageStatus === 'complete'
                                  ? 'پاسخ صوتی ذخیره شد و در تاریخچه قابل پخش است.'
                                  : voiceMessageStatus === 'error'
                                    ? voiceMessageError
                                    : voice.status === 'recording'
                                      ? 'در حال ضبط پیام صوتی… رها کنید تا ارسال شود.'
                                      : 'برای ضبط پیام صوتی، میکروفون را نگه دارید.'}
                    </span>
                ) : (
                    <span>
                        {liveVoice.active
                            ? liveModeLabel
                            : 'برای شروع مکالمه زنده، جلسه صوتی را آغاز کنید.'}
                    </span>
                )}
            </div>

            {!liveVoice.active && liveVoice.error ? (
                <div
                    className="mt-2 rounded-lg bg-destructive/5 px-3 py-2 text-xs text-destructive"
                    role="alert"
                >
                    {liveVoice.error}
                </div>
            ) : null}

            {voiceMessageError ? (
                <div
                    className="mt-2 rounded-lg bg-destructive/5 px-3 py-2 text-xs text-destructive"
                    role="alert"
                >
                    {voiceMessageError}
                </div>
            ) : null}

            {voice.error ? (
                <div
                    className="mt-2 flex items-start justify-between gap-2 rounded-lg bg-destructive/5 px-3 py-2 text-xs text-destructive"
                    role="alert"
                >
                    <span>{voice.error}</span>
                    <button
                        type="button"
                        onClick={voice.cancelRecording}
                        aria-label="بستن پیام خطای صوت"
                    >
                        <XCircle aria-hidden="true" className="size-4" />
                    </button>
                </div>
            ) : null}
        </form>
    );
}
