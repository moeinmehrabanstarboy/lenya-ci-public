import { Bot, FileText, UserRound } from 'lucide-react';

import ActionPreviewCard from '@/components/ai/action-preview-card';
import FormDraftCard from '@/components/ai/form-draft-card';
import type { AiChatMessage } from '@/lib/ai/types';

export default function AssistantMessage({
    message,
}: {
    message: AiChatMessage;
}) {
    const isUser = message.role === 'user';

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
                className={`min-w-0 max-w-[min(90%,48rem)] rounded-2xl px-4 py-3 sm:max-w-[85%] ${
                    isUser
                        ? 'rounded-tr-md bg-primary text-primary-foreground'
                        : 'rounded-tl-md border bg-card text-card-foreground'
                }`}
            >
                <div className="whitespace-pre-wrap break-words text-sm leading-7">
                    {message.content || (message.status === 'streaming' ? 'در حال آماده‌سازی پاسخ…' : '')}
                </div>

                {message.status === 'error' ? (
                    <p className="mt-2 text-xs text-destructive">
                        پاسخ کامل دریافت نشد. امکان تلاش دوباره وجود دارد.
                    </p>
                ) : null}
                {message.status === 'cancelled' ? (
                    <p className="mt-2 text-xs text-muted-foreground">پاسخ متوقف شد.</p>
                ) : null}

                {message.timeline?.length ? (
                    <div className="mt-3 space-y-2 border-t pt-3">
                        {message.timeline.map((item) => (
                            <div key={item.id} className="flex items-center gap-2 text-xs text-muted-foreground">
                                <span className={`size-2 rounded-full ${item.status === 'failed' ? 'bg-destructive' : item.status === 'completed' ? 'bg-emerald-500' : 'animate-pulse bg-primary'}`} />
                                <span>{item.label}</span>
                                {item.detail ? <span>· {item.detail}</span> : null}
                            </div>
                        ))}
                    </div>
                ) : null}

                {message.actionPreview ? <ActionPreviewCard preview={message.actionPreview} /> : null}
                {message.formDraft ? <FormDraftCard draft={message.formDraft} /> : null}

                {message.citations?.length ? (
                    <section className="mt-3 border-t pt-3" aria-label="منابع پاسخ">
                        <p className="mb-2 flex items-center gap-2 text-xs font-semibold text-muted-foreground">
                            <FileText aria-hidden="true" className="size-3.5" />
                            منابع
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {message.citations.map((citation, index) => (
                                <details key={citation.id || `${citation.title}-${index}`} className="max-w-full rounded-lg border px-3 py-2 text-xs">
                                    <summary className="cursor-pointer font-medium">{citation.title}</summary>
                                    {citation.excerpt ? (
                                        <p className="mt-2 max-w-prose leading-6 text-muted-foreground">{citation.excerpt}</p>
                                    ) : null}
                                    {citation.page ? <p className="mt-1 text-muted-foreground">صفحه {citation.page.toLocaleString('fa-IR')}</p> : null}
                                </details>
                            ))}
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
