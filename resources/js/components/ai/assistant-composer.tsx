import { useCallback, useRef, useState } from 'react';
import { ArrowUp, LoaderCircle, Mic, Square, XCircle } from 'lucide-react';

import { usePushToTalk } from '@/hooks/ai/use-push-to-talk';

export default function AssistantComposer({
    disabled,
    sending,
    onSubmit,
    onStop,
}: {
    disabled?: boolean;
    sending: boolean;
    onSubmit: (content: string) => Promise<boolean>;
    onStop: () => void;
}) {
    const [draft, setDraft] = useState('');
    const textareaRef = useRef<HTMLTextAreaElement>(null);

    const addTranscript = useCallback((transcript: string) => {
        setDraft((current) =>
            current.trim() ? `${current.trim()} ${transcript}` : transcript,
        );
        window.requestAnimationFrame(() => textareaRef.current?.focus());
    }, []);

    const voice = usePushToTalk(addTranscript);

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

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
            className="border-t bg-background p-3 sm:p-4"
            dir="rtl"
        >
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
                        event.currentTarget.style.height = `${Math.min(event.currentTarget.scrollHeight, 180)}px`;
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
                    disabled={disabled}
                    className="max-h-44 min-h-11 flex-1 resize-none bg-transparent px-2 py-2 text-sm leading-6 outline-none placeholder:text-muted-foreground disabled:opacity-60"
                />

                <button
                    type="button"
                    disabled={disabled || sending}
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
                              : 'برای ضبط صوت، دکمه را نگه دارید'
                    }
                    aria-pressed={voice.status === 'recording'}
                    title={
                        voice.status === 'transcribing'
                            ? 'برای لغو تبدیل گفتار لمس کنید'
                            : 'فقط هنگام نگه‌داشتن این دکمه ضبط انجام می‌شود'
                    }
                    className={`flex size-10 shrink-0 touch-none items-center justify-center rounded-xl border transition-colors disabled:cursor-not-allowed disabled:opacity-40 ${voice.status === 'recording' ? 'border-red-500 bg-red-500/10 text-red-600' : 'hover:bg-muted'}`}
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
                    type={sending ? 'button' : 'submit'}
                    onClick={sending ? onStop : undefined}
                    disabled={!sending && (disabled || !draft.trim())}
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
                <span>
                    {voice.status === 'recording'
                        ? 'در حال ضبط؛ برای پایان، دکمه میکروفون را رها کنید.'
                        : voice.status === 'requesting'
                          ? 'در انتظار اجازه میکروفون…'
                          : voice.status === 'transcribing'
                            ? 'در حال تبدیل گفتار؛ برای لغو، دکمه میکروفون را لمس کنید.'
                            : 'ضبط فقط با نگه‌داشتن دکمه میکروفون فعال می‌شود.'}
                </span>
            </div>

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
