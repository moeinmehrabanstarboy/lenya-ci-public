import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import { Head, usePage } from '@inertiajs/react';
import {
    BrainCircuit,
    FilePlus2,
    History,
    MessageCircle,
    Plus,
    RefreshCw,
    Sparkles,
    Trash2,
} from 'lucide-react';

import AssistantComposer from '@/components/ai/assistant-composer';
import AssistantContextPanel from '@/components/ai/assistant-context-panel';
import AssistantMessage from '@/components/ai/assistant-message';
import { useAiChat } from '@/hooks/ai/use-ai-chat';
import { aiClient } from '@/lib/ai/client';
import { normalizeNavigationTargets } from '@/lib/ai/navigation';
import type {
    AiExperienceMode,
    AiFlameExpression,
    AiNavigationTarget,
    AiScope,
} from '@/lib/ai/types';
import {
    inferFlameExpressionFromText,
    type FlameAssistantStatus,
} from '@/components/ai/flame-avatar-state';

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

type SharedProps = {
    tenancy?: {
        currentWorkspace?: { id: number; name: string; type?: string } | null;
    };
};

type AvailableAiTool = {
    key: string;
    description: string;
    operation: 'read' | 'write';
    requiresApproval: boolean;
    scope: string;
    sensitivity: string;
};

export default function AssistantChat({
    variant = 'page',
    experienceMode = 'text',
    onAudioLevel,
    onAssistantTextChange,
    onAssistantStatusChange,
    onAssistantExpressionChange,
    navigationSection = 'assistant',
    hideHeader = false,
    lockPrivateScope = false,
    promptRequest = null,
    onPromptRequestComplete,
    onBeforeSend,
    onAfterSend,
    initialConversationId = null,
    lockConversation = false,
}: {
    variant?: 'page' | 'panel';
    hideHeader?: boolean;
    lockPrivateScope?: boolean;
    promptRequest?: { id: string; content: string } | null;
    onPromptRequestComplete?: (id: string) => void;
    onBeforeSend?: () => Promise<boolean>;
    onAfterSend?: () => void | Promise<void>;
    initialConversationId?: string | null;
    lockConversation?: boolean;
    experienceMode?: AiExperienceMode;
    navigationSection?:
        | 'assistant'
        | 'tools'
        | 'memory'
        | 'automation'
        | 'settings';
    onAudioLevel?: (level: number) => void;
    onAssistantTextChange?: (text: string) => void;
    onAssistantStatusChange?: (status: FlameAssistantStatus) => void;
    onAssistantExpressionChange?: (
        expression: AiFlameExpression | null,
    ) => void;
}) {
    const page = usePage<SharedProps>();
    const { tenancy } = page.props;
    const currentWorkspace = lockPrivateScope
        ? null
        : (tenancy?.currentWorkspace ?? null);
    const chat = useAiChat(currentWorkspace ? 'workspace' : 'private');
    const handledPromptRequestRef = useRef<string | null>(null);
    const handledInitialConversationRef = useRef<string | null>(null);
    const handledFixedConversationRef = useRef<string | null>(null);

    useEffect(() => {
        if (
            variant !== 'page' ||
            navigationSection !== 'assistant' ||
            lockPrivateScope
        ) {
            return;
        }

        const conversationId =
            new URL(page.url, window.location.origin).searchParams
                .get('conversation')
                ?.trim() ?? '';

        if (
            !/^[1-9][0-9]{0,14}$/.test(conversationId) ||
            handledInitialConversationRef.current === conversationId
        ) {
            return;
        }

        handledInitialConversationRef.current = conversationId;
        void chat.selectConversation(conversationId);
    }, [
        chat.selectConversation,
        lockPrivateScope,
        navigationSection,
        page.url,
        variant,
    ]);

    const handleSend = useCallback(
        async (content: string, prefetchId?: string): Promise<boolean> => {
            if (
                (initialConversationId &&
                    chat.activeConversationId !== initialConversationId) ||
                (onBeforeSend && !(await onBeforeSend()))
            ) {
                return false;
            }

            const sent = await chat.sendMessage(content, prefetchId);
            await onAfterSend?.();

            return sent;
        },
        [
            chat.activeConversationId,
            chat.sendMessage,
            initialConversationId,
            onAfterSend,
            onBeforeSend,
        ],
    );

    const handleVoiceSend = useCallback(
        async (
            content: string,
            onDelta?: (delta: string) => void,
            onComplete?: (serverMessageId: string) => void,
        ): Promise<string | null> => {
            if (
                initialConversationId &&
                chat.activeConversationId !== initialConversationId
            ) {
                return null;
            }

            const answer = await chat.sendVoiceMessage(
                content,
                onDelta,
                onComplete,
            );
            await onAfterSend?.();

            return answer;
        },
        [
            chat.activeConversationId,
            chat.sendVoiceMessage,
            initialConversationId,
            onAfterSend,
        ],
    );
    const scrollRef = useRef<HTMLDivElement>(null);
    const scrollContentRef = useRef<HTMLDivElement>(null);
    const shouldFollowRef = useRef(true);
    const saveVoiceReplyAudio = useCallback(
        async (serverMessageId: string, audio: Blob) => {
            const conversationId = chat.activeConversationId;
            if (!conversationId) {
                throw new Error('مکالمه فعال برای ذخیره صدای پاسخ پیدا نشد.');
            }

            await aiClient.storeVoiceMessageAudio(
                conversationId,
                serverMessageId,
                audio,
            );
            chat.markVoiceAudioAvailable(serverMessageId);
        },
        [chat.activeConversationId, chat.markVoiceAudioAvailable],
    );

    const [historyOpen, setHistoryOpen] = useState(false);
    const [formsOpen, setFormsOpen] = useState(false);
    const [contextOpen, setContextOpen] = useState(false);
    const [scopeChanged, setScopeChanged] = useState(false);
    const [, setLiveVoiceActive] = useState(false);
    const [navigationTargets, setNavigationTargets] = useState<
        AiNavigationTarget[]
    >([]);
    const [runtimeStatus, setRuntimeStatus] = useState<
        'loading' | 'ready' | 'unavailable' | 'error'
    >('loading');
    const [composerStatus, setComposerStatus] =
        useState<FlameAssistantStatus>('ready');
    const [outputAudioSpeaking, setOutputAudioSpeaking] = useState(false);
    const activePlaybackMessageIdsRef = useRef(new Set<string>());
    const handlePlaybackStatus = useCallback(
        (messageId: string, speaking: boolean) => {
            if (speaking) {
                activePlaybackMessageIdsRef.current.add(messageId);
            } else {
                activePlaybackMessageIdsRef.current.delete(messageId);
            }
            setOutputAudioSpeaking(
                activePlaybackMessageIdsRef.current.size > 0,
            );
        },
        [],
    );
    const [runtimeModel, setRuntimeModel] = useState('');
    const [runtimeDriver, setRuntimeDriver] = useState('');
    const [externalProcessingApproved, setExternalProcessingApproved] =
        useState(false);
    const [availableTools, setAvailableTools] = useState<AvailableAiTool[]>([]);
    const [toolsLoading, setToolsLoading] = useState(false);
    const [toolsError, setToolsError] = useState<string | null>(null);
    const toolsLoadedRef = useRef(false);
    const formsLoadedRef = useRef(false);
    const toolsRequestVersionRef = useRef(0);
    const currentWorkspaceIdRef = useRef<number | null>(
        currentWorkspace?.id ?? null,
    );
    currentWorkspaceIdRef.current = currentWorkspace?.id ?? null;

    useEffect(() => {
        if (lockPrivateScope && chat.scope !== 'private') {
            chat.newConversation();
            chat.setScope('private');
        }
    }, [chat.newConversation, chat.scope, chat.setScope, lockPrivateScope]);

    useEffect(() => {
        if (
            !initialConversationId ||
            handledFixedConversationRef.current === initialConversationId
        ) {
            return;
        }

        handledFixedConversationRef.current = initialConversationId;
        void chat.selectConversation(initialConversationId);
    }, [chat.selectConversation, initialConversationId]);

    useEffect(() => {
        if (lockConversation) {
            setHistoryOpen(false);
        }
    }, [lockConversation]);

    useEffect(() => {
        if (
            !promptRequest ||
            (lockPrivateScope && chat.scope !== 'private') ||
            (initialConversationId &&
                chat.activeConversationId !== initialConversationId)
        ) {
            return;
        }

        if (handledPromptRequestRef.current === promptRequest.id) {
            return;
        }

        handledPromptRequestRef.current = promptRequest.id;
        void handleSend(promptRequest.content).finally(() => {
            onPromptRequestComplete?.(promptRequest.id);
        });
    }, [
        chat.activeConversationId,
        chat.scope,
        handleSend,
        initialConversationId,
        lockPrivateScope,
        onPromptRequestComplete,
        promptRequest?.content,
        promptRequest?.id,
    ]);

    useLayoutEffect(() => {
        toolsRequestVersionRef.current += 1;
        toolsLoadedRef.current = false;
        formsLoadedRef.current = false;
        setAvailableTools([]);
        setToolsError(null);
        chat.resetForms();
    }, [chat.resetForms, currentWorkspace?.id]);

    const loadAvailableTools = useCallback(async (force = false) => {
        if (toolsLoadedRef.current && !force) {
            return;
        }

        toolsLoadedRef.current = true;
        const requestVersion = ++toolsRequestVersionRef.current;
        const requestedWorkspaceId = currentWorkspaceIdRef.current;
        setToolsLoading(true);
        setToolsError(null);

        try {
            const response = await aiClient.listTools<unknown>();
            if (
                requestVersion !== toolsRequestVersionRef.current ||
                requestedWorkspaceId !== currentWorkspaceIdRef.current
            ) {
                return;
            }

            const items = Array.isArray(response) ? response : [];

            setAvailableTools(
                items.flatMap((item) => {
                    if (!isRecord(item) || typeof item.key !== 'string') {
                        return [];
                    }

                    const operation =
                        item.operation === 'write' ? 'write' : 'read';

                    return [
                        {
                            key: item.key.slice(0, 100),
                            description:
                                typeof item.description === 'string'
                                    ? item.description.slice(0, 1200)
                                    : '',
                            operation,
                            requiresApproval: item.requires_approval === true,
                            scope:
                                typeof item.scope === 'string'
                                    ? item.scope
                                    : 'workspace',
                            sensitivity:
                                typeof item.sensitivity === 'string'
                                    ? item.sensitivity
                                    : 'normal',
                        },
                    ];
                }),
            );
        } catch (reason) {
            if (
                requestVersion === toolsRequestVersionRef.current &&
                requestedWorkspaceId === currentWorkspaceIdRef.current
            ) {
                toolsLoadedRef.current = false;
                setToolsError(
                    reason instanceof Error
                        ? reason.message
                        : 'فهرست ابزارهای مجاز دریافت نشد.',
                );
            }
        } finally {
            if (requestVersion === toolsRequestVersionRef.current) {
                setToolsLoading(false);
            }
        }
    }, []);

    useEffect(() => {
        setHistoryOpen(false);

        if (navigationSection === 'memory') {
            setFormsOpen(false);
            setContextOpen(true);
            return;
        }

        if (
            navigationSection === 'tools' ||
            navigationSection === 'automation'
        ) {
            setContextOpen(false);
            setFormsOpen(true);

            void loadAvailableTools();

            if (!chat.formsLoading && !formsLoadedRef.current) {
                formsLoadedRef.current = true;
                void chat.loadForms();
            }

            return;
        }

        setFormsOpen(false);
        setContextOpen(false);
    }, [
        chat.loadForms,
        loadAvailableTools,
        navigationSection,
        currentWorkspace?.id,
        chat.scope,
    ]);

    const refreshRuntimeStatus = useCallback(async () => {
        setRuntimeStatus('loading');

        try {
            const payload = await aiClient.bootstrap<unknown>();
            const root = isRecord(payload) ? payload : {};
            const runtime = isRecord(root.runtime) ? root.runtime : {};
            const driver =
                typeof runtime.driver === 'string' ? runtime.driver : '';
            const externalApproved =
                driver === 'free-api-failover' &&
                runtime.data_processing_approved === true;

            setRuntimeDriver(driver);
            setExternalProcessingApproved(externalApproved);

            const selectedModels = Array.isArray(runtime.selected_models)
                ? runtime.selected_models
                : [];
            const selected = selectedModels.find(
                (item) => isRecord(item) && typeof item.model === 'string',
            );
            const availableModels = Array.isArray(runtime.available_models)
                ? runtime.available_models
                : [];
            const fallbackModel =
                typeof availableModels[0] === 'string'
                    ? availableModels[0]
                    : '';

            setRuntimeModel(
                isRecord(selected) && typeof selected.model === 'string'
                    ? selected.model
                    : fallbackModel,
            );
            setRuntimeStatus(
                runtime.status === 'ready' ? 'ready' : 'unavailable',
            );
        } catch {
            setRuntimeModel('');
            setRuntimeDriver('');
            setExternalProcessingApproved(false);
            setRuntimeStatus('error');
        }
    }, []);

    useEffect(() => {
        if (!onAssistantTextChange) {
            return;
        }

        if (experienceMode !== 'text') {
            onAssistantTextChange('');
            return;
        }

        let latestAssistantText = '';
        for (let index = chat.messages.length - 1; index >= 0; index -= 1) {
            const message = chat.messages[index];
            if (message.role === 'assistant' && message.content.trim()) {
                latestAssistantText = message.content;
                break;
            }
        }

        onAssistantTextChange(latestAssistantText);
    }, [chat.messages, experienceMode, onAssistantTextChange]);

    useEffect(() => {
        void refreshRuntimeStatus();
    }, [refreshRuntimeStatus]);

    const latestAssistantMessage = [...chat.messages]
        .reverse()
        .find((message) => message.role === 'assistant');

    useEffect(() => {
        const responseExpression =
            latestAssistantMessage?.flameExpression ??
            (latestAssistantMessage?.status === 'complete'
                ? inferFlameExpressionFromText(latestAssistantMessage.content)
                : null);
        onAssistantExpressionChange?.(responseExpression);
    }, [
        latestAssistantMessage?.flameExpression,
        latestAssistantMessage?.content,
        latestAssistantMessage?.status,
        latestAssistantMessage?.id,
        onAssistantExpressionChange,
    ]);
    const hasRunningTool = chat.messages.some((message) =>
        message.timeline?.some((item) => item.status === 'running'),
    );
    const [replySucceeded, setReplySucceeded] = useState(false);
    const wasSendingRef = useRef(false);

    useEffect(() => {
        if (chat.sending) {
            wasSendingRef.current = true;
            setReplySucceeded(false);
            return;
        }

        if (!wasSendingRef.current) return;
        wasSendingRef.current = false;
        setReplySucceeded(latestAssistantMessage?.status === 'complete');
    }, [chat.messages, chat.sending, latestAssistantMessage?.status]);

    useEffect(() => {
        if (!replySucceeded) return;
        const timeout = window.setTimeout(() => setReplySucceeded(false), 2200);
        return () => window.clearTimeout(timeout);
    }, [replySucceeded]);

    useEffect(() => {
        const status: FlameAssistantStatus = (() => {
            if (
                runtimeStatus === 'error' ||
                runtimeStatus === 'unavailable' ||
                Boolean(chat.error) ||
                latestAssistantMessage?.status === 'error'
            ) {
                return 'error';
            }
            if (outputAudioSpeaking) return 'speaking';
            if (runtimeStatus === 'loading' || chat.loading) {
                return 'processing';
            }
            if (hasRunningTool) return 'working';
            if (chat.sending) return 'responding';
            if (replySucceeded) return 'success';
            return composerStatus;
        })();
        onAssistantStatusChange?.(status);
    }, [
        outputAudioSpeaking,
        chat.error,
        chat.loading,
        chat.messages,
        chat.sending,
        composerStatus,
        hasRunningTool,
        latestAssistantMessage?.status,
        onAssistantStatusChange,
        replySucceeded,
        runtimeStatus,
    ]);

    useEffect(() => {
        let active = true;
        setNavigationTargets([]);

        void aiClient
            .listNavigationTargets<unknown>()
            .then((result) => {
                if (active) {
                    setNavigationTargets(normalizeNavigationTargets(result));
                }
            })
            .catch(() => {
                if (active) {
                    setNavigationTargets([]);
                }
            });

        return () => {
            active = false;
        };
    }, [currentWorkspace?.id]);

    useLayoutEffect(() => {
        const element = scrollRef.current;
        if (element && shouldFollowRef.current) {
            element.scrollTop = element.scrollHeight;
        }
    }, [chat.messages]);

    useEffect(() => {
        const scrollElement = scrollRef.current;
        const contentElement = scrollContentRef.current;

        if (
            !scrollElement ||
            !contentElement ||
            typeof ResizeObserver === 'undefined'
        ) {
            return;
        }

        const observer = new ResizeObserver(() => {
            if (shouldFollowRef.current) {
                scrollElement.scrollTop = scrollElement.scrollHeight;
            }
        });

        observer.observe(contentElement);

        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (!historyOpen && !formsOpen && !contextOpen) {
            return;
        }

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setHistoryOpen(false);
                setFormsOpen(false);
                setContextOpen(false);
            }
        };

        window.addEventListener('keydown', closeOnEscape);
        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [historyOpen, formsOpen, contextOpen]);

    function handleScroll() {
        const element = scrollRef.current;
        if (!element) {
            return;
        }

        const distance =
            element.scrollHeight - element.scrollTop - element.clientHeight;
        shouldFollowRef.current = distance < 96;
    }

    function changeScope(value: AiScope) {
        toolsRequestVersionRef.current += 1;
        toolsLoadedRef.current = false;
        formsLoadedRef.current = false;
        setAvailableTools([]);
        setToolsError(null);
        chat.resetForms();
        chat.newConversation();
        chat.setScope(value);
        setContextOpen(false);
        setFormsOpen(false);
        setScopeChanged(true);
    }

    function toggleForms() {
        const opening = !formsOpen;
        setFormsOpen(opening);
        setHistoryOpen(false);
        setContextOpen(false);

        if (
            opening &&
            chat.forms.length === 0 &&
            !chat.formsLoading &&
            !formsLoadedRef.current
        ) {
            formsLoadedRef.current = true;
            void chat.loadForms();
        }
    }

    const shellClass =
        variant === 'panel'
            ? 'flex h-full min-h-0 flex-col overflow-hidden'
            : 'flex h-[calc(100dvh-7rem)] min-h-0 flex-col overflow-hidden rounded-2xl border bg-card shadow-sm';

    return (
        <>
            {variant === 'page' ? (
                <Head title="فاکی | دستیار هوشمند Lenya" />
            ) : null}
            <section
                className={shellClass}
                dir="rtl"
                aria-label="گفتگوی فاکی، دستیار هوشمند Lenya"
                data-lenya-tour-target="assistant-chat"
                data-chat-active="true"
                data-experience-mode={experienceMode}
            >
                {!hideHeader ? (
                    <header className="flex shrink-0 items-center justify-between gap-3 border-b bg-card px-4 py-3">
                        <div className="flex min-w-0 items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Sparkles
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </div>
                            <div className="min-w-0">
                                <h1 className="truncate font-bold">فاکی</h1>
                                <p className="text-xs text-muted-foreground">
                                    {currentWorkspace?.name || 'فضای شخصی'}
                                </p>
                                <p
                                    className="mt-1 flex items-center gap-1.5 text-[10px] text-muted-foreground"
                                    role="status"
                                >
                                    <span
                                        className={[
                                            'size-1.5 rounded-full',
                                            runtimeStatus === 'ready'
                                                ? 'bg-emerald-500'
                                                : runtimeStatus === 'loading'
                                                  ? 'animate-pulse bg-amber-500'
                                                  : 'bg-destructive',
                                        ].join(' ')}
                                    />
                                    {runtimeStatus === 'ready' &&
                                    runtimeDriver === 'free-api-failover' &&
                                    externalProcessingApproved
                                        ? 'سرویس ابری رایگان فعال · پردازش گفتگو بیرون از دستگاه انجام می‌شود'
                                        : runtimeStatus === 'ready' &&
                                            [
                                                'ollama-router',
                                                'ollama',
                                            ].includes(runtimeDriver)
                                          ? 'مدل محلی آماده' +
                                            (runtimeModel
                                                ? ' · ' + runtimeModel
                                                : '')
                                          : runtimeStatus === 'ready'
                                            ? 'سرویس هوش مصنوعی آماده'
                                            : runtimeStatus === 'loading'
                                              ? 'در حال بررسی سرویس هوش مصنوعی…'
                                              : runtimeStatus === 'unavailable'
                                                ? 'سرویس هوش مصنوعی در دسترس نیست'
                                                : 'وضعیت سرویس هوش مصنوعی نامشخص است'}
                                </p>
                                {runtimeStatus === 'ready' &&
                                runtimeDriver === 'free-api-failover' &&
                                externalProcessingApproved ? (
                                    <p className="mt-1 max-w-72 text-[10px] leading-4 text-amber-700 dark:text-amber-300">
                                        طبق تنظیم مدیر، متن گفتگو برای پاسخ‌گویی
                                        به ارائه‌دهنده بیرونی ارسال می‌شود.
                                    </p>
                                ) : null}
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                onClick={() => void refreshRuntimeStatus()}
                                disabled={runtimeStatus === 'loading'}
                                aria-label="بررسی دوباره وضعیت سرویس هوش مصنوعی"
                                title="بررسی وضعیت اتصال مدل محلی"
                                className="flex size-9 items-center justify-center rounded-lg border hover:bg-muted disabled:opacity-50"
                            >
                                <RefreshCw
                                    aria-hidden="true"
                                    className={[
                                        'size-4',
                                        runtimeStatus === 'loading'
                                            ? 'animate-spin'
                                            : '',
                                    ].join(' ')}
                                />
                            </button>
                            {lockPrivateScope ? (
                                <span className="rounded-lg border border-slate-700/80 px-2 py-2 text-xs text-slate-200">
                                    گفتگوی خصوصی
                                </span>
                            ) : (
                                <select
                                    aria-label="محدوده گفتگو"
                                    value={chat.scope}
                                    onChange={(event) =>
                                        changeScope(
                                            event.target.value as AiScope,
                                        )
                                    }
                                    className="max-w-36 rounded-lg border bg-slate-950 px-2 py-2 text-xs text-slate-100"
                                >
                                    <option value="private">
                                        گفتگوی خصوصی
                                    </option>
                                    <option
                                        value="workspace"
                                        disabled={!currentWorkspace}
                                    >
                                        فضای کاری جاری
                                    </option>
                                </select>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    setContextOpen((open) => {
                                        if (!open) {
                                            setFormsOpen(false);
                                            setHistoryOpen(false);
                                        }

                                        return !open;
                                    });
                                }}
                                aria-expanded={contextOpen}
                                aria-label="مدیریت حافظه و منابع دانش"
                                title="حافظه و دانش"
                                className="flex size-9 items-center justify-center rounded-lg border hover:bg-muted"
                            >
                                <BrainCircuit
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </button>
                            <button
                                type="button"
                                onClick={toggleForms}
                                aria-expanded={formsOpen}
                                aria-label="نمایش فرم‌های قابل استفاده"
                                title="فرم‌ها"
                                className="flex size-9 items-center justify-center rounded-lg border hover:bg-muted"
                            >
                                <FilePlus2
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </button>
                            {!lockConversation ? (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setHistoryOpen((open) => !open);
                                        setFormsOpen(false);
                                        setContextOpen(false);
                                    }}
                                    aria-expanded={historyOpen}
                                    aria-label="نمایش گفتگوهای قبلی"
                                    title="گفتگوهای قبلی"
                                    className={`flex size-9 items-center justify-center rounded-lg border hover:bg-muted ${variant === 'page' ? 'xl:hidden' : ''}`}
                                >
                                    <History
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </button>
                            ) : null}
                            {!lockConversation ? (
                                <button
                                    type="button"
                                    onClick={chat.newConversation}
                                    className="inline-flex size-9 items-center justify-center rounded-lg border hover:bg-muted"
                                    aria-label="گفتگوی جدید"
                                    title="گفتگوی جدید"
                                >
                                    <Plus
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </button>
                            ) : null}
                        </div>
                    </header>
                ) : null}

                {hideHeader ? (
                    <div
                        className="assistant-floating-statusbar flex shrink-0 items-start justify-between gap-2 border-b border-slate-800/80 bg-slate-950/75 px-3 py-2"
                        data-runtime-status={runtimeStatus}
                    >
                        <div className="min-w-0 flex-1">
                            <p
                                role="status"
                                className="text-[10px] leading-4 text-slate-300"
                            >
                                {runtimeStatus === 'ready' &&
                                runtimeDriver === 'free-api-failover' &&
                                externalProcessingApproved
                                    ? 'سرویس ابری رایگان فعال · پردازش گفتگو بیرون از دستگاه انجام می‌شود'
                                    : runtimeStatus === 'ready' &&
                                        ['ollama-router', 'ollama'].includes(
                                            runtimeDriver,
                                        )
                                      ? 'مدل محلی آماده' +
                                        (runtimeModel
                                            ? ' · ' + runtimeModel
                                            : '')
                                      : runtimeStatus === 'ready'
                                        ? 'سرویس هوش مصنوعی آماده'
                                        : runtimeStatus === 'loading'
                                          ? 'در حال بررسی سرویس هوش مصنوعی…'
                                          : runtimeStatus === 'unavailable'
                                            ? 'سرویس هوش مصنوعی در دسترس نیست'
                                            : 'وضعیت سرویس هوش مصنوعی نامشخص است'}
                            </p>
                            {runtimeStatus === 'ready' &&
                            runtimeDriver === 'free-api-failover' &&
                            externalProcessingApproved ? (
                                <p className="mt-1 text-[10px] leading-4 text-amber-300">
                                    طبق تنظیم مدیر، متن گفتگو برای پاسخ‌گویی به
                                    ارائه‌دهنده بیرونی ارسال می‌شود.
                                </p>
                            ) : null}
                        </div>
                        {lockPrivateScope ? (
                            <span className="shrink-0 rounded-lg border border-slate-700/80 px-2 py-2 text-[10px] text-slate-200">
                                گفتگوی خصوصی
                            </span>
                        ) : (
                            <select
                                aria-label="محدوده گفتگو"
                                value={chat.scope}
                                onChange={(event) =>
                                    changeScope(event.target.value as AiScope)
                                }
                                className="max-w-36 shrink-0 rounded-lg border border-slate-700/80 bg-slate-950 px-2 py-2 text-[10px] text-slate-100"
                            >
                                <option value="private">گفتگوی خصوصی</option>
                                <option
                                    value="workspace"
                                    disabled={!currentWorkspace}
                                >
                                    فضای کاری جاری
                                </option>
                            </select>
                        )}
                        {!lockConversation ? (
                            <button
                                type="button"
                                onClick={() => {
                                    setHistoryOpen((open) => !open);
                                    setFormsOpen(false);
                                    setContextOpen(false);
                                }}
                                aria-expanded={historyOpen}
                                aria-label="نمایش گفتگوهای قبلی"
                                title="گفتگوهای قبلی"
                                className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-slate-700/80 text-slate-200 transition-colors hover:bg-white/10"
                            >
                                <History
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </button>
                        ) : null}
                        <button
                            type="button"
                            onClick={() => {
                                formsLoadedRef.current = true;
                                void loadAvailableTools();
                                void chat.loadForms();
                                setFormsOpen((open) => !open);
                                setHistoryOpen(false);
                                setContextOpen(false);
                            }}
                            aria-expanded={formsOpen}
                            aria-label="نمایش فرم‌های قابل استفاده"
                            title="فرم‌ها و ابزارها"
                            className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-slate-700/80 text-slate-200 transition-colors hover:bg-white/10"
                        >
                            <FilePlus2 aria-hidden="true" className="size-4" />
                        </button>
                        {!lockConversation ? (
                            <button
                                type="button"
                                onClick={chat.newConversation}
                                aria-label="گفتگوی جدید"
                                title="گفتگوی جدید"
                                className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-slate-700/80 text-slate-200 transition-colors hover:bg-white/10"
                            >
                                <Plus aria-hidden="true" className="size-4" />
                            </button>
                        ) : null}
                    </div>
                ) : null}

                {formsOpen ? (
                    <section
                        className="max-h-72 shrink-0 overflow-y-auto border-b bg-muted/20 p-3"
                        aria-label={
                            navigationSection === 'automation'
                                ? 'گردش‌کارهای قابل اجرا'
                                : 'ابزارها و دستورات'
                        }
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-sm font-semibold">
                                {navigationSection === 'automation'
                                    ? 'گردش‌کارهای قابل اجرا'
                                    : 'ابزارها و دستورات'}
                            </h2>
                            <button
                                type="button"
                                onClick={() => {
                                    formsLoadedRef.current = true;
                                    void loadAvailableTools(true);
                                    void chat.loadForms();
                                }}
                                disabled={chat.formsLoading || toolsLoading}
                                className="text-xs text-primary underline-offset-2 hover:underline disabled:opacity-50"
                            >
                                تازه‌سازی
                            </button>
                        </div>
                        {navigationSection === 'automation' ? (
                            <p className="mt-2 text-[11px] leading-5 text-muted-foreground">
                                عملیات تغییردهنده فقط پس از پیش‌نمایش و تأیید
                                صریح اجرا می‌شوند.
                            </p>
                        ) : null}
                        {toolsLoading ? (
                            <p
                                className="mt-2 text-xs text-muted-foreground"
                                role="status"
                            >
                                در حال دریافت ابزارهای مجاز…
                            </p>
                        ) : null}
                        {toolsError ? (
                            <p
                                className="mt-2 text-xs text-destructive"
                                role="alert"
                            >
                                {toolsError}
                            </p>
                        ) : null}
                        <div className="mt-3 space-y-2">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-xs font-semibold">
                                    {navigationSection === 'automation'
                                        ? 'عملیات نوشتنی و تأییدشده'
                                        : 'ابزارهای مجاز این حساب'}
                                </h3>
                                <span className="text-[10px] text-muted-foreground">
                                    {availableTools
                                        .filter((tool) =>
                                            navigationSection === 'automation'
                                                ? tool.operation === 'write'
                                                : true,
                                        )
                                        .length.toLocaleString('fa-IR')}
                                    {' ابزار'}
                                </span>
                            </div>
                            {availableTools
                                .filter((tool) =>
                                    navigationSection === 'automation'
                                        ? tool.operation === 'write'
                                        : true,
                                )
                                .map((tool) => (
                                    <article
                                        key={tool.key}
                                        className="rounded-xl border bg-background p-3"
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h4
                                                className="text-xs font-semibold"
                                                dir="ltr"
                                            >
                                                {tool.key}
                                            </h4>
                                            <span className="rounded-md bg-muted px-2 py-1 text-[10px] text-muted-foreground">
                                                {tool.operation === 'write'
                                                    ? 'تغییردهنده'
                                                    : 'خواندنی'}
                                            </span>
                                            {tool.requiresApproval ? (
                                                <span className="rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-1 text-[10px] text-amber-300">
                                                    نیازمند تأیید
                                                </span>
                                            ) : null}
                                        </div>
                                        {tool.description ? (
                                            <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                                {tool.description}
                                            </p>
                                        ) : null}
                                        <p className="mt-2 text-[10px] text-muted-foreground">
                                            {tool.scope === 'workspace'
                                                ? 'محدوده فضای کاری'
                                                : 'محدوده شعبه'}
                                            {' · '}
                                            حساسیت: {tool.sensitivity}
                                        </p>
                                    </article>
                                ))}
                            {!toolsLoading &&
                            !toolsError &&
                            availableTools.filter((tool) =>
                                navigationSection === 'automation'
                                    ? tool.operation === 'write'
                                    : true,
                            ).length === 0 ? (
                                <p className="rounded-lg border border-dashed p-3 text-center text-xs text-muted-foreground">
                                    {navigationSection === 'automation'
                                        ? 'عملیات نوشتنی مجازی برای این محدوده در دسترس نیست.'
                                        : 'ابزار مجازی بر اساس دسترسی فعلی این حساب پیدا نشد.'}
                                </p>
                            ) : null}
                        </div>

                        <div className="mt-4 border-t pt-3">
                            <h3 className="text-xs font-semibold">
                                قالب‌های عملیاتی مجاز
                            </h3>
                            {chat.formsLoading ? (
                                <p
                                    className="mt-2 text-xs text-muted-foreground"
                                    role="status"
                                >
                                    در حال دریافت فرم‌های مجاز…
                                </p>
                            ) : null}
                            {chat.formsError ? (
                                <p
                                    className="mt-2 text-xs text-destructive"
                                    role="alert"
                                >
                                    {chat.formsError}
                                </p>
                            ) : null}
                            <div className="mt-2 flex flex-wrap gap-2">
                                {chat.forms.map((form) => (
                                    <button
                                        key={form.key}
                                        type="button"
                                        onClick={() => {
                                            void chat
                                                .createFormDraft(form.key)
                                                .then((created) => {
                                                    if (created) {
                                                        setFormsOpen(false);
                                                    }
                                                });
                                        }}
                                        disabled={chat.formsLoading}
                                        title={form.description}
                                        className="rounded-lg border bg-background px-3 py-2 text-right text-xs hover:bg-muted disabled:opacity-50"
                                    >
                                        {form.title}
                                    </button>
                                ))}
                                {!chat.formsLoading &&
                                !chat.formsError &&
                                chat.forms.length === 0 ? (
                                    <p className="py-2 text-xs text-muted-foreground">
                                        فعلاً قالب عملیاتی برای این حساب/فضای کاری
                                        ارائه نشده است.
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    </section>
                ) : null}

                {contextOpen ? (
                    <AssistantContextPanel
                        scope={chat.scope}
                        workspaceAvailable={Boolean(currentWorkspace)}
                        onClose={() => setContextOpen(false)}
                    />
                ) : null}

                {scopeChanged ? (
                    <p
                        className="border-b bg-muted/40 px-4 py-2 text-xs text-muted-foreground"
                        role="status"
                    >
                        محدوده گفتگوی جدید انتخاب شد. دسترسی واقعی را سرور تعیین
                        می‌کند.
                    </p>
                ) : null}

                <div className="flex min-h-0 flex-1">
                    {variant === 'page' ? (
                        <aside className="hidden w-64 shrink-0 flex-col border-l bg-muted/20 xl:flex">
                            <div className="flex items-center justify-between border-b px-3 py-3">
                                <h2 className="text-sm font-semibold">
                                    گفتگوهای اخیر
                                </h2>
                                <button
                                    type="button"
                                    onClick={() =>
                                        void chat.loadConversations(
                                            chat.conversationSearch,
                                        )
                                    }
                                    className="text-xs text-muted-foreground hover:text-foreground"
                                >
                                    تازه‌سازی
                                </button>
                            </div>
                            <div className="shrink-0 border-b p-2">
                                <input
                                    type="search"
                                    aria-label="جست‌وجوی عنوان گفتگوها"
                                    placeholder="جست‌وجو در گفتگوها"
                                    value={chat.conversationSearch}
                                    maxLength={100}
                                    autoComplete="off"
                                    onChange={(event) =>
                                        chat.searchConversations(
                                            event.target.value,
                                        )
                                    }
                                    className="min-h-9 w-full rounded-lg border bg-background px-3 py-2 text-right text-xs"
                                />
                            </div>
                            <div className="min-h-0 flex-1 space-y-1 overflow-y-auto p-2">
                                {chat.conversations.map((conversation) => (
                                    <div
                                        key={conversation.id}
                                        className="group flex items-center gap-1"
                                    >
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setHistoryOpen(false);
                                                void chat.selectConversation(
                                                    conversation.id,
                                                );
                                            }}
                                            className={`min-w-0 flex-1 rounded-lg px-3 py-2 text-right text-sm hover:bg-muted ${chat.activeConversationId === conversation.id ? 'bg-muted font-semibold' : ''}`}
                                        >
                                            <span className="block truncate">
                                                {conversation.title}
                                            </span>
                                            <span className="mt-1 block text-[11px] text-muted-foreground">
                                                {conversation.scope ===
                                                'workspace'
                                                    ? 'فضای کاری'
                                                    : 'خصوصی'}
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void chat.deleteConversation(
                                                    conversation.id,
                                                )
                                            }
                                            aria-label={`حذف گفتگوی ${conversation.title}`}
                                            className="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground opacity-0 group-hover:opacity-100 hover:bg-destructive/10 hover:text-destructive focus:opacity-100"
                                        >
                                            <Trash2
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                        </button>
                                    </div>
                                ))}
                                {chat.conversations.length === 0 ? (
                                    <p className="px-3 py-5 text-center text-xs text-muted-foreground">
                                        {chat.conversationSearch.trim()
                                            ? 'گفتگویی با این عنوان پیدا نشد.'
                                            : 'هنوز گفتگویی ثبت نشده است.'}
                                    </p>
                                ) : null}
                            </div>
                        </aside>
                    ) : null}

                    <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                        {historyOpen ? (
                            <div
                                className={`flex max-h-56 shrink-0 flex-col border-b bg-muted/20 p-2 ${variant === 'page' ? 'xl:hidden' : ''}`}
                            >
                                <input
                                    type="search"
                                    aria-label="جست‌وجوی عنوان گفتگوها"
                                    placeholder="جست‌وجو در گفتگوها"
                                    value={chat.conversationSearch}
                                    maxLength={100}
                                    autoComplete="off"
                                    onChange={(event) =>
                                        chat.searchConversations(
                                            event.target.value,
                                        )
                                    }
                                    className="mb-2 min-h-9 w-full shrink-0 rounded-lg border bg-background px-3 py-2 text-right text-xs"
                                />
                                <div className="min-h-0 flex-1 space-y-1 overflow-y-auto">
                                    {chat.conversations.map((conversation) => (
                                        <button
                                            key={conversation.id}
                                            type="button"
                                            onClick={() => {
                                                setHistoryOpen(false);
                                                void chat.selectConversation(
                                                    conversation.id,
                                                );
                                            }}
                                            className="block w-full truncate rounded-lg px-3 py-2 text-right text-sm hover:bg-muted"
                                        >
                                            {conversation.title}
                                        </button>
                                    ))}
                                    {chat.conversations.length === 0 ? (
                                        <p className="p-3 text-center text-xs text-muted-foreground">
                                            {chat.conversationSearch.trim()
                                                ? 'گفتگویی با این عنوان پیدا نشد.'
                                                : 'گفتگوی قبلی وجود ندارد.'}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        ) : null}

                        <div
                            ref={scrollRef}
                            onScroll={handleScroll}
                            className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-5 sm:px-5"
                            data-chat-messages
                            aria-live="polite"
                            aria-relevant="additions text"
                        >
                            <div
                                ref={scrollContentRef}
                                className="min-h-full space-y-5"
                            >
                                {chat.messages.length === 0 ? (
                                    variant === 'panel' ? (
                                        <>
                                            <div className="lenya-ai-experience__welcome">
                                                <div className="lenya-ai-experience__welcome-avatar">
                                                    <Sparkles
                                                        aria-hidden="true"
                                                        className="size-5"
                                                    />
                                                </div>
                                                <div className="lenya-ai-experience__welcome-bubble">
                                                    {experienceMode ===
                                                    'text' ? (
                                                        <>
                                                            <p className="font-bold">
                                                                سلام، خوش اومدی
                                                                به فاکی!
                                                            </p>
                                                            <p className="mt-2">
                                                                من اینجا هستم تا
                                                                کمکت کنم.
                                                            </p>
                                                        </>
                                                    ) : experienceMode ===
                                                      'voice-message' ? (
                                                        <>
                                                            <p className="font-bold">
                                                                پیام صوتی آماده
                                                                است.
                                                            </p>
                                                            <p className="mt-2">
                                                                دکمه میکروفون را
                                                                نگه دار و صحبت
                                                                کن.
                                                            </p>
                                                        </>
                                                    ) : (
                                                        <>
                                                            <p className="font-bold">
                                                                آماده‌ای با هم
                                                                صحبت کنیم؟
                                                            </p>
                                                            <p className="mt-2">
                                                                جلسه مکالمه زنده
                                                                را شروع کن.
                                                            </p>
                                                        </>
                                                    )}
                                                </div>
                                            </div>
                                            {experienceMode === 'text' ? (
                                                <div
                                                    className="assistant-floating-suggestions"
                                                    aria-label="پیشنهادهای شروع گفتگو"
                                                >
                                                    {[
                                                        'چه کارهایی می‌توانی انجام بدهی؟',
                                                        'امکانات لنیا را معرفی کن',
                                                        'برای شروع یک کار راهنمایی‌ام کن',
                                                    ].map((suggestion) => (
                                                        <button
                                                            key={suggestion}
                                                            type="button"
                                                            onClick={() =>
                                                                void handleSend(
                                                                    suggestion,
                                                                )
                                                            }
                                                            disabled={
                                                                chat.sending
                                                            }
                                                            className="assistant-floating-suggestion"
                                                        >
                                                            {suggestion}
                                                        </button>
                                                    ))}
                                                </div>
                                            ) : null}
                                        </>
                                    ) : (
                                        <div className="mx-auto flex min-h-full max-w-xl flex-col items-center justify-center py-8 text-center">
                                            <div className="flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                                <MessageCircle
                                                    aria-hidden="true"
                                                    className="size-8"
                                                />
                                            </div>
                                            <h2 className="mt-5 text-xl font-bold">
                                                چطور کمکتان کنم؟
                                            </h2>
                                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                                به فارسی بنویسید؛ درباره اطلاعات
                                                مجاز، گزارش‌ها و عملیات قابل
                                                تأیید گفتگو کنید.
                                            </p>
                                            <div className="mt-5 grid w-full gap-2 sm:grid-cols-2">
                                                {[
                                                    'خلاصه وضعیت فضای کاری را نشان بده',
                                                    'برای ثبت یک عملیات، اطلاعات لازم را بپرس',
                                                ].map((suggestion) => (
                                                    <button
                                                        key={suggestion}
                                                        type="button"
                                                        onClick={() =>
                                                            void handleSend(
                                                                suggestion,
                                                            )
                                                        }
                                                        disabled={chat.sending}
                                                        className="rounded-xl border bg-background px-3 py-3 text-right text-sm hover:bg-muted disabled:opacity-50"
                                                    >
                                                        {suggestion}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    )
                                ) : (
                                    chat.messages.map((message) => (
                                        <AssistantMessage
                                            key={message.id}
                                            message={message}
                                            navigationTargets={
                                                navigationTargets
                                            }
                                            displayMode={
                                                experienceMode === 'text'
                                                    ? 'text'
                                                    : experienceMode ===
                                                        'voice-message'
                                                      ? 'audio'
                                                      : 'hidden'
                                            }
                                            conversationId={
                                                chat.activeConversationId
                                            }
                                            onAudioLevel={onAudioLevel}
                                            onPlaybackChange={
                                                handlePlaybackStatus
                                            }
                                        />
                                    ))
                                )}
                            </div>
                        </div>

                        {chat.error ? (
                            variant === 'panel' ? (
                                <div
                                    className="assistant-floating-error mx-3 mb-3 sm:mx-4"
                                    role="alert"
                                    data-ai-error-state="true"
                                >
                                    <div className="assistant-floating-error__copy">
                                        <span
                                            className="assistant-floating-error__mark"
                                            aria-hidden="true"
                                        >
                                            !
                                        </span>
                                        <div className="min-w-0">
                                            <p className="assistant-floating-error__title">
                                                پاسخ کامل دریافت نشد
                                            </p>
                                            <p className="assistant-floating-error__message">
                                                {chat.error}
                                            </p>
                                            <p className="assistant-floating-error__hint">
                                                می‌توانید بدون بستن پنجره دوباره
                                                تلاش کنید.
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => void chat.retry()}
                                        disabled={chat.sending}
                                        className="assistant-floating-error__retry"
                                    >
                                        <RefreshCw
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        تلاش دوباره
                                    </button>
                                </div>
                            ) : (
                                <div
                                    className="mx-3 mb-2 rounded-lg border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive sm:mx-4"
                                    role="alert"
                                >
                                    {chat.error}
                                    <button
                                        type="button"
                                        onClick={() => void chat.retry()}
                                        disabled={chat.sending}
                                        className="mr-2 font-semibold underline underline-offset-2 disabled:opacity-50"
                                    >
                                        تلاش دوباره
                                    </button>
                                </div>
                            )
                        ) : null}

                        <AssistantComposer
                            sending={chat.sending}
                            disabled={
                                chat.loading ||
                                Boolean(
                                    initialConversationId &&
                                    chat.activeConversationId !==
                                        initialConversationId,
                                )
                            }
                            onSubmit={handleSend}
                            scope={chat.scope}
                            conversationId={chat.activeConversationId}
                            onVoiceSubmit={handleVoiceSend}
                            onBeforeVoiceSubmit={onBeforeSend}
                            onVoiceAudioReady={saveVoiceReplyAudio}
                            onAudioLevel={onAudioLevel}
                            onLiveVoiceActiveChange={setLiveVoiceActive}
                            onAssistantStatusChange={setComposerStatus}
                            experienceMode={experienceMode}
                            onStop={chat.stop}
                        />
                    </div>
                </div>

                {chat.loading ? (
                    <div
                        className="border-t px-4 py-2 text-xs text-muted-foreground"
                        role="status"
                    >
                        در حال بارگذاری گفتگو…
                    </div>
                ) : null}
            </section>
        </>
    );
}
