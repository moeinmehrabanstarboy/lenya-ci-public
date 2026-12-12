import { useCallback, useRef, useState } from 'react';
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

const liveStatusText: Record<LiveVoiceStatus, string> = {
    idle: 'جلسه صوتی متوقف است.',
    requesting: 'در انتظار اجازه میکروفون…',
    connecting: 'در حال اتصال امن به سرویس صوتی محلی…',
    listening: 'نوبت شماست؛ برای شروع صحبت دکمه را بزنید.',
    recording: 'در حال شنیدن صدای شما؛ برای پایان صحبت دکمه را بزنید.',
    transcribing:
        'گفتار شما در حال تبدیل به متن است؛ هنوز چیزی ارسال نشده است.',
    reviewing: 'متن آماده است؛ آن را بررسی کنید و سپس برای دستیار بفرستید.',
    thinking: 'نوبت لنیاست؛ در حال آماده‌سازی پاسخ…',
    speaking: 'لنیا در حال پاسخ‌دادن است؛ برای قطع پاسخ و صحبت، دکمه را بزنید.',
    error: 'جلسه صوتی متوقف شد.',
};

export default function AssistantComposer({
    disabled,
    sending,
    onSubmit,
    onVoiceSubmit,
    onStop,
}: {
    disabled?: boolean;
    sending: boolean;
    onSubmit: (content: string) => Promise<boolean>;
    onVoiceSubmit: (
        content: string,
        onDelta?: (delta: string) => void,
    ) => Promise<string | null>;
    onStop: () => void;
}) {
    const [draft, setDraft] = useState('');
    const textareaRef = useRef<HTMLTextAreaElement>(null);

    const addTranscript = useCallback((transcript: string) => {
        setDraft((current) =>
            current.trim() ? current.trim() + ' ' + transcript : transcript,
        );
        window.requestAnimationFrame(() => textareaRef.current?.focus());
    }, []);

    const voice = usePushToTalk(addTranscript);
    const liveVoice = useLiveVoice(onVoiceSubmit, onStop);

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

        const sent = await onSubmit(content);
        if (sent) {
            setDraft('');
            if (textareaRef.current) {
                textareaRef.current.style.height = 'auto';
            }
        }
    }

    const liveModeLabel = liveVoice.active
        ? liveStatusText[liveVoice.status]
        : '';
    const isLiveBusy = [
        'requesting',
        'connecting',
        'transcribing',
        'thinking',
    ].includes(liveVoice.status);

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
            className="border-t bg-background p-3 sm:p-4"
            dir="rtl"
        >
            {liveVoice.active ? (
                <section
                    aria-label="گفت‌وگوی صوتی نوبت‌محور"
                    className="mb-3 rounded-2xl border border-primary/20 bg-gradient-to-br from-primary/10 via-card to-card p-3 shadow-sm sm:p-4"
                >
                    <div className="mb-3 flex items-center justify-between gap-3">
                        <div className="flex min-w-0 items-center gap-2">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <AudioLines
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            <div className="min-w-0">
                                <h2 className="text-sm font-bold">
                                    گفت‌وگوی صوتی نوبت‌محور
                                </h2>
                                <p className="text-[11px] text-muted-foreground">
                                    شما و لنیا هر بار یک نوبت مشخص دارید.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={liveVoice.stopSession}
                            className="shrink-0 rounded-lg border px-3 py-2 text-xs hover:bg-background"
                            aria-label="پایان جلسه صوتی"
                        >
                            پایان جلسه
                        </button>
                    </div>

                    <div
                        className="flex items-center gap-3 rounded-xl bg-background/80 px-3 py-3"
                        role="status"
                        aria-live="polite"
                    >
                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            {isLiveBusy ? (
                                <LoaderCircle
                                    aria-hidden="true"
                                    className="size-5 animate-spin"
                                />
                            ) : liveVoice.status === 'recording' ? (
                                <Mic aria-hidden="true" className="size-5" />
                            ) : liveVoice.status === 'speaking' ? (
                                <AudioLines
                                    aria-hidden="true"
                                    className="size-5 animate-pulse"
                                />
                            ) : (
                                <span className="size-2.5 rounded-full bg-primary" />
                            )}
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="text-sm font-semibold">
                                {liveModeLabel}
                            </p>
                            {liveVoice.status === 'recording' &&
                            liveVoice.partialTranscript ? (
                                <p className="mt-1 text-xs break-words text-muted-foreground">
                                    {liveVoice.partialTranscript}
                                </p>
                            ) : null}
                            {liveVoice.pendingTranscript &&
                            liveVoice.status !== 'reviewing' ? (
                                <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                    بخش‌های ثبت‌شده: {liveVoice.pendingTranscript}
                                </p>
                            ) : null}
                        </div>
                        <div
                            aria-hidden="true"
                            className="flex h-7 shrink-0 items-center gap-1"
                        >
                            {[0, 1, 2, 3].map((item) => (
                                <span
                                    key={item}
                                    className={
                                        'w-1 rounded-full bg-primary/70 ' +
                                        (liveVoice.status === 'recording' ||
                                        liveVoice.status === 'speaking'
                                            ? 'animate-pulse'
                                            : '')
                                    }
                                    style={{
                                        height: 10 + (item % 2) * 9,
                                        animationDelay: item * 120 + 'ms',
                                    }}
                                />
                            ))}
                        </div>
                    </div>

                    <p className="mt-2 text-[11px] leading-5 text-muted-foreground">
                        سکوت یا مکث، پیام را ارسال نمی‌کند. پایان صحبت و ارسال
                        پیام دو مرحله جدا هستند.
                    </p>

                    {liveVoice.status === 'listening' ? (
                        <button
                            type="button"
                            onClick={liveVoice.startSpeaking}
                            className="mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-primary-foreground shadow-sm transition-opacity hover:opacity-90"
                        >
                            <Mic aria-hidden="true" className="size-5" />
                            شروع صحبت
                        </button>
                    ) : null}

                    {liveVoice.status === 'recording' ? (
                        <button
                            type="button"
                            onClick={liveVoice.finishSpeaking}
                            className="mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-semibold text-red-700 transition-colors hover:bg-red-500/15 dark:text-red-300"
                        >
                            <Square
                                aria-hidden="true"
                                className="size-4 fill-current"
                            />
                            پایان صحبت
                        </button>
                    ) : null}

                    {liveVoice.status === 'transcribing' ? (
                        <div className="mt-3 flex min-h-12 items-center justify-center gap-2 rounded-xl border bg-background px-4 py-3 text-sm text-muted-foreground">
                            <LoaderCircle
                                aria-hidden="true"
                                className="size-4 animate-spin"
                            />
                            در حال آماده‌سازی متن برای بازبینی
                        </div>
                    ) : null}

                    {liveVoice.status === 'reviewing' ? (
                        <div className="mt-3 space-y-2">
                            <label
                                htmlFor="ai-live-voice-transcript"
                                className="text-xs font-semibold"
                            >
                                متن تشخیص‌داده‌شده؛ قبل از ارسال ویرایش کنید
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
                                className="min-h-24 w-full resize-y rounded-xl border bg-background px-3 py-2 text-sm leading-6 outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                            />
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <button
                                    type="button"
                                    onClick={liveVoice.submitPendingTranscript}
                                    disabled={
                                        !liveVoice.pendingTranscript.trim()
                                    }
                                    className="flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-40 sm:col-span-1"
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
                                    className="min-h-11 rounded-xl border px-3 py-2 text-sm hover:bg-background"
                                >
                                    ادامه صحبت
                                </button>
                                <button
                                    type="button"
                                    onClick={liveVoice.discardPendingTranscript}
                                    className="flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm text-muted-foreground hover:bg-background"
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

                    {liveVoice.status === 'thinking' ? (
                        <button
                            type="button"
                            onClick={liveVoice.stopResponse}
                            className="mt-3 min-h-11 w-full rounded-xl border px-4 py-2 text-sm hover:bg-background"
                        >
                            توقف پاسخ
                        </button>
                    ) : null}

                    {liveVoice.status === 'speaking' ? (
                        <button
                            type="button"
                            onClick={liveVoice.startSpeaking}
                            className="mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-primary-foreground"
                        >
                            <Mic aria-hidden="true" className="size-5" />
                            قطع پاسخ و صحبت جدید
                        </button>
                    ) : null}

                    {liveVoice.error ? (
                        <div
                            className="mt-3 rounded-lg bg-destructive/5 px-3 py-2 text-xs text-destructive"
                            role="alert"
                        >
                            {liveVoice.error}
                        </div>
                    ) : null}
                </section>
            ) : null}

            <label htmlFor="ai-message-composer" className="sr-only">
                پیام خود را بنویسید
            </label>
            <div className="flex items-end gap-2 rounded-2xl border bg-card p-2 shadow-sm focus-within:ring-2 focus-within:ring-ring/50">
                <textarea
                    ref={textareaRef}
                    id="ai-message-composer"
                    value={draft}
                    onChange={(event) => {
                        setDraft(event.target.value);
                        event.currentTarget.style.height = 'auto';
                        event.currentTarget.style.height =
                            Math.min(event.currentTarget.scrollHeight, 180) +
                            'px';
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
                    placeholder="پیام خود را بنویسید…"
                    disabled={disabled || liveVoice.active}
                    className="max-h-44 min-h-11 flex-1 resize-none bg-transparent px-2 py-2 text-sm leading-6 outline-none placeholder:text-muted-foreground disabled:opacity-60"
                />

                <button
                    type="button"
                    disabled={disabled || sending || liveVoice.active}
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
                              : 'برای تبدیل گفتار به متن، دکمه را نگه دارید'
                    }
                    aria-pressed={voice.status === 'recording'}
                    title={
                        voice.status === 'transcribing'
                            ? 'برای لغو تبدیل گفتار لمس کنید'
                            : 'برای گفتار متنی، دکمه را نگه دارید و با رهاکردن آن ضبط تمام می‌شود.'
                    }
                    className={
                        'flex size-10 shrink-0 touch-none items-center justify-center rounded-xl border transition-colors disabled:cursor-not-allowed disabled:opacity-40 ' +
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

                <button
                    type="button"
                    onClick={() => {
                        if (liveVoice.active) {
                            liveVoice.stopSession();
                        } else {
                            void liveVoice.startSession();
                        }
                    }}
                    disabled={
                        disabled ||
                        (!liveVoice.active &&
                            (sending ||
                                !['idle', 'error'].includes(voice.status)))
                    }
                    aria-label={
                        liveVoice.active
                            ? 'پایان مکالمه صوتی زنده'
                            : 'شروع مکالمه صوتی زنده'
                    }
                    aria-pressed={liveVoice.active}
                    title={
                        liveVoice.active
                            ? 'پایان جلسه صوتی'
                            : 'گفت‌وگوی نوبتی: شروع جلسه، شروع صحبت، پایان صحبت، بازبینی متن و ارسال'
                    }
                    className={
                        liveVoice.active
                            ? 'flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-primary bg-primary/10 px-3 text-primary'
                            : 'flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-xl border px-3 transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40'
                    }
                >
                    {liveVoice.status === 'requesting' ||
                    liveVoice.status === 'connecting' ? (
                        <LoaderCircle
                            aria-hidden="true"
                            className="size-4 animate-spin"
                        />
                    ) : liveVoice.active ? (
                        <Square
                            aria-hidden="true"
                            className="size-4 fill-current"
                        />
                    ) : (
                        <AudioLines aria-hidden="true" className="size-4" />
                    )}
                    <span className="hidden text-xs font-medium sm:inline">
                        {liveVoice.active ? 'گفت‌وگو فعال' : 'گفت‌وگوی زنده'}
                    </span>
                </button>

                <button
                    type="button"
                    onClick={() => void submit()}
                    disabled={
                        !sending &&
                        (disabled || liveVoice.active || !draft.trim())
                    }
                    aria-label={sending ? 'توقف پاسخ' : 'ارسال پیام'}
                    className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground transition-opacity disabled:cursor-not-allowed disabled:opacity-40"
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
            </div>

            <div className="mt-2 flex flex-wrap items-center justify-between gap-2 px-1 text-[11px] text-muted-foreground">
                <span>Enter برای ارسال · Shift + Enter برای خط جدید</span>
                {!liveVoice.active ? (
                    <span>
                        گفتار متنی: میکروفون را نگه دارید. مکالمه زنده: گفت‌وگوی
                        زنده ← شروع صحبت ← پایان صحبت ← بازبینی و ارسال.
                    </span>
                ) : (
                    <span>{liveModeLabel}</span>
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
