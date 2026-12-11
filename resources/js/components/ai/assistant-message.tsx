import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Bot, FileText, LoaderCircle, UserRound, Volume2 } from 'lucide-react';

import ActionPreviewCard from '@/components/ai/action-preview-card';
import FormDraftCard from '@/components/ai/form-draft-card';
import { aiClient } from '@/lib/ai/client';
import type { AiChatMessage, AiNavigationTarget } from '@/lib/ai/types';

export default function AssistantMessage({
    message,
    navigationTargets = [],
}: {
    message: AiChatMessage;
    navigationTargets?: AiNavigationTarget[];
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

    return (
        <article
            className={`flex w-full gap-3 ${isUser ? 'justify-start' : 'justify-end'}`}
            dir="rtl"
            aria-label={isUser ? 'پیام شما' : 'پاسخ لنیا'}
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
                <div className="text-sm leading-7 break-words whitespace-pre-wrap">
                    {message.content ||
                        (message.status === 'streaming'
                            ? 'در حال آماده‌سازی پاسخ…'
                            : '')}
                </div>

                {message.status === 'error' ? (
                    <p className="mt-2 text-xs text-destructive">
                        پاسخ کامل دریافت نشد. امکان تلاش دوباره وجود دارد.
                    </p>
                ) : null}
                {message.status === 'cancelled' ? (
                    <p className="mt-2 text-xs text-muted-foreground">
                        پاسخ متوقف شد.
                    </p>
                ) : null}

                {!isUser &&
                message.status === 'complete' &&
                message.content.trim() ? (
                    <div className="mt-3 border-t pt-3">
                        {speechUrl ? (
                            <audio
                                controls
                                preload="none"
                                src={speechUrl}
                                className="h-10 w-full"
                                aria-label="پخش صوت پاسخ لنیا"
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

                {message.timeline?.length ? (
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

                {message.actionPreview ? (
                    <ActionPreviewCard preview={message.actionPreview} />
                ) : null}
                {message.formDraft ? (
                    <FormDraftCard draft={message.formDraft} />
                ) : null}

                {navigationTarget ? (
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

                {message.citations?.length ? (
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
