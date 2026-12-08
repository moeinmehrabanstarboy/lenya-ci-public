import { useRef, useState } from 'react';
import { ArrowUp, Square } from 'lucide-react';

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
                        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                            event.preventDefault();
                            void submit();
                        }
                        if (event.key === 'Escape' && sending) {
                            onStop();
                        }
                    }}
                    rows={1}
                    maxLength={12000}
                    placeholder="پیام خود را بنویسید…"
                    disabled={disabled}
                    className="max-h-44 min-h-11 flex-1 resize-none bg-transparent px-2 py-2 text-sm leading-6 outline-none placeholder:text-muted-foreground disabled:opacity-60"
                />
                <button
                    type={sending ? 'button' : 'submit'}
                    onClick={sending ? onStop : undefined}
                    disabled={!sending && (disabled || !draft.trim())}
                    aria-label={sending ? 'توقف پاسخ' : 'ارسال پیام'}
                    className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground transition-opacity disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {sending ? (
                        <Square aria-hidden="true" className="size-4 fill-current" />
                    ) : (
                        <ArrowUp aria-hidden="true" className="size-5" />
                    )}
                </button>
            </div>
            <div className="mt-2 flex flex-wrap items-center justify-between gap-2 px-1 text-[11px] text-muted-foreground">
                <span>Enter برای ارسال · Shift + Enter برای خط جدید</span>
                <span>پاسخ‌ها ممکن است نیازمند بررسی باشند.</span>
            </div>
        </form>
    );
}
