import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Bot, FileText, LoaderCircle, UserRound, Volume2 } from 'lucide-react';

import ActionPreviewCard from '@/components/ai/action-preview-card';
import FormDraftCard from '@/components/ai/form-draft-card';
import { aiClient } from '@/lib/ai/client';
import type { AiChatMessage, AiNavigationTarget } from '@/lib/ai/types';

export default function AssistantMessage({
    message,
    navigationTargets = [],
    displayMode = 'text',
    conversationId,
    onAudioLevel,
    onPlaybackChange,
}: {
    message: AiChatMessage;
    navigationTargets?: AiNavigationTarget[];
    displayMode?: 'text' | 'audio' | 'hidden';
    conversationId?: string | null;
    onAudioLevel?: (level: number) => void;
    onPlaybackChange?: (messageId: string, speaking: boolean) => void;
}) {
    const isUser = message.role === 'user';
    const navigationTarget = message.navigationTargetId
        ? navigationTargets.find(
              (target) => target.id === message.navigationTargetId,
          )
        : undefined;
    const [speechUrl, setSpeechUrl] = useState<string | null>(null);
    const [speechBusy, setSpeechBusy] = useState(false);
    const [speechError, setSpeechError] = useState<string | null>(null);
    const [savedAudioUrl, setSavedAudioUrl] = useState<string | null>(null);
    const [savedAudioLoading, setSavedAudioLoading] = useState(false);
    const [savedAudioError, setSavedAudioError] = useState<string | null>(null);
    const outputAudioElementRef = useRef<HTMLAudioElement | null>(null);
    const outputAudioContextRef = useRef<AudioContext | null>(null);
    const outputAudioSourceRef = useRef<MediaElementAudioSourceNode | null>(
        null,
    );
    const outputAudioAnalyserRef = useRef<AnalyserNode | null>(null);
    const outputAudioFrameRef = useRef<number | null>(null);
    const outputAudioLevelRef = useRef(0);

    useEffect(() => {
        if (
            displayMode !== 'audio' ||
            isUser ||
            !conversationId ||
            !message.serverId ||
            !message.voiceAudioAvailable
        ) {
            setSavedAudioUrl(null);
            setSavedAudioError(null);
            setSavedAudioLoading(false);
            return;
        }

        let active = true;
        let objectUrl: string | null = null;
        const controller = new AbortController();
        setSavedAudioLoading(true);
        setSavedAudioError(null);

        void aiClient
            .getVoiceMessageAudio(
                conversationId,
                message.serverId,
                controller.signal,
            )
            .then((audio) => {
                if (!active) {
                    return;
                }
                objectUrl = URL.createObjectURL(audio);
                setSavedAudioUrl(objectUrl);
            })
            .catch((reason: unknown) => {
                if (
                    !active ||
                    (reason instanceof DOMException &&
                        reason.name === 'AbortError')
                ) {
                    return;
                }
                setSavedAudioError('پخش صدای ذخیره‌شده در دسترس نیست.');
            })
            .finally(() => {
                if (active) {
                    setSavedAudioLoading(false);
                }
            });

        return () => {
            active = false;
            controller.abort();
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
        };
    }, [
        conversationId,
        displayMode,
        isUser,
        message.serverId,
        message.voiceAudioAvailable,
    ]);

    useEffect(() => {
        return () => {
            if (speechUrl) {
                URL.revokeObjectURL(speechUrl);
            }
        };
    }, [speechUrl]);

    async function prepareSpeech() {
        if (speechBusy || !message.content.trim()) {
            return;
        }

        setSpeechBusy(true);
        setSpeechError(null);
        setSpeechUrl(null);

        try {
            const audio = await aiClient.synthesizeSpeech(message.content);
            if (audio.size === 0) {
                throw new Error('فایل صوتی خالی دریافت شد.');
            }

            // Audio is prepared only after a click. Playback remains under user control.
            setSpeechUrl(URL.createObjectURL(audio));
        } catch (reason) {
            setSpeechError(
                reason instanceof Error
                    ? reason.message
                    : 'تولید صدای پاسخ انجام نشد.',
            );
        } finally {
            setSpeechBusy(false);
        }
    }

    const disposeOutputAudioAnalysis = useCallback(() => {
        if (outputAudioFrameRef.current !== null) {
            window.cancelAnimationFrame(outputAudioFrameRef.current);
            outputAudioFrameRef.current = null;
        }

        try {
            outputAudioSourceRef.current?.disconnect();
            outputAudioAnalyserRef.current?.disconnect();
        } catch {
            // Continue releasing the previous audio graph.
        }

        const context = outputAudioContextRef.current;
        outputAudioSourceRef.current = null;
        outputAudioAnalyserRef.current = null;
        outputAudioContextRef.current = null;
        outputAudioElementRef.current = null;
        outputAudioLevelRef.current = 0;

        if (context && context.state !== 'closed') {
            void context.close().catch(() => undefined);
        }
        onAudioLevel?.(0);
    }, [onAudioLevel]);

    useEffect(
        () => () => {
            disposeOutputAudioAnalysis();
            onPlaybackChange?.(message.id, false);
        },
        [disposeOutputAudioAnalysis, message.id, onPlaybackChange],
    );

    function stopOutputAudioAnalysis() {
        if (outputAudioFrameRef.current !== null) {
            window.cancelAnimationFrame(outputAudioFrameRef.current);
            outputAudioFrameRef.current = null;
        }

        outputAudioLevelRef.current = 0;
        onAudioLevel?.(0);
        onPlaybackChange?.(message.id, false);

        const context = outputAudioContextRef.current;
        if (context && context.state === 'running') {
            void context.suspend().catch(() => undefined);
        }
    }

    async function startOutputAudioAnalysis(audio: HTMLAudioElement) {
        if (typeof window === 'undefined' || !window.AudioContext) {
            return;
        }

        if (outputAudioElementRef.current !== audio) {
            disposeOutputAudioAnalysis();

            try {
                const context = new window.AudioContext();
                const source = context.createMediaElementSource(audio);
                const analyser = context.createAnalyser();
                analyser.fftSize = 256;
                analyser.smoothingTimeConstant = 0.78;
                source.connect(analyser);
                analyser.connect(context.destination);

                outputAudioElementRef.current = audio;
                outputAudioContextRef.current = context;
                outputAudioSourceRef.current = source;
                outputAudioAnalyserRef.current = analyser;
            } catch {
                onAudioLevel?.(0);
                return;
            }
        }

        const context = outputAudioContextRef.current;
        const analyser = outputAudioAnalyserRef.current;
        if (!context || !analyser) {
            return;
        }

        try {
            await context.resume();
        } catch {
            return;
        }

        if (audio.paused || audio.ended) {
            return;
        }

        const samples = new Uint8Array(analyser.fftSize);
        const sampleOutputLevel = () => {
            if (
                outputAudioElementRef.current !== audio ||
                audio.paused ||
                audio.ended ||
                outputAudioAnalyserRef.current !== analyser
            ) {
                outputAudioFrameRef.current = null;
                outputAudioLevelRef.current = 0;
                onAudioLevel?.(0);
                return;
            }

            analyser.getByteTimeDomainData(samples);
            let energy = 0;
            for (const sample of samples) {
                const normalized = (sample - 128) / 128;
                energy += normalized * normalized;
            }

            const rms = Math.sqrt(energy / samples.length);
            const nextLevel = Math.min(1, Math.max(0, (rms - 0.012) * 11));
            if (Math.abs(nextLevel - outputAudioLevelRef.current) >= 0.035) {
                outputAudioLevelRef.current = nextLevel;
                onAudioLevel?.(nextLevel);
            }

            outputAudioFrameRef.current =
                window.requestAnimationFrame(sampleOutputLevel);
        };

        if (outputAudioFrameRef.current === null) {
            outputAudioFrameRef.current =
                window.requestAnimationFrame(sampleOutputLevel);
        }
    }

    if (displayMode === 'hidden') {
        return null;
    }

    return (
        <article
            className={`flex w-full gap-3 ${isUser ? 'justify-start' : 'justify-end'}`}
            dir="rtl"
            aria-label={isUser ? 'پیام شما' : 'پاسخ فاکی'}
            data-display-mode={displayMode}
            data-message-role={isUser ? 'user' : 'assistant'}
        >
            {!isUser ? (
                <div className="mt-1 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <Bot aria-hidden="true" className="size-4" />
                </div>
            ) : null}

            <div
                className={`max-w-[min(90%,48rem)] min-w-0 rounded-2xl px-4 py-3 sm:max-w-[85%] ${
                    isUser
                        ? 'rounded-tr-md bg-primary text-primary-foreground'
                        : 'rounded-tl-md border bg-card text-card-foreground'
                }`}
            >
                {displayMode === 'audio' ? (
                    <div
                        className="min-w-0"
                        aria-label={isUser ? 'پیام صوتی شما' : 'پاسخ صوتی فاکی'}
                    >
                        {isUser ? (
                            <p className="text-xs font-medium text-current/85">
                                پیام صوتی شما
                            </p>
                        ) : message.status === 'streaming' ? (
                            <p className="text-xs text-muted-foreground">
                                فاکی در حال آماده‌سازی پاسخ صوتی است…
                            </p>
                        ) : savedAudioLoading ? (
                            <p
                                className="text-xs text-muted-foreground"
                                role="status"
                            >
                                در حال بارگذاری صدای پاسخ…
                            </p>
                        ) : savedAudioUrl ? (
                            <audio
                                controls
                                preload="none"
                                src={savedAudioUrl}
                                className="h-10 w-full min-w-48"
                                aria-label="پخش مجدد پاسخ صوتی فاکی"
                                onPlay={(event) => {
                                    onPlaybackChange?.(message.id, true);
                                    void startOutputAudioAnalysis(
                                        event.currentTarget,
                                    );
                                }}
                                onPause={stopOutputAudioAnalysis}
                                onEnded={stopOutputAudioAnalysis}
                            />
                        ) : (
                            <p
                                className="text-xs text-muted-foreground"
                                role="status"
                            >
                                {savedAudioError ||
                                    'برای این پاسخ فایل صوتی ذخیره‌شده‌ای موجود نیست.'}
                            </p>
                        )}
                    </div>
                ) : (
                    <>
                        <div className="text-sm leading-7 break-words whitespace-pre-wrap">
                            {message.content ||
                                (message.status === 'streaming'
                                    ? 'در حال آماده‌سازی پاسخ…'
                                    : '')}
                        </div>

                        {message.status === 'error' ? (
                            <p className="mt-2 text-xs text-destructive">
                                پاسخ کامل دریافت نشد. امکان تلاش دوباره وجود
                                دارد.
                            </p>
                        ) : null}
                        {message.status === 'cancelled' ? (
                            <p className="mt-2 text-xs text-muted-foreground">
                                پاسخ متوقف شد.
                            </p>
                        ) : null}
                    </>
                )}

                {displayMode === 'text' &&
                !isUser &&
                message.status === 'complete' &&
                message.content.trim() ? (
                    <div className="mt-3 border-t pt-3">
                        {speechUrl ? (
                            <audio
                                controls
                                preload="none"
                                src={speechUrl}
                                className="h-10 w-full"
                                aria-label="پخش صوت پاسخ فاکی"
                                onPlay={(event) => {
                                    onPlaybackChange?.(message.id, true);
                                    void startOutputAudioAnalysis(
                                        event.currentTarget,
                                    );
                                }}
                                onPause={stopOutputAudioAnalysis}
                                onEnded={stopOutputAudioAnalysis}
                            />
                        ) : (
                            <button
                                type="button"
                                onClick={() => void prepareSpeech()}
                                disabled={speechBusy}
                                className="inline-flex min-h-9 items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {speechBusy ? (
                                    <LoaderCircle
                                        aria-hidden="true"
                                        className="size-4 animate-spin"
                                    />
                                ) : (
                                    <Volume2
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                )}
                                تولید صدای پاسخ
                            </button>
                        )}
                        {speechError ? (
                            <p
                                className="mt-2 text-xs text-destructive"
                                role="alert"
                            >
                                {speechError}
                            </p>
                        ) : null}
                    </div>
                ) : null}

                {displayMode === 'text' && message.timeline?.length ? (
                    <div className="mt-3 space-y-2 border-t pt-3">
                        {message.timeline.map((item) => (
                            <div
                                key={item.id}
                                className="flex items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span
                                    className={`size-2 rounded-full ${item.status === 'failed' ? 'bg-destructive' : item.status === 'completed' ? 'bg-emerald-500' : 'animate-pulse bg-primary'}`}
                                />
                                <span>{item.label}</span>
                                {item.detail ? (
                                    <span>· {item.detail}</span>
                                ) : null}
                            </div>
                        ))}
                    </div>
                ) : null}

                {displayMode === 'text' &&
                (message.actionPreviews?.length || message.actionPreview) ? (
                    <div className="mt-3 space-y-3">
                        {(message.actionPreviews?.length
                            ? message.actionPreviews
                            : message.actionPreview
                              ? [message.actionPreview]
                              : []
                        ).map((preview, index) => (
                            <ActionPreviewCard
                                key={String(preview.id ?? index)}
                                preview={preview}
                            />
                        ))}
                    </div>
                ) : null}
                {displayMode === 'text' && message.formDraft ? (
                    <FormDraftCard draft={message.formDraft} />
                ) : null}

                {displayMode === 'text' && navigationTarget ? (
                    <section
                        className="mt-3 rounded-xl border bg-muted/30 p-3"
                        aria-label="پیوند صفحه مجاز"
                    >
                        <p className="text-xs text-muted-foreground">
                            صفحه موردنظر در محدوده دسترسی شما قرار دارد.
                        </p>
                        <Link
                            href={navigationTarget.href}
                            className="mt-2 inline-flex min-h-9 items-center rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground"
                        >
                            باز کردن {navigationTarget.label}
                        </Link>
                    </section>
                ) : null}

                {displayMode === 'text' && message.citations?.length ? (
                    <section
                        className="mt-3 border-t pt-3"
                        aria-label="منابع پاسخ"
                    >
                        <p className="mb-2 flex items-center gap-2 text-xs font-semibold text-muted-foreground">
                            <FileText aria-hidden="true" className="size-3.5" />
                            منابع
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {message.citations.map((citation, index) => {
                                const targetId =
                                    citation.navigationTargetId ??
                                    citation.navigation_target_id;
                                const target =
                                    targetId === undefined || targetId === null
                                        ? undefined
                                        : navigationTargets.find(
                                              (item) =>
                                                  item.id === String(targetId),
                                          );

                                return (
                                    <details
                                        key={
                                            citation.id ||
                                            `${citation.title}-${index}`
                                        }
                                        className="max-w-full rounded-lg border px-3 py-2 text-xs"
                                    >
                                        <summary className="cursor-pointer font-medium">
                                            {citation.title}
                                        </summary>
                                        {citation.sourceFilename ? (
                                            <p className="mt-2 text-[11px] text-muted-foreground">
                                                فایل: {citation.sourceFilename}
                                            </p>
                                        ) : null}
                                        {citation.excerpt ? (
                                            <p className="mt-2 max-w-prose leading-6 text-muted-foreground">
                                                {citation.excerpt}
                                            </p>
                                        ) : null}
                                        {citation.chunkReference ? (
                                            <p className="mt-2 text-[11px] text-muted-foreground">
                                                مرجع بخش:{' '}
                                                {citation.chunkReference}
                                            </p>
                                        ) : null}
                                        {citation.page ? (
                                            <p className="mt-1 text-muted-foreground">
                                                صفحه{' '}
                                                {citation.page.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </p>
                                        ) : null}
                                        {target ? (
                                            <Link
                                                href={target.href}
                                                className="mt-2 inline-flex min-h-8 items-center rounded-md text-primary underline-offset-2 hover:underline"
                                            >
                                                {target.label}
                                            </Link>
                                        ) : null}
                                    </details>
                                );
                            })}
                        </div>
                    </section>
                ) : null}
            </div>

            {isUser ? (
                <div className="mt-1 flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    <UserRound aria-hidden="true" className="size-4" />
                </div>
            ) : null}
        </article>
    );
}
