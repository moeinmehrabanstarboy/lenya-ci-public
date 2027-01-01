export type AiScope = 'private' | 'workspace';

export type AiExperienceMode = 'text' | 'voice-message' | 'live-voice';

export type AiMessageRole = 'user' | 'assistant' | 'system';

export type AiCitation = {
    id?: string;
    title: string;
    excerpt?: string | null;
    page?: number | null;
    sourceType?: string | null;
    navigationTargetId?: string | number | null;
    navigation_target_id?: string | number | null;
    sourceId?: string | number | null;
    chunkId?: string | number | null;
    chunkReference?: string | null;
    sourceFilename?: string | null;
    sourceChecksum?: string | null;
    trustBoundary?: string | null;
};

export type AiNavigationTarget = {
    id: string;
    label: string;
    href: string;
};

export type AiMemoryItem = {
    id: string;
    scope: AiScope;
    title: string;
    content: string;
    sensitivity: 'normal' | 'confidential';
    expiresAt?: string | null;
};

export type AiKnowledgeSource = {
    id: string;
    title: string;
    filename?: string;
    status?: string;
    fileSize?: number;
    retentionUntil?: string | null;
};

export type AiKnowledgeResult = {
    sourceId: string;
    sourceTitle: string;
    snippet: string;
    page?: number | null;
    chunkReference?: string;
    filename?: string;
    trustBoundary?: string;
};

export type AiTimelineItem = {
    id: string;
    label: string;
    status?: 'running' | 'completed' | 'failed';
    detail?: string;
};

export type AiActionImpact = {
    label: string;
    value: string;
};

export type AiActionPreview = {
    id?: string | number;
    toolKey?: string;
    title: string;
    summary?: string;
    risk?: string;
    status?: string;
    snapshot_hash?: string;
    expiresAt?: string | null;
    impact?: AiActionImpact[];
};

export type AiFormField = {
    key: string;
    label: string;
    type?: 'text' | 'number' | 'date' | 'textarea' | 'select' | 'checkbox';
    required?: boolean;
    readOnly?: boolean;
    placeholder?: string;
    value?: string | number | boolean | null;
    options?: Array<{ label: string; value: string }>;
    error?: string | null;
};

export type AiFormCatalogItem = {
    key: string;
    title: string;
    description?: string;
};

export type AiFormDefinition = AiFormCatalogItem & {
    fields: AiFormField[];
};

export type AiFormPreviewResult = {
    summary?: string;
    status?: string;
    warnings?: string[];
    impact?: AiActionImpact[];
    actionPreview?: AiActionPreview;
    actionPreviews?: AiActionPreview[];
};

export type AiFormDraft = {
    id: string | number;
    formKey: string;
    title: string;
    description?: string;
    fields: AiFormField[];
    missingFields?: string[];
    validationErrors?: Record<string, string>;
};

export type AiFlameGesture =
    | 'up-nod'
    | 'hard-nod'
    | 'soft-nod'
    | 'small-beat'
    | 'eye-lead'
    | 'body-lift'
    | 'reverse'
    | 'gap'
    | 'hold'
    | 'take'
    | 'shake'
    | 'tilt'
    | 'look-away'
    | 'glance'
    | 'lean-in';

export type AiFlameExpression = {
    pleasure: number;
    arousal: number;
    dominance: number;
    hold?: number;
    gesture?: AiFlameGesture;
};

export type AiChatMessage = {
    id: string;
    serverId?: string;
    role: AiMessageRole;
    content: string;
    voiceAudioAvailable?: boolean;
    status?: 'streaming' | 'complete' | 'error' | 'cancelled';
    citations?: AiCitation[];
    timeline?: AiTimelineItem[];
    actionPreview?: AiActionPreview;
    actionPreviews?: AiActionPreview[];
    formDraft?: AiFormDraft;
    navigationTargetId?: string;
    flameExpression?: AiFlameExpression;
    createdAt?: string;
};

export type AiConversation = {
    id: string;
    title: string;
    scope: AiScope;
    updatedAt?: string;
};

export type AiStreamEvent = {
    type: string;
    data: unknown;
};

export type AiApiEnvelope<T> = {
    data: T | null;
    meta?: { request_id?: string };
    errors?: Array<{ code?: string; field?: string; message?: string }>;
};
