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
        'palette.description':
            'رنگ اصلی دکمه‌ها، نشانگرها و عناصر تعاملی را انتخاب کن.',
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
        'palette.local':
            'همگام‌سازی حساب در دسترس نبود؛ رنگ فعلی روی این دستگاه باقی ماند.',
        'palette.select': 'انتخاب رنگ‌بندی',
        'navigation.breadcrumbs': 'مسیر صفحه',
        'navigation.workspace': 'ناوبری فضای کاری',
        'navigation.quick': 'ناوبری سریع',
        'navigation.openNavigation': 'بازکردن ناوبری',
        'navigation.collapseNavigation': 'جمع‌کردن ناوبری',
        'navigation.activeWorkspace': 'فضای فعال',
        'navigation.selectedWorkspace': 'فضای کاری انتخاب‌شده',
        'navigation.commandSearch': 'جست‌وجو و فرمان‌ها',
        'navigation.sections': 'بخش‌های فضای کاری',
        'navigation.announcements': 'اعلانات',
        'navigation.unreadAnnouncements': '{count} اعلان خوانده‌نشده',
        'navigation.availableWorkspaces': 'فضاهای کاری در دسترس',
        'navigation.myWorkspaces': 'فضاهای کاری من',
        'navigation.platformManagement': 'مدیریت پلتفرم',
        'navigation.adminPanel': 'پنل مدیریت لنیا',
        'navigation.activeBranches': 'شعب فعال',
        'navigation.managerWorkspace': 'فضای مدیریتی',
        'navigation.openAll': 'بازکردن همه بخش‌ها',
        'navigation.all': 'همه',
        'workspace.active': 'فضای کاری فعال',
        'workspace.changing': 'در حال تغییر فضای کاری فعال',
        'workspace.change': 'تغییر فضای کاری فعال',
        'workspace.personal': 'شخصی',
        'workspace.business': 'کسب‌وکار',
        'user.settings': 'تنظیمات',
        'user.logout': 'خروج از حساب',
        'header.skipToMain': 'رفتن به محتوای اصلی',
        'header.openNavigation': 'باز کردن منوی ناوبری',
        'header.goDashboard': 'رفتن به داشبورد لنیا',
        'header.desktopNavigation': 'پیمایش دسکتاپ',
        'header.accountMenu': 'منوی حساب کاربری',
        'header.dashboard': 'داشبورد',
        'header.projectRepository': 'مخزن پروژه',
        'header.documentation': 'مستندات',
        'navigation.platformTagline': 'محیط یکپارچه مدیریت لنیا',
        'navigation.activeUsersAndPoints': 'کاربران و کیف امتیاز',
        'navigation.manageAnnouncements': 'مدیریت اعلانات',
        'navigation.adminOverview': "نمای کلی مدیریت",
        'navigation.adminGrowth': "مرکز رشد و بازاریابی",
        'navigation.adminMissions': "مأموریت‌ها و پاداش‌ها",
        'navigation.adminArticles': "انتشار مقاله",
        'navigation.adminContent': "محتوای صفحات سایت",
        'navigation.adminMedia': "کتابخانه رسانه",
        'navigation.adminPlans': "پلن‌ها و اشتراک‌ها",
        'navigation.adminLeads': "سرنخ‌های فروش",
        'navigation.adminCampaigns': "کمپین‌ها",
        'navigation.adminExperiments': "آزمایش‌ها",
        'navigation.adminDemos': "سناریوهای نمایشی",
        'navigation.adminMarketingAssistant': "دستیار بازاریابی",
        'navigation.adminIndustries': "صنایع و دسته‌ها",
        'navigation.current': "فعال",
        'navigation.currentLocation': "اینجا هستید",
    },
    en: {
        'language.title': 'Interface language',
        'language.description':
            'Choose Lenya’s display language and writing direction.',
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
        'palette.description':
            'Choose the accent color used by buttons, indicators and interactive elements.',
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
        'palette.local':
            'Account sync is unavailable; this device keeps the selected color.',
        'palette.select': 'Select color palette',
        'navigation.breadcrumbs': 'Page path',
        'navigation.workspace': 'Workspace navigation',
        'navigation.quick': 'Quick navigation',
        'navigation.openNavigation': 'Open navigation',
        'navigation.collapseNavigation': 'Collapse navigation',
        'navigation.activeWorkspace': 'Active workspace',
        'navigation.selectedWorkspace': 'Selected workspace',
        'navigation.commandSearch': 'Search and commands',
        'navigation.sections': 'Workspace sections',
        'navigation.announcements': 'Announcements',
        'navigation.unreadAnnouncements': '{count} unread announcements',
        'navigation.availableWorkspaces': 'Available workspaces',
        'navigation.myWorkspaces': 'My workspaces',
        'navigation.platformManagement': 'Platform management',
        'navigation.adminPanel': 'Lenya admin panel',
        'navigation.activeBranches': 'Active branches',
        'navigation.managerWorkspace': 'Management workspace',
        'navigation.openAll': 'Open all sections',
        'navigation.all': 'All',
        'workspace.active': 'Active workspace',
        'workspace.changing': 'Changing active workspace',
        'workspace.change': 'Change active workspace',
        'workspace.personal': 'Personal',
        'workspace.business': 'Business',
        'user.settings': 'Settings',
        'user.logout': 'Sign out',
        'header.skipToMain': 'Skip to main content',
        'header.openNavigation': 'Open navigation menu',
        'header.goDashboard': 'Go to Lenya dashboard',
        'header.desktopNavigation': 'Desktop navigation',
        'header.accountMenu': 'Account menu',
        'header.dashboard': 'Dashboard',
        'header.projectRepository': 'Project repository',
        'header.documentation': 'Documentation',
        'navigation.platformTagline': 'Unified Lenya workspace',
        'navigation.activeUsersAndPoints': 'Users and points wallet',
        'navigation.manageAnnouncements': 'Manage announcements',
        'navigation.adminOverview': "Admin overview",
        'navigation.adminGrowth': "Growth & marketing",
        'navigation.adminMissions': "Missions & rewards",
        'navigation.adminArticles': "Article publishing",
        'navigation.adminContent': "Website content",
        'navigation.adminMedia': "Media library",
        'navigation.adminPlans': "Plans & subscriptions",
        'navigation.adminLeads': "Sales leads",
        'navigation.adminCampaigns': "Campaigns",
        'navigation.adminExperiments': "Experiments",
        'navigation.adminDemos': "Demo scenarios",
        'navigation.adminMarketingAssistant': "Marketing assistant",
        'navigation.adminIndustries': "Industries & categories",
        'navigation.current': "Active",
        'navigation.currentLocation': "You are here",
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
        'navigation.breadcrumbs': '页面路径',
        'navigation.workspace': '工作区导航',
        'navigation.quick': '快速导航',
        'navigation.openNavigation': '打开导航',
        'navigation.collapseNavigation': '收起导航',
        'navigation.activeWorkspace': '当前工作区',
        'navigation.selectedWorkspace': '已选择的工作区',
        'navigation.commandSearch': '搜索和命令',
        'navigation.sections': '工作区栏目',
        'navigation.announcements': '公告',
        'navigation.unreadAnnouncements': '{count} 条未读公告',
        'navigation.availableWorkspaces': '可用工作区',
        'navigation.myWorkspaces': '我的工作区',
        'navigation.platformManagement': '平台管理',
        'navigation.adminPanel': 'Lenya 管理面板',
        'navigation.activeBranches': '活跃分支',
        'navigation.managerWorkspace': '管理工作区',
        'navigation.openAll': '打开所有栏目',
        'navigation.all': '全部',
        'workspace.active': '当前工作区',
        'workspace.changing': '正在切换工作区',
        'workspace.change': '切换当前工作区',
        'workspace.personal': '个人',
        'workspace.business': '企业',
        'user.settings': '设置',
        'user.logout': '退出登录',
        'header.skipToMain': '跳转到主要内容',
        'header.openNavigation': '打开导航菜单',
        'header.goDashboard': '前往 Lenya 仪表板',
        'header.desktopNavigation': '桌面导航',
        'header.accountMenu': '账户菜单',
        'header.dashboard': '仪表板',
        'header.projectRepository': '项目仓库',
        'header.documentation': '文档',
        'navigation.platformTagline': 'Lenya 一体化管理平台',
        'navigation.activeUsersAndPoints': '用户和积分钱包',
        'navigation.manageAnnouncements': '公告管理',
        'navigation.adminOverview': "管理概览",
        'navigation.adminGrowth': "增长与营销",
        'navigation.adminMissions': "任务与奖励",
        'navigation.adminArticles': "文章发布",
        'navigation.adminContent': "网站内容",
        'navigation.adminMedia': "媒体库",
        'navigation.adminPlans': "套餐与订阅",
        'navigation.adminLeads': "销售线索",
        'navigation.adminCampaigns': "营销活动",
        'navigation.adminExperiments': "实验",
        'navigation.adminDemos': "演示场景",
        'navigation.adminMarketingAssistant': "营销助手",
        'navigation.adminIndustries': "行业与类别",
        'navigation.current': "当前",
        'navigation.currentLocation': "您在这里",
    },
    fr: {
        'language.title': 'Langue de l’interface',
        'language.description':
            'Choisissez la langue d’affichage et le sens d’écriture de Lenya.',
        'language.label': 'Langue de l’application',
        'language.saving': 'Enregistrement de la langue…',
        'language.saved': 'Langue enregistrée. Mise à jour de la page…',
        'language.failed': 'Impossible d’enregistrer la langue. Réessayez.',
        'appearance.title': 'Paramètres d’apparence',
        'appearance.description':
            'Choisissez l’apparence de Lenya pour ce compte.',
        'appearance.displayMode': 'Mode d’affichage',
        'appearance.light': 'Clair',
        'appearance.dark': 'Sombre',
        'appearance.system': 'Système',
        'palette.title': 'Palette de couleurs Lenya',
        'palette.description':
            'Choisissez la couleur des boutons, indicateurs et éléments interactifs.',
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
        'palette.local':
            'Synchronisation du compte indisponible ; cette couleur reste sur cet appareil.',
        'palette.select': 'Sélectionner une palette',
        'navigation.breadcrumbs': 'Fil d’Ariane',
        'navigation.workspace': 'Navigation de l’espace de travail',
        'navigation.quick': 'Navigation rapide',
        'navigation.openNavigation': 'Ouvrir la navigation',
        'navigation.collapseNavigation': 'Réduire la navigation',
        'navigation.activeWorkspace': 'Espace actif',
        'navigation.selectedWorkspace': 'Espace de travail sélectionné',
        'navigation.commandSearch': 'Recherche et commandes',
        'navigation.sections': 'Sections de l’espace de travail',
        'navigation.announcements': 'Annonces',
        'navigation.unreadAnnouncements': '{count} annonces non lues',
        'navigation.availableWorkspaces': 'Espaces disponibles',
        'navigation.myWorkspaces': 'Mes espaces de travail',
        'navigation.platformManagement': 'Gestion de la plateforme',
        'navigation.adminPanel': 'Panneau d’administration Lenya',
        'navigation.activeBranches': 'Succursales actives',
        'navigation.managerWorkspace': 'Espace de gestion',
        'navigation.openAll': 'Ouvrir toutes les sections',
        'navigation.all': 'Tout',
        'workspace.active': 'Espace de travail actif',
        'workspace.changing': 'Changement de l’espace actif',
        'workspace.change': 'Changer d’espace actif',
        'workspace.personal': 'Personnel',
        'workspace.business': 'Entreprise',
        'user.settings': 'Paramètres',
        'user.logout': 'Se déconnecter',
        'header.skipToMain': 'Aller au contenu principal',
        'header.openNavigation': 'Ouvrir le menu de navigation',
        'header.goDashboard': 'Accéder au tableau de bord Lenya',
        'header.desktopNavigation': 'Navigation de bureau',
        'header.accountMenu': 'Menu du compte',
        'header.dashboard': 'Tableau de bord',
        'header.projectRepository': 'Dépôt du projet',
        'header.documentation': 'Documentation',
        'navigation.platformTagline': 'Espace de gestion intégré Lenya',
        'navigation.activeUsersAndPoints':
            'Utilisateurs et portefeuille de points',
        'navigation.manageAnnouncements': 'Gérer les annonces',
        'navigation.adminOverview': "Vue d’ensemble de l’administration",
        'navigation.adminGrowth': "Croissance et marketing",
        'navigation.adminMissions': "Missions et récompenses",
        'navigation.adminArticles': "Publication d’articles",
        'navigation.adminContent': "Contenu du site",
        'navigation.adminMedia': "Médiathèque",
        'navigation.adminPlans': "Offres et abonnements",
        'navigation.adminLeads': "Prospects commerciaux",
        'navigation.adminCampaigns': "Campagnes",
        'navigation.adminExperiments': "Expériences",
        'navigation.adminDemos': "Scénarios de démonstration",
        'navigation.adminMarketingAssistant': "Assistant marketing",
        'navigation.adminIndustries': "Secteurs et catégories",
        'navigation.current': "Actif",
        'navigation.currentLocation': "Vous êtes ici",
    },
    ru: {
        'language.title': 'Язык интерфейса',
        'language.description':
            'Выберите язык отображения и направление письма в Lenya.',
        'language.label': 'Язык приложения',
        'language.saving': 'Сохранение языка…',
        'language.saved': 'Язык сохранён. Обновление страницы…',
        'language.failed': 'Не удалось сохранить язык. Попробуйте ещё раз.',
        'appearance.title': 'Настройки внешнего вида',
        'appearance.description':
            'Выберите оформление Lenya для этой учётной записи.',
        'appearance.displayMode': 'Режим отображения',
        'appearance.light': 'Светлый',
        'appearance.dark': 'Тёмный',
        'appearance.system': 'Системный',
        'palette.title': 'Цветовая палитра Lenya',
        'palette.description':
            'Выберите акцентный цвет кнопок, индикаторов и интерактивных элементов.',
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
        'palette.local':
            'Синхронизация недоступна; выбранный цвет сохранён на этом устройстве.',
        'palette.select': 'Выбрать цветовую палитру',
        'navigation.breadcrumbs': 'Навигационная цепочка',
        'navigation.workspace': 'Навигация по рабочему пространству',
        'navigation.quick': 'Быстрая навигация',
        'navigation.openNavigation': 'Открыть навигацию',
        'navigation.collapseNavigation': 'Свернуть навигацию',
        'navigation.activeWorkspace': 'Активное пространство',
        'navigation.selectedWorkspace': 'Выбранное пространство',
        'navigation.commandSearch': 'Поиск и команды',
        'navigation.sections': 'Разделы рабочего пространства',
        'navigation.announcements': 'Объявления',
        'navigation.unreadAnnouncements': '{count} непрочитанных объявлений',
        'navigation.availableWorkspaces': 'Доступные пространства',
        'navigation.myWorkspaces': 'Мои рабочие пространства',
        'navigation.platformManagement': 'Управление платформой',
        'navigation.adminPanel': 'Панель администратора Lenya',
        'navigation.activeBranches': 'Активные филиалы',
        'navigation.managerWorkspace': 'Пространство управления',
        'navigation.openAll': 'Открыть все разделы',
        'navigation.all': 'Все',
        'workspace.active': 'Активное рабочее пространство',
        'workspace.changing': 'Переключение рабочего пространства',
        'workspace.change': 'Изменить активное пространство',
        'workspace.personal': 'Личное',
        'workspace.business': 'Бизнес',
        'user.settings': 'Настройки',
        'user.logout': 'Выйти из аккаунта',
        'header.skipToMain': 'Перейти к основному содержимому',
        'header.openNavigation': 'Открыть меню навигации',
        'header.goDashboard': 'Перейти к панели Lenya',
        'header.desktopNavigation': 'Навигация на компьютере',
        'header.accountMenu': 'Меню аккаунта',
        'header.dashboard': 'Панель управления',
        'header.projectRepository': 'Репозиторий проекта',
        'header.documentation': 'Документация',
        'navigation.platformTagline': 'Единая платформа управления Lenya',
        'navigation.activeUsersAndPoints': 'Пользователи и бонусный счёт',
        'navigation.manageAnnouncements': 'Управление объявлениями',
        'navigation.adminOverview': "Обзор панели администратора",
        'navigation.adminGrowth': "Рост и маркетинг",
        'navigation.adminMissions': "Задания и награды",
        'navigation.adminArticles': "Публикация статей",
        'navigation.adminContent': "Содержимое сайта",
        'navigation.adminMedia': "Медиатека",
        'navigation.adminPlans': "Тарифы и подписки",
        'navigation.adminLeads': "Потенциальные клиенты",
        'navigation.adminCampaigns': "Кампании",
        'navigation.adminExperiments': "Эксперименты",
        'navigation.adminDemos': "Демонстрационные сценарии",
        'navigation.adminMarketingAssistant': "Маркетинговый помощник",
        'navigation.adminIndustries': "Отрасли и категории",
        'navigation.current': "Активно",
        'navigation.currentLocation': "Вы здесь",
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

export function translate(
    locale: unknown,
    key: string,
    replacements?: Readonly<Record<string, string | number>>,
): string {
    const normalized = normalizeLocale(locale);
    const message = messages[normalized][key] ?? messages.fa[key] ?? key;

    if (!replacements) {
        return message;
    }

    return message.replace(/\{(\w+)\}/g, (placeholder, name: string) => {
        if (!Object.prototype.hasOwnProperty.call(replacements, name)) {
            return placeholder;
        }

        return String(replacements[name]);
    });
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

export function getUserTimeZone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    } catch {
        return 'UTC';
    }
}

function toDate(
    value: Date | string | number,
): { date: Date; dateOnly: boolean } | null {
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
        const [year, month, day] = value.split('-').map(Number);

        return {
            date: new Date(Date.UTC(year, month - 1, day, 12)),
            dateOnly: true,
        };
    }

    const date =
        value instanceof Date ? new Date(value.getTime()) : new Date(value);

    return Number.isNaN(date.getTime()) ? null : { date, dateOnly: false };
}

export function formatLocaleDate(
    value: Date | string | number,
    locale: unknown,
    timeZone = getUserTimeZone(),
): string {
    const normalized = normalizeLocale(locale);
    const parsed = toDate(value);

    if (!parsed) {
        return '';
    }

    return new Intl.DateTimeFormat(localeTag(normalized), {
        calendar: normalized === 'fa' ? 'persian' : 'gregory',
        dateStyle: 'medium',
        // Date-only values are calendar dates, not instants; keep their ISO
        // day stable regardless of the viewer's UTC offset.
        timeZone: parsed.dateOnly ? 'UTC' : timeZone,
    }).format(parsed.date);
}

export function formatLocaleDateTime(
    value: Date | string | number,
    locale: unknown,
    timeZone = getUserTimeZone(),
): string {
    const normalized = normalizeLocale(locale);
    const parsed = toDate(value);

    if (!parsed) {
        return '';
    }

    return new Intl.DateTimeFormat(localeTag(normalized), {
        calendar: normalized === 'fa' ? 'persian' : 'gregory',
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    }).format(parsed.date);
}
