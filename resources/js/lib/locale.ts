export const SUPPORTED_LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'] as const;

export type LenyaLocale = (typeof SUPPORTED_LOCALES)[number];
export type TextDirection = 'rtl' | 'ltr';

type Dictionary = Record<string, string>;

const messages: Record<LenyaLocale, Dictionary> = {
    fa: {
        'language.title': 'زبان رابط',
        'language.description': 'زبان نمایش و جهت نوشتار لنیا را انتخاب کن.',
        'language.label': 'زبان برنامه',
        'language.saving': 'در حال ذخیره زبان…',
        'language.saved': 'زبان ذخیره شد؛ صفحه در حال به‌روزرسانی است.',
        'language.failed': 'ذخیره زبان انجام نشد. دوباره تلاش کن.',
        'appearance.title': 'تنظیمات ظاهر',
        'appearance.description': 'نحوه نمایش لنیا را در این حساب انتخاب کنید.',
        'appearance.displayMode': 'حالت نمایش',
        'appearance.light': 'روشن',
        'appearance.dark': 'تاریک',
        'appearance.system': 'پیروی از سیستم',
        'palette.title': 'رنگ‌بندی لنیا',
        'palette.description': 'رنگ اصلی دکمه‌ها، نشانگرها و عناصر تعاملی را انتخاب کن.',
        'palette.label': 'انتخاب رنگ‌بندی',
        'palette.default': 'پیش‌فرض',
        'palette.defaultDescription': 'رنگ فعلی لنیا',
        'palette.orange': 'نارنجی',
        'palette.orangeDescription': 'گرم و پرانرژی',
        'palette.blue': 'آبی',
        'palette.blueDescription': 'آرام و متمرکز',
        'palette.green': 'سبز',
        'palette.greenDescription': 'متعادل و طبیعی',
        'palette.red': 'قرمز',
        'palette.redDescription': 'پررنگ و پویا',
        'palette.saved': 'رنگ‌بندی در حساب کاربری ذخیره شد.',
        'palette.local': 'همگام‌سازی حساب در دسترس نبود؛ رنگ فعلی روی این دستگاه باقی ماند.',
        'palette.select': 'انتخاب رنگ‌بندی',
    },
    en: {
        'language.title': 'Interface language',
        'language.description': 'Choose Lenya’s display language and writing direction.',
        'language.label': 'Application language',
        'language.saving': 'Saving language…',
        'language.saved': 'Language saved. Updating the page…',
        'language.failed': 'Language could not be saved. Please try again.',
        'appearance.title': 'Appearance settings',
        'appearance.description': 'Choose how Lenya looks on this account.',
        'appearance.displayMode': 'Display mode',
        'appearance.light': 'Light',
        'appearance.dark': 'Dark',
        'appearance.system': 'System',
        'palette.title': 'Lenya color palette',
        'palette.description': 'Choose the accent color used by buttons, indicators and interactive elements.',
        'palette.label': 'Choose a color palette',
        'palette.default': 'Default',
        'palette.defaultDescription': 'Current Lenya colors',
        'palette.orange': 'Orange',
        'palette.orangeDescription': 'Warm and energetic',
        'palette.blue': 'Blue',
        'palette.blueDescription': 'Calm and focused',
        'palette.green': 'Green',
        'palette.greenDescription': 'Balanced and natural',
        'palette.red': 'Red',
        'palette.redDescription': 'Bold and vivid',
        'palette.saved': 'Color palette saved to your account.',
        'palette.local': 'Account sync is unavailable; this device keeps the selected color.',
        'palette.select': 'Select color palette',
    },
    zh: {
        'language.title': '界面语言',
        'language.description': '选择 Lenya 的显示语言和文字方向。',
        'language.label': '应用语言',
        'language.saving': '正在保存语言…',
        'language.saved': '语言已保存，正在更新页面…',
        'language.failed': '无法保存语言，请重试。',
        'appearance.title': '外观设置',
        'appearance.description': '为此账户选择 Lenya 的显示方式。',
        'appearance.displayMode': '显示模式',
        'appearance.light': '浅色',
        'appearance.dark': '深色',
        'appearance.system': '跟随系统',
        'palette.title': 'Lenya 配色',
        'palette.description': '选择按钮、状态指示和交互元素使用的主题颜色。',
        'palette.label': '选择配色',
        'palette.default': '默认',
        'palette.defaultDescription': 'Lenya 当前配色',
        'palette.orange': '橙色',
        'palette.orangeDescription': '温暖而充满活力',
        'palette.blue': '蓝色',
        'palette.blueDescription': '平静而专注',
        'palette.green': '绿色',
        'palette.greenDescription': '平衡而自然',
        'palette.red': '红色',
        'palette.redDescription': '鲜明而有力',
        'palette.saved': '配色已保存到您的账户。',
        'palette.local': '账户同步暂不可用；此设备会保留所选颜色。',
        'palette.select': '选择配色',
    },
    fr: {
        'language.title': 'Langue de l’interface',
        'language.description': 'Choisissez la langue d’affichage et le sens d’écriture de Lenya.',
        'language.label': 'Langue de l’application',
        'language.saving': 'Enregistrement de la langue…',
        'language.saved': 'Langue enregistrée. Mise à jour de la page…',
        'language.failed': 'Impossible d’enregistrer la langue. Réessayez.',
        'appearance.title': 'Paramètres d’apparence',
        'appearance.description': 'Choisissez l’apparence de Lenya pour ce compte.',
        'appearance.displayMode': 'Mode d’affichage',
        'appearance.light': 'Clair',
        'appearance.dark': 'Sombre',
        'appearance.system': 'Système',
        'palette.title': 'Palette de couleurs Lenya',
        'palette.description': 'Choisissez la couleur des boutons, indicateurs et éléments interactifs.',
        'palette.label': 'Choisir une palette',
        'palette.default': 'Par défaut',
        'palette.defaultDescription': 'Couleurs actuelles de Lenya',
        'palette.orange': 'Orange',
        'palette.orangeDescription': 'Chaleureux et énergique',
        'palette.blue': 'Bleu',
        'palette.blueDescription': 'Calme et concentré',
        'palette.green': 'Vert',
        'palette.greenDescription': 'Équilibré et naturel',
        'palette.red': 'Rouge',
        'palette.redDescription': 'Vif et affirmé',
        'palette.saved': 'Palette enregistrée dans votre compte.',
        'palette.local': 'Synchronisation du compte indisponible ; cette couleur reste sur cet appareil.',
        'palette.select': 'Sélectionner une palette',
    },
    ru: {
        'language.title': 'Язык интерфейса',
        'language.description': 'Выберите язык отображения и направление письма в Lenya.',
        'language.label': 'Язык приложения',
        'language.saving': 'Сохранение языка…',
        'language.saved': 'Язык сохранён. Обновление страницы…',
        'language.failed': 'Не удалось сохранить язык. Попробуйте ещё раз.',
        'appearance.title': 'Настройки внешнего вида',
        'appearance.description': 'Выберите оформление Lenya для этой учётной записи.',
        'appearance.displayMode': 'Режим отображения',
        'appearance.light': 'Светлый',
        'appearance.dark': 'Тёмный',
        'appearance.system': 'Системный',
        'palette.title': 'Цветовая палитра Lenya',
        'palette.description': 'Выберите акцентный цвет кнопок, индикаторов и интерактивных элементов.',
        'palette.label': 'Выберите палитру',
        'palette.default': 'По умолчанию',
        'palette.defaultDescription': 'Текущие цвета Lenya',
        'palette.orange': 'Оранжевый',
        'palette.orangeDescription': 'Тёплый и энергичный',
        'palette.blue': 'Синий',
        'palette.blueDescription': 'Спокойный и сосредоточенный',
        'palette.green': 'Зелёный',
        'palette.greenDescription': 'Сбалансированный и естественный',
        'palette.red': 'Красный',
        'palette.redDescription': 'Яркий и выразительный',
        'palette.saved': 'Цветовая палитра сохранена в вашей учётной записи.',
        'palette.local': 'Синхронизация недоступна; выбранный цвет сохранён на этом устройстве.',
        'palette.select': 'Выбрать цветовую палитру',
    },
};

export function normalizeLocale(value: unknown): LenyaLocale {
    return typeof value === 'string' &&
        SUPPORTED_LOCALES.includes(value as LenyaLocale)
        ? (value as LenyaLocale)
        : 'fa';
}

export function localeDirection(value: unknown): TextDirection {
    return normalizeLocale(value) === 'fa' ? 'rtl' : 'ltr';
}

export function translate(locale: unknown, key: string): string {
    const normalized = normalizeLocale(locale);

    return messages[normalized][key] ?? messages.fa[key] ?? key;
}

function localeTag(locale: LenyaLocale): string {
    switch (locale) {
        case 'fa':
            return 'fa-IR';
        case 'zh':
            return 'zh-CN';
        case 'fr':
            return 'fr-FR';
        case 'ru':
            return 'ru-RU';
        default:
            return 'en-GB';
    }
}

function toDate(value: Date | string | number): Date | null {
    if (
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}$/.test(value)
    ) {
        const [year, month, day] = value.split('-').map(Number);

        return new Date(Date.UTC(year, month - 1, day, 12));
    }

    const date = value instanceof Date ? new Date(value.getTime()) : new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatLocaleDate(
    value: Date | string | number,
    locale: unknown,
    timeZone = 'UTC',
): string {
    const normalized = normalizeLocale(locale);
    const date = toDate(value);

    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat(localeTag(normalized), {
        calendar: normalized === 'fa' ? 'persian' : 'gregory',
        dateStyle: 'medium',
        timeZone,
    }).format(date);
}

export function formatLocaleDateTime(
    value: Date | string | number,
    locale: unknown,
    timeZone = 'UTC',
): string {
    const normalized = normalizeLocale(locale);
    const date = toDate(value);

    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat(localeTag(normalized), {
        calendar: normalized === 'fa' ? 'persian' : 'gregory',
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    }).format(date);
}
