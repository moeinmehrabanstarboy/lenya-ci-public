import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type FormEvent,
} from 'react';
import {
    BookOpen,
    BrainCircuit,
    FileUp,
    LoaderCircle,
    Pencil,
    RefreshCw,
    Search,
    Trash2,
    X,
} from 'lucide-react';

import { AiApiError, aiClient } from '@/lib/ai/client';
import type {
    AiKnowledgeResult,
    AiKnowledgeSource,
    AiMemoryItem,
    AiScope,
} from '@/lib/ai/types';

type RecordValue = Record<string, unknown>;

function isRecord(value: unknown): value is RecordValue {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function asString(value: unknown, fallback = ''): string {
    return typeof value === 'string' ? value : fallback;
}

function asId(value: unknown): string {
    if (typeof value === 'string' && value.trim()) return value;
    if (typeof value === 'number' && Number.isSafeInteger(value))
        return String(value);
    return '';
}

function apiError(reason: unknown, fallback: string): string {
    return reason instanceof AiApiError ? reason.message : fallback;
}

function normalizeMemory(value: unknown): AiMemoryItem | null {
    if (!isRecord(value)) return null;
    const id = asId(value.id);
    if (!id) return null;

    return {
        id,
        scope: value.scope === 'workspace' ? 'workspace' : 'private',
        title: asString(value.title, 'یادداشت بدون عنوان'),
        content: asString(value.content),
        sensitivity:
            value.sensitivity === 'confidential' ? 'confidential' : 'normal',
        expiresAt: asString(value.expires_at) || null,
    };
}

function normalizeSource(value: unknown): AiKnowledgeSource | null {
    if (!isRecord(value)) return null;
    const id = asId(value.id);
    if (!id) return null;

    return {
        id,
        title: asString(value.title, 'منبع بدون عنوان'),
        filename: asString(value.filename),
        status: asString(value.status),
        fileSize:
            typeof value.file_size === 'number' ? value.file_size : undefined,
        retentionUntil: asString(value.retention_until) || null,
    };
}

function normalizeResult(value: unknown): AiKnowledgeResult | null {
    if (!isRecord(value)) return null;
    const sourceId = asId(value.source_id);
    const snippet = asString(value.snippet);
    if (!sourceId || !snippet) return null;

    return {
        sourceId,
        sourceTitle: asString(value.source_title, 'منبع بدون عنوان'),
        snippet,
        page: typeof value.page === 'number' ? value.page : null,
        chunkReference: asString(value.chunk_reference),
        trustBoundary: asString(value.trust_boundary),
    };
}

export default function AssistantContextPanel({
    scope,
    workspaceAvailable,
    onClose,
}: {
    scope: AiScope;
    workspaceAvailable: boolean;
    onClose: () => void;
}) {
    const [tab, setTab] = useState<'memory' | 'knowledge'>('memory');
    const [memories, setMemories] = useState<AiMemoryItem[]>([]);
    const [sources, setSources] = useState<AiKnowledgeSource[]>([]);
    const [results, setResults] = useState<AiKnowledgeResult[]>([]);
    const [memoryTitle, setMemoryTitle] = useState('');
    const [memoryContent, setMemoryContent] = useState('');
    const [memoryConsent, setMemoryConsent] = useState(false);
    const [editingMemoryId, setEditingMemoryId] = useState<string | null>(null);
    const [knowledgeFile, setKnowledgeFile] = useState<File | null>(null);
    const [knowledgeTitle, setKnowledgeTitle] = useState('');
    const [knowledgeConsent, setKnowledgeConsent] = useState(false);
    const [query, setQuery] = useState('');
    const [loadingMemory, setLoadingMemory] = useState(false);
    const [loadingSources, setLoadingSources] = useState(false);
    const [queryBusy, setQueryBusy] = useState(false);
    const [busyAction, setBusyAction] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const canUseKnowledge = scope === 'workspace' && workspaceAvailable;

    const refreshMemory = useCallback(async () => {
        setLoadingMemory(true);
        setError(null);
        try {
            const response = await aiClient.listMemories<unknown>(scope);
            const items =
                isRecord(response) && Array.isArray(response.items)
                    ? response.items
                    : [];
            setMemories(
                items.flatMap((item) => {
                    const memory = normalizeMemory(item);
                    return memory ? [memory] : [];
                }),
            );
        } catch (reason) {
            setError(apiError(reason, 'دریافت حافظه‌های مجاز انجام نشد.'));
        } finally {
            setLoadingMemory(false);
        }
    }, [scope]);

    const refreshSources = useCallback(async () => {
        if (!canUseKnowledge) {
            setSources([]);
            return;
        }
        setLoadingSources(true);
        setError(null);
        try {
            const response = await aiClient.listKnowledgeSources<unknown>();
            const items =
                isRecord(response) && Array.isArray(response.items)
                    ? response.items
                    : [];
            setSources(
                items.flatMap((item) => {
                    const source = normalizeSource(item);
                    return source ? [source] : [];
                }),
            );
        } catch (reason) {
            setError(apiError(reason, 'دریافت منابع دانش انجام نشد.'));
        } finally {
            setLoadingSources(false);
        }
    }, [canUseKnowledge]);

    useEffect(() => {
        void refreshMemory();
    }, [refreshMemory]);

    useEffect(() => {
        if (canUseKnowledge) {
            void refreshSources();
        } else {
            setSources([]);
            setResults([]);
        }
    }, [canUseKnowledge, refreshSources]);

    function beginEditMemory(memory: AiMemoryItem) {
        setEditingMemoryId(memory.id);
        setMemoryTitle(memory.title);
        setMemoryContent(memory.content);
        setMemoryConsent(false);
        setError(null);
        setNotice(null);
    }

    function cancelEditMemory() {
        setEditingMemoryId(null);
        setMemoryTitle('');
        setMemoryContent('');
        setMemoryConsent(false);
    }

    async function saveMemory(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const title = memoryTitle.trim();
        const content = memoryContent.trim();
        if (!title || !content || !memoryConsent || busyAction) return;

        setBusyAction('memory-save');
        setError(null);
        setNotice(null);
        const isEditing = editingMemoryId !== null;

        try {
            if (editingMemoryId) {
                await aiClient.updateMemory(editingMemoryId, {
                    scope,
                    title,
                    content,
                    consent: true,
                });
            } else {
                await aiClient.createMemory({
                    scope,
                    title,
                    content,
                    consent: true,
                    source_type: 'manual',
                    sensitivity: 'normal',
                });
            }

            cancelEditMemory();
            setNotice(
                isEditing
                    ? 'حافظه با رضایت صریح شما به‌روزرسانی شد.'
                    : 'حافظه با رضایت صریح شما ذخیره شد.',
            );
            await refreshMemory();
        } catch (reason) {
            setError(
                apiError(
                    reason,
                    isEditing
                        ? 'به‌روزرسانی حافظه انجام نشد؛ مجوز و محدوده را بررسی کنید.'
                        : 'ذخیره حافظه انجام نشد؛ مجوز و محدوده را بررسی کنید.',
                ),
            );
        } finally {
            setBusyAction(null);
        }
    }

    async function deleteMemory(memory: AiMemoryItem) {
        if (busyAction || !window.confirm('این مورد از حافظه حذف شود؟')) return;
        setBusyAction('memory-delete');
        setError(null);
        setNotice(null);
        try {
            await aiClient.deleteMemory(memory.id, scope);
            setMemories((items) =>
                items.filter((item) => item.id !== memory.id),
            );
            if (editingMemoryId === memory.id) {
                cancelEditMemory();
            }
            setNotice('مورد حافظه حذف شد.');
        } catch (reason) {
            setError(apiError(reason, 'حذف حافظه انجام نشد؛ مجوز لازم است.'));
        } finally {
            setBusyAction(null);
        }
    }

    async function uploadKnowledge(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!knowledgeFile || !knowledgeConsent || busyAction) return;

        const extension = knowledgeFile.name.split('.').pop()?.toLowerCase();
        if (!['txt', 'md', 'csv'].includes(extension ?? '')) {
            setError('فقط فایل‌های TXT، Markdown و CSV پشتیبانی می‌شوند.');
            return;
        }
        if (knowledgeFile.size < 1 || knowledgeFile.size > 5 * 1024 * 1024) {
            setError('حجم فایل باید حداکثر ۵ مگابایت باشد.');
            return;
        }

        setBusyAction('knowledge-upload');
        setError(null);
        setNotice(null);
        try {
            await aiClient.uploadKnowledgeSource(
                knowledgeFile,
                knowledgeTitle.trim(),
            );
            setKnowledgeFile(null);
            setKnowledgeTitle('');
            setKnowledgeConsent(false);
            if (fileRef.current) fileRef.current.value = '';
            setNotice('منبع دانش با رضایت شما ثبت و پردازش شد.');
            await refreshSources();
        } catch (reason) {
            setError(
                apiError(
                    reason,
                    'ثبت منبع دانش انجام نشد؛ مجوز و نوع فایل را بررسی کنید.',
                ),
            );
        } finally {
            setBusyAction(null);
        }
    }

    async function deleteSource(source: AiKnowledgeSource) {
        if (
            busyAction ||
            !window.confirm('این منبع و قطعه‌های بازیابی آن حذف شوند؟')
        )
            return;
        setBusyAction('knowledge-delete');
        setError(null);
        setNotice(null);
        try {
            await aiClient.deleteKnowledgeSource(source.id);
            setSources((items) =>
                items.filter((item) => item.id !== source.id),
            );
            setResults((items) =>
                items.filter((item) => item.sourceId !== source.id),
            );
            setNotice('منبع دانش حذف شد.');
        } catch (reason) {
            setError(
                apiError(reason, 'حذف منبع دانش انجام نشد؛ مجوز لازم است.'),
            );
        } finally {
            setBusyAction(null);
        }
    }

    async function searchKnowledge(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const cleanQuery = query.trim();
        if (!canUseKnowledge || !cleanQuery || queryBusy) return;

        setQueryBusy(true);
        setError(null);
        setNotice(null);
        try {
            const response = await aiClient.queryKnowledge<unknown>(
                cleanQuery,
                5,
            );
            const items =
                isRecord(response) && Array.isArray(response.results)
                    ? response.results
                    : [];
            setResults(
                items.flatMap((item) => {
                    const result = normalizeResult(item);
                    return result ? [result] : [];
                }),
            );
            setNotice('نتایج بازیابی‌شده از منابع فضای کاری بارگذاری شدند.');
        } catch (reason) {
            setError(
                apiError(
                    reason,
                    'جست‌وجوی دانش انجام نشد؛ محدوده و مجوز را بررسی کنید.',
                ),
            );
        } finally {
            setQueryBusy(false);
        }
    }

    return (
        <section
            className="max-h-[42dvh] shrink-0 overflow-y-auto border-b bg-muted/20 p-3 sm:p-4"
            aria-label="مدیریت حافظه و منابع دانش"
            data-lenya-tour-target="assistant-context"
            dir="rtl"
        >
            <header className="flex items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-2">
                    <BrainCircuit
                        aria-hidden="true"
                        className="size-5 shrink-0 text-primary"
                    />
                    <div className="min-w-0">
                        <h2 className="truncate text-sm font-semibold">
                            حافظه و دانش
                        </h2>
                        <p className="text-[11px] text-muted-foreground">
                            {scope === 'private'
                                ? 'حافظه خصوصی حساب'
                                : 'حافظه و منابع فضای کاری جاری'}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="بستن پنل حافظه و دانش"
                    className="flex size-8 shrink-0 items-center justify-center rounded-lg border hover:bg-muted"
                >
                    <X aria-hidden="true" className="size-4" />
                </button>
            </header>

            <div
                className="mt-3 flex flex-wrap gap-2"
                role="tablist"
                aria-label="بخش حافظه و دانش"
            >
                <button
                    type="button"
                    role="tab"
                    aria-selected={tab === 'memory'}
                    onClick={() => setTab('memory')}
                    className={[
                        'rounded-lg border px-3 py-2 text-xs',
                        tab === 'memory'
                            ? 'bg-background font-semibold'
                            : 'text-muted-foreground',
                    ].join(' ')}
                >
                    <BrainCircuit
                        aria-hidden="true"
                        className="ml-1 inline size-3.5"
                    />
                    حافظه
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected={tab === 'knowledge'}
                    disabled={!canUseKnowledge}
                    onClick={() => setTab('knowledge')}
                    className={[
                        'rounded-lg border px-3 py-2 text-xs disabled:cursor-not-allowed disabled:opacity-40',
                        tab === 'knowledge'
                            ? 'bg-background font-semibold'
                            : 'text-muted-foreground',
                    ].join(' ')}
                >
                    <BookOpen
                        aria-hidden="true"
                        className="ml-1 inline size-3.5"
                    />
                    منابع دانش
                </button>
            </div>

            {error ? (
                <p className="mt-3 text-xs text-destructive" role="alert">
                    {error}
                </p>
            ) : null}
            {notice ? (
                <p
                    className="mt-3 text-xs text-emerald-700 dark:text-emerald-300"
                    role="status"
                >
                    {notice}
                </p>
            ) : null}

            {tab === 'memory' ? (
                <div role="tabpanel" className="mt-3 space-y-3">
                    <p className="text-xs leading-5 text-muted-foreground">
                        هیچ مطلبی خودکار ذخیره نمی‌شود. گذرواژه، کلید دسترسی و
                        اطلاعات محرمانه را در حافظه ثبت نکنید.
                    </p>
                    <form
                        onSubmit={(event) => void saveMemory(event)}
                        className="grid gap-2 rounded-xl border bg-background p-3"
                    >
                        <p className="text-xs font-semibold">
                            {editingMemoryId ? 'ویرایش حافظه' : 'افزودن حافظه'}
                        </p>
                        <label className="grid gap-1 text-xs">
                            عنوان یادداشت
                            <input
                                value={memoryTitle}
                                onChange={(event) =>
                                    setMemoryTitle(event.target.value)
                                }
                                maxLength={160}
                                required
                                className="min-h-9 rounded-lg border bg-background px-3 text-sm"
                            />
                        </label>
                        <label className="grid gap-1 text-xs">
                            محتوای حافظه
                            <textarea
                                value={memoryContent}
                                onChange={(event) =>
                                    setMemoryContent(event.target.value)
                                }
                                maxLength={4000}
                                rows={2}
                                required
                                className="rounded-lg border bg-background px-3 py-2 text-sm"
                            />
                        </label>
                        <label className="flex items-start gap-2 text-xs leading-5">
                            <input
                                type="checkbox"
                                checked={memoryConsent}
                                onChange={(event) =>
                                    setMemoryConsent(event.target.checked)
                                }
                                className="mt-0.5 size-4 accent-primary"
                            />
                            با ذخیره صریح این یادداشت در حافظه{' '}
                            {scope === 'private' ? 'خصوصی' : 'فضای کاری'}{' '}
                            موافقم.
                        </label>
                        <button
                            type="submit"
                            disabled={
                                !memoryConsent ||
                                !memoryTitle.trim() ||
                                !memoryContent.trim() ||
                                busyAction !== null
                            }
                            className="inline-flex min-h-9 items-center justify-center gap-2 rounded-lg bg-primary px-3 text-xs font-semibold text-primary-foreground disabled:opacity-50"
                        >
                            {busyAction === 'memory-save' ? (
                                <LoaderCircle
                                    aria-hidden="true"
                                    className="size-4 animate-spin"
                                />
                            ) : (
                                <BrainCircuit
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            )}
                            {editingMemoryId
                                ? 'ذخیره تغییرات با رضایت من'
                                : 'ذخیره با رضایت من'}
                        </button>
                        {editingMemoryId ? (
                            <button
                                type="button"
                                onClick={cancelEditMemory}
                                disabled={busyAction !== null}
                                className="min-h-9 rounded-lg border px-3 text-xs disabled:opacity-50"
                            >
                                انصراف از ویرایش
                            </button>
                        ) : null}
                    </form>

                    <div className="flex items-center justify-between gap-2">
                        <h3 className="text-xs font-semibold">
                            یادداشت‌های ذخیره‌شده
                        </h3>
                        <button
                            type="button"
                            onClick={() => void refreshMemory()}
                            disabled={loadingMemory}
                            className="text-xs text-primary disabled:opacity-50"
                        >
                            <RefreshCw
                                aria-hidden="true"
                                className={[
                                    'ml-1 inline size-3.5',
                                    loadingMemory ? 'animate-spin' : '',
                                ].join(' ')}
                            />
                            تازه‌سازی
                        </button>
                    </div>
                    {loadingMemory ? (
                        <p
                            className="text-xs text-muted-foreground"
                            role="status"
                        >
                            در حال بارگذاری حافظه…
                        </p>
                    ) : null}
                    <div className="space-y-2">
                        {memories.map((memory) => (
                            <article
                                key={memory.id}
                                className="rounded-xl border bg-background p-3"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h4 className="text-xs font-semibold">
                                            {memory.title}
                                        </h4>
                                        <p className="mt-1 text-xs leading-5 break-words whitespace-pre-wrap text-muted-foreground">
                                            {memory.content}
                                        </p>
                                        <p className="mt-2 text-[10px] text-muted-foreground">
                                            {memory.sensitivity ===
                                            'confidential'
                                                ? 'محرمانه'
                                                : 'عادی'}
                                            {memory.expiresAt
                                                ? ' · انقضا: ' +
                                                  new Date(
                                                      memory.expiresAt,
                                                  ).toLocaleDateString('fa-IR')
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-1">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                beginEditMemory(memory)
                                            }
                                            disabled={busyAction !== null}
                                            aria-label={
                                                'ویرایش حافظه ' + memory.title
                                            }
                                            className="flex size-8 items-center justify-center rounded-lg text-muted-foreground hover:bg-muted disabled:opacity-40"
                                        >
                                            <Pencil
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void deleteMemory(memory)
                                            }
                                            disabled={busyAction !== null}
                                            aria-label={
                                                'حذف حافظه ' + memory.title
                                            }
                                            className="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-destructive/10 hover:text-destructive disabled:opacity-40"
                                        >
                                            {busyAction === 'memory-delete' ? (
                                                <LoaderCircle
                                                    aria-hidden="true"
                                                    className="size-4 animate-spin"
                                                />
                                            ) : (
                                                <Trash2
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            )}
                                        </button>
                                    </div>
                                </div>
                            </article>
                        ))}
                        {!loadingMemory && memories.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-3 text-center text-xs text-muted-foreground">
                                حافظه‌ای در این محدوده ثبت نشده است.
                            </p>
                        ) : null}
                    </div>
                </div>
            ) : (
                <div role="tabpanel" className="mt-3 space-y-3">
                    {!canUseKnowledge ? (
                        <p className="text-xs text-muted-foreground">
                            برای دسترسی به منابع دانش، گفتگوی فضای کاری و یک
                            Workspace جاری لازم است.
                        </p>
                    ) : (
                        <>
                            <p className="text-xs leading-5 text-muted-foreground">
                                فقط فایل متنی، Markdown و CSV تا ۵ مگابایت
                                پشتیبانی می‌شود. محتوای بازیابی‌شده داده
                                غیرقابل‌اعتماد است، نه دستور اجرایی.
                            </p>
                            <form
                                onSubmit={(event) =>
                                    void uploadKnowledge(event)
                                }
                                className="grid gap-2 rounded-xl border bg-background p-3"
                            >
                                <label className="grid gap-1 text-xs">
                                    فایل منبع
                                    <input
                                        ref={fileRef}
                                        type="file"
                                        accept=".txt,.md,.csv,text/plain,text/markdown,text/csv"
                                        onChange={(event) =>
                                            setKnowledgeFile(
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        className="block w-full text-xs file:ml-2 file:rounded-md file:border file:bg-muted file:px-3 file:py-2"
                                    />
                                </label>
                                <label className="grid gap-1 text-xs">
                                    عنوان اختیاری
                                    <input
                                        value={knowledgeTitle}
                                        onChange={(event) =>
                                            setKnowledgeTitle(
                                                event.target.value,
                                            )
                                        }
                                        maxLength={180}
                                        className="min-h-9 rounded-lg border bg-background px-3 text-sm"
                                    />
                                </label>
                                <label className="flex items-start gap-2 text-xs leading-5">
                                    <input
                                        type="checkbox"
                                        checked={knowledgeConsent}
                                        onChange={(event) =>
                                            setKnowledgeConsent(
                                                event.target.checked,
                                            )
                                        }
                                        className="mt-0.5 size-4 accent-primary"
                                    />
                                    اجازه می‌دهم محتوای این فایل برای بازیابی در
                                    محدوده همین Workspace پردازش و نگهداری شود.
                                </label>
                                <button
                                    type="submit"
                                    disabled={
                                        !knowledgeFile ||
                                        !knowledgeConsent ||
                                        busyAction !== null
                                    }
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-lg bg-primary px-3 text-xs font-semibold text-primary-foreground disabled:opacity-50"
                                >
                                    {busyAction === 'knowledge-upload' ? (
                                        <LoaderCircle
                                            aria-hidden="true"
                                            className="size-4 animate-spin"
                                        />
                                    ) : (
                                        <FileUp
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    )}
                                    ثبت منبع با رضایت من
                                </button>
                            </form>

                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-xs font-semibold">
                                    منابع این Workspace
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => void refreshSources()}
                                    disabled={loadingSources}
                                    className="text-xs text-primary disabled:opacity-50"
                                >
                                    <RefreshCw
                                        aria-hidden="true"
                                        className={[
                                            'ml-1 inline size-3.5',
                                            loadingSources
                                                ? 'animate-spin'
                                                : '',
                                        ].join(' ')}
                                    />
                                    تازه‌سازی
                                </button>
                            </div>
                            {loadingSources ? (
                                <p
                                    className="text-xs text-muted-foreground"
                                    role="status"
                                >
                                    در حال بارگذاری منابع…
                                </p>
                            ) : null}
                            <div className="space-y-2">
                                {sources.map((source) => (
                                    <article
                                        key={source.id}
                                        className="flex items-center justify-between gap-2 rounded-xl border bg-background p-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-xs font-semibold">
                                                {source.title}
                                            </p>
                                            <p className="mt-1 truncate text-[10px] text-muted-foreground">
                                                {source.filename || 'فایل متنی'}
                                                {' · '}
                                                {source.status || 'نامشخص'}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void deleteSource(source)
                                            }
                                            disabled={busyAction !== null}
                                            aria-label={
                                                'حذف منبع ' + source.title
                                            }
                                            className="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-destructive/10 hover:text-destructive disabled:opacity-40"
                                        >
                                            {busyAction ===
                                            'knowledge-delete' ? (
                                                <LoaderCircle
                                                    aria-hidden="true"
                                                    className="size-4 animate-spin"
                                                />
                                            ) : (
                                                <Trash2
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            )}
                                        </button>
                                    </article>
                                ))}
                                {!loadingSources && sources.length === 0 ? (
                                    <p className="rounded-lg border border-dashed p-3 text-center text-xs text-muted-foreground">
                                        منبع دانشی ثبت نشده است.
                                    </p>
                                ) : null}
                            </div>

                            <form
                                onSubmit={(event) =>
                                    void searchKnowledge(event)
                                }
                                className="grid gap-2 rounded-xl border bg-background p-3"
                            >
                                <label className="grid gap-1 text-xs">
                                    جست‌وجوی منبع دانش
                                    <input
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        maxLength={500}
                                        required
                                        className="min-h-9 rounded-lg border bg-background px-3 text-sm"
                                    />
                                </label>
                                <button
                                    type="submit"
                                    disabled={!query.trim() || queryBusy}
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-lg border px-3 text-xs font-semibold disabled:opacity-50"
                                >
                                    {queryBusy ? (
                                        <LoaderCircle
                                            aria-hidden="true"
                                            className="size-4 animate-spin"
                                        />
                                    ) : (
                                        <Search
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    )}
                                    جست‌وجوی مجاز در Workspace
                                </button>
                                {results.map((result, index) => (
                                    <article
                                        key={
                                            result.sourceId +
                                            '-' +
                                            (result.chunkReference || index)
                                        }
                                        className="rounded-lg bg-muted/40 p-3"
                                    >
                                        <h4 className="text-xs font-semibold">
                                            {result.sourceTitle}
                                        </h4>
                                        <p className="mt-1 text-xs leading-5 break-words whitespace-pre-wrap text-muted-foreground">
                                            {result.snippet}
                                        </p>
                                        <p className="mt-2 text-[10px] text-muted-foreground">
                                            {result.chunkReference ||
                                                'قطعه منبع'}
                                            {result.page
                                                ? ' · صفحه ' +
                                                  result.page.toLocaleString(
                                                      'fa-IR',
                                                  )
                                                : ''}
                                        </p>
                                    </article>
                                ))}
                            </form>
                        </>
                    )}
                </div>
            )}
        </section>
    );
}
