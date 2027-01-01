import { useCallback, useEffect, useRef, useState } from 'react';

import { AiApiError, aiClient } from '@/lib/ai/client';
import type {
    AiActionPreview,
    AiChatMessage,
    AiCitation,
    AiConversation,
    AiFormCatalogItem,
    AiFormDefinition,
    AiFormDraft,
    AiFlameExpression,
    AiScope,
    AiStreamEvent,
    AiTimelineItem,
} from '@/lib/ai/types';

type UnknownRecord = Record<string, unknown>;

type PendingRequest = {
    conversationId: string;
    content: string;
    requestId: string;
    assistantMessageId: string;
    prefetchId?: string;
};

function isRecord(value: unknown): value is UnknownRecord {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function asString(value: unknown, fallback = ''): string {
    return typeof value === 'string' ? value : fallback;
}

function asId(value: unknown): string | null {
    if (typeof value === 'string') {
        return value.trim() ? value : null;
    }

    return typeof value === 'number' && Number.isSafeInteger(value)
        ? String(value)
        : null;
}

function normalizeConversation(value: unknown): AiConversation | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asId(value.id);
    if (!id) {
        return null;
    }

    const scope = value.scope === 'workspace' ? 'workspace' : 'private';

    return {
        id,
        title: asString(value.title, 'گفتگوی تازه'),
        scope,
        updatedAt: asString(value.updated_at || value.updatedAt),
    };
}

function normalizeCitation(value: unknown): AiCitation | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asId(value.id ?? value.chunk_id ?? value.source_id);
    const title = asString(
        value.title ?? value.source_title ?? value.sourceTitle,
        'منبع پاسخ',
    );
    const excerpt = asString(
        value.excerpt ?? value.snippet ?? value.content_excerpt,
    );
    const rawPage = value.page ?? value.page_number;

    if (!id && !excerpt && title === 'منبع پاسخ') {
        return null;
    }

    return {
        ...(id ? { id } : {}),
        title,
        excerpt: excerpt || null,
        page:
            typeof rawPage === 'number' && Number.isFinite(rawPage)
                ? rawPage
                : null,
        sourceType: asString(value.source_type ?? value.sourceType) || null,
        navigationTargetId:
            asId(value.navigation_target_id ?? value.navigationTargetId) ??
            null,
        sourceId: asId(value.source_id ?? value.sourceId) ?? null,
        chunkId: asId(value.chunk_id ?? value.chunkId) ?? null,
        chunkReference:
            asString(value.chunk_reference ?? value.chunkReference) || null,
        sourceFilename:
            asString(value.source_filename ?? value.sourceFilename) || null,
        sourceChecksum:
            asString(value.source_checksum ?? value.sourceChecksum) || null,
        trustBoundary:
            asString(value.trust_boundary ?? value.trustBoundary) || null,
    };
}

function normalizeCitations(value: unknown): AiCitation[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.flatMap((item) => {
        const citation = normalizeCitation(item);
        return citation ? [citation] : [];
    });
}

const FLAME_GESTURES = new Set<NonNullable<AiFlameExpression['gesture']>>([
    'up-nod',
    'hard-nod',
    'soft-nod',
    'small-beat',
    'eye-lead',
    'body-lift',
    'reverse',
    'gap',
    'hold',
    'take',
    'shake',
    'tilt',
    'look-away',
    'glance',
    'lean-in',
]);

function normalizeFlameExpression(value: unknown): AiFlameExpression | null {
    if (!isRecord(value)) return null;

    const axes = ['pleasure', 'arousal', 'dominance'] as const;
    const values = axes.map((axis) => value[axis]);

    if (
        values.some(
            (axis) =>
                typeof axis !== 'number' ||
                !Number.isFinite(axis) ||
                axis < -1 ||
                axis > 1,
        )
    ) {
        return null;
    }

    const expression: AiFlameExpression = {
        pleasure: values[0] as number,
        arousal: values[1] as number,
        dominance: values[2] as number,
    };

    if (typeof value.hold === 'number' && Number.isFinite(value.hold)) {
        expression.hold = Math.min(60, Math.max(0.3, value.hold));
    }

    if (
        typeof value.gesture === 'string' &&
        FLAME_GESTURES.has(
            value.gesture as NonNullable<AiFlameExpression['gesture']>,
        )
    ) {
        expression.gesture = value.gesture as NonNullable<
            AiFlameExpression['gesture']
        >;
    }

    return expression;
}

function normalizeMessage(value: unknown): AiChatMessage | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asId(value.id);
    const role = value.role;
    if (!id || (role !== 'user' && role !== 'assistant' && role !== 'system')) {
        return null;
    }

    const metadata = isRecord(value.metadata) ? value.metadata : {};

    return {
        id,
        serverId: id,
        role,
        content: asString(value.content),
        voiceAudioAvailable: metadata.voice_audio_available === true,
        status: 'complete',
        createdAt: asString(value.created_at || value.createdAt),
        citations: normalizeCitations(
            value.citations ?? metadata.citations ?? metadata.sources,
        ),
        actionPreview:
            normalizeActionPreview(metadata.action_preview) ?? undefined,
        actionPreviews: normalizeActionPreviews(
            metadata.action_previews ??
                (metadata.action_preview ? [metadata.action_preview] : []),
        ),
        formDraft: normalizeFormDraft(metadata.form_draft) ?? undefined,
        navigationTargetId: asId(metadata.navigation_target_id) ?? undefined,
    };
}

function normalizeFormDraft(value: unknown): AiFormDraft | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asId(value.id);
    const formKey = asString(value.form_key ?? value.formKey);
    const title = asString(value.title);

    if (!id || !formKey || !title) {
        return null;
    }

    const rawFields = Array.isArray(value.fields)
        ? value.fields
        : isRecord(value.fields)
          ? Object.entries(value.fields).map(([key, field]) =>
                isRecord(field) ? { ...field, key } : null,
            )
          : [];
    const fields = rawFields.flatMap((rawField) => {
        if (!isRecord(rawField)) {
            return [];
        }

        const key = asString(rawField.key);
        if (!key) {
            return [];
        }

        const rawType = asString(rawField.type);
        const type: AiFormDraft['fields'][number]['type'] =
            rawType === 'number' ||
            rawType === 'date' ||
            rawType === 'textarea' ||
            rawType === 'select'
                ? rawType
                : rawType === 'checkbox' || rawType === 'boolean'
                  ? 'checkbox'
                  : 'text';
        const rawValue = rawField.value;
        const fieldValue =
            typeof rawValue === 'string' ||
            typeof rawValue === 'number' ||
            typeof rawValue === 'boolean'
                ? rawValue
                : null;
        const options = Array.isArray(rawField.options)
            ? rawField.options.flatMap((option) =>
                  isRecord(option) &&
                  typeof option.value === 'string' &&
                  typeof option.label === 'string'
                      ? [{ value: option.value, label: option.label }]
                      : [],
              )
            : undefined;

        return [
            {
                key,
                label: asString(rawField.label, key),
                type,
                required: rawField.required === true,
                readOnly:
                    rawField.readOnly === true || rawField.read_only === true,
                placeholder: asString(rawField.placeholder),
                value: fieldValue,
                options,
            },
        ];
    });
    const rawMissingFields = value.missingFields ?? value.missing_fields;
    const missingFields = Array.isArray(rawMissingFields)
        ? rawMissingFields.flatMap((item) =>
              typeof item === 'string'
                  ? [item]
                  : isRecord(item)
                    ? [asString(item.label ?? item.key)].filter(Boolean)
                    : [],
          )
        : [];
    const rawValidationErrors =
        value.validationErrors ?? value.validation_errors;
    const validationErrors = isRecord(rawValidationErrors)
        ? Object.fromEntries(
              Object.entries(rawValidationErrors).filter(
                  (entry): entry is [string, string] =>
                      typeof entry[1] === 'string',
              ),
          )
        : {};

    return {
        id,
        formKey,
        title,
        description: asString(value.description),
        fields,
        missingFields,
        validationErrors,
    };
}

function normalizeFormCatalogItem(value: unknown): AiFormCatalogItem | null {
    if (!isRecord(value)) {
        return null;
    }

    const key = asString(value.key ?? value.form_key ?? value.slug);
    const title = asString(value.title ?? value.label);

    if (!key.trim() || !title.trim()) {
        return null;
    }

    return {
        key,
        title,
        description: asString(value.description),
    };
}

function newId(): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return crypto.randomUUID();
    }

    return `ai-${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

function normalizeActionPreviews(value: unknown): AiActionPreview[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.flatMap((item) => {
        const preview = normalizeActionPreview(item);
        return preview ? [preview] : [];
    });
}

function normalizeActionPreview(value: unknown): AiActionPreview | null {
    if (!isRecord(value)) {
        return null;
    }

    const action = isRecord(value.action) ? value.action : value;
    const preview = isRecord(action.preview)
        ? action.preview
        : isRecord(value.preview)
          ? value.preview
          : action;
    const id = asId(action.id ?? value.id ?? preview.id);
    const snapshotHash = asString(
        action.snapshot_hash ??
            action.snapshotHash ??
            value.snapshot_hash ??
            preview.snapshot_hash ??
            preview.snapshotHash,
    );
    const rawImpact = Array.isArray(preview.impact)
        ? preview.impact
        : Array.isArray(preview.effects)
          ? preview.effects
          : [];
    const impact = rawImpact.flatMap((item) => {
        if (!isRecord(item) || typeof item.label !== 'string') {
            return [];
        }

        const displayValue = item.value ?? item.after ?? item.amount;
        if (
            typeof displayValue !== 'string' &&
            typeof displayValue !== 'number' &&
            typeof displayValue !== 'boolean'
        ) {
            return [];
        }

        return [{ label: item.label, value: String(displayValue) }];
    });

    return {
        ...(id ? { id } : {}),
        toolKey: asString(action.tool_key ?? value.tool_key),
        title: asString(
            preview.title ?? preview.label ?? action.tool_key ?? value.tool_key,
            'پیش‌نمایش عملیات',
        ),
        summary: asString(preview.summary ?? preview.description),
        risk: asString(preview.risk ?? preview.risk_level ?? action.risk),
        status: asString(action.status ?? value.status ?? preview.status),
        snapshot_hash: snapshotHash,
        impact,
    };
}

function assistantMessage(
    id: string,
    content = '',
    status: AiChatMessage['status'] = 'streaming',
): AiChatMessage {
    return {
        id,
        role: 'assistant',
        content,
        status,
        citations: [],
        timeline: [],
    };
}

export function useAiChat(initialScope: AiScope = 'private') {
    const [conversations, setConversations] = useState<AiConversation[]>([]);
    const [conversationSearch, setConversationSearch] = useState('');
    const [activeConversationId, setActiveConversationId] = useState<
        string | null
    >(null);
    const [messages, setMessages] = useState<AiChatMessage[]>([]);
    const [forms, setForms] = useState<AiFormCatalogItem[]>([]);
    const [formsLoading, setFormsLoading] = useState(false);
    const [formsError, setFormsError] = useState<string | null>(null);
    const [scope, setScope] = useState<AiScope>(initialScope);
    const [loading, setLoading] = useState(false);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const activeIdRef = useRef<string | null>(null);
    const controllerRef = useRef<AbortController | null>(null);
    const pendingRef = useRef(false);
    const sendInProgressRef = useRef(false);
    const formDraftInProgressRef = useRef(false);
    const formsRequestSequenceRef = useRef(0);
    const retryRef = useRef<PendingRequest | null>(null);
    const conversationLoadSequenceRef = useRef(0);
    const conversationSearchTimerRef = useRef<ReturnType<
        typeof setTimeout
    > | null>(null);

    const setActiveId = useCallback((id: string | null) => {
        activeIdRef.current = id;
        setActiveConversationId(id);
    }, []);

    const loadConversations = useCallback(async (search = '') => {
        const sequence = ++conversationLoadSequenceRef.current;

        setLoading(true);
        setError(null);

        try {
            const result = await aiClient.listConversations<unknown>(search);
            if (sequence !== conversationLoadSequenceRef.current) {
                return;
            }

            const root = isRecord(result) ? result : {};
            const list = Array.isArray(result)
                ? result
                : Array.isArray(root.items)
                  ? root.items
                  : Array.isArray(root.conversations)
                    ? root.conversations
                    : [];

            setConversations(
                list
                    .map(normalizeConversation)
                    .filter((item): item is AiConversation => item !== null),
            );
        } catch (reason) {
            if (sequence === conversationLoadSequenceRef.current) {
                setError(
                    reason instanceof Error
                        ? reason.message
                        : 'بارگذاری گفتگوها انجام نشد.',
                );
            }
        } finally {
            if (sequence === conversationLoadSequenceRef.current) {
                setLoading(false);
            }
        }
    }, []);

    const searchConversations = useCallback(
        (value: string) => {
            const search = value.slice(0, 100);
            conversationLoadSequenceRef.current += 1;
            setConversationSearch(search);

            if (conversationSearchTimerRef.current !== null) {
                clearTimeout(conversationSearchTimerRef.current);
            }

            conversationSearchTimerRef.current = setTimeout(() => {
                void loadConversations(search);
            }, 250);
        },
        [loadConversations],
    );

    useEffect(() => {
        void loadConversations();

        return () => {
            if (conversationSearchTimerRef.current !== null) {
                clearTimeout(conversationSearchTimerRef.current);
            }

            conversationLoadSequenceRef.current += 1;
            controllerRef.current?.abort();
        };
    }, [loadConversations]);

    const selectConversation = useCallback(
        async (id: string) => {
            if (pendingRef.current) {
                controllerRef.current?.abort();
            }

            setLoading(true);
            setError(null);

            try {
                const result = await aiClient.getConversation<unknown>(id);
                const root = isRecord(result) ? result : {};
                const conversation = normalizeConversation(
                    root.conversation ?? root,
                );
                const rawMessages = Array.isArray(root.messages)
                    ? root.messages
                    : isRecord(root.conversation) &&
                        Array.isArray(root.conversation.messages)
                      ? root.conversation.messages
                      : [];

                setActiveId(conversation?.id ?? id);
                setScope(conversation?.scope ?? 'private');
                setMessages(
                    rawMessages
                        .map(normalizeMessage)
                        .filter((item): item is AiChatMessage => item !== null),
                );
            } catch (reason) {
                setError(
                    reason instanceof Error
                        ? reason.message
                        : 'بارگذاری مکالمه انجام نشد.',
                );
            } finally {
                setLoading(false);
            }
        },
        [setActiveId],
    );

    const startConversation = useCallback(async (): Promise<string> => {
        if (activeIdRef.current) {
            return activeIdRef.current;
        }

        const result = await aiClient.createConversation<unknown>(scope);
        const root = isRecord(result) ? result : {};
        const conversation = normalizeConversation(root.conversation ?? root);

        if (!conversation) {
            throw new AiApiError('سرور شناسه گفتگوی جدید را برنگرداند.');
        }

        setConversations((current) => [
            conversation,
            ...current.filter((item) => item.id !== conversation.id),
        ]);
        setActiveId(conversation.id);

        return conversation.id;
    }, [scope, setActiveId]);

    const loadForms = useCallback(async () => {
        const requestSequence = ++formsRequestSequenceRef.current;
        setFormsLoading(true);
        setFormsError(null);

        try {
            const result = await aiClient.listForms<unknown>();
            if (requestSequence !== formsRequestSequenceRef.current) {
                return;
            }

            const root = isRecord(result) ? result : {};
            const items = Array.isArray(result)
                ? result
                : Array.isArray(root.forms)
                  ? root.forms
                  : Array.isArray(root.items)
                    ? root.items
                    : [];

            setForms(
                items
                    .map(normalizeFormCatalogItem)
                    .filter((item): item is AiFormCatalogItem => item !== null),
            );
        } catch (reason) {
            if (requestSequence === formsRequestSequenceRef.current) {
                setFormsError(
                    reason instanceof Error
                        ? reason.message
                        : 'فهرست فرم‌ها در دسترس نیست.',
                );
            }
        } finally {
            if (requestSequence === formsRequestSequenceRef.current) {
                setFormsLoading(false);
            }
        }
    }, []);

    const resetForms = useCallback(() => {
        formsRequestSequenceRef.current += 1;
        setForms([]);
        setFormsLoading(false);
        setFormsError(null);
    }, []);

    const createFormDraft = useCallback(async (formKey: string) => {
        const cleanKey = formKey.trim();
        if (!cleanKey || formDraftInProgressRef.current) {
            return false;
        }

        formDraftInProgressRef.current = true;
        setFormsError(null);

        try {
            const definitionResult =
                await aiClient.getFormDefinition<unknown>(cleanKey);
            const draftResult = await aiClient.createFormDraft<unknown>(
                cleanKey,
                newId(),
            );
            const definitionRoot = isRecord(definitionResult)
                ? definitionResult
                : {};
            const definition = isRecord(definitionRoot.form)
                ? definitionRoot.form
                : definitionRoot;
            const draftRoot = isRecord(draftResult) ? draftResult : {};
            const serverDraft = isRecord(draftRoot.draft)
                ? draftRoot.draft
                : draftRoot;

            const id = asId(serverDraft.id);
            if (!id) {
                throw new AiApiError('سرور شناسه پیش‌نویس فرم را برنگرداند.');
            }

            const definitionKey = asString(
                definition.key ?? definition.form_key,
                cleanKey,
            );
            const title = asString(
                serverDraft.title ?? definition.title ?? definition.label,
                'فرم جدید',
            );
            const draftValues = isRecord(serverDraft.fields)
                ? serverDraft.fields
                : {};
            const definitionFields = Array.isArray(definition.fields)
                ? definition.fields.map(
                      (field) =>
                          [
                              isRecord(field) ? asString(field.key) : '',
                              field,
                          ] as const,
                  )
                : isRecord(definition.fields)
                  ? Object.entries(definition.fields)
                  : [];
            const fields = definitionFields.flatMap(([rawKey, rawField]) => {
                if (!rawKey || !isRecord(rawField)) {
                    return [];
                }

                const key = asString(rawField.key, rawKey);
                const rawType = asString(rawField.type);
                const type: AiFormDefinition['fields'][number]['type'] =
                    rawType === 'textarea' ||
                    rawType === 'number' ||
                    rawType === 'date' ||
                    rawType === 'select'
                        ? rawType
                        : rawType === 'boolean' || rawType === 'checkbox'
                          ? 'checkbox'
                          : 'text';
                const rawValue = draftValues[key] ?? rawField.default;
                const value =
                    typeof rawValue === 'string' ||
                    typeof rawValue === 'number' ||
                    typeof rawValue === 'boolean'
                        ? rawValue
                        : null;
                const options = Array.isArray(rawField.options)
                    ? rawField.options.flatMap((option) =>
                          isRecord(option) &&
                          typeof option.value === 'string' &&
                          typeof option.label === 'string'
                              ? [{ value: option.value, label: option.label }]
                              : [],
                      )
                    : undefined;

                return [
                    {
                        key,
                        label: asString(rawField.label, key),
                        type,
                        required: rawField.required === true,
                        readOnly:
                            rawField.read_only === true ||
                            rawField.readOnly === true,
                        placeholder: asString(rawField.placeholder),
                        value,
                        options,
                    },
                ];
            });

            setMessages((current) => [
                ...current,
                {
                    id: newId(),
                    role: 'assistant',
                    content: `فرم «${title}» آماده تکمیل است. پس از بررسی، پیش‌نویس را ذخیره یا پیش‌نمایش کنید.`,
                    status: 'complete',
                    formDraft: {
                        id,
                        formKey: definitionKey,
                        title,
                        description: asString(
                            serverDraft.description ?? definition.description,
                        ),
                        fields,
                        missingFields: Array.isArray(serverDraft.missing_fields)
                            ? serverDraft.missing_fields.flatMap((item) => {
                                  if (typeof item === 'string') {
                                      return [item];
                                  }

                                  return isRecord(item)
                                      ? [asString(item.label ?? item.key)]
                                      : [];
                              })
                            : [],
                        validationErrors: isRecord(
                            serverDraft.validation_errors,
                        )
                            ? Object.fromEntries(
                                  Object.entries(
                                      serverDraft.validation_errors,
                                  ).filter(
                                      (entry): entry is [string, string] =>
                                          typeof entry[1] === 'string',
                                  ),
                              )
                            : {},
                    },
                },
            ]);

            return true;
        } catch (reason) {
            setFormsError(
                reason instanceof Error
                    ? reason.message
                    : 'ایجاد پیش‌نویس فرم انجام نشد.',
            );
            return false;
        } finally {
            formDraftInProgressRef.current = false;
        }
    }, []);

    const applyEvent = useCallback(
        (assistantId: string, event: AiStreamEvent) => {
            const payload = isRecord(event.data) ? event.data : {};

            setMessages((current) => {
                const index = current.findIndex(
                    (message) => message.id === assistantId,
                );
                const next = [...current];
                const currentMessage =
                    index >= 0
                        ? next[index]
                        : assistantMessage(assistantId, '', 'streaming');

                const updated: AiChatMessage = { ...currentMessage };

                if (event.type === 'message.delta' || event.type === 'delta') {
                    const delta = asString(
                        payload.delta ?? payload.content_delta ?? payload.text,
                    );
                    updated.content += delta;
                } else if (event.type === 'citation') {
                    const citation = normalizeCitation(
                        payload.citation ?? payload.source ?? payload,
                    );

                    if (citation) {
                        const citationKey =
                            citation.id ??
                            String(citation.sourceId ?? '') +
                                ':' +
                                String(citation.chunkId ?? citation.title);
                        const exists = (updated.citations ?? []).some(
                            (item) =>
                                (item.id ??
                                    String(item.sourceId ?? '') +
                                        ':' +
                                        String(item.chunkId ?? item.title)) ===
                                citationKey,
                        );

                        if (!exists) {
                            updated.citations = [
                                ...(updated.citations ?? []),
                                citation,
                            ];
                        }
                    }
                } else if (event.type === 'navigation.target_ready') {
                    updated.navigationTargetId =
                        asString(payload.target_id) || undefined;
                } else if (event.type === 'flame.expression') {
                    const expression = normalizeFlameExpression(payload);
                    if (expression) {
                        updated.flameExpression = expression;
                    }
                } else if (event.type === 'extension.started') {
                    const item: AiTimelineItem = {
                        id: asString(payload.id, newId()),
                        label: asString(
                            payload.label || payload.name,
                            'در حال پردازش ابزار',
                        ),
                        status: 'running',
                    };
                    updated.timeline = [...(updated.timeline ?? []), item];
                } else if (event.type === 'action.preview_ready') {
                    const preview = normalizeActionPreview(payload);
                    if (preview) {
                        updated.actionPreviews = [
                            ...(updated.actionPreviews ?? []),
                            preview,
                        ];
                        updated.actionPreview = preview;
                    }
                } else if (
                    event.type === 'form.draft_ready' ||
                    event.type === 'form.preview_ready'
                ) {
                    updated.formDraft =
                        normalizeFormDraft(
                            payload.draft ?? payload.form ?? payload,
                        ) ?? undefined;
                } else if (event.type === 'message.completed') {
                    const streamedMessage = isRecord(payload.message)
                        ? payload.message
                        : payload;
                    const finalContent = asString(streamedMessage.content);
                    if (finalContent) {
                        updated.content = finalContent;
                    }
                    updated.serverId =
                        asId(streamedMessage.id) ?? updated.serverId;
                    const finalMetadata = isRecord(streamedMessage.metadata)
                        ? streamedMessage.metadata
                        : {};
                    const restoredDraft = normalizeFormDraft(
                        finalMetadata.form_draft,
                    );
                    if (restoredDraft) {
                        updated.formDraft = restoredDraft;
                    }
                    const restoredAction = normalizeActionPreview(
                        finalMetadata.action_preview,
                    );
                    if (restoredAction) {
                        updated.actionPreview = restoredAction;
                    }
                    const restoredActions = normalizeActionPreviews(
                        finalMetadata.action_previews,
                    );
                    if (restoredActions.length > 0) {
                        updated.actionPreviews = restoredActions;
                        updated.actionPreview =
                            restoredActions[restoredActions.length - 1];
                    }
                    const restoredNavigationTargetId = asString(
                        finalMetadata.navigation_target_id,
                    );
                    if (restoredNavigationTargetId) {
                        updated.navigationTargetId = restoredNavigationTargetId;
                    }
                    updated.voiceAudioAvailable =
                        finalMetadata.voice_audio_available === true;
                    updated.timeline = (updated.timeline ?? []).map((item) =>
                        item.status === 'running'
                            ? { ...item, status: 'completed' }
                            : item,
                    );
                    updated.status = 'complete';
                } else if (event.type === 'error') {
                    updated.status = 'error';
                }

                if (index >= 0) {
                    next[index] = updated;
                } else {
                    next.push(updated);
                }

                return next;
            });
        },
        [],
    );

    const transmit = useCallback(
        async (
            pending: PendingRequest,
            isRetry = false,
            onDelta?: (delta: string) => void,
            onComplete?: (serverMessageId: string) => void,
        ): Promise<string | null> => {
            if (pendingRef.current) {
                return null;
            }

            pendingRef.current = true;
            setSending(true);
            setError(null);

            if (!isRetry) {
                setMessages((current) => [
                    ...current,
                    {
                        id: newId(),
                        role: 'user',
                        content: pending.content,
                        status: 'complete',
                    },
                    assistantMessage(pending.assistantMessageId),
                ]);
            } else {
                setMessages((current) =>
                    current.map((message) =>
                        message.id === pending.assistantMessageId
                            ? assistantMessage(pending.assistantMessageId)
                            : message,
                    ),
                );
            }

            const controller = new AbortController();
            controllerRef.current = controller;
            let assistantContent = '';

            try {
                await aiClient.streamMessage(
                    pending.conversationId,
                    pending.content,
                    pending.requestId,
                    controller.signal,
                    (event) => {
                        applyEvent(pending.assistantMessageId, event);
                        const payload = isRecord(event.data) ? event.data : {};

                        if (event.type === 'message.completed') {
                            const completedMessage = isRecord(payload.message)
                                ? payload.message
                                : payload;
                            const serverMessageId = asId(completedMessage.id);
                            if (serverMessageId) {
                                onComplete?.(serverMessageId);
                            }
                        }

                        if (
                            event.type === 'message.delta' ||
                            event.type === 'delta'
                        ) {
                            const delta = asString(
                                payload.delta ??
                                    payload.content_delta ??
                                    payload.text,
                            );
                            assistantContent += delta;
                            if (delta) {
                                onDelta?.(delta);
                            }
                        } else if (
                            event.type === 'message.completed' &&
                            assistantContent.trim() === ''
                        ) {
                            const message = isRecord(payload.message)
                                ? payload.message
                                : {};
                            assistantContent = asString(message.content);
                        }

                        if (event.type === 'error') {
                            const payload = isRecord(event.data)
                                ? event.data
                                : {};
                            const errors = Array.isArray(payload.errors)
                                ? payload.errors
                                : [];
                            const firstError = isRecord(errors[0])
                                ? errors[0]
                                : {};

                            throw new AiApiError(
                                asString(
                                    payload.message ?? firstError.message,
                                    'پاسخ دستیار با خطا پایان یافت. دوباره تلاش کنید.',
                                ),
                                0,
                                asString(
                                    payload.code ?? firstError.code,
                                    'stream_error',
                                ),
                            );
                        }
                    },
                    pending.prefetchId,
                );

                setMessages((current) =>
                    current.map((message) =>
                        message.id === pending.assistantMessageId &&
                        message.status === 'streaming'
                            ? { ...message, status: 'complete' }
                            : message,
                    ),
                );
                retryRef.current = null;
                return assistantContent;
            } catch (reason) {
                if (
                    controller.signal.aborted ||
                    (reason instanceof DOMException &&
                        reason.name === 'AbortError')
                ) {
                    setMessages((current) =>
                        current.map((message) =>
                            message.id === pending.assistantMessageId
                                ? { ...message, status: 'cancelled' }
                                : message,
                        ),
                    );
                    retryRef.current = {
                        ...pending,
                        requestId: newId(),
                    };
                    setError('پاسخ متوقف شد.');
                    return null;
                }

                // A stream can be cut after the server has finalized the request,
                // without the terminal SSE event reaching this client. Reusing the
                // idempotency key would then replay a terminal request forever.
                // Keep the key only when the server explicitly confirms it is still
                // processing; every other failed attempt must be retried with a new key.
                const requestStillProcessing =
                    reason instanceof AiApiError &&
                    reason.code === 'request_in_progress';

                retryRef.current = {
                    ...pending,
                    requestId: requestStillProcessing
                        ? pending.requestId
                        : newId(),
                };

                const message =
                    reason instanceof Error
                        ? reason.message
                        : 'پاسخ دستیار دریافت نشد.';

                setError(message);
                setMessages((current) =>
                    current.map((item) =>
                        item.id === pending.assistantMessageId
                            ? { ...item, status: 'error' }
                            : item,
                    ),
                );

                return null;
            } finally {
                pendingRef.current = false;
                controllerRef.current = null;
                setSending(false);
            }
        },
        [applyEvent],
    );

    const submitMessage = useCallback(
        async (
            content: string,
            onDelta?: (delta: string) => void,
            onComplete?: (serverMessageId: string) => void,
            prefetchId?: string,
        ): Promise<string | null> => {
            const cleanContent = content.trim();

            if (
                !cleanContent ||
                pendingRef.current ||
                sendInProgressRef.current
            ) {
                return null;
            }

            // Lock before the asynchronous conversation creation request to prevent
            // rapid repeated submits from creating parallel conversations.
            sendInProgressRef.current = true;

            try {
                const conversationId = await startConversation();
                const pending: PendingRequest = {
                    conversationId,
                    content: cleanContent,
                    requestId: newId(),
                    assistantMessageId: newId(),
                    ...(prefetchId ? { prefetchId } : {}),
                };

                retryRef.current = pending;
                return await transmit(pending, false, onDelta, onComplete);
            } catch (reason) {
                setError(
                    reason instanceof Error
                        ? reason.message
                        : 'گفتگوی جدید ایجاد نشد.',
                );
                return null;
            } finally {
                sendInProgressRef.current = false;
            }
        },
        [startConversation, transmit],
    );

    const sendMessage = useCallback(
        async (content: string, prefetchId?: string): Promise<boolean> =>
            (await submitMessage(content, undefined, undefined, prefetchId)) !==
            null,
        [submitMessage],
    );

    const sendVoiceMessage = submitMessage;

    const markVoiceAudioAvailable = useCallback((serverMessageId: string) => {
        setMessages((current) =>
            current.map((message) =>
                message.serverId === serverMessageId
                    ? { ...message, voiceAudioAvailable: true }
                    : message,
            ),
        );
    }, []);

    const retry = useCallback(async () => {
        const pending = retryRef.current;
        if (!pending || pendingRef.current) {
            return false;
        }

        return (await transmit(pending, true)) !== null;
    }, [transmit]);

    const stop = useCallback(() => {
        controllerRef.current?.abort();
    }, []);

    const newConversation = useCallback(() => {
        controllerRef.current?.abort();
        retryRef.current = null;
        setActiveId(null);
        setMessages([]);
        setError(null);
    }, [setActiveId]);

    const deleteConversation = useCallback(
        async (id: string) => {
            try {
                await aiClient.deleteConversation(id);
                setConversations((current) =>
                    current.filter((item) => item.id !== id),
                );

                if (activeIdRef.current === id) {
                    newConversation();
                }
            } catch (reason) {
                setError(
                    reason instanceof Error
                        ? reason.message
                        : 'حذف گفتگو انجام نشد.',
                );
            }
        },
        [newConversation],
    );

    return {
        conversations,
        activeConversationId,
        messages,
        forms,
        formsLoading,
        formsError,
        loadForms,
        resetForms,
        createFormDraft,
        scope,
        setScope,
        loading,
        sending,
        error,
        conversationSearch,
        searchConversations,
        loadConversations,
        selectConversation,
        sendMessage,
        sendVoiceMessage,
        markVoiceAudioAvailable,
        retry,
        stop,
        newConversation,
        deleteConversation,
    };
}
