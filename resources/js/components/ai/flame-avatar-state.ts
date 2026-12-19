export type FlameAssistantStatus =
    | 'sleeping'
    | 'waking'
    | 'ready'
    | 'listening'
    | 'processing'
    | 'thinking'
    | 'responding'
    | 'working'
    | 'speaking'
    | 'success'
    | 'error';

export const FLAME_ASSISTANT_STATUS_LABELS: Record<FlameAssistantStatus, string> = {
    sleeping: 'شعله در حالت خواب است.',
    waking: 'فاکی در حال بیدارشدن است.',
    ready: 'فاکی آماده دریافت پیام است.',
    listening: 'فاکی در حال گوش‌دادن است.',
    processing: 'در حال پردازش درخواست شما.',
    thinking: 'فاکی در حال فکرکردن است.',
    responding: 'فاکی در حال آماده‌کردن پاسخ است.',
    working: 'فاکی در حال اجرای عملیات است.',
    speaking: 'فاکی در حال پاسخ صوتی است.',
    success: 'درخواست با موفقیت انجام شد.',
    error: 'اتصال دستیار با مشکل روبه‌رو شده است.',
};
