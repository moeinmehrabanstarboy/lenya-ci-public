import type { AiFlameExpression } from '@/lib/ai/types';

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

export function inferFlameExpressionFromText(
    text: string,
): AiFlameExpression | null {
    const value = text.trim().toLocaleLowerCase();
    if (!value) return null;

    const includesAny = (...terms: string[]) =>
        terms.some((term) => value.includes(term));

    if (
        includesAny(
            'متأسفم',
            'معذرت',
            'درکت می‌کنم',
            'نگران نباش',
            'حق داری',
            'sorry',
            'i understand',
            'i’m sorry',
            "i'm sorry",
        )
    ) {
        return {
            pleasure: -0.12,
            arousal: -0.12,
            dominance: -0.22,
            hold: 2.8,
            gesture: 'soft-nod',
        };
    }

    if (
        includesAny(
            'سلام',
            'درود',
            'خوش اومدی',
            'خوش آمدی',
            'hello',
            'hi there',
            'good morning',
            'good evening',
        )
    ) {
        return {
            pleasure: 0.62,
            arousal: 0.24,
            dominance: 0.12,
            hold: 2.4,
            gesture: 'glance',
        };
    }

    if (
        includesAny(
            'ممنون',
            'سپاس',
            'متشکرم',
            'خواهش می‌کنم',
            'خوشحالم کمک',
            'thank you',
            'thanks',
        )
    ) {
        return {
            pleasure: 0.78,
            arousal: 0.2,
            dominance: 0.16,
            hold: 2.6,
            gesture: 'small-beat',
        };
    }

    if (
        includesAny(
            'نمی‌توانم',
            'نمی‌تونم',
            'مجاز نیست',
            'امکان ارائه',
            'خطرناک',
            'cannot help',
            "can't help",
            'not able to',
        )
    ) {
        return {
            pleasure: -0.2,
            arousal: 0.08,
            dominance: 0.48,
            hold: 3,
            gesture: 'shake',
        };
    }

    if (
        includesAny(
            'خطا',
            'اشکال',
            'ناموفق',
            'مشکل',
            'هشدار',
            'error',
            'failed',
            'warning',
            'unavailable',
        )
    ) {
        return {
            pleasure: -0.56,
            arousal: 0.18,
            dominance: 0.22,
            hold: 3.2,
            gesture: 'look-away',
        };
    }

    if (
        includesAny(
            'تبریک',
            'عالیه',
            'موفقیت',
            'با موفقیت',
            'آفرین',
            'فوق‌العاده',
            'great job',
            'congratulations',
            'successfully',
        )
    ) {
        return {
            pleasure: 0.9,
            arousal: 0.48,
            dominance: 0.3,
            hold: 3,
            gesture: 'up-nod',
        };
    }

    if (
        /[؟?]/.test(value) ||
        includesAny(
            'کدام',
            'چطور',
            'چرا',
            'آیا',
            'which option',
            'how do',
            'what do you',
        )
    ) {
        return {
            pleasure: 0.28,
            arousal: 0.38,
            dominance: -0.08,
            hold: 2.6,
            gesture: 'tilt',
        };
    }

    if (
        includesAny(
            'برای مثال',
            'به این دلیل',
            'در نتیجه',
            'نکته این است',
            'توضیح',
            'مرحله',
            'for example',
            'because',
            'therefore',
            'in summary',
        )
    ) {
        return {
            pleasure: 0.34,
            arousal: 0.06,
            dominance: 0.2,
            hold: 2.2,
            gesture: 'eye-lead',
        };
    }

    if (
        includesAny(
            'ایده',
            'داستان',
            'تصور کن',
            'طراحی',
            'خلاقانه',
            'پیشنهاد می‌کنم',
            'imagine',
            'creative',
            'idea',
        )
    ) {
        return {
            pleasure: 0.68,
            arousal: 0.42,
            dominance: 0.18,
            hold: 2.8,
            gesture: 'lean-in',
        };
    }

    return {
        pleasure: 0.18,
        arousal: 0.08,
        dominance: 0.12,
        hold: 2.1,
        gesture: 'glance',
    };
}

export const FLAME_ASSISTANT_STATUS_LABELS: Record<
    FlameAssistantStatus,
    string
> = {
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
