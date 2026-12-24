export const SUPPORTED_LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'] as const;

export type LenyaLocale = (typeof SUPPORTED_LOCALES)[number];
export type TextDirection = 'rtl' | 'ltr';

type Dictionary = Record<string, string>;

const messages: Record<LenyaLocale, Dictionary> = {
    fa: {
        'pwa.offline.message':
            'اتصال اینترنت برقرار نیست؛ ممکن است اطلاعات نمایش‌داده‌شده به‌روز نباشد. عملیات وابسته به سرور پس از اتصال دوباره در دسترس خواهند بود.',
        'pwa.update.available': 'نسخه تازهٔ لنیا آماده است.',
        'pwa.update.action': 'به‌روزرسانی',
        'pwa.update.activated': 'نسخه جدید فعال شد.',
        'pwa.update.reload': 'بارگذاری دوباره',
        'pwa.install.description': 'لنیا را روی دستگاه خود نصب کنید.',
        'pwa.install.action': 'نصب برنامه',
        'pwa.install.guideAction': 'راهنمای نصب',
        'pwa.install.guide.label': 'راهنمای نصب لنیا در iPhone و iPad',
        'pwa.install.guide.instruction':
            'در Safari، گزینه Share را باز کنید و «Add to Home Screen» را انتخاب کنید. پیش از افزودن، نام و آیکون لنیا را بررسی کنید.',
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
        'appearance.densityTitle': 'تراکم داشبورد',
        'appearance.densityDescription':
            'فاصله کارت‌ها و بخش‌های داشبورد را برای این حساب تنظیم کنید.',
        'appearance.densityLabel': 'انتخاب تراکم داشبورد',
        'appearance.densityComfortable': 'راحت',
        'appearance.densityComfortableDescription':
            'فاصله‌های بیشتر برای نمایش آرام‌تر و خواناتر.',
        'appearance.densityCompact': 'فشرده',
        'appearance.densityCompactDescription':
            'فاصله‌های کمتر، بدون حذف محتوا یا کوچک‌کردن متن و کنترل‌ها.',
        'appearance.densitySaved': 'تراکم داشبورد در حساب کاربری ذخیره شد.',
        'appearance.densityFailed':
            'ذخیره تنظیم تراکم ناموفق بود. دوباره تلاش کنید.',
        'workspace.settings.page.title': 'تنظیمات {name}',
        'workspace.settings.backToDashboard': 'بازگشت به داشبورد',
        'workspace.settings.heading': 'تنظیمات فضای کاری',
        'workspace.settings.description':
            'اطلاعات نمایشی فضای کاری را مدیریت کنید. تغییر نام، شناسه داخلی و ارتباط آن با سازمان و اطلاعات مالی را تغییر نمی‌دهد.',
        'workspace.settings.rename.title': 'تغییر نام فضای کاری',
        'workspace.settings.rename.description':
            'نام نمایشی فضای کاری را ویرایش کنید.',
        'workspace.settings.name.label': 'نام فضای کاری',
        'workspace.settings.name.help':
            'آدرس داخلی فضای کاری به‌صورت خودکار و یکتا به‌روزرسانی می‌شود.',
        'workspace.settings.slug.label': 'شناسه خوانا',
        'workspace.settings.slug.help':
            'شناسه خوانا توسط سیستم مدیریت می‌شود و قابل تغییر مستقیم نیست.',
        'workspace.settings.cancel': 'انصراف',
        'workspace.settings.save': 'ذخیره تغییرات',
        'workspace.settings.saving': 'در حال ذخیره…',
        'workspace.settings.archive.title': 'بایگانی فضای کاری',
        'workspace.settings.archive.description':
            'با بایگانی، ثبت و تغییر اطلاعات در این فضای کاری متوقف می‌شود. اطلاعات مالی، سازمان، شعب و سوابق حفظ می‌شوند و مالک می‌تواند در صورت داشتن سهمیه، فضا را بازیابی کند.',
        'workspace.settings.archive.action': 'بایگانی فضای کاری',
        'workspace.settings.archive.loading': 'در حال بایگانی…',
        'workspace.settings.archive.dialog.title': 'بایگانی فضای کاری؟',
        'workspace.settings.archive.dialog.description':
            'ثبت و تغییر اطلاعات در «{name}» متوقف می‌شود؛ اما داده‌های مالی، سازمان، شعب و سوابق حذف نخواهند شد. در صورت داشتن سهمیه، مالک می‌تواند فضا را بازیابی کند.',
        'workspace.settings.archive.confirm': 'تأیید بایگانی',
        'workspace.settings.copyLink': 'کپی لینک فضای کاری',
        'workspace.settings.linkCopied': 'لینک داخلی فضای کاری کپی شد.',
        'workspace.settings.linkCopyFailed':
            'کپی لینک ممکن نشد. مجوز Clipboard مرورگر را بررسی کنید.',
        'workspace.financialReport.page.title': 'گزارش مالی · {name}',
        'workspace.financialReport.backToLedger': 'بازگشت به دفترکل',
        'workspace.financialReport.heading': 'گزارش مالی',
        'workspace.financialReport.description':
            '{name} — گزارش درآمد و هزینه بر پایه ثبت‌های دفترکل',
        'workspace.financialReport.manageBudgets': 'مدیریت بودجه‌ها',
        'workspace.financialReport.manageFixedAssets': 'مدیریت دارایی‌های ثابت',
        'workspace.financialReport.filters.title': 'فیلتر گزارش',
        'workspace.financialReport.filters.description':
            'بازه زمانی و شعبه موردنظر را برای تهیه گزارش انتخاب کنید.',
        'workspace.financialReport.filters.apply': 'اعمال فیلتر',
        'workspace.financialReport.filters.applying': 'در حال اعمال…',
        'workspace.financialReport.filters.clear': 'پاک‌کردن',
        'workspace.financialReport.date.from': 'از تاریخ',
        'workspace.financialReport.date.to': 'تا تاریخ',
        'workspace.financialReport.branch.label': 'شعبه',
        'workspace.financialReport.branch.all': 'همه شعب',
        'workspace.financialReport.exportCsv': 'دریافت CSV گزارش فعلی',
        'workspace.financialReport.summary.title': 'خلاصه بر اساس ارز',
        'workspace.financialReport.summary.incomeNet': 'درآمد خالص‌شده',
        'workspace.financialReport.summary.expenseNet': 'هزینه خالص‌شده',
        'workspace.financialReport.summary.net': 'خالص درآمد',
        'workspace.financialReport.summary.empty.title':
            'برای این بازه تراکنشی پیدا نشد.',
        'workspace.financialReport.summary.empty.description':
            'بازه زمانی یا شعبه انتخاب‌شده را بررسی کنید.',
        'workspace.financialReport.categories.title': 'عملکرد دسته‌بندی‌ها',
        'workspace.financialReport.categories.empty':
            'در فیلتر انتخاب‌شده دسته‌بندی مالی ثبت نشده است.',
        'workspace.financialReport.item.type': 'نوع',
        'workspace.financialReport.item.income': 'درآمد',
        'workspace.financialReport.item.expense': 'هزینه',
        'workspace.financialReport.item.currency': 'واحد پول',
        'workspace.financialReport.item.netAmount': 'مبلغ خالص',
        'workspace.financialReport.table.category': 'دسته‌بندی',
        'workspace.financialReport.note':
            'مبالغ از دفترکل محاسبه می‌شوند. ثبت‌های معکوس از جمع دسته‌بندی و خلاصه درآمد/هزینه کسر می‌شوند؛ ارزهای متفاوت جداگانه نمایش داده می‌شوند.',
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
        'workspace.directory.pageTitle': "فضاهای کاری",
        'workspace.directory.brand': "فضای کاری لنیا",
        'workspace.directory.heading': "فضاهای کاری شما",
        'workspace.directory.description': "فقط فضاهایی نمایش داده می‌شوند که عضویت فعال و دسترسی معتبر آن‌ها برای حساب شما تأیید شده است.",
        'workspace.directory.available': "فضای در دسترس",
        'workspace.directory.listLabel': "فهرست فضاهای کاری مجاز",
        'workspace.directory.active': "فضای فعال",
        'workspace.directory.switching': "در حال تغییر…",
        'workspace.directory.current': "فضای فعلی",
        'workspace.directory.switch': "رفتن به این فضا",
        'workspace.directory.emptyTitle': "هنوز فضای کاری فعالی در دسترس نیست",
        'workspace.directory.emptyDescription': "پس از ایجاد یا دریافت دعوت‌نامه و فعال شدن عضویت، فضای کاری شما در این بخش نمایش داده می‌شود.",
        'workspace.directory.backToDashboard': "بازگشت به داشبورد",
        'navigation.workspace': 'ناوبری فضای کاری',
        'navigation.quick': 'ناوبری سریع',
        'navigation.openNavigation': 'بازکردن ناوبری',
        'navigation.collapseNavigation': 'جمع‌کردن ناوبری',
        'navigation.activeWorkspace': 'فضای فعال',
        'navigation.primary': 'پیمایش اصلی',
        'navigation.adminClubManagement': 'مدیریت Lenya Club',
        'navigation.adminMissionManagement': 'مدیریت مأموریت‌ها و پاداش‌ها',
        'navigation.industryPackManagement': 'مدیریت بسته صنفی',
        'navigation.brandIdentity': 'مدیریت هویت برند',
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
        'tenant.members.title': 'مدیریت اعضای حساب',
        'tenant.members.description':
            'اعضای متصل به این Tenant را مدیریت کنید. تعلیق، سابقه عضویت فضای کاری و شعب را حذف نمی‌کند.',
        'tenant.members.active': 'فعال',
        'tenant.members.inactive': 'غیرفعال',
        'tenant.members.suspend': 'تعلیق دسترسی حساب',
        'tenant.members.restore': 'بازگردانی دسترسی حساب',
        'tenant.members.updating': 'در حال به‌روزرسانی…',
        'tenant.members.statusUpdated': 'وضعیت دسترسی عضو به‌روزرسانی شد.',
        'tenant.members.statusUpdateFailed': 'به‌روزرسانی وضعیت دسترسی انجام نشد. مجوز و اتصال را بررسی کنید.',
        'tenant.members.disabledAccount':
            'حساب اصلی غیرفعال است؛ ابتدا وضعیت امنیتی حساب باید فعال شود.',
        'tenant.members.workspaceSummary':
            '{active} فضای کاری فعال · {inactive} غیرفعال',
        'tenant.members.empty': 'عضوی برای نمایش وجود ندارد.',
        'tenant.members.owner': 'مالک حساب',
        'tenant.members.member': 'عضو حساب',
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
        'navigation.adminOverview': 'نمای کلی مدیریت',
        'navigation.adminGrowth': 'مرکز رشد و بازاریابی',
        'navigation.adminMissions': 'مأموریت‌ها و پاداش‌ها',
        'navigation.adminArticles': 'انتشار مقاله',
        'navigation.adminContent': 'محتوای صفحات سایت',
        'navigation.adminMedia': 'کتابخانه رسانه',
        'navigation.adminPlans': 'پلن‌ها و اشتراک‌ها',
        'navigation.adminLeads': 'سرنخ‌های فروش',
        'navigation.adminCampaigns': 'کمپین‌ها',
        'navigation.adminExperiments': 'آزمایش‌ها',
        'navigation.adminDemos': 'سناریوهای نمایشی',
        'navigation.adminMarketingAssistant': 'دستیار بازاریابی',
        'navigation.adminIndustries': 'صنایع و دسته‌ها',
        'navigation.current': 'فعال',
        'navigation.currentLocation': 'اینجا هستید',
        'ai.formInteractive': 'فرم تعاملی',
        'ai.selectOption': 'انتخاب کنید',
        'ai.requiredField': 'این فیلد نباید خالی باشد.',
        'ai.requiredFieldsSummary': '{count} فیلد ضروری هنوز تکمیل نشده است.',
        'ai.reviewRequiredFields':
            'فیلدهای مشخص‌شده را پیش از دریافت پیش‌نمایش تکمیل کنید.',
        'ai.saveDraft': 'ذخیره پیش‌نویس',
        'ai.preview': 'بررسی و پیش‌نمایش',
        'ai.savingDraft': 'در حال ذخیره پیش‌نویس…',
        'ai.autoSavingDraft': 'در حال ذخیره خودکار پیش‌نویس…',
        'ai.autoSavedDraft': 'تغییرات پیش‌نویس به‌صورت خودکار ذخیره شد.',
        'ai.unsavedDraftChanges': 'تغییرات ذخیره‌نشده',
        'ai.autoSaveFailed':
            'ذخیره خودکار انجام نشد. برای تلاش دوباره «ذخیره پیش‌نویس» را بزن.',
        'ai.preparingPreview': 'در حال آماده‌سازی پیش‌نمایش…',
        'ai.previewReceived':
            'پیش‌نمایش تازه از سرور دریافت شد؛ آن را بررسی کنید.',
        'ai.draftSaved': 'پیش‌نویس ذخیره شد؛ هنوز هیچ عملیاتی ثبت نشده است.',
        'ai.previewFallbackTitle': 'پیش‌نمایش عملیات فرم',
        'ai.previewResult': 'نتیجه پیش‌نمایش سرور',
        'ai.previewFallbackDetails':
            'پیش‌نمایش سرور دریافت شد، اما جزئیات بیشتری برای نمایش وجود ندارد.',
        'ai.previewStatus': 'وضعیت',
        'ai.serverMissingFields': 'موارد ناقص سمت سرور: {fields}',
        'ai.previewNotExecution':
            'تکمیل فرم یا مشاهده پیش‌نمایش، عملیات را اجرا نمی‌کند.',
        'ai.saveFailed': 'ذخیره پیش‌نویس انجام نشد.',
        'workspace.item.001.title': 'داشبورد مرکزی',
        'workspace.item.002.title': 'دستیار هوشمند',
        'workspace.item.003.title': 'ساخت فضای کسب‌وکار',
        'workspace.item.004.title': 'پلن‌ها و امکانات',
        'workspace.item.005.title': 'مقایسه پلن‌ها',
        'workspace.item.006.title': 'اعلانات',
        'workspace.item.007.title': 'ماموریت‌ها و پاداش‌ها',
        'workspace.item.008.title': 'پروفایل من',
        'workspace.item.009.title': 'امنیت حساب',
        'workspace.item.010.title': 'ظاهر برنامه',
        'workspace.item.011.title': 'نمای کلی مالی',
        'workspace.item.012.title': 'حساب‌های شخصی',
        'workspace.item.013.title': 'تراکنش‌ها',
        'workspace.item.014.title': 'بودجه‌بندی',
        'workspace.item.015.title': 'اهداف پس‌انداز',
        'workspace.item.016.title': 'تراکنش‌های دوره‌ای',
        'workspace.item.017.title': 'تقویم مالی',
        'workspace.item.018.title': 'گزارش‌های شخصی',
        'workspace.item.019.title': 'مرکز عملیات',
        'workspace.item.020.title': 'کالا و خدمات',
        'workspace.item.021.title': 'انبار و موجودی',
        'workspace.item.022.title': 'ثبت فروش',
        'workspace.item.023.title': 'خرید و تأمین',
        'workspace.item.024.title': 'فروش سریع',
        'workspace.item.025.title': 'طرف حساب‌ها',
        'workspace.item.026.title': 'صندوق و گردش نقدی',
        'workspace.item.027.title': 'توکن‌های API',
        'workspace.item.028.title': 'وب‌هوک‌ها',
        'workspace.item.029.title': 'تبادل داده‌ها',
        'workspace.item.030.title': 'سامانه پیامک',
        'workspace.item.031.title': 'نمای کلی فروشگاه',
        'workspace.item.032.title': 'محصولات',
        'workspace.item.033.title': 'موجودی فروشگاه',
        'workspace.item.034.title': 'خریدهای فروشگاه',
        'workspace.item.035.title': 'فروش‌های فروشگاه',
        'workspace.item.036.title': 'سفارش‌ها',
        'workspace.item.037.title': 'مشتریان',
        'workspace.item.038.title': 'تأمین‌کنندگان',
        'workspace.item.039.title': 'کاتالوگ پیشرفته',
        'workspace.item.040.title': 'پرداخت خریدها',
        'workspace.item.041.title': 'گزارش‌های فروشگاه',
        'workspace.item.042.title': 'مرکز تولید',
        'workspace.item.043.title': 'مرکز پروژه‌ها',
        'workspace.item.044.title': 'گزارش دوره‌ای پروژه‌ها',
        'workspace.item.045.title': 'حساب‌های مالی',
        'workspace.item.046.title': 'دفتر کل و گردش‌ها',
        'workspace.item.047.title': 'بودجه‌های سازمانی',
        'workspace.item.048.title': 'مدیریت چک‌ها',
        'workspace.item.049.title': 'سررسید چک‌ها',
        'workspace.item.050.title': 'یادآورهای مالی',
        'workspace.item.051.title': 'صورتحساب‌های مالیاتی',
        'workspace.item.052.title': 'مؤدیان و پرونده مالیاتی',
        'workspace.item.053.title': 'حافظه مالیاتی',
        'workspace.item.054.title': 'پرداختنی‌ها',
        'workspace.item.055.title': 'دریافتنی‌ها',
        'workspace.item.056.title': 'مغایرت‌گیری بانکی',
        'workspace.item.057.title': 'مانده‌های مالی',
        'workspace.item.058.title': 'تحلیل مالی',
        'workspace.item.059.title': 'گزارش‌های مالی',
        'workspace.item.060.title': 'مرکز باشگاه مشتریان',
        'workspace.item.061.title': 'مرکز حقوق و دستمزد',
        'workspace.item.062.title': 'اجزای حقوق',
        'workspace.item.063.title': 'کارکرد پرسنل',
        'workspace.item.064.title': 'گزارش حقوق',
        'workspace.item.065.title': 'اصلاحات حقوق',
        'workspace.item.066.title': 'بازنگری قراردادها',
        'workspace.item.067.title': 'منوی غذا و نوشیدنی',
        'workspace.item.068.title': 'سالن و میزها',
        'workspace.item.069.title': 'صندوق و صورتحساب',
        'workspace.item.070.title': 'صف آشپزخانه',
        'workspace.item.071.title': 'سفارش‌های رستوران',
        'workspace.item.072.title': 'رزرو میز',
        'workspace.item.073.title': 'گزارش‌های رستوران',
        'workspace.item.074.title': 'مرکز گیم‌سنتر',
        'workspace.item.075.title': 'نشست‌های بازی',
        'workspace.item.076.title': 'ایستگاه‌ها',
        'workspace.item.077.title': 'تعرفه‌ها',
        'workspace.item.078.title': 'رزروها',
        'workspace.item.079.title': 'صف انتظار',
        'workspace.item.080.title': 'گزارش‌های گیم‌سنتر',
        'workspace.item.081.title': 'مرکز اقامتگاه',
        'workspace.item.082.title': 'ظرفیت و دسترس‌پذیری',
        'workspace.item.083.title': 'تقویم ظرفیت',
        'workspace.item.084.title': 'رزروها',
        'workspace.item.085.title': 'ثبت رزرو جدید',
        'workspace.item.086.title': 'اتاق‌ها',
        'workspace.item.087.title': 'انواع اتاق',
        'workspace.item.088.title': 'نرخ‌ها',
        'workspace.item.089.title': 'ورود مهمان',
        'workspace.item.090.title': 'صندوق و پرونده مهمان',
        'workspace.item.091.title': 'خانه‌داری',
        'workspace.item.092.title': 'گزارش‌های اقامتگاه',
        'workspace.item.093.title': 'تنظیمات فضای کاری',
        'workspace.item.094.title': 'اطلاعات سازمان',
        'workspace.item.095.title': 'مدیریت شعب',
        'workspace.item.096.title': 'اعضا و دسترسی‌ها',
        'workspace.item.097.title': 'اعضای شعبه',
        'workspace.item.098.title': 'انتقال بین شعب',
        'workspace.item.099.title': 'گزارش شعب',
        'workspace.item.100.title': 'نمای کلی اجاره',
        'workspace.item.101.title': 'دارایی‌های اجاره‌ای',
        'workspace.item.102.title': 'رزروهای اجاره',
        'workspace.item.103.title': 'قراردادهای اجاره',
        'featureDiscovery.navigation.title': 'مرکز کشف قابلیت‌ها',
        'featureDiscovery.navigation.description':
            'قابلیت‌های در دسترس این حساب و فضای کاری فعال را بر اساس نقش، مجوز و پلن مرور کن.',
        'featureDiscovery.title': 'مرکز کشف قابلیت‌ها',
        'featureDiscovery.description':
            'ابزارها و بخش‌های قابل استفاده در فضای فعال را مرور کن و مستقیم به قابلیت موردنیاز برو.',
        'featureDiscovery.scopeLabel':
            'نمایش بر اساس دسترسی حساب، نقش و پلن فعلی',
        'featureDiscovery.availableCount': '{count} قابلیت در دسترس',
        'featureDiscovery.visibleCount': '{count} قابلیت در نتایج',
        'featureDiscovery.searchPlaceholder': 'جست‌وجوی قابلیت، ابزار یا بخش…',
        'featureDiscovery.allGroups': 'همه بخش‌ها',
        'featureDiscovery.pinnedHeading': 'قابلیت‌های سنجاق‌شده',
        'featureDiscovery.recentHeading': 'آخرین بازدیدها',
        'featureDiscovery.frequentHeading': 'پرکاربرد از مسیر ناوبری',
        'featureDiscovery.availableHeading': 'قابلیت‌های قابل استفاده',
        'featureDiscovery.openCount': '{count} بار باز شدن از ناوبری',
        'featureDiscovery.pin': 'سنجاق کردن',
        'featureDiscovery.unpin': 'برداشتن سنجاق',
        'featureDiscovery.pinSaved': 'قابلیت سنجاق شد.',
        'featureDiscovery.unpinSaved': 'سنجاق قابلیت برداشته شد.',
        'featureDiscovery.pinFailed': 'ذخیره سنجاق انجام نشد. دوباره تلاش کن.',
        'featureDiscovery.copyLink': 'کپی پیوند داخلی',
        'featureDiscovery.linkCopied': 'پیوند داخلی کپی شد.',
        'featureDiscovery.copyFailed':
            'امکان کپی پیوند وجود ندارد. دوباره تلاش کن.',
        'featureDiscovery.emptyTitle': 'قابلیتی پیدا نشد',
        'featureDiscovery.emptyDescription':
            'عبارت جست‌وجو یا گروه انتخابی را تغییر بده.',
        'featureDiscovery.noWorkspace':
            'ابزارهای فضای کاری پس از انتخاب یک فضای فعال و قابل دسترس نمایش داده می‌شوند.',
        'featureDiscovery.branchSetupRequired':
            'برای استفاده از این ابزار ابتدا باید یک شعبه فعال راه‌اندازی شود.',
        'workspace.group.01.title': 'مرکز مدیریت',
        'workspace.group.02.title': 'حساب کاربری',
        'workspace.group.03.title': 'امور مالی شخصی',
        'workspace.group.04.title': 'عملیات و بازرگانی',
        'workspace.group.05.title': 'یکپارچه‌سازی‌ها',
        'workspace.group.06.title': 'مدیریت فروشگاه',
        'workspace.group.07.title': 'تولید و کارخانه',
        'workspace.group.08.title': 'پروژه و پیمانکاری',
        'workspace.group.09.title': 'مالی و حسابداری',
        'workspace.group.10.title': 'باشگاه مشتریان',
        'workspace.group.11.title': 'حقوق و دستمزد',
        'workspace.group.12.title': 'مدیریت گیم‌سنتر',
        'workspace.group.13.title': 'مدیریت اقامتگاه',
        'workspace.group.14.title': 'مدیریت سازمان',
        'navigation.skipToMain': 'رفتن به محتوای اصلی',
        'navigation.goDashboard': 'رفتن به داشبورد لنیا',
        'navigation.commandCenter': 'مرکز فرمان',
        'navigation.switchTenant': 'تغییر فضای حساب؛ فضای فعلی {tenant}',
        'navigation.selectTenant': 'انتخاب فضای حساب',
        'navigation.commandCenterEyebrow': 'مرکز فرمان لنیا',
        'navigation.commandCenterTitle': 'همه ابزارها، یک دسترسی',
        'navigation.commandCenterDescription':
            'قابلیت‌های فعال فضای کاری را جست‌وجو کن و مستقیم وارد همان بخش شو. فقط مسیرهای مجاز فضای انتخاب‌شده نمایش داده می‌شوند.',
        'navigation.shortcutsActive': '{count} میانبر فعال',
        'navigation.searchPlaceholder': 'جست‌وجوی قابلیت، بخش یا عملیات...',
        'navigation.searchResultCount': '{count} نتیجه در میانبرها',
        'navigation.globalSearchResults': 'نتایج جست‌وجوی سراسری',
        'navigation.globalSearchLoading': 'در حال جست‌وجو در محتوای مجاز...',
        'navigation.globalSearchError': 'جست‌وجوی سراسری فعلاً در دسترس نیست.',
        'navigation.globalSearchEmpty': 'موردی در محتوای قابل‌دسترسی پیدا نشد.',
        'navigation.globalSearchCount': '{count} نتیجه از محتوای قابل‌دسترسی',
        'navigation.globalSearchType.documentation': 'راهنما',
        'navigation.globalSearchType.project': 'پروژه',
        'navigation.globalSearchType.file': 'فایل پروژه',
        'navigation.globalSearchType.person': 'عضو فضای کاری',
        'navigation.globalSearchType.conversation': 'گفت‌وگو',
        'navigation.searchShortcuts': 'جست‌وجو در میانبرهای لنیا',
        'navigation.emptySearchTitle': 'نتیجه‌ای پیدا نشد',
        'navigation.emptySearchDescription':
            'عبارت دیگری جست‌وجو کن یا نام بخش موردنظر را کوتاه‌تر بنویس.',
        'navigation.clearSearch': 'پاک‌کردن جست‌وجو',
        'navigation.permissionScope':
            'دسترسی‌ها بر اساس فضای کاری فعال تنظیم می‌شوند.',
        'navigation.keyboardShortcut': 'میانبر صفحه‌کلید: Ctrl / ⌘ + K',
        'navigation.pinnedShortcuts': 'میانبرهای سنجاق‌شده',
        'navigation.recentShortcuts': 'اخیراً استفاده‌شده',
        'navigation.frequentShortcuts': 'پرکاربردترین میانبرها',
        'navigation.pinShortcut': 'سنجاق‌کردن {title}',
        'navigation.unpinShortcut': 'برداشتن سنجاق {title}',
        'navigation.shortcutPinned': 'میانبر «{title}» سنجاق شد.',
        'navigation.shortcutUnpinned': 'سنجاق میانبر «{title}» برداشته شد.',
        'navigation.pinError':
            'ذخیره میانبر انجام نشد. حداکثر ۱۲ میانبر می‌توانید سنجاق کنید.',
        'workspace.group.cafe.title': 'مدیریت کافه',
        'workspace.group.restaurant.title': 'مدیریت رستوران',
        'workspace.group.restaurant.description':
            'عملیات شعبه، میزها، سفارش و آشپزخانه',
        'workspace.group.gaming.title': 'مدیریت گیم‌سنتر',
        'workspace.group.gaming.description': 'ایستگاه‌ها، نشست‌ها، تعرفه و رزرو',
        'workspace.group.hospitality.title': 'مدیریت اقامتگاه',
        'workspace.group.hospitality.description':
            'اتاق‌ها، پذیرش، رزرو و خانه‌داری',
        'dashboard.title': 'خانه لنیا',
        'dashboard.breadcrumb': 'خانه Lenya',
        'dashboard.profile.kicker': 'پروفایل شخصی',
        'dashboard.profile.account': 'حساب من',
        'dashboard.profile.subtitle': 'نمای شخصی شما در اکوسیستم لنیا',
        'dashboard.profile.email': 'ایمیل حساب',
        'dashboard.profile.emailUnverified': 'ایمیل هنوز تأیید نشده است',
        'dashboard.profile.joined': 'عضویت از',
        'dashboard.profile.localTime': 'زمان محلی',
        'dashboard.profile.edit': 'ویرایش پروفایل',
        'dashboard.layout.title': 'چیدمان داشبورد',
        'dashboard.layout.description':
            'کارت‌ها را مرتب یا پنهان کنید. چیدمان فقط برای حساب شما ذخیره می‌شود.',
        'dashboard.layout.done': 'پایان ویرایش',
        'dashboard.layout.customize': 'شخصی‌سازی',
        'dashboard.layout.editorHint':
            'برای جابه‌جایی از دستگیرهٔ کشیدن یا دکمه‌های بالا و پایین استفاده کنید.',
        'dashboard.layout.undo': 'واگرد',
        'forms.validation.required': '{field} نباید خالی باشد.',
        'forms.validation.email': 'لطفاً یک نشانی ایمیل معتبر وارد کنید.',
        'forms.validation.phone': 'شماره تلفن واردشده معتبر نیست.',
        'forms.validation.number': 'مقدار {field} باید یک عدد معتبر باشد.',
        'forms.validation.decimal':
            '{field} باید حداکثر {maxIntegerDigits} رقم صحیح و {decimalPlaces} رقم اعشار داشته باشد.',
        'forms.validation.date': 'تاریخ واردشده برای {field} معتبر نیست.',
        'forms.validation.minLength':
            '{field} باید حداقل {min} نویسه داشته باشد.',
        'forms.validation.maxLength':
            '{field} نباید بیشتر از {max} نویسه باشد.',
        'forms.validation.min': 'مقدار {field} نباید کمتر از {min} باشد.',
        'forms.validation.max': 'مقدار {field} نباید بیشتر از {max} باشد.',
        'forms.validation.afterOrEqual':
            '{field} باید برابر یا بعد از {other} باشد.',
        'forms.validation.matches': 'مقدار {field} با {other} مطابقت ندارد.',
        'forms.validation.different': '{field} باید با {other} متفاوت باشد.',
        'forms.validation.summary':
            'اطلاعات فرم کامل یا معتبر نیست؛ فیلدهای مشخص‌شده را اصلاح کنید.',
        'forms.field.projectTitle': 'عنوان پروژه',
        'forms.field.categoryName': 'نام دسته‌بندی',
        'forms.field.categoryType': 'نوع دسته‌بندی',
        'financialCategoryPicker.add': 'افزودن دسته',
        'financialCategoryPicker.close': 'بستن',
        'financialCategoryPicker.saving': 'در حال ثبت…',
        'financialCategoryPicker.save': 'ثبت دسته',
        'financialCategoryPicker.search': 'جست‌وجوی دسته‌بندی',
        'financialCategoryPicker.searchPlaceholder': 'جست‌وجو میان دسته‌ها…',
        'financialCategoryPicker.empty': 'دسته‌ای با این نام پیدا نشد.',
        'financialCategoryPicker.chooseIcon': 'انتخاب آیکون',
        'financialCategoryPicker.chooseColor': 'انتخاب رنگ',
        'financialCategoryPicker.income': 'دسته درآمد',
        'financialCategoryPicker.expense': 'دسته هزینه',
        'financialCategoryPicker.icon.house': 'خانه',
        'financialCategoryPicker.icon.utensils': 'خوراک و رستوران',
        'financialCategoryPicker.icon.car-front': 'خودرو و حمل‌ونقل',
        'financialCategoryPicker.icon.heart-pulse': 'سلامت و درمان',
        'financialCategoryPicker.icon.graduation-cap': 'آموزش',
        'financialCategoryPicker.icon.gamepad-2': 'سرگرمی و بازی',
        'financialCategoryPicker.icon.lightbulb': 'خدمات و قبوض',
        'financialCategoryPicker.icon.shirt': 'پوشاک',
        'financialCategoryPicker.icon.smartphone': 'تلفن همراه',
        'financialCategoryPicker.icon.plane': 'سفر',
        'financialCategoryPicker.icon.briefcase-business': 'کسب‌وکار',
        'financialCategoryPicker.icon.gift': 'هدایا',
        'financialCategoryPicker.icon.wallet': 'کیف پول',
        'financialCategoryPicker.icon.shapes': 'سایر',
        'financialCategoryPicker.color.teal': 'سبزآبی',
        'financialCategoryPicker.color.amber': 'کهربایی',
        'financialCategoryPicker.color.blue': 'آبی',
        'financialCategoryPicker.color.rose': 'سرخابی',
        'financialCategoryPicker.color.violet': 'بنفش',
        'financialCategoryPicker.color.cyan': 'فیروزه‌ای',
        'financialCategoryPicker.color.green': 'سبز',
        'financialCategoryPicker.color.pink': 'صورتی',
        'financialCategoryPicker.color.slate': 'خاکستری',

        'branch.field.name': 'نام شعبه',
        'branch.field.phone': 'تلفن',
        'branch.field.email': 'ایمیل',
        'branch.field.countryCode': 'کد کشور (دو حرفی)',
        'branch.field.province': 'استان / ایالت',
        'branch.field.city': 'شهر',
        'branch.field.address': 'نشانی',
        'branch.field.postalCode': 'کد پستی',
        'branch.validation.fixErrors':
            'ثبت اطلاعات با خطا روبه‌رو شد؛ موارد مشخص‌شده را اصلاح کنید.',
        'ledger.field.type': 'نوع تراکنش',
        'ledger.field.amount': 'مبلغ',
        'ledger.field.currency': 'واحد پول',
        'ledger.field.account': 'حساب مالی',
        'ledger.field.sourceAccount': 'حساب مبدأ',
        'ledger.field.destinationAccount': 'حساب مقصد',
        'ledger.field.category': 'دسته‌بندی',
        'ledger.field.branch': 'شعبه',
        'ledger.field.costCenter': 'مرکز هزینه',
        'ledger.field.occurredAt': 'تاریخ و ساعت تراکنش',
        'ledger.field.description': 'شرح',
        'ledger.field.categoryName': 'نام دسته‌بندی',
        'ledger.field.costCenterName': 'نام مرکز هزینه',
        'ledger.type.income': 'درآمد',
        'ledger.type.expense': 'هزینه',
        'ledger.type.transfer': 'انتقال وجه',
        'ledger.validation.fixErrors':
            'اطلاعات فرم کامل یا معتبر نیست؛ فیلدهای مشخص‌شده را اصلاح کنید.',
        'forms.field.branch': 'شعبه',
        'forms.field.client': 'کارفرما',
        'forms.field.contractor': 'پیمانکار اصلی',
        'forms.field.costCenter': 'مرکز هزینه',
        'forms.field.location': 'محل پروژه',
        'forms.field.startsOn': 'تاریخ شروع',
        'forms.field.endsOn': 'تاریخ پایان',
        'forms.field.budget': 'بودجه',
        'forms.field.inviteEmail': 'ایمیل دعوت‌شونده',
        'forms.field.role': 'نقش',
        'forms.field.customRoleName': 'نام نقش',
        'forms.field.rolePermissions': 'دسترسی‌های نقش',
        'forms.field.workspaceUser': 'کاربر فضای کاری',
        'forms.field.branchRole': 'نقش شعبه‌ای',
        'forms.field.accountName': 'نام حساب',
        'forms.field.accountType': 'نوع حساب',
        'forms.field.bankInstitution': 'نام بانک یا مؤسسه',
        'forms.field.referenceHint': 'شناسه نمایشی',
        'forms.field.sharedAccount': 'حساب شخصی متصل',
        'forms.field.budgetName': 'عنوان بودجه',
        'forms.field.budgetCeiling': 'سقف بودجه',
        'forms.field.periodStart': 'شروع دوره',
        'forms.field.periodEnd': 'پایان دوره',
        'forms.field.amount': 'مبلغ',
        'forms.field.financialAccount': 'حساب مبدأ',
        'forms.field.destinationAccount': 'حساب مقصد',
        'forms.field.category': 'دسته‌بندی',
        'forms.field.currency': 'واحد پول',
        'forms.field.occurredAt': 'تاریخ و زمان',
        'forms.field.description': 'شرح',
        'forms.field.transactionType': 'نوع تراکنش',
        'forms.validation.minItems':
            '{field} باید دست‌کم {min} مورد داشته باشد.',
        'forms.validation.maxItems':
            '{field} نباید بیشتر از {max} مورد داشته باشد.',
        'forms.validation.maxItemLength':
            'هر مورد از {field} نباید بیش از {max} نویسه داشته باشد.',
        'forms.validation.uniqueItems': 'مقدار {field} نباید تکراری باشد.',
        'dashboard.layout.redo': 'ازنو',
        'dashboard.layout.revert': 'بازگشت به چیدمان ذخیره‌شده',
        'dashboard.layout.reset': 'بازنشانی',
        'dashboard.layout.save': 'ذخیره چیدمان',
        'dashboard.layout.saved': 'چیدمان داشبورد ذخیره شد.',
        'dashboard.layout.saveError': 'ذخیره چیدمان انجام نشد.',
        'dashboard.layout.widgetMoved':
            '{title} به جایگاه {position} منتقل شد.',
        'dashboard.layout.widgetShown': 'نمایش {title} فعال شد.',
        'dashboard.layout.widgetHidden': 'نمایش {title} غیرفعال شد.',
        'dashboard.layout.layoutReset': 'چیدمان به حالت پیش‌فرض بازنشانی شد.',
        'dashboard.layout.moveUp': 'انتقال {title} به بالا',
        'dashboard.layout.moveDown': 'انتقال {title} به پایین',
        'dashboard.layout.widthHalf': 'نیم‌عرض',
        'dashboard.layout.widthFull': 'تمام‌عرض',
        'dashboard.layout.setHalfWidth': 'نیم‌عرض برای {title}',
        'dashboard.layout.setFullWidth': 'تمام‌عرض برای {title}',
        'dashboard.layout.widgetWidthChanged':
            'عرض {title} به {size} تغییر کرد.',
        'dashboard.layout.show': 'نمایش',
        'dashboard.layout.hide': 'پنهان‌کردن',
        'dashboard.layout.hideWidget': 'پنهان‌کردن کارت {title}',
        'dashboard.layout.showWidget': 'نمایش کارت {title}',
        'dashboard.layout.drag': 'جابه‌جایی {title}',
        'dashboard.layout.widget.profile': 'پروفایل شخصی',
        'dashboard.layout.widget.activity': 'تقویم فعالیت',
        'dashboard.layout.widget.onboarding': 'شروع به کار',
        'dashboard.layout.widget.active': 'فضاهای کاری پرکاربرد',
        'dashboard.layout.widget.insights': 'خلاصه فعالیت',
        'dashboard.layout.widget.quickAccess': 'دسترسی سریع',
        'dashboard.layout.profile': 'پروفایل چیدمان',
        'dashboard.layout.profileDefault': 'پیش‌فرض',
        'dashboard.layout.profileName': 'نام پروفایل',
        'dashboard.layout.profileCreate': 'ساخت پروفایل',
        'dashboard.layout.profileDelete': 'حذف پروفایل',
        'dashboard.layout.profileLimit':
            'حداکثر ۵ پروفایل چیدمان می‌توانید ذخیره کنید.',
        'dashboard.layout.profileNewName': 'چیدمان جدید',
        'dashboard.achievements.title': 'دستاوردهای کسب‌شده',
        'dashboard.achievements.all': 'همه مأموریت‌ها',
        'dashboard.achievements.award': 'نمایش دستاورد {title}',
        'dashboard.achievements.points': '{count} امتیاز',
        'dashboard.achievements.completed': 'تکمیل‌شده',
        'dashboard.achievements.fallback':
            'این مأموریت با موفقیت تکمیل شده است.',
        'dashboard.achievements.completedAt': 'تاریخ تکمیل:',
        'dashboard.achievements.empty':
            'هنوز دستاورد تأییدشده‌ای در حساب شما ثبت نشده است. با تکمیل مأموریت‌های لنیا، نشان‌های واقعی شما در این بخش نمایش داده می‌شوند.',
        'dashboard.active.kicker': 'تمرکز فعالیت‌ها',
        'dashboard.active.title': 'فعال‌ترین فضاهای کسب‌وکار من',
        'dashboard.active.description':
            'بر پایه اقدام‌های واقعی و موفق شما در ۳۰ روز گذشته.',
        'dashboard.active.range': '۳۰ روز اخیر',
        'dashboard.active.count': 'فعالیت معتبر',
        'dashboard.active.days': 'روز فعال',
        'dashboard.active.lastActivity': 'آخرین فعالیت:',
        'dashboard.active.enter': 'ورود به فضای کسب‌وکار',
        'dashboard.active.emptyTitle':
            'هنوز فعالیتی برای رتبه‌بندی ثبت نشده است',
        'dashboard.active.emptyDescription':
            'پس از انجام اقدام‌های معتبر در فضاهای کسب‌وکاری که به آن‌ها دسترسی دارید، فعال‌ترین فضاها در این قسمت نمایش داده می‌شوند.',
        'dashboard.insights.kicker': 'نمای عملکرد',
        'dashboard.insights.title': 'بینش‌های حساب من',
        'dashboard.insights.period': 'فعالیت ۳۰ روز اخیر',
        'dashboard.insights.workspaces.title': 'فضاهای کسب‌وکار مجاز',
        'dashboard.insights.workspaces.caption': 'فضاهای فعال با دسترسی معتبر',
        'dashboard.insights.activities.title': 'اقدام‌های معتبر',
        'dashboard.insights.activities.caption': 'اقدام‌های ثبت‌شده توسط شما',
        'dashboard.insights.days.title': 'روزهای فعال',
        'dashboard.insights.days.caption': 'روزهای دارای اقدام معتبر',
        'dashboard.insights.missions.title': 'مأموریت تکمیل‌شده',
        'dashboard.insights.missions.caption': 'تکمیل‌های ثبت‌شده در حساب',
        'dashboard.quick.kicker': 'ابزارهای در دسترس',
        'dashboard.quick.title': 'دسترسی سریع',
        'dashboard.quick.description':
            'میانبرها بر اساس مجوزهای فضای کاری فعال انتخاب شده‌اند.',
        'dashboard.workspace.groupEmpty': 'هنوز {title} ثبت نشده است.',
        'dashboard.workspace.accountLabel': 'حساب انتخاب‌شده',
        'dashboard.workspace.subscriptionLabel': 'وضعیت اشتراک فعال',
        'dashboard.workspace.subscriptionSummary':
            'پلن {plan} · وضعیت {status}',
        'dashboard.workspace.subscriptionUnavailable':
            'اطلاعات اشتراک در دسترس نیست',
        'dashboard.workspace.plans': 'پلن‌ها',
        'dashboard.workspace.emptyTitle': 'هنوز فضای کاری فعالی ندارید',
        'dashboard.workspace.archivedDescription':
            'فضاهای بایگانی‌شده در بخش جداگانه بایگانی در دسترس هستند و در صورت داشتن مجوز می‌توانید آن‌ها را بازیابی کنید.',
        'dashboard.workspace.createDescription':
            'برای شروع، اولین فضای کسب‌وکار خود را بسازید. اطلاعات سازمان و شعب بعداً از بخش تنظیمات قابل مدیریت هستند.',
        'dashboard.workspace.plansDescription':
            'برای آشنایی با امکان ایجاد فضای کسب‌وکار، پلن‌های موجود را بررسی کنید.',
        'dashboard.workspace.createFirst': 'ایجاد اولین کسب‌وکار',
        'workspace.create.field.name': 'نام فضای کاری',
        'workspace.create.field.profile': 'نوع فعالیت',
        'workspace.create.field.organizationName': 'نام سازمان',
        'workspace.create.field.legalName': 'نام حقوقی',
        'workspace.create.field.businessType': 'نوع کسب‌وکار',
        'workspace.create.field.industryType': 'نوع صنعت',
        'workspace.create.field.contractingType': 'نوع قرارداد',
        'workspace.create.field.registrationNumber': 'شماره ثبت',
        'workspace.create.field.taxId': 'شناسه مالیاتی',
        'workspace.create.field.email': 'ایمیل',
        'workspace.create.field.phone': 'تلفن',
        'workspace.create.field.website': 'وب‌سایت',
        'workspace.create.field.countryCode': 'کد کشور',
        'workspace.create.field.province': 'استان / ایالت',
        'workspace.create.field.city': 'شهر',
        'workspace.create.field.address': 'نشانی',
        'workspace.create.field.postalCode': 'کد پستی',
        'workspace.create.field.timezone': 'منطقه زمانی',
        'workspace.create.field.currency': 'واحد پول',
        'workspace.create.field.optionalModules': 'ماژول‌های اختیاری',
        'brand.field.displayName': 'نام نمایشی برند',
        'brand.field.slogan': 'شعار برند',
        'brand.field.description': 'معرفی کسب‌وکار',
        'brand.upload.required': 'یک فایل تصویر لوگو انتخاب کنید.',
        'brand.upload.invalidType':
            'فقط فایل JPEG، PNG یا WebP قابل بارگذاری است.',
        'brand.upload.tooLarge': 'حجم فایل لوگو نباید بیش از ۵ مگابایت باشد.',
        'apiTokens.field.name': 'نام اتصال',
        'apiTokens.field.scopes': 'مجوزهای توکن',
        'apiTokens.field.expiresAt': 'زمان انقضا',
        'chequeReminders.field.cheque': 'چک',
        'chequeReminders.field.remindOn': 'تاریخ یادآوری',
        'chequeReminders.field.note': 'یادداشت',
        'chequeReminders.status.pending': 'در انتظار',
        'chequeReminders.status.completed': 'انجام‌شده',
        'chequeReminders.status.cancelled': 'لغوشده',
        'chequeReminders.confirm.complete':
            'یادآوری چک {cheque} به‌عنوان انجام‌شده ثبت شود؟ این وضعیت نهایی است.',
        'chequeReminders.confirm.cancel':
            'یادآوری چک {cheque} لغو شود؟ سابقه آن حفظ می‌شود.',
        'chequeReminders.action.completed':
            'یادآوری چک {cheque} انجام‌شده ثبت شد.',
        'chequeReminders.action.cancelled':
            'یادآوری چک {cheque} لغو شد؛ سابقه آن حفظ شده است.',
        'chequeReminders.action.failed':
            'تغییر وضعیت یادآوری انجام نشد؛ وضعیت فعلی و دسترسی را بررسی کنید.',
        'chequeReminders.inbox.markRead': 'علامت‌گذاری به‌عنوان خوانده‌شده',
        'chequeReminders.inbox.readSuccess': 'اعلان یادآوری خوانده‌شده ثبت شد.',
        'chequeReminders.inbox.readFailed':
            'خوانده‌شدن اعلان ثبت نشد؛ دوباره تلاش کنید.',
        'chequeReminders.create.submit': 'ثبت یادآوری',
        'chequeReminders.create.saving': 'در حال ثبت…',
        'chequeReminders.create.success': 'یادآوری سررسید ثبت شد.',
        'chequeReminders.create.failed':
            'ثبت یادآوری انجام نشد؛ اطلاعات فرم و مجوزها را بررسی کنید.',
        'chequeReminders.action.complete': 'انجام شد',
        'chequeReminders.action.cancel': 'لغو',
        'chequeReminders.action.saving': 'در حال ثبت…',
        'cheques.field.direction': 'جهت چک',
        'cheques.field.chequeBook': 'دسته‌چک',
        'cheques.field.account': 'حساب بانکی',
        'cheques.field.branch': 'شعبه',
        'cheques.field.search': 'جست‌وجو',
        'cheques.field.status': 'وضعیت چک',
        'cheques.field.perPage': 'تعداد در صفحه',
        'cheques.field.number': 'شماره چک',
        'cheques.field.bank': 'بانک',
        'cheques.field.party': 'ذی‌نفع / صادرکننده',
        'cheques.field.amount': 'مبلغ',
        'cheques.field.currency': 'ارز',
        'cheques.field.exchangeRate': 'نرخ تبدیل',
        'cheques.field.issueDate': 'تاریخ صدور',
        'cheques.field.dueDate': 'تاریخ سررسید',
        'cheques.field.payable': 'شناسه سند پرداختنی',
        'cheques.field.receivable': 'شناسه سند دریافتنی',
        'cheques.field.reference': 'مرجع',
        'cheques.field.note': 'توضیحات',
        'cheques.field.firstNumber': 'از شماره',
        'cheques.field.lastNumber': 'تا شماره',
        'cheques.field.accountReference': 'شناسه غیرحساس / چهار رقم پایانی',
        'cheques.field.series': 'سری',
        'cheques.field.holderName': 'نام دارنده جدید',
        'cheques.field.holderReference': 'شناسه دارنده',
        'cheques.field.transferType': 'نوع انتقال',
        'cheques.validation.numberOrder':
            'شماره پایانی باید بزرگ‌تر یا مساوی شماره آغازین باشد.',
        'cheques.validation.numberFormat':
            'شماره چک فقط می‌تواند شامل حروف انگلیسی، رقم و خط تیره باشد.',
        'cheques.validation.currency':
            'کد ارز باید دقیقاً سه حرف بزرگ انگلیسی باشد.',
        'cheques.validation.accountReferenceDigits':
            'شناسه حساب نباید بیش از چهار رقم عددی داشته باشد؛ شماره کامل حساب را وارد نکنید.',
        'cheques.validation.bookRange':
            'بازه شماره‌های دسته‌چک نباید بیش از ۱۰٬۰۰۰ برگ باشد.',
        'cheques.validation.holderDifferent':
            'نام دارنده جدید باید با دارنده فعلی متفاوت باشد.',
        'cheques.validation.holderReferenceDigits':
            'شناسه دارنده نباید بیش از چهار رقم عددی داشته باشد؛ شماره کامل یا شناسه حساس را وارد نکنید.',
        'cheques.validation.allocationSum':
            'جمع تخصیص‌ها باید دقیقاً برابر مبلغ چک باشد.',
        'cheques.validation.allocationUnique':
            'هر سند را فقط یک بار در تخصیص‌ها انتخاب کنید.',
        'cheques.direction.incoming': 'چک دریافتی',
        'cheques.direction.outgoing': 'چک صادره',
        'cheques.confirm.settle':
            'تسویه {direction} شماره {cheque} با ثبت سند در دفترکل نهایی شود؟ این عملیات اثر مالی دارد.',
        'cheques.confirm.settleAllocations':
            'تسویه چندسندی چک {cheque} با تخصیص {count} سند و جمع دقیق {amount} {currency} نهایی شود؟',
        'cheques.confirm.reverseSettlement':
            'برگشت تسویه چک {cheque} با ثبت سند معکوس در دفترکل انجام شود؟ این عملیات اثر مالی دارد.',
        'cheques.settlement.recorded': 'تسویه چک {cheque} در دفترکل ثبت شد.',
        'cheques.settlement.failed':
            'تسویه انجام نشد؛ وضعیت چک و مجوز مالی را بررسی کنید.',
        'cheques.settlement.allocated':
            'تخصیص‌های چک {cheque} در دفترکل ثبت شد.',
        'cheques.settlement.reversed':
            'برگشت تسویه چک {cheque} در دفترکل ثبت شد.',
        'cheques.field.reversalReason': 'دلیل برگشت تسویه',
        'cheques.holder.transferType.endorsement': 'ظهرنویسی',
        'cheques.holder.transferType.custody': 'انتقال امانی',
        'cheques.confirm.holderTransfer':
            'دارنده چک {cheque} از «{from}» به «{to}» با روش «{type}» تغییر کند؟ این اقدام در سابقه چک ثبت می‌شود.',
        'cheques.holder.transferred': 'انتقال دارنده چک {cheque} ثبت شد.',
        'cheques.holder.transferFailed':
            'انتقال دارنده ثبت نشد؛ وضعیت چک و مجوزهای مالی را بررسی کنید.',
        'cheques.calendar.confirm.disableOverride':
            'استثنای تقویم «{label}» در تاریخ {date} غیرفعال شود؟ روز کاری به سیاست پیش‌فرض تقویم بازمی‌گردد.',
        'cheques.status.registered': 'ثبت‌شده',
        'cheques.status.deposited': 'واگذار به بانک',
        'cheques.status.issued': 'صادرشده',
        'cheques.status.cleared': 'وصول/پرداخت‌شده',
        'cheques.status.returned': 'برگشتی',
        'cheques.status.voided': 'باطل‌شده',
        'cheques.confirm.transition':
            'وضعیت چک {cheque} از «{from}» به «{to}» تغییر کند؟ این تغییر در تاریخچه نگهداری می‌شود.',
        'cheques.status.updated': 'وضعیت چک {cheque} به «{status}» تغییر کرد.',
        'cheques.status.updateFailed':
            'وضعیت چک تغییر نکرد؛ وضعیت فعلی و مجوز مالی را بررسی کنید.',
        'cheques.field.printTemplate': 'نام قالب چاپ',
        'cheques.field.paperSize': 'اندازه کاغذ',
        'cheques.field.headerText': 'متن سربرگ',
        'cheques.field.footerText': 'متن پابرگ',
        'cheques.field.workingDays': 'روزهای کاری هفته',
        'cheques.field.calendarDate': 'تاریخ استثنا',
        'cheques.field.calendarLabel': 'عنوان استثنا',
        'cheques.field.calendarStatus': 'وضعیت روز',
        'cheques.calendar.title': 'تقویم کاری فضای کاری',
        'cheques.calendar.description':
            'روزهای کاری مشترک برای محاسبه و جابه‌جایی سررسید چک‌ها در سراسر فضای کاری.',
        'cheques.calendar.defaultPolicy':
            'تا پیش از پیکربندی تقویم، همه روزهای هفته کاری محسوب می‌شوند.',
        'cheques.calendar.adjustmentPolicy':
            'سررسید در روز غیرکاری به نخستین روز کاری بعد منتقل می‌شود.',
        'cheques.calendar.saveWorkingDays': 'ذخیره روزهای کاری',
        'cheques.calendar.overrideTitle': 'استثناهای تقویم',
        'cheques.calendar.addOverride': 'ثبت استثنا',
        'cheques.calendar.workingDay': 'روز کاری',
        'cheques.calendar.holiday': 'تعطیل',
        'cheques.calendar.disableOverride': 'غیرفعال‌کردن استثنا',
        'cheques.calendar.noOverrides': 'استثنایی برای این تقویم ثبت نشده است.',
        'cheques.calendar.history': 'تاریخچه تغییرات تقویم',
        'cheques.calendar.noEvents': 'هنوز تغییری در تقویم ثبت نشده است.',
        'cheques.calendar.updatedAt': 'آخرین به‌روزرسانی',
        'cheques.calendar.readOnly':
            'تقویم مشترک فقط توسط مدیر مالی فضای کاری قابل تغییر است.',
        'cheques.calendar.requiresDays':
            'ابتدا روزهای کاری هفته را ذخیره کنید.',
        'cheques.calendar.event.created': 'تقویم کاری ایجاد شد',
        'cheques.calendar.event.workingDaysUpdated':
            'روزهای کاری هفته تغییر کرد',
        'cheques.calendar.event.overrideCreated': 'استثنای تقویم ثبت شد',
        'cheques.calendar.event.overrideUpdated': 'استثنای تقویم ویرایش شد',
        'cheques.calendar.event.overrideReactivated':
            'استثنای تقویم دوباره فعال شد',
        'cheques.calendar.event.overrideDisabled': 'استثنای تقویم غیرفعال شد',
        'cheques.calendar.weekday.monday': 'دوشنبه',
        'cheques.calendar.weekday.tuesday': 'سه‌شنبه',
        'cheques.calendar.weekday.wednesday': 'چهارشنبه',
        'cheques.calendar.weekday.thursday': 'پنجشنبه',
        'cheques.calendar.weekday.friday': 'جمعه',
        'cheques.calendar.weekday.saturday': 'شنبه',
        'cheques.calendar.weekday.sunday': 'یکشنبه',
        'cheques.calendar.savedDays': 'روزهای کاری ذخیره شد.',
        'cheques.calendar.savedOverride': 'استثنای تقویم ذخیره شد.',
        'cheques.calendar.disabledOverride': 'استثنای تقویم غیرفعال شد.',
        'cheques.calendar.disableFailed':
            'غیرفعال‌سازی استثنا انجام نشد؛ وضعیت آن را دوباره بررسی کنید.',
        'branchTransfers.field.destinationBranch': 'شعبه مقصد',
        'branchTransfers.field.reason': 'علت انتقال',
        'branchTransfers.field.notes': 'توضیحات تکمیلی',
        'branchTransfers.field.items': 'اقلام انتقال',
        'branchTransfers.field.product': 'کالا',
        'branchTransfers.field.sourceWarehouse': 'انبار مبدأ',
        'branchTransfers.field.destinationWarehouse': 'انبار مقصد',
        'branchTransfers.field.quantity': 'مقدار',
        'branchTransfers.validation.duplicateItem':
            'ترکیب یکسان کالا و انبار را فقط یک بار در هر انتقال ثبت کنید.',
        'branchTransfers.validation.maxItems':
            'در هر انتقال حداکثر ۱۰۰ قلم قابل ثبت است.',
        'branchTransfers.validation.reasonMax':
            'دلیل رد یا لغو نمی‌تواند بیش از ۲۰۰۰ نویسه باشد.',
        'financialPayment.field.amount': 'مبلغ پرداخت / دریافت',
        'financialPayment.field.account': 'حساب مالی',
        'financialPayment.field.exchangeRate': 'نرخ تبدیل به ارز مبنا',
        'financialPayment.field.note': 'یادداشت پرداخت / دریافت',
        'financialPayment.purchase.confirm':
            'پرداخت {amount} {currency} برای سفارش خرید {order} در دفترکل ثبت شود؟',
        'financialPayment.purchase.result.saved': 'پرداخت در دفترکل ثبت شد.',
        'financialPayment.purchase.result.failed':
            'پرداخت ثبت نشد؛ مانده سفارش، دسترسی مالی و خطاهای سرور را بررسی کنید.',
        'operations.cash.confirm.openShift':
            'شیفت صندوق با موجودی آغازین {amount} {currency} باز شود؟',
        'operations.cash.confirm.movement.in':
            'دریافت {amount} {currency} در شیفت صندوق شماره {shift} ثبت شود؟',
        'operations.cash.confirm.movement.out':
            'پرداخت {amount} {currency} از شیفت صندوق شماره {shift} ثبت شود؟',
        'operations.cash.confirm.closeShift':
            'شیفت صندوق {shift} بسته شود؟ شمارش نهایی و اختلاف موجودی به‌عنوان سابقه ثبت می‌شود.',
        'operations.cash.result.opened': 'شیفت صندوق آغاز شد.',
        'operations.cash.result.movement.in':
            'دریافت وجه در شیفت صندوق ثبت شد.',
        'operations.cash.result.movement.out':
            'پرداخت وجه از شیفت صندوق ثبت شد.',
        'operations.cash.result.closed':
            'شیفت صندوق بسته شد؛ شمارش نهایی در سابقه حفظ شد.',
        'operations.cash.result.alreadyRecorded':
            'این گردش صندوق قبلاً ثبت شده است؛ فهرست شیفت را تازه‌سازی کنید و دوباره ارسال نکنید.',
        'operations.result.processing': 'در حال ثبت عملیات...',
        'operations.result.saved': 'عملیات با موفقیت ثبت شد.',
        'operations.result.validationFailed': 'اعتبارسنجی انجام نشد.',
        'operations.result.receiptMissingAmount':
            'مقدار یا وزن قابل دریافت وارد نشده است.',
        'operations.result.posInvalidAmount':
            'مبلغ نهایی POS باید بیشتر از صفر باشد.',
        'operations.result.purchaseReturnInvalidQuantity':
            'مقدار مرجوعی باید عدد معتبر و بین صفر و مقدار قابل برگشت هر قلم باشد.',
        'operations.result.purchaseReturnFinancialRequired':
            'برای ثبت دریافت مالی، مبلغ مثبت، حساب و دسته درآمد را کامل کنید.',
        'operations.result.purchaseReturnNoItems':
            'قلمی برای مرجوعی انتخاب نشده است.',
        'operations.result.saleReturnInvalidQuantity':
            'مقدار برگشت باید عدد معتبر و بین صفر و مقدار قابل برگشت هر قلم باشد.',
        'operations.result.saleReturnFinancialRequired':
            'برای ثبت بازپرداخت مالی، مبلغ مثبت، حساب و دسته هزینه را کامل کنید.',
        'operations.result.saleReturnNoItems':
            'قلمی برای برگشت انتخاب نشده است.',
        'financialPayment.receivable.status.open': 'باز',
        'financialPayment.receivable.status.partiallyPaid': 'دریافت جزئی',
        'financialPayment.receivable.status.paid': 'تسویه‌شده',
        'financialPayment.payable.status.draft': 'پیش‌نویس',
        'financialPayment.payable.status.open': 'بدهی باز',
        'financialPayment.payable.status.partiallyPaid': 'پرداخت جزئی',
        'financialPayment.payable.status.paid': 'تسویه‌شده',
        'financialPayment.payable.status.cancelled': 'بدون مانده قابل پرداخت',
        'financialPayment.receivable.received':
            'دریافت و سند تسویه مطالبات {number} ثبت شد.',
        'financialPayment.receivable.receiveFailed':
            'ثبت دریافت انجام نشد؛ مبلغ، ارز و حساب را بررسی کنید.',
        'financialPayment.payable.posted':
            'سند بدهی {number} در دفترکل ثبت شد.',
        'financialPayment.payable.postFailed':
            'ثبت سند بدهی انجام نشد؛ نرخ ارز و مجوز مالی را بررسی کنید.',
        'financialPayment.payable.paymentRecorded':
            'پرداخت بدهی {number} ثبت شد.',
        'financialPayment.payable.paymentFailed':
            'پرداخت ثبت نشد؛ مانده، ارز حساب و نرخ تبدیل را بررسی کنید.',
        'financialPayment.paymentStatus.recorded': 'پرداخت ثبت‌شده',
        'financialPayment.paymentStatus.reversed': 'پرداخت برگشت‌خورده',
        'financialPayment.action.receive': 'ثبت دریافت',
        'financialPayment.action.receiving': 'در حال ثبت…',
        'financialPayment.action.postDocument': 'ثبت سند بدهی',
        'financialPayment.action.pay': 'ثبت پرداخت',
        'financialPayment.action.processing': 'در حال ثبت…',
        'financialPayment.confirm.receiveReceivable':
            'دریافت {amount} {currency} برای سند دریافتنی {number} از حساب انتخاب‌شده در دفترکل ثبت شود؟',
        'financialPayment.confirm.postPayable':
            'سند پرداختنی {number} با نرخ تبدیل نمایش‌داده‌شده در دفترکل نهایی شود؟',
        'financialPayment.confirm.payPayable':
            'پرداخت {amount} {currency} برای سند پرداختنی {number} از حساب انتخاب‌شده در دفترکل ثبت شود؟',
        'bankReconciliation.field.account': 'حساب بانکی',
        'bankReconciliation.field.file': 'فایل CSV',
        'bankReconciliation.field.ledgerEntry': 'شناسه سند دفترکل',
        'bankReconciliation.field.ignoreReason': 'دلیل نادیده‌گرفتن',
        'bankReconciliation.field.allocations': 'تخصیص‌ها',
        'bankReconciliation.field.allocationAmount': 'مبلغ تخصیص',
        'bankReconciliation.upload.required': 'یک فایل CSV انتخاب کنید.',
        'bankReconciliation.upload.format':
            'فقط فایل CSV یا TXT پذیرفته می‌شود.',
        'bankReconciliation.upload.size':
            'حجم فایل نباید بیشتر از ۵ مگابایت باشد.',
        'bankReconciliation.validation.ignoreReasonRange':
            'دلیل باید بین ۵ تا ۵۰۰ نویسه باشد.',
        'bankReconciliation.validation.positiveLedgerEntryId':
            'شناسه ثبت دفترکل باید یک عدد صحیح مثبت باشد.',
        'bankReconciliation.confirm.match':
            'تراکنش بانکی {transaction} با سند دفترکل #{entry} تطبیق داده شود؟ حساب، مبلغ، جهت و تاریخ باید دقیقاً سازگار باشند.',
        'bankReconciliation.confirm.chequeMatch':
            'تراکنش بانکی {transaction} با چک تسویه‌شده مرتبط تطبیق داده شود؟',
        'bankReconciliation.confirm.ignore':
            'تراکنش بانکی {transaction} با این دلیل از صف تطبیق خارج شود؟ دلیل در سابقه نگهداری می‌شود.',
        'bankReconciliation.confirm.restore':
            'تراکنش بانکی {transaction} دوباره به صف تطبیق بازگردانده شود؟',
        'bankReconciliation.confirm.allocate':
            'تراکنش بانکی {transaction} به {count} سند دفترکل تخصیص داده شود؟ جمع مبالغ باید دقیقاً برابر مبلغ بانکی باشد.',
        'dataExchange.field.duplicatePolicy': 'سیاست داده تکراری',
        'dataExchange.field.resource': 'نوع اطلاعات',
        'dataExchange.field.file': 'فایل ورودی',
        'dataExchange.field.format': 'قالب خروجی',
        'dataExchange.field.branch': 'شعبه',
        'dataExchange.field.from': 'از تاریخ',
        'dataExchange.field.to': 'تا تاریخ',
        'dataExchange.field.status': 'وضعیت',
        'dataExchange.field.search': 'جست‌وجو',
        'dataExchange.field.columns': 'ستون‌های خروجی',
        'dataExchange.upload.required': 'یک فایل ورودی انتخاب کنید.',
        'dataExchange.upload.format':
            'فقط فایل CSV، TXT یا XLSX پذیرفته می‌شود.',
        'dataExchange.upload.size':
            'حجم فایل ورودی نباید از ۱۰ مگابایت بیشتر باشد.',
        'dashboard.workspace.viewPlans': 'مشاهده پلن‌ها',
        'dashboard.workspace.sectionLabel': 'WORKSPACE OVERVIEW',
        'dashboard.workspace.sectionTitle': 'فضاهای کاری شما',
        'dashboard.workspace.sectionDescription':
            'فضای موردنظرت را انتخاب کن تا به ابزارها و بخش‌های مجاز همان فضا دسترسی پیدا کنی.',
        'dashboard.workspace.resultPrefix': 'نمایش',
        'dashboard.workspace.unit': 'فضا',
        'dashboard.workspace.searchPlaceholder':
            'جست‌وجو در نام فضا، سازمان یا مالک',
        'dashboard.workspace.searchAria': 'جست‌وجوی فضای کاری',
        'dashboard.workspace.sortLabel': 'مرتب‌سازی',
        'dashboard.workspace.sortAria': 'مرتب‌سازی فضاهای کاری',
        'dashboard.workspace.sortName': 'نام فضا',
        'dashboard.workspace.sortBranches': 'تعداد شعب',
        'dashboard.workspace.resetFilters': 'پاک‌کردن فیلترها',
        'dashboard.workspace.filterAria': 'فیلتر خانواده‌های فضای کاری',
        'dashboard.workspace.filterAll': 'همه فضاهای کسب‌وکاری',
        'dashboard.workspace.filterCommercial': 'تجاری',
        'dashboard.workspace.filterIndustrial': 'صنعتی',
        'dashboard.workspace.filterContracting': 'پیمانکاری',
        'dashboard.workspace.filterShared': 'مشارکتی',
        'dashboard.workspace.noResultsTitle': 'فضایی با این مشخصات پیدا نشد',
        'dashboard.workspace.noResultsDescription':
            'عبارت جست‌وجو یا نوع فضای انتخاب‌شده را تغییر بده تا نتایج بیشتری ببینی.',
        'dashboard.workspace.showAll': 'نمایش همه فضاها',
        'dashboard.workspace.personal.title': 'فضای شخصی',
        'dashboard.workspace.personal.description':
            'ورودی ثابت و رایگان امور شخصی شما؛ مستقل از پلن و Tenant انتخاب‌شده.',
        'dashboard.workspace.commercial.title': 'فضاهای تجاری',
        'dashboard.workspace.commercial.description':
            'فروشگاه، رستوران، کافه، گیم‌نت، هتل و اقامتگاه.',
        'dashboard.workspace.industrial.title': 'فضاهای صنعتی',
        'dashboard.workspace.industrial.description':
            'کارخانه، کارگاه تولیدی، واحد تولید و مونتاژ.',
        'dashboard.workspace.contracting.title': 'فضاهای پیمانکاری',
        'dashboard.workspace.contracting.description':
            'پیمانکار مستقل، شرکت پیمانکاری و مجموعه‌های پروژه‌محور.',
        'dashboard.workspace.shared.title': 'فضاهای مشارکتی',
        'dashboard.workspace.shared.description':
            'فضاهایی که در آن‌ها عضو هستید اما مالک Workspace نیستید؛ نقش و مالک در هر کارت مشخص است.',
        'dashboard.workspace.archived.title': 'بایگانی فضاهای کاری',
        'dashboard.workspace.archived.description':
            'این فضاها از فهرست فعال خارج شده‌اند. فقط مالک هر فضای کاری امکان بازیابی آن را دارد.',
        'dashboard.security.title':
            'هر فضا، محدوده و دسترسی مشخص خودش را دارد.',
        'dashboard.security.description':
            'مسیرهای مالی، عملیاتی و مدیریتی هر فضای کاری بر اساس دسترسی‌هایی نمایش داده می‌شوند که سرور برای همان فضا تعیین کرده است. تغییر فضای حساب و فضای کاری نیز از مسیرهای فعلی سیستم انجام می‌شود.',
        'dashboard.profile.activityAria': 'پروفایل شخصی و تقویم فعالیت',
        'workspace.card.role.owner': 'مالک',
        'workspace.card.role.admin': 'مدیر ارشد',
        'workspace.card.role.manager': 'مدیر',
        'workspace.card.role.member': 'همکار',
        'workspace.card.branch.first': 'ایجاد شعبه اول',
        'workspace.card.branch.activate': 'فعال‌سازی شعب',
        'workspace.card.branch.prepare': 'آماده‌سازی شعب',
        'workspace.card.open.manufacturing': 'ورود به پنل مدیریت تولید',
        'workspace.card.open.projects': 'ورود به مدیریت پروژه‌ها',
        'workspace.card.open.store': 'ورود به داشبورد فروشگاه',
        'workspace.card.open.cafe': 'ورود به داشبورد کافه',
        'workspace.card.open.restaurant': 'ورود به داشبورد رستوران',
        'workspace.card.open.gaming': 'ورود به داشبورد گیم‌نت',
        'workspace.card.open.hospitality': 'ورود به داشبورد اقامتگاه',
        'workspace.card.open.hotel': 'ورود به داشبورد هتل',
        'workspace.card.badge.personal': 'شخصی · رایگان و دائمی',
        'workspace.card.badge.business': 'کسب‌وکار',
        'workspace.card.badge.archived': 'بایگانی‌شده',
        'workspace.card.badge.readOnly': 'فقط مشاهده',
        'workspace.card.description.personal': 'فضای مدیریت امور شخصی',
        'workspace.card.description.business': 'فضای مدیریت کسب‌وکار',
        'workspace.card.badge.collaborative': 'فضای مشارکتی',
        'workspace.card.badge.owned': 'فضای متعلق به شما',
        'workspace.card.role.label': 'نقش شما: {role}',
        'workspace.card.owner.label': 'مالک: {owner}',
        'workspace.card.archived.note':
            'این فضای کاری بایگانی شده است. اطلاعات سازمانی و مالی حذف نشده‌اند و تا زمان بازیابی، عملیات آن غیرفعال است.',
        'workspace.card.restoring': 'در حال بازیابی...',
        'workspace.card.restore': 'بازیابی فضای کاری',
        'workspace.card.restoreOwnerOnly':
            'برای بازیابی، مالک فضای کاری باید اقدام کند و پلن فعلی باید سهمیه لازم را داشته باشد.',
        'workspace.card.readOnly.subscription':
            'این فضا به‌دلیل محدودیت اشتراک در حالت فقط مشاهده است. اطلاعات قبلی حفظ شده‌اند و عملیات جدید پس از فعال‌شدن دسترسی نوشتن ممکن می‌شود.',
        'workspace.card.readOnly.access':
            'دسترسی شما به این فضا فقط برای مشاهده است. برای ثبت یا تغییر اطلاعات با مالک یا مدیر فضا تماس بگیرید.',
        'workspace.card.personal': 'فضای شخصی',
        'workspace.card.branches': 'شعب',
        'workspace.card.open.personalFinance': 'ورود به امور مالی شخصی',
        'workspace.card.personalFinanceUnavailable':
            'امور مالی شخصی در پلن فعلی فعال نیست.',
        'workspace.card.open.financialAccounts': 'حساب‌های مالی',
        'workspace.card.open.operations': 'داشبورد عملیات',
        'workspace.card.open.manufacturingModule': 'تولید و مدیریت کارخانه',
        'workspace.card.open.projectsModule': 'پروژه و پیمانکاری',
        'workspace.card.open.financialReports': 'گزارش‌های مالی',
        'workspace.card.manage.workspaceSettings': 'تنظیمات فضای کاری',
        'workspace.card.manage.organizationSettings': 'تنظیمات سازمان',
        'workspace.card.manage.branches': 'مدیریت شعب',
        'workspace.card.manage.members': 'مدیریت اعضا',
        'workspace.card.restoreDialog.title': 'بازیابی فضای کاری؟',
        'workspace.card.restoreDialog.description':
            'فضای کاری «{name}» دوباره فعال شود؟ داده‌های قبلی حفظ شده‌اند و حذف نخواهند شد.',
        'workspace.card.restoreDialog.cancel': 'انصراف',
        'workspace.switcher.label': 'فضای حساب فعال',
        'workspace.switcher.unselected': 'فضای حسابی انتخاب نشده است',
        'workspace.switcher.switching': 'در حال جابه‌جایی فضای حساب...',
        'workspace.switcher.secure':
            'تغییر فضای حساب از مسیر امن فعلی انجام می‌شود.',
        'workspace.switcher.singleUnselected':
            'یک فضای حساب موجود است؛ آن را برای فعال‌سازی انتخاب کنید.',
        'workspace.switcher.single':
            'در حال حاضر فقط یک فضای حساب در دسترس است.',
        'workspace.switcher.none': 'فضای حسابی برای انتخاب وجود ندارد.',
        'workspace.quota.limitUnknown':
            'سقف عددی مشخصی برای نمایش در اطلاعات پلن ارائه نشده است.',
        'workspace.quota.aria': 'وضعیت سهمیه فضای کسب‌وکار',
        'workspace.quota.title': 'وضعیت ظرفیت فضای کسب‌وکار',
        'workspace.quota.unit': 'فضای کسب‌وکار',
        'workspace.quota.noCapacity':
            'ایجاد فضای کسب‌وکار در پلن فعلی فعال نیست.',
        'workspace.quota.canCreate':
            'امکان ایجاد فضای کسب‌وکار طبق اطلاعات فعلی اشتراک فعال است.',
        'workspace.quota.cannotCreate':
            'برای بررسی شرایط ایجاد فضای بیشتر، جزئیات پلن‌ها را ببینید.',
        'workspace.quota.viewPlans': 'مشاهده پلن‌ها',
        'workspace.quota.planPrefix': 'پلن {name} · ',
        'workspace.branchDialog.actionCreate': 'ایجاد اولین شعبه',
        'workspace.branchDialog.actionManage': 'فعال‌سازی یا مدیریت شعب',
        'workspace.branchDialog.actionView': 'مشاهده وضعیت شعب',
        'workspace.branchDialog.title': 'برای ورود، ابتدا شعبه را آماده کنید',
        'workspace.branchDialog.description':
            'برای استفاده از پنل تخصصی این کسب‌وکار، دست‌کم یک شعبهٔ فعال لازم است. هنوز درخواست ورود به پنل ارسال نشده است.',
        'workspace.branchDialog.noBranches':
            'هنوز شعبه‌ای برای این فضای کاری ثبت نشده است.',
        'workspace.branchDialog.featureContext':
            'برای ادامه به این بخش، ابتدا یک شعبهٔ فعال لازم است: {feature}',
        'workspace.branchDialog.noActiveBranches':
            'شعبه‌ای برای این فضای کاری فعال نیست؛ می‌توانید شعبهٔ موجود را فعال کنید.',
        'workspace.branchDialog.step.open': 'وارد بخش «مدیریت شعب» شوید.',
        'workspace.branchDialog.step.createOrActivate':
            'اگر شعبه‌ای ندارید، یک شعبه بسازید؛ در غیر این صورت یکی از شعب غیرفعال را فعال کنید.',
        'workspace.branchDialog.step.reopen':
            'پس از فعال‌شدن شعبه، دوباره وارد پنل کسب‌وکار شوید.',
        'workspace.branchDialog.readOnly':
            'این فضای کاری در حالت فقط مشاهده است. مالک فضا باید ابتدا دسترسی نوشتن اشتراک را فعال کند.',
        'workspace.branchDialog.noPermission':
            'مجوز مشاهده یا مدیریت شعب برای حساب شما فعال نیست. از مالک یا مدیر فضای کاری بخواهید شعبه‌ای ایجاد یا فعال کند.',
        'workspace.branchDialog.viewOnly':
            'شما می‌توانید وضعیت شعب را مشاهده کنید؛ برای ایجاد یا فعال‌سازی، از مالک یا مدیر فضای کاری کمک بگیرید.',
        'workspace.branchDialog.dismiss': 'فعلاً نه',
        'onboarding.title': 'شروع هوشمند با لنیا',
        'onboarding.description':
            'چند قدم کوتاه برای آشنایی با فضای شخصی‌ات؛ می‌توانی هر مرحله را انجام بدهی یا به بعد موکول کنی.',
        'onboarding.summary': '{completed} از {total} تکمیل',
        'onboarding.progress': 'پیشرفت راه‌اندازی',
        'onboarding.progressAria': 'پیشرفت راه‌اندازی حساب',
        'onboarding.state.completed': 'انجام شد',
        'onboarding.state.later': 'بعداً',
        'onboarding.state.restore': 'بازگردانی',
        'onboarding.state.saving': 'در حال ذخیره…',
        'onboarding.state.skipped': 'موکول‌شده',
        'onboarding.message.missingToken':
            'ذخیره پیشرفت در دسترس نیست؛ دوباره تلاش کن.',
        'onboarding.message.saved': 'پیشرفت این مرحله در حساب ذخیره شد.',
        'onboarding.message.failed': 'ذخیره انجام نشد؛ وضعیت قبلی حفظ شد.',
        'onboarding.step.profile.title': 'تکمیل پروفایل حساب',
        'onboarding.step.profile.description':
            'اطلاعات پایه و راه‌های ارتباطی حساب را بازبینی کن.',
        'onboarding.step.profile.action': 'مشاهده پروفایل',
        'onboarding.step.appearance.title': 'شخصی‌سازی ظاهر',
        'onboarding.step.appearance.description':
            'حالت نمایش و رنگ‌بندی دلخواهت را انتخاب کن.',
        'onboarding.step.appearance.action': 'تنظیم ظاهر',
        'onboarding.step.workspace.title': 'آشنایی با فضای کاری',
        'onboarding.step.workspace.description':
            'فضاهای شخصی یا کاری در دسترس خودت را بشناس.',
        'onboarding.step.workspace.action': 'مشاهده فضاها',
        'onboarding.step.learning.title': 'کشف مرکز آموزش',
        'onboarding.step.learning.description':
            'راهنماها و آموزش قابلیت‌های اصلی لنیا را مرور کن.',
        'onboarding.step.learning.action': 'رفتن به آموزش',
        'contextualHelp.button': 'راهنما',
        'contextualHelp.openAria': 'راهنما — باز کردن راهنمای هوشمند این صفحه',
        'contextualHelp.tipsHeading': 'نکات کاربردی',
        'contextualHelp.tourHeading': 'راهنمای مرحله‌ای',
        'contextualHelp.progressAria': 'پیشرفت راهنمای صفحه',
        'contextualHelp.stepCount': 'مرحله {current} از {total}',
        'contextualHelp.previous': 'قبلی',
        'contextualHelp.next': 'بعدی',
        'contextualHelp.finish': 'پایان راهنما',
        'contextualHelp.dismissAuto': 'دیگر این راهنما را خودکار نمایش نده',
        'contextualHelp.spotlightAction': 'نمایش این بخش در صفحه',
        'contextualHelp.spotlightStarted':
            'بخش مربوط به این مرحله برای چند لحظه برجسته شد.',
        'contextualHelp.spotlightUnavailable':
            'بخش مرتبط این مرحله در صفحه فعلی پیدا نشد.',
        'contextualHelp.relatedGuide': 'راهنمای مرتبط با این بخش',
        'contextualHelp.learningCenter': 'مشاهده مرکز آموزش',
        'contextualHelp.saved': 'ترجیح نمایش راهنما در حساب ذخیره شد.',
        'contextualHelp.local':
            'ذخیره حساب در دسترس نبود؛ این راهنما در همین نشست پنهان می‌ماند.',
        'contextualHelp.saving': 'در حال ذخیره ترجیح…',
        'contextualHelp.dashboard.title': 'داشبورد شخصی',
        'contextualHelp.dashboard.description':
            'نمای کلی فعالیت، فضاها و میان‌برهای پرکاربردت را از این صفحه بررسی کن.',
        'contextualHelp.dashboard.tips':
            'کارت‌های مهم را برای دسترسی سریع در اولویت قرار بده.\nبرای پیدا کردن ابزارها از منوی ناوبری یا جست‌وجوی فرمان استفاده کن.\nچیدمان کارت‌ها را در بخش شخصی‌سازی متناسب با نیازت تغییر بده.',
        'contextualHelp.dashboard.step.1.title': 'نمای کلی را مرور کن',
        'contextualHelp.dashboard.step.1.description':
            'وضعیت فعالیت‌ها، اعلان‌ها و خلاصه اطلاعات را از کارت‌های داشبورد بخوان.',
        'contextualHelp.dashboard.step.2.title': 'مسیر سریع را پیدا کن',
        'contextualHelp.dashboard.step.2.description':
            'برای رسیدن به ابزارها از ناوبری یا جست‌وجوی فرمان کمک بگیر.',
        'contextualHelp.dashboard.step.3.title': 'چیدمان را شخصی‌سازی کن',
        'contextualHelp.dashboard.step.3.description':
            'در بخش تنظیم چیدمان، کارت‌های مجاز را مرتب یا پنهان کن.',
        'contextualHelp.appearance.title': 'شخصی‌سازی ظاهر',
        'contextualHelp.appearance.description':
            'حالت نمایش و رنگ‌بندی لنیا را متناسب با ترجیح خودت تنظیم کن.',
        'contextualHelp.appearance.tips':
            'حالت روشن، تاریک یا هماهنگ با دستگاه را جداگانه انتخاب کن.\nپالت رنگ، عناصر تعاملی را تغییر می‌دهد و هویت اصلی لنیا را حفظ می‌کند.\nپس از ذخیره، انتخابت در مراجعات بعدی بازیابی می‌شود.',
        'contextualHelp.appearance.step.1.title': 'حالت نمایش را انتخاب کن',
        'contextualHelp.appearance.step.1.description':
            'روشن، تاریک یا حالت هماهنگ با سیستم را فعال کن.',
        'contextualHelp.appearance.step.2.title': 'رنگ‌بندی را بررسی کن',
        'contextualHelp.appearance.step.2.description':
            'یک پالت انتخاب کن و اثر آن را روی دکمه‌ها و نشانگرها ببین.',
        'contextualHelp.appearance.step.3.title': 'تنظیمات را ذخیره کن',
        'contextualHelp.appearance.step.3.description':
            'ذخیره حساب را تأیید کن تا انتخابت بین دستگاه‌ها همگام شود.',
        'contextualHelp.assistant.title': 'دستیار هوشمند',
        'contextualHelp.assistant.description':
            'از دستیار برای برنامه‌ریزی و انجام کارها کمک بگیر و نتیجه را پیش از ثبت بازبینی کن.',
        'contextualHelp.assistant.tips':
            'هدف، محدودیت‌ها و خروجی مورد انتظار را روشن بیان کن.\nپیشنهادها و پیش‌نمایش اقدامات را پیش از اجرا بررسی کن.\nبرای عملیات حساس، تأیید نهایی را نادیده نگیر.',
        'contextualHelp.assistant.step.1.title': 'هدف را تعریف کن',
        'contextualHelp.assistant.step.1.description':
            'درخواست را به زبان طبیعی و با زمینه کافی بنویس.',
        'contextualHelp.assistant.step.2.title': 'مراحل را مرور کن',
        'contextualHelp.assistant.step.2.description':
            'برنامه اقدام و موارد نیازمند تأیید را بررسی کن.',
        'contextualHelp.assistant.step.3.title': 'خروجی را بازبینی کن',
        'contextualHelp.assistant.step.3.description':
            'نتیجه را ویرایش یا تأیید کن؛ مسیر دستی هم در دسترس است.',
        'contextualHelp.finance.title': 'امور مالی شخصی',
        'contextualHelp.finance.description':
            'اطلاعات مالی را با فیلترها و دسته‌بندی‌های موجود دنبال و بررسی کن.',
        'contextualHelp.finance.tips':
            'پیش از ثبت تراکنش، مبلغ، تاریخ و دسته‌بندی را بازبینی کن.\nبرای مقایسه گزارش‌ها، بازه زمانی و فیلترها را یکسان نگه دار.\nمقادیر نهایی را از صفحه جزئیات همان تراکنش بررسی کن.',
        'contextualHelp.finance.step.1.title': 'نمای مالی را انتخاب کن',
        'contextualHelp.finance.step.1.description':
            'به بخش درآمد، هزینه یا گزارش موردنیازت برو.',
        'contextualHelp.finance.step.2.title': 'بازه را تنظیم کن',
        'contextualHelp.finance.step.2.description':
            'فیلتر تاریخ و دسته‌بندی را برای بازه مورد بررسی تنظیم کن.',
        'contextualHelp.finance.step.3.title': 'نتیجه را بررسی کن',
        'contextualHelp.finance.step.3.description':
            'جمع‌ها و جزئیات را پیش از تصمیم‌گیری بازبینی کن.',
        'contextualHelp.workspace.title': 'فضای کاری',
        'contextualHelp.workspace.description':
            'پروژه‌ها، اعضا و ابزارهای فضای کاری را بر اساس نقش و مجوز مدیریت کن.',
        'contextualHelp.workspace.tips':
            'دسترسی‌ها را فقط به افراد و نقش‌های موردنیاز بده.\nپیش از تغییر مالکیت یا حذف، پیامد عملیات را بررسی کن.\nوضعیت پروژه‌ها را از صفحه اختصاصی هر پروژه دنبال کن.',
        'contextualHelp.workspace.step.1.title': 'فضای فعال را بررسی کن',
        'contextualHelp.workspace.step.1.description':
            'از منوی فضای کاری، محیط فعال و بخش‌های مجاز را پیدا کن.',
        'contextualHelp.workspace.step.2.title': 'اعضا و وظایف را ببین',
        'contextualHelp.workspace.step.2.description':
            'اعضا، نقش‌ها و فعالیت‌های قابل دسترس را بررسی کن.',
        'contextualHelp.workspace.step.3.title': 'تغییرات را بازبینی کن',
        'contextualHelp.workspace.step.3.description':
            'پیش از ثبت تغییر مهم، اطلاعات و سطح دسترسی را دوباره بررسی کن.',
        'contextualHelp.workspace.step.4.title': 'اعضای حساب را مدیریت کن',
        'contextualHelp.workspace.step.4.description':
            'فهرست اعضا، نقش‌ها و دسترسی‌هایشان را بررسی کن؛ تغییر وضعیت حساب را فقط برای افراد مجاز انجام بده.',
        'contextualHelp.admin.title': 'مرکز مدیریت',
        'contextualHelp.admin.description':
            'گزارش‌ها و ابزارهای مدیریتی را در محدوده مجوز و دامنه انتخاب‌شده بررسی کن.',
        'contextualHelp.admin.tips':
            'گزارش‌ها را با بازه زمانی و دامنه مشخص فیلتر کن.\nاطلاعات کاربران را فقط در محدوده مجوز و هدف عملیاتی مشاهده کن.\nاقدامات حساس باید تأیید و سابقه قابل پیگیری داشته باشند.',
        'contextualHelp.admin.step.1.title': 'دامنه را انتخاب کن',
        'contextualHelp.admin.step.1.description':
            'بخش مدیریتی و محدوده حساب یا فضای کاری را مشخص کن.',
        'contextualHelp.admin.step.2.title': 'گزارش را فیلتر کن',
        'contextualHelp.admin.step.2.description':
            'بازه و شاخص‌های موردنیاز را پیش از تحلیل انتخاب کن.',
        'contextualHelp.admin.step.3.title': 'اقدام را بازبینی کن',
        'contextualHelp.admin.step.3.description':
            'مجوز و پیامد تغییر را بررسی و سپس اقدام مجاز را ثبت کن.',
        'contextualHelp.general.title': 'راهنمای این صفحه',
        'contextualHelp.general.description':
            'از نکات این راهنما برای شناخت بخش‌های صفحه و انجام امن‌تر عملیات استفاده کن.',
        'contextualHelp.general.tips':
            'عنوان صفحه و مسیر بالای آن، موقعیت فعلی را مشخص می‌کند.\nبرای گزینه‌های بیشتر از منوهای زمینه‌ای و جست‌وجوی فرمان کمک بگیر.\nپیام‌های وضعیت، نتیجه عملیات و اقدام بعدی را نشان می‌دهند.',
        'contextualHelp.general.step.1.title': 'ساختار صفحه را بشناس',
        'contextualHelp.general.step.1.description':
            'عنوان، توضیحات و بخش‌های اصلی صفحه را مرور کن.',
        'contextualHelp.general.step.2.title': 'عملیات را انتخاب کن',
        'contextualHelp.general.step.2.description':
            'از کنترل‌های موجود و دارای مجوز برای انجام کار استفاده کن.',
        'contextualHelp.general.step.3.title': 'نتیجه را تأیید کن',
        'contextualHelp.general.step.3.description':
            'پیام موفقیت یا خطا را بخوان و در صورت نیاز عملیات را اصلاح کن.',
        'ownership.title': 'درخواست‌های انتقال مالکیت',
        'ownership.description':
            'مالکیت هیچ فضای کاری بدون تأیید شما و ورود دوباره رمز عبور تغییر نمی‌کند. درخواست‌ها پس از ۷۲ ساعت منقضی می‌شوند.',
        'ownership.success.accepted': 'مالکیت فضای کاری به شما منتقل شد.',
        'ownership.success.declined': 'درخواست انتقال مالکیت رد شد.',
        'ownership.error.submit':
            'ثبت پاسخ انجام نشد. وضعیت درخواست و رمز عبور را بررسی کنید.',
        'ownership.pending': 'در حال ثبت پاسخ…',
        'ownership.error.tenantSwitch':
            'فعال‌سازی فضای حساب مربوط به این درخواست انجام نشد.',
        'ownership.confirm.decline':
            'درخواست انتقال مالکیت «{workspace}» از طرف {sender} رد شود؟ مالکیت فعلی بدون تغییر باقی می‌ماند.',
        'ownership.fallback.workspace': 'فضای کاری',
        'ownership.fallback.owner': 'مالک فعلی',
        'ownership.request.from': 'درخواست از طرف {sender}',
        'ownership.request.accountSpace': 'فضای حساب: {tenant}',
        'ownership.request.expiresIn': 'مهلت پاسخ:',
        'ownership.action.accept': 'پذیرش مالکیت',
        'ownership.action.decline': 'رد درخواست',
        'ownership.dialog.title': 'تأیید هویت برای پذیرش مالکیت',
        'ownership.dialog.description':
            'با پذیرش، مالک «{workspace}» می‌شوید و مالک قبلی مدیر باقی می‌ماند. مالکیت فضای حساب و اشتراک آن تغییر نمی‌کند.',
        'ownership.password.label': 'رمز عبور فعلی شما',
        'ownership.password.required': 'رمز عبور فعلی را وارد کنید.',
        'ownership.dialog.cancel': 'انصراف',
        'ownership.dialog.confirm': 'تأیید هویت و پذیرش',
        'ownership.dialog.submitting': 'در حال ثبت…',
        'activity.title': 'مسیر فعالیت من',
        'activity.heading': 'ردپای فعالیت شما در لنیا',
        'activity.description':
            'کارهای واقعی ثبت‌شده در حساب شما، روزبه‌روز و در یک نگاه.',
        'activity.stats.aria': 'آمار فعالیت در بازه انتخاب‌شده',
        'activity.stats.activeDays': 'روزهای فعال',
        'activity.stats.totalActivities': 'فعالیت‌های ثبت‌شده',
        'activity.stats.currentStreak': 'توالی فعلی',
        'activity.stats.longestStreak': 'بهترین توالی',
        'activity.stats.currentMonth': 'فعالیت ماه جاری',
        'activity.stats.activePercentage': 'روزهای فعال از بازه',
        'activity.unit.days': 'روز',
        'activity.calendar.title': 'تقویم مشارکت',
        'activity.calendar.totalCount': '{count} فعالیت در {range} روز گذشته',
        'activity.calendar.range.30': '۳۰ روز',
        'activity.calendar.range.90': '۹۰ روز',
        'activity.calendar.range.365': '۱۲ ماه',
        'activity.calendar.range.aria': 'بازه زمانی نمودار',
        'activity.calendar.aria': 'تقویم روزهای فعالیت',
        'activity.calendar.loading': 'در حال بارگذاری تقویم فعالیت…',
        'activity.calendar.error': 'بارگذاری تاریخچه فعالیت انجام نشد.',
        'activity.calendar.retry': 'تلاش دوباره',
        'activity.calendar.setupRequired':
            'ثبت تاریخچه فعالیت پس از به‌روزرسانی پایگاه داده فعال می‌شود.',
        'activity.calendar.outsideRange': 'خارج از بازه انتخاب‌شده',
        'activity.calendar.intensity': 'شدت {level}',
        'activity.calendar.noActivity': 'بدون فعالیت',
        'activity.calendar.dayDescription':
            '{date} · {count} فعالیت · شدت {level} · {types}',
        'activity.legend.less': 'کمتر',
        'activity.legend.more': 'بیشتر',
        'activity.empty':
            'هنوز فعالیت معناداری در این بازه ثبت نشده است. با انجام کارهای واقعی در لنیا، این تقویم به‌روزرسانی می‌شود.',
        'activity.details.title': 'جزئیات روز انتخاب‌شده',
        'activity.details.close': 'بستن جزئیات روز',
        'activity.details.loading': 'در حال دریافت فعالیت‌های این روز…',
        'activity.details.error': 'دریافت جزئیات این روز ممکن نشد.',
        'activity.details.none': 'در این روز فعالیت ثبت‌شده‌ای وجود ندارد.',
        'activity.footnote.validActions': 'فقط اقدامات واقعی و موفق',
        'activity.footnote.excludesViews': 'بدون احتساب ورود و بازدید صفحه',
        'activity.intensity.none': 'بدون فعالیت',
        'activity.intensity.low': 'کم',
        'activity.intensity.medium': 'متوسط',
        'activity.intensity.high': 'زیاد',
        'activity.intensity.veryHigh': 'بسیار زیاد',
        'activity.category.finance': 'فعالیت مالی و حسابداری',
        'activity.category.workspace': 'مدیریت فضای کاری',
        'activity.category.restaurant': 'مدیریت رستوران',
        'activity.category.gaming': 'مدیریت گیم‌نت',
        'activity.category.manufacturing': 'مدیریت تولید',
        'activity.category.projects': 'مدیریت پروژه',
        'activity.category.general': 'فعالیت در لنیا',
        'activity.event.workspace.updated': 'ویرایش فضای کاری',
        'activity.event.workspace.archived': 'بایگانی فضای کاری',
        'activity.event.workspace.restored': 'بازیابی فضای کاری',
        'activity.event.workspace.organization.updated': 'ویرایش اطلاعات سازمان',
        'activity.event.workspace.role.created': 'ایجاد نقش جدید',
        'activity.event.workspace.role.deleted': 'حذف نقش',
        'activity.event.workspace.member.added': 'افزودن عضو',
        'activity.event.workspace.member.updated': 'ویرایش دسترسی عضو',
        'activity.event.workspace.member.reactivated': 'فعال‌سازی دوباره عضو',
        'activity.event.workspace.member.removed': 'حذف عضو',
        'activity.event.workspace.invitation.created': 'ارسال دعوت‌نامه',
        'activity.event.workspace.invitation.accepted': 'پذیرش دعوت‌نامه',
        'activity.event.workspace.invitation.revoked': 'لغو دعوت‌نامه',
        'activity.event.workspace.branch.created': 'ایجاد شعبه',
        'activity.event.workspace.branch.updated': 'ویرایش شعبه',
        'activity.event.workspace.branch.deleted': 'حذف شعبه',
        'activity.event.financial.transaction.recorded': 'ثبت تراکنش مالی',
        'activity.event.financial.transaction.reversed': 'اصلاح تراکنش مالی',
        'activity.event.financial.account.created': 'ایجاد حساب مالی',
        'activity.event.financial.account.updated': 'ویرایش حساب مالی',
        'activity.event.financial.budget.created': 'ایجاد بودجه',
        'activity.event.financial.saving_goal.created': 'ایجاد هدف پس‌انداز',
        'activity.event.payroll.employee.created': 'ثبت همکار جدید',
        'activity.event.payroll.contract.created': 'ایجاد قرارداد',
        'activity.event.payroll.run.approved': 'تأیید محاسبات حقوق',
        'activity.event.tax_invoice.profile.saved': 'ذخیره تنظیمات صورتحساب',
        'activity.event.restaurant.order.created': 'ثبت سفارش',
        'activity.event.restaurant.order.status_changed': 'به‌روزرسانی سفارش',
        'activity.event.restaurant.reservation.created': 'ثبت رزرو',
        'activity.event.gaming.session.started': 'شروع جلسه',
        'activity.event.gaming.session.ended': 'پایان جلسه',
        'activity.event.manufacturing.production_order.created':
            'ایجاد سفارش تولید',
        'activity.event.manufacturing.production_order.status_changed':
            'به‌روزرسانی سفارش تولید',
        'activity.event.projects.project.created': 'ایجاد پروژه',
        'workspace.project.stageEdit.open': 'ویرایش',
        'workspace.project.stageEdit.formLabel': 'ویرایش مرحله پروژه',
        'workspace.project.stageEdit.immutableCode': 'کد مرحله ثبت‌شده ثابت است و قابل تغییر نیست.',
        'workspace.project.stageEdit.title': 'عنوان مرحله',
        'workspace.project.stageEdit.parent': 'مرحله والد (اختیاری)',
        'workspace.project.stageEdit.weight': 'وزن (%)',
        'workspace.project.stageEdit.budget': 'بودجه ({currency})',
        'workspace.project.stageEdit.plannedStart': 'شروع برنامه‌ای',
        'workspace.project.stageEdit.plannedFinish': 'پایان برنامه‌ای',
        'workspace.project.stageEdit.save': 'ثبت تغییرات',
        'workspace.project.stageEdit.cancel': 'انصراف',
        'activity.event.projects.progress.submitted': 'ثبت گزارش پیشرفت',
        'activity.event.projects.valuation.created': 'ایجاد صورت‌وضعیت',
        'branch.switcher.label': 'شعبه فعال',
        'branch.switcher.aria': 'انتخاب شعبه فعال',
        'branch.switcher.main': 'شعبه اصلی',
        'workspace.onboardingStepper.aria': 'مراحل ایجاد فضای کسب‌وکار',
        'workspace.onboardingStepper.position': 'مرحله {current} از {total}',
        'workspace.onboardingStepper.announce':
            'مرحله {current} از {total}: {step}',
        'branch.card.main': 'شعبه اصلی',
        'branch.card.status.active': 'فعال',
        'branch.card.status.inactive': 'غیرفعال',
        'branch.card.code': 'کد شعبه: {code}',
        'branch.card.postalCode': 'کد پستی: {code}',
        'branch.card.staff': 'کارکنان',
        'branch.card.transfers': 'انتقال',
        'branch.card.operations.restaurant': 'عملیات رستوران',
        'branch.card.operations.gaming': 'عملیات گیم‌نت',
        'branch.card.operations.hospitality': 'عملیات هتل',
        'branch.card.edit': 'ویرایش',
        'branch.card.delete': 'حذف',
        'branch.card.deleteMainTitle':
            'حذف شعبه اصلی نیازمند تعیین شعبه جایگزین است',
        'branch.card.staffAria': 'فهرست کارکنان شعبه {name}',
        'branch.card.transfersAria': 'انتقال عملیات شعبه {name}',
        'branch.card.editAria': 'ویرایش شعبه {name}',
        'branch.card.deleteAria': 'حذف شعبه {name}',
        'notifications.aria.unread': '{count} اعلان خوانده‌نشده',
        'notifications.aria.default': 'اعلانات',
        'notifications.summary.unread': '{count} اعلان خوانده‌نشده',
        'notifications.summary.allRead': 'همه اعلان‌ها بررسی شده‌اند',
        'notifications.counter.overflow': '۹۹+',
        'notifications.title': 'اعلانات',
        'notifications.action.markAllRead': 'خواندن همه',
        'notifications.markAllRead.success':
            'همه اعلان‌های خوانده‌نشده به‌عنوان خوانده‌شده ثبت شدند.',
        'notifications.markAllRead.error':
            'خوانده‌شده کردن اعلان‌ها انجام نشد. اتصال را بررسی و دوباره تلاش کنید.',
        'notifications.markRead.success': 'اعلان به‌عنوان خوانده‌شده ثبت شد.',
        'notifications.markRead.error':
            'ثبت وضعیت خوانده‌شده انجام نشد. دوباره تلاش کنید.',
        'notifications.empty.title': 'فعلاً اعلانی نداری',
        'notifications.empty.description':
            'اعلان‌های مهم اینجا نمایش داده می‌شوند.',
        'notifications.action.viewAll': 'مشاهده همه اعلانات',
        'workspace.group.01.description':
            'دسترسی سریع به ابزارهای عمومی حساب و فضای کاری',
        'workspace.group.02.description': 'مدیریت پروفایل، امنیت و ظاهر برنامه',
        'workspace.item.001.description': 'نمای کلی فضاها، اشتراک و وضعیت حساب',
        'workspace.item.002.description':
            'گفت‌وگو با هوش مصنوعی لنیا برای تحلیل و انجام کارهای هوشمند',
        'workspace.item.003.description':
            'ایجاد فضای کاری کسب‌وکار جدید برای سازمان',
        'workspace.item.004.description': 'مشاهده پلن فعلی و قابلیت‌های فعال',
        'workspace.item.005.description':
            'مقایسه امکانات، ظرفیت‌ها و قیمت اشتراک‌ها',
        'workspace.item.006.description': 'دریافت اطلاعیه‌ها و پیام‌های مهم حساب',
        'workspace.item.007.description':
            'پیگیری مأموریت‌های فعال و امتیازهای کسب‌شده',
        'workspace.item.008.description': 'ویرایش مشخصات شخصی و راه‌های ارتباطی',
        'workspace.item.009.description':
            'مدیریت رمز عبور، نشست‌ها و روش‌های ورود',
        'workspace.item.010.description':
            'انتخاب حالت نمایش و شخصی‌سازی ظاهر لنیا',
        'workspace.group.03.description':
            'مدیریت مالی روزمره، برنامه‌ریزی و گزارش‌ها',
        'workspace.group.04.description':
            'گردش‌کارهای فروش، خرید، انبار و صندوق',
        'workspace.item.011.description':
            'نمای اصلی درآمدها، هزینه‌ها و وضعیت مالی',
        'workspace.item.012.description': 'حساب‌ها و محل نگهداری موجودی',
        'workspace.item.013.description': 'ثبت و مرور درآمدها و هزینه‌ها',
        'workspace.item.014.description': 'کنترل بودجه‌ها و سقف هزینه‌ها',
        'workspace.item.015.description': 'تعریف و پیگیری هدف‌های مالی',
        'workspace.item.016.description':
            'مدیریت پرداخت‌ها و دریافت‌های تکرارشونده',
        'workspace.item.017.description': 'رویدادها و سررسیدهای مالی',
        'workspace.item.018.description': 'تحلیل و خروجی گزارش‌های مالی',
        'workspace.item.019.description': 'نمای زنده فعالیت‌های فضای کاری',
        'workspace.item.020.description': 'کاتالوگ کالاها، خدمات و واحدها',
        'workspace.item.021.description': 'موجودی، گردش کالا و انتقال‌ها',
        'workspace.item.022.description': 'سفارش‌های فروش و برگشت از فروش',
        'workspace.item.023.description': 'سفارش‌های خرید و دریافت کالا',
        'workspace.item.024.description': 'صندوق فروش و ثبت سریع سفارش',
        'workspace.item.025.description': 'مشتریان و تأمین‌کنندگان',
        'workspace.item.026.description':
            'شیفت‌های صندوق و ثبت دریافت یا پرداخت',
        'workspace.group.05.description':
            'تبادل امن داده، اتصال‌های خارجی و ارتباط با مخاطبان',
        'workspace.group.06.description':
            'ابزارهای فروشگاه، کاتالوگ، سفارش و مدیریت خرده‌فروشی',
        'workspace.group.07.description':
            'برنامه‌ریزی تولید، سفارش‌ها و محاسبه بهای تمام‌شده',
        'workspace.group.08.description':
            'مدیریت پروژه‌ها، قراردادها و گزارش‌های دوره‌ای',
        'workspace.group.09.description':
            'حساب‌ها، دفتر کل، بودجه و گزارش‌های مالی',
        'workspace.item.027.description':
            'مدیریت مجوز برنامه‌ها و اتصال‌های خارجی',
        'workspace.item.028.description':
            'پیکربندی رویدادها و تحویل خودکار داده‌ها',
        'workspace.item.029.description': 'ورود، خروج و انتقال کنترل‌شده اطلاعات',
        'workspace.item.030.description':
            'مدیریت پیامک‌ها، قالب‌ها و رضایت مخاطبان',
        'workspace.item.031.description':
            'نمای کلی فروشگاه و دسترسی به عملیات روزانه',
        'workspace.item.032.description':
            'مدیریت کاتالوگ محصولات و مشخصات کالاها',
        'workspace.item.033.description': 'کنترل موجودی و مشاهده گردش کالاها',
        'workspace.item.034.description': 'مدیریت تأمین‌کنندگان و سفارش‌های خرید',
        'workspace.item.035.description': 'ثبت فروش و پیگیری عملیات فروش',
        'workspace.item.036.description':
            'پیگیری وضعیت سفارش‌ها از ثبت تا تکمیل',
        'workspace.item.037.description':
            'مدیریت پرونده مشتریان و اطلاعات ارتباطی',
        'workspace.item.038.description':
            'مدیریت فهرست تأمین‌کنندگان و اطلاعات آن‌ها',
        'workspace.item.039.description':
            'مدیریت تنوع کالا، قیمت‌گذاری و رزرو موجودی',
        'workspace.item.040.description':
            'ثبت و پیگیری پرداخت‌های مربوط به خرید',
        'workspace.item.041.description': 'تحلیل عملکرد فروش و وضعیت موجودی',
        'workspace.item.042.description':
            'دسترسی به محیط مدیریت تولید و کارخانه',
        'workspace.item.043.description': 'نمای کلی پروژه‌ها و وضعیت اجرای آن‌ها',
        'workspace.item.044.description':
            'مرور عملکرد و پیشرفت در بازه‌های زمانی',
        'workspace.item.045.description':
            'مدیریت حساب‌ها، صندوق‌ها و موجودی مالی',
        'workspace.item.046.description':
            'ثبت و بررسی رویدادها و اسناد دفتر کل',
        'workspace.item.047.description': 'برنامه‌ریزی بودجه و کنترل هزینه‌ها',
        'workspace.item.048.description':
            'ثبت و پیگیری چک‌های دریافتی و پرداختی',
        'workspace.item.049.description': 'بررسی سررسید و قدمت تعهدات چکی',
        'workspace.item.050.description':
            'یادآوری سررسیدها و پیگیری تعهدات مالی',
        'workspace.item.051.description':
            'مدیریت و پیگیری صورتحساب‌های الکترونیکی',
        'workspace.item.052.description':
            'ثبت و نگهداری اطلاعات و پرونده‌های مالیاتی',
        'workspace.item.053.description':
            'مشاهده حافظه مالیاتی و وضعیت ثبت صورتحساب‌ها',
        'workspace.item.054.description':
            'مدیریت بدهی‌ها و پرداخت به طرف‌های حساب',
        'workspace.item.055.description':
            'مدیریت مطالبات و دریافت از طرف‌های حساب',
        'workspace.item.056.description':
            'تطبیق گردش بانکی با اسناد و تراکنش‌های مالی',
        'workspace.item.057.description': 'بررسی مانده حساب‌ها و وضعیت نقدینگی',
        'workspace.item.058.description':
            'تحلیل روندها و جریان ورودی و خروجی نقدی',
        'workspace.item.059.description':
            'دریافت گزارش‌های مالی تجمیعی و تحلیلی',
        'workspace.group.10.description':
            'مدیریت برنامه وفاداری، اعضا، سطوح و کمپین‌ها',
        'workspace.group.11.description':
            'مدیریت پرسنل، قراردادها و چرخه حقوق و دستمزد',
        'workspace.item.060.description':
            'مدیریت اعضای باشگاه مشتریان و سطح‌بندی وفاداری',
        'workspace.item.061.description':
            'تعریف مزایا، امتیازها و قواعد وفاداری مشتریان',
        'workspace.item.062.description':
            'مدیریت اقلام پایه، مزایا و کسورات حقوق',
        'workspace.item.063.description':
            'ثبت و مرور کارکرد، شیفت و حضور پرسنل',
        'workspace.item.064.description':
            'گزارش محاسبات، کسورات و مبالغ پرداختی حقوق',
        'workspace.item.065.description': 'بازبینی اصلاحات و تعدیلات چرخه حقوق',
        'workspace.item.066.description':
            'مشاهده سوابق و تغییرات قراردادهای پرسنل',
        'workspace.item.067.description':
            'مدیریت دسته‌ها و آیتم‌های منوی رستوران',
        'workspace.item.068.description': 'نمای سالن، میزها و وضعیت سرویس‌دهی',
        'workspace.item.069.description': 'صدور صورتحساب میزها و تسویه سفارش‌ها',
        'workspace.item.070.description':
            'پیگیری صف سفارش‌های در حال آماده‌سازی آشپزخانه',
        'workspace.item.071.description': 'مدیریت و پیگیری سفارش‌های ثبت‌شده',
        'workspace.item.072.description': 'مدیریت رزروها و درخواست‌های مشتریان',
        'workspace.item.073.description': 'بررسی عملکرد فروش و عملیات رستوران',
        'workspace.item.074.description': 'ورود به محیط تخصصی مدیریت گیم‌سنتر',
        'workspace.item.075.description':
            'مدیریت نشست‌های بازی فعال و پایان‌یافته',
        'workspace.item.076.description':
            'بررسی وضعیت و مدیریت ایستگاه‌های بازی',
        'workspace.item.077.description': 'تنظیم تعرفه‌ها و بسته‌های زمانی بازی',
        'workspace.item.078.description':
            'مدیریت رزرو ایستگاه‌ها و نوبت‌های بازی',
        'workspace.item.079.description': 'مدیریت مشتریان در صف انتظار',
        'workspace.item.080.description':
            'تحلیل نشست‌ها و عملکرد ایستگاه‌های بازی',
        'workspace.group.14.description':
            'پیکربندی، شعب، اعضا و گزارش‌های سازمانی',
        'workspace.group.rental.description':
            'مدیریت دارایی‌های قابل اجاره، رزرو، قرارداد، تحویل و بازگشت',
        'workspace.item.081.description':
            'تنظیمات عملیاتی هتل و اقامتگاه، اتاق‌ها و پذیرش',
        'workspace.item.082.description':
            'بررسی اتاق‌های آزاد و ظرفیت قابل رزرو',
        'workspace.item.083.description': 'نمای تقویمی رزروها و ظرفیت اقامتگاه',
        'workspace.item.084.description':
            'مدیریت رزروها و اطلاعات اقامت مهمانان',
        'workspace.item.085.description': 'ثبت رزرو جدید برای مهمان',
        'workspace.item.086.description': 'مدیریت فهرست اتاق‌ها و وضعیت آن‌ها',
        'workspace.item.087.description': 'تعریف و مدیریت دسته‌بندی اتاق‌ها',
        'workspace.item.088.description': 'تنظیم نرخ‌ها و قیمت‌گذاری اقامت',
        'workspace.item.089.description': 'ثبت ورود مهمان و فرایند پذیرش',
        'workspace.item.090.description':
            'مدیریت صورتحساب، خدمات و هزینه‌های مهمان',
        'workspace.item.091.description':
            'پیگیری کارهای آماده‌سازی و نظافت اتاق‌ها',
        'workspace.item.092.description':
            'تحلیل رزروها، ضریب اشغال و درآمد اقامتگاه',
        'workspace.item.093.description': 'مشخصات و پیکربندی فضای کاری',
        'workspace.item.094.description': 'اطلاعات هویتی و مشخصات کسب‌وکار',
        'workspace.item.095.description':
            'مدیریت شعب، موقعیت‌ها و اطلاعات عملیاتی',
        'workspace.item.096.description': 'اعضای فضای کاری، دعوت‌ها و نقش‌ها',
        'workspace.item.097.description':
            'مدیریت کارمندان و دسترسی‌های همان شعبه',
        'workspace.item.098.description': 'پیگیری انتقال کالا میان شعب',
        'projects.confirm.approveContractRevision':
            'اصلاحیه شماره {revision} قرارداد تأیید شود؟ پس از تأیید، نسخه قرارداد مبنای عملیات بعدی خواهد بود.',
        'projects.confirm.approveProgress':
            'گزارش پیشرفت شماره {report} با محاسبه وزنی تأیید شود؟ این تأیید در سابقه پروژه ثبت می‌شود.',
        'projects.confirm.rejectProgress':
            'گزارش پیشرفت {report} برای اصلاح بازگردانده شود؟ دلیل ثبت‌شده: {reason}',
        'projects.prompt.progressRejectionReason':
            'دلیل بازگرداندن گزارش پیشرفت برای اصلاح را وارد کنید:',
        'projects.validation.progressRejectionReason':
            'دلیل باید حداقل ۵ نویسه داشته باشد.',
        'projects.confirm.approveValuation':
            'صورت‌وضعیت {valuation} تأیید و سند حسابداری آن در دفترکل مشترک ثبت شود؟ این عملیات اثر مالی دارد.',
        'projects.confirm.approveStageWeights':
            'وزن‌بندی مراحل پروژه «{project}» نهایی شود؟ پس از تصویب، محاسبات پیشرفت بر اساس همین وزن‌ها انجام می‌شوند.',
        'workspace.item.099.description': 'مرور عملکرد و وضعیت شعب',
        'workspace.item.100.description':
            'ورود به محیط مدیریت اجاره و دارایی‌های قابل اجاره',
        'workspace.item.101.description': 'مدیریت فهرست دارایی‌های قابل اجاره',
        'workspace.item.102.description': 'ثبت و پیگیری رزرو دارایی‌های اجاره‌ای',
        'workspace.item.103.description':
            'مدیریت قراردادهای اجاره و شرایط تحویل و بازگشت',
        'profile.page.title': 'تنظیمات پروفایل',
        'profile.heading.title': 'اطلاعات پروفایل',
        'profile.heading.description':
            'نام و نشانی ایمیل حساب خود را مدیریت کنید.',
        'profile.verification.title': 'ایمیل حساب هنوز تأیید نشده است',
        'profile.verification.description':
            'برای دسترسی به فضای کاری، پیوند تأیید را از ایمیل خود باز کنید. در صورت نیاز می‌توانید پیوند تازه‌ای ارسال کنید.',
        'profile.verification.sent': 'پیوند تأیید تازه ارسال شد.',
        'profile.verification.aria': 'ارسال دوباره ایمیل تأیید',
        'profile.verification.resend': 'ارسال دوباره پیوند تأیید',
        'profile.field.name': 'نام',
        'profile.field.namePlaceholder': 'نام و نام خانوادگی',
        'profile.field.email': 'ایمیل',
        'profile.field.currentPassword': 'رمز عبور فعلی',
        'profile.field.currentPasswordPlaceholder': 'رمز عبور فعلی',
        'profile.field.currentPasswordHelp':
            'برای تغییر ایمیل، رمز عبور فعلی لازم است.',
        'profile.action.save': 'ذخیره تغییرات',
        'privacy.page.title': 'حریم خصوصی و داده‌های استفاده',
        'privacy.heading.description':
            'انتخاب و مدیریت شفاف ثبت رویدادهای ضروری برای بهبود تجربه محصول',
        'privacy.analytics.title': 'تحلیل استفاده از محصول',
        'privacy.analytics.description':
            'این انتخاب اختیاری است و به‌صورت پیش‌فرض خاموش می‌ماند. رویدادهای ساختاریافته برای شناخت استفاده از ماژول‌ها و قابلیت‌ها ثبت می‌شوند؛ محتوای شخصی شما وارد تحلیل نمی‌شود.',
        'privacy.analytics.enabled': 'ثبت رویدادهای تحلیلی فعال است',
        'privacy.analytics.disabled': 'ثبت رویدادهای تحلیلی خاموش است',
        'privacy.action.saving': 'در حال ذخیره…',
        'privacy.action.disable': 'غیرفعال‌سازی و حذف سوابق تحلیلی',
        'privacy.action.enable': 'موافقت و فعال‌سازی تحلیل استفاده',
        'privacy.action.savedEnabled': 'رضایت تحلیل استفاده فعال شد.',
        'privacy.action.savedDisabled':
            'رضایت تحلیل استفاده غیرفعال و سوابق تحلیلی این حساب حذف شد.',
        'privacy.action.failed':
            'ذخیره تنظیم حریم خصوصی انجام نشد؛ دوباره تلاش کنید.',
        'privacy.export.confirm':
            'نسخه‌ای از داده‌های خصوصی حساب برای دریافت آماده شود؟ ممکن است دوباره رمز عبور حساب را تأیید کنید.',
        'privacy.export.reauth':
            'برای دریافت فایل، ممکن است لازم باشد رمز عبور حساب را دوباره تأیید کنید.',
        'privacy.consentDate': 'زمان فعال‌سازی رضایت: {date}',
        'privacy.recorded.title': 'چه اطلاعاتی ثبت می‌شوند؟',
        'privacy.recorded.event':
            'نام رویداد و ماژول یا قابلیت ساختاریافته استفاده‌شده.',
        'privacy.recorded.context':
            'زمان رویداد و ارتباط آن با حساب، Tenant و فضای کاری فعال.',
        'privacy.recorded.session':
            'شناسه نشست فقط به‌شکل HMAC؛ نه شناسه خام نشست.',
        'privacy.recorded.examples':
            'نمونه رویدادها: مشاهده ماژول، ایجاد فضای کاری و ایجاد شعبه.',
        'privacy.retention': 'مدت نگهداری رویدادهای تحلیلی: {days} روز',
        'privacy.notRecorded.title': 'چه اطلاعاتی در این تحلیل ذخیره نمی‌شوند؟',
        'privacy.notRecorded.conversations':
            'متن مکالمات شعله، پیام‌ها، فایل‌ها و محتوای خصوصی شما.',
        'privacy.notRecorded.credentials':
            'رمز عبور، توکن‌ها، اطلاعات کارت و مبالغ پرداخت.',
        'privacy.notRecorded.search':
            'عبارت جست‌وجو، متن آزاد فرم‌ها، نشانی کامل صفحات و IP.',
        'privacy.notRecorded.ai':
            'محتوای آرگومان‌ها و نتایج خصوصی ابزارهای هوش مصنوعی.',
        'privacy.export.title': 'دریافت نسخه‌ای از داده‌های حساب',
        'privacy.export.description':
            'یک فایل JSON از اطلاعات پایه حساب و تاریخچه عضویت‌های Tenant، فضای کاری و شعبه دریافت کنید. این خروجی شامل داده‌های مالی یا عملیاتی مشترک نیست.',
        'privacy.export.action': 'دریافت فایل داده‌های حساب',
        'privacy.export.scope':
            'برای محافظت از دیگر اعضا، محتوای مکالمات AI، سوابق مشترک مالی و عملیاتی، جزئیات رویدادهای ممیزی و اطلاعات ورود یا بازیابی امنیتی در این خروجی قرار نمی‌گیرند.',
        'privacy.sessions.title': 'نشست‌ها و بازیابی حساب',
        'privacy.sessions.description':
            'دستگاه‌های واردشده، نشست‌های فعال، تغییر رمز عبور، احراز هویت دومرحله‌ای و کلیدهای عبور را در تنظیمات امنیت بررسی و مدیریت کنید.',
        'privacy.sessions.action': 'مدیریت امنیت و نشست‌ها',
        'privacy.account.title': 'اطلاعات حساب و حذف داده',
        'privacy.account.description':
            'اطلاعات پروفایل و وضعیت امکان حذف حساب را بررسی کنید. حذف فیزیکی فقط در صورت تعیین تکلیف سابقه مالکیت و عضویت‌ها در دسترس است.',
        'privacy.account.action': 'مشاهده تنظیمات حساب',
        'privacy.disableNotice':
            'با خاموش‌کردن این گزینه، رویدادهای تحلیلی قبلی همین حساب حذف می‌شوند و رویداد جدیدی برای آن ثبت نمی‌شود. اطلاعات عملیاتی فضای کاری، سوابق مالی، اشتراک‌ها و مکالمات شعله جزو این حذف نیستند.',
        'feedback.page.title': 'بازخورد محصول لنیا',
        'feedback.heading.title': 'بازخورد محصول',
        'feedback.heading.description':
            'نظر خود را با چند انتخاب ساختاریافته به تیم لنیا منتقل کنید.',
        'feedback.success': 'بازخورد شما ثبت شد. از مشارکت شما سپاسگزاریم.',
        'feedback.rating.label': 'رضایت کلی شما از لنیا چقدر است؟',
        'feedback.rating.aria': 'امتیاز رضایت از یک تا پنج',
        'feedback.category.label': 'موضوع بازخورد',
        'feedback.category.placeholder': 'انتخاب موضوع',
        'feedback.module.label': 'ماژول مرتبط (اختیاری)',
        'feedback.feature.label': 'قابلیت مرتبط (اختیاری)',
        'feedback.none': 'بدون انتخاب',
        'feedback.privacyNotice':
            'این فرم فقط امتیاز و دسته‌بندی ساختاریافته می‌گیرد؛ متن آزاد، شماره تماس و اطلاعات پرداخت دریافت نمی‌شود. ارسال مستقیم بازخورد به رضایت تحلیل رفتاری وابسته نیست.',
        'feedback.action.submitting': 'در حال ثبت…',
        'feedback.action.submit': 'ثبت بازخورد',
        'feedback.category.missing_feature': 'قابلیت موردنیاز وجود ندارد',
        'feedback.category.ease_of_use': 'استفاده دشوار است',
        'feedback.category.performance': 'سرعت و کارایی',
        'feedback.category.reliability': 'پایداری و خطا',
        'feedback.category.support': 'نیاز به راهنمایی یا پشتیبانی',
        'feedback.category.billing': 'اشتراک و پرداخت',
        'feedback.category.other': 'سایر موارد',
        'feedback.module.dashboard': 'داشبورد',
        'feedback.module.subscriptions': 'اشتراک‌ها',
        'feedback.module.growth': 'رشد',
        'feedback.module.personalFinance': 'مالی شخصی',
        'feedback.module.workspace': 'فضای کاری',
        'feedback.module.projects': 'پروژه‌ها',
        'feedback.module.store': 'فروشگاه',
        'feedback.module.operations': 'عملیات',
        'feedback.module.manufacturing': 'تولید',
        'feedback.module.restaurant': 'رستوران',
        'feedback.module.hospitality': 'مهمان‌داری',
        'feedback.module.gaming': 'گیمینگ',
        'feedback.module.payroll': 'حقوق و دستمزد',
        'feedback.module.reports': 'گزارش‌ها',
        'feedback.module.settings': 'تنظیمات',
        'feedback.module.members': 'اعضا',
        'feedback.module.integrations': 'یکپارچه‌سازی‌ها',
        'feedback.feature.workspacePersonal': 'راه‌اندازی فضای شخصی',
        'feedback.feature.workspaceBusiness': 'ایجاد فضای کسب‌وکاری',
        'feedback.feature.workspaceBranch': 'ایجاد شعبه',
        'settings.layout.title': 'تنظیمات حساب',
        'settings.layout.description': 'مدیریت اطلاعات شخصی، امنیت و ظاهر حساب',
        'settings.layout.navAria': 'بخش‌های تنظیمات حساب',
        'settings.nav.profile': 'پروفایل',
        'settings.nav.avatar': 'انتخاب آواتار',
        'settings.nav.security': 'امنیت',
        'settings.nav.privacy': 'حریم خصوصی و داده‌ها',
        'settings.nav.feedback': 'بازخورد محصول',
        'settings.nav.appearance': 'ظاهر',
        'settings.nav.notifications': 'اعلان‌ها',
        'notificationsSettings.page.title': 'تنظیمات اعلان‌ها',
        'notificationsSettings.page.description':
            'انتخاب کنید کدام دسته از اعلان‌ها در صندوق شما نمایش داده شوند.',
        'notificationsSettings.section.title': 'ترجیحات دریافت اعلان',
        'notificationsSettings.section.description':
            'این انتخاب‌ها برای اعلان‌های جدید اعمال می‌شوند و تنظیمات هر حساب مستقل است.',
        'notificationsSettings.category.product.title': 'محصول و به‌روزرسانی‌ها',
        'notificationsSettings.category.product.description':
            'قابلیت‌های تازه، انتشار نسخه و خبرهای محصول.',
        'notificationsSettings.category.workspace.title': 'فعالیت فضای کاری',
        'notificationsSettings.category.workspace.description':
            'دعوت‌ها، تغییرات اعضا و اطلاعیه‌های عمومی فضای کاری.',
        'notificationsSettings.category.billing.title': 'اشتراک و پرداخت',
        'notificationsSettings.category.billing.description':
            'یادآوری تمدید، فاکتور و وضعیت پرداخت.',
        'notificationsSettings.category.security.title': 'امنیت حساب',
        'notificationsSettings.category.security.description':
            'ورودها و رخدادهای امنیتی؛ این اعلان‌ها همیشه فعال می‌مانند.',
        'notificationsSettings.action.save': 'ذخیره تنظیمات',
        'notificationsSettings.action.saving': 'در حال ذخیره…',
        'notificationsSettings.action.saved': 'تنظیمات اعلان ذخیره شد.',
        'notificationsSettings.action.failed':
            'ذخیره تنظیمات اعلان ناموفق بود. دوباره تلاش کنید.',
        'notificationsSettings.mandatory': 'همیشه فعال',
        'notifications.category.product': 'محصول',
        'notifications.category.workspace': 'فضای کاری',
        'notifications.category.billing': 'اشتراک و پرداخت',
        'notifications.category.security': 'امنیت',
        'security.page.title': 'تنظیمات امنیت',
        'security.password.title': 'تغییر رمز عبور',
        'security.password.description':
            'برای محافظت از حساب، از رمز عبوری طولانی و غیرقابل حدس استفاده کنید.',
        'security.password.current': 'رمز عبور فعلی',
        'security.password.currentPlaceholder': 'رمز عبور فعلی',
        'security.password.new': 'رمز عبور جدید',
        'security.password.newPlaceholder': 'رمز عبور جدید',
        'security.password.confirm': 'تکرار رمز عبور',
        'security.password.confirmPlaceholder': 'تکرار رمز عبور',
        'security.password.save': 'ذخیره رمز عبور',
        'security.password.show': 'نمایش رمز عبور',
        'security.password.hide': 'پنهان‌کردن رمز عبور',
        'security.sessions.title': 'نشست‌های فعال',
        'security.sessions.description':
            'دستگاه‌های واردشده به حساب را بررسی کنید و نشست‌های ناشناس را خاتمه دهید.',
        'security.sessions.currentDevice': 'این دستگاه',
        'security.sessions.signedInDevice': 'دستگاه واردشده',
        'security.sessions.current': 'نشست فعلی',
        'security.sessions.unknownDevice': 'دستگاه ناشناس',
        'security.sessions.unknownIp': 'نشانی IP نامشخص',
        'security.sessions.lastActive': 'آخرین فعالیت: {date}',
        'security.sessions.end': 'خاتمه نشست',
        'security.sessions.confirmEndPrompt':
            'این نشست از حساب خارج شود؟ دستگاه مربوط برای ورود دوباره باید احراز هویت کند.',
        'security.sessions.confirmLogoutAllPrompt':
            'همه نشست‌ها، از جمله نشست فعلی، خاتمه یابند؟ پس از انجام عملیات از حساب خارج می‌شوید.',
        'security.sessions.currentPassword': 'رمز عبور فعلی',
        'security.sessions.confirmEnd': 'تأیید خاتمه نشست',
        'security.sessions.empty': 'نشست فعال مبتنی بر پایگاه داده‌ای پیدا نشد.',
        'security.sessions.logoutAll': 'خروج از همه دستگاه‌ها',
        'security.sessions.confirmLogoutAll': 'تأیید خروج از همه دستگاه‌ها',
        'security.sessions.logoutWarning':
            'این عملیات شما را از دستگاه فعلی نیز خارج می‌کند. برای ادامه، رمز عبور فعلی لازم است.',
        'security.sessions.unavailable':
            'مدیریت نشست در این محیط در دسترس نیست؛ زیرا از درایور نشست پایگاه داده Laravel استفاده نمی‌شود.',
        'security.delete.title': 'حذف حساب کاربری',
        'security.delete.descriptionAllowed':
            'پس از تأیید رمز عبور، حساب کاربری خود را حذف کنید.',
        'security.delete.descriptionBlocked':
            'تا زمانی که حساب شما به یک فضای کاری متصل است، حذف آن در دسترس نیست.',
        'security.delete.warningTitle': 'هشدار',
        'security.delete.warningDescription':
            'با احتیاط ادامه دهید؛ این عملیات قابل بازگشت نیست.',
        'security.delete.action.open': 'حذف حساب کاربری',
        'security.delete.dialog.title':
            'آیا از حذف حساب کاربری خود مطمئن هستید؟',
        'security.delete.dialog.description':
            'پس از حذف حساب، اطلاعات و منابع مرتبط با آن برای همیشه حذف می‌شوند. برای تأیید این عملیات، رمز عبور خود را وارد کنید.',
        'security.delete.password': 'رمز عبور',
        'security.delete.passwordPlaceholder': 'رمز عبور',
        'security.delete.cancel': 'انصراف',
        'security.delete.confirm': 'حذف حساب کاربری',
        'security.delete.blocked.title': 'حذف حساب در حال حاضر امکان‌پذیر نیست',
        'security.delete.blocked.description':
            'حساب شما به یک یا چند فضای کاری متصل است. برای محافظت از سوابق آن‌ها، ابتدا مالکیت‌ها را واگذار کنید و عضویت‌های فضای کاری را تعیین تکلیف کنید؛ سپس می‌توانید درخواست حذف حساب را ثبت کنید.',
        'security.twoFactor.title': 'تأیید دومرحله‌ای',
        'security.twoFactor.description':
            'تنظیمات ورود دومرحله‌ای حساب خود را مدیریت کنید.',
        'security.twoFactor.enabledDescription':
            'هنگام ورود، یک کد یک‌بارمصرف امن از شما خواسته می‌شود. این کد را از برنامه احراز هویت سازگار با TOTP روی تلفن خود دریافت کنید.',
        'security.twoFactor.disable': 'غیرفعال‌کردن تأیید دومرحله‌ای',
        'security.twoFactor.enableDescription':
            'با فعال‌کردن تأیید دومرحله‌ای، هنگام ورود یک کد امن از شما خواسته می‌شود. این کد را از برنامه احراز هویت سازگار با TOTP روی تلفن خود دریافت می‌کنید.',
        'security.twoFactor.continueSetup': 'ادامه راه‌اندازی',
        'security.twoFactor.enable': 'فعال‌کردن تأیید دومرحله‌ای',
        'security.twoFactor.recovery.title': 'کدهای بازیابی تأیید دومرحله‌ای',
        'security.twoFactor.recovery.description':
            'کدهای بازیابی زمانی به شما کمک می‌کنند که به دستگاه تأیید دومرحله‌ای دسترسی نداشته باشید. آن‌ها را در یک مدیر رمز عبور امن نگهداری کنید.',
        'security.twoFactor.recovery.hide': 'پنهان‌کردن',
        'security.twoFactor.recovery.show': 'نمایش',
        'security.twoFactor.recovery.regenerate': 'تولید دوباره کدها',
        'security.twoFactor.recovery.aria': 'کدهای بازیابی',
        'security.twoFactor.recovery.loading': 'در حال بارگذاری کدهای بازیابی',
        'security.twoFactor.recovery.warning':
            'هر کد بازیابی فقط یک بار برای ورود به حساب قابل استفاده است و پس از مصرف حذف می‌شود. برای دریافت کدهای تازه، از گزینه تولید دوباره کدها استفاده کنید.',
        'security.twoFactor.modal.manualEntry':
            'یا کد را به‌صورت دستی وارد کنید',
        'security.twoFactor.modal.setupKey': 'کلید راه‌اندازی',
        'security.twoFactor.modal.copyKey': 'کپی کلید راه‌اندازی',
        'security.twoFactor.modal.code': 'کد تأیید دومرحله‌ای',
        'security.twoFactor.modal.back': 'بازگشت',
        'security.twoFactor.modal.confirm': 'تأیید',
        'security.twoFactor.modal.successTitle': 'تأیید دومرحله‌ای فعال شد',
        'security.twoFactor.modal.successDescription':
            'تأیید دومرحله‌ای فعال شد. کد QR را اسکن کنید یا کلید راه‌اندازی را در برنامه احراز هویت وارد کنید.',
        'security.twoFactor.modal.close': 'بستن',
        'security.twoFactor.modal.verifyTitle': 'تأیید کد احراز هویت',
        'security.twoFactor.modal.verifyDescription':
            'کد شش‌رقمی برنامه احراز هویت خود را وارد کنید.',
        'security.twoFactor.modal.next': 'ادامه',
        'security.twoFactor.modal.enableTitle': 'فعال‌کردن تأیید دومرحله‌ای',
        'security.twoFactor.modal.enableDescription':
            'برای تکمیل فعال‌سازی، کد QR را اسکن کنید یا کلید راه‌اندازی را در برنامه احراز هویت وارد کنید.',
        'security.passkeys.title': 'کلیدهای عبور',
        'security.passkeys.description':
            'کلیدهای عبور حساب خود را برای ورود بدون رمز عبور مدیریت کنید.',
        'security.passkeys.empty.title': 'هنوز کلید عبوری ثبت نشده است',
        'security.passkeys.empty.description':
            'برای ورود بدون رمز عبور، یک کلید عبور اضافه کنید.',
        'security.passkeys.action.add': 'افزودن کلید عبور',
        'security.passkeys.unsupported':
            'این مرورگر از کلید عبور پشتیبانی نمی‌کند.',
        'security.passkeys.name': 'نام کلید عبور',
        'security.passkeys.namePlaceholder': 'برای نمونه: لپ‌تاپ، تلفن همراه',
        'security.passkeys.nameHint':
            'با انتخاب نام، می‌توانید بعداً این کلید عبور را تشخیص دهید.',
        'security.passkeys.action.register': 'ثبت کلید عبور',
        'security.passkeys.action.registering': 'در حال ثبت…',
        'security.passkeys.cancel': 'انصراف',
        'security.passkeys.action.delete': 'حذف کلید عبور',
        'security.passkeys.deleteTitle': 'حذف کلید عبور',
        'security.passkeys.deleteDescription':
            'آیا می‌خواهید کلید عبور «{name}» را حذف کنید؟ پس از حذف، دیگر نمی‌توانید با آن وارد حساب شوید.',
        'security.passkeys.deleting': 'در حال حذف…',
        'security.passkeys.added': 'افزوده‌شده {date}',
        'security.passkeys.lastUsed': 'آخرین استفاده {date}',
        'common.error.title': 'مشکلی پیش آمد.',
        'avatar.page.title': 'انتخاب آواتار',
        'avatar.heading.description':
            'شخصیت‌های Visi با پیشرفت در Lenya Club باز می‌شوند.',
        'avatar.preview.aria': 'پیش‌نمایش آواتار انتخاب‌شده',
        'avatar.selected': 'شخصیت انتخابی شما',
        'avatar.description':
            'احساسات، حرکات طبیعی و واکنش‌های متنی روی همه شخصیت‌های بازشده فعال هستند.',
        'avatar.xp': 'تجربه شما: {xp} XP',
        'avatar.livePreview': 'پیش‌نمایش زنده آواتار دستیار',
        'avatar.gallery.title': 'شخصیت‌های Visi',
        'avatar.gallery.description':
            'با تکمیل مأموریت‌ها و فعالیت‌های آموزشی، شخصیت‌های بیشتری باز می‌شوند.',
        'avatar.gallery.unlockedCount': '{unlocked} از {total} باز',
        'avatar.requirement.locked': 'نیازمند {xp} XP',
        'avatar.requirement.base': 'شخصیت پایه',
        'avatar.requirement.unlocked': 'بازشده با {xp} XP',
        'avatar.save.pending': 'در حال ذخیره…',
        'avatar.save.action': 'ذخیره آواتار',
        'avatar.save.error': 'ذخیره آواتار انجام نشد.',
        'avatar.save.unsaved': 'انتخاب جدید هنوز ذخیره نشده است.',
        'avatar.save.saved': 'آواتار فعلی شما ذخیره شده است.',
        'avatar.figure.keeper.name': 'نگهبان',
        'avatar.figure.keeper.description':
            'فرمی آرام با سر کوچک و بدنه‌ای پهن.',
        'avatar.figure.visitor.name': 'همراه',
        'avatar.figure.visitor.description': 'چهره‌ای نرم و متعادل برای گفت‌وگو.',
        'avatar.figure.sprout.name': 'جوانه',
        'avatar.figure.sprout.description':
            'شخصیتی دوستانه با چهره‌ای برجسته‌تر.',
        'avatar.figure.sentinel.name': 'دیده‌بان',
        'avatar.figure.sentinel.description': 'ساختاری هندسی و استوار.',
        'avatar.figure.lantern.name': 'فانوس',
        'avatar.figure.lantern.description': 'چهره‌ای جمع‌وجور با فرم ستونی.',
        'avatar.figure.flame.name': 'شعله',
        'avatar.figure.flame.description': 'شخصیت آشنای شعله با فرم پویا.',
        'avatar.figure.warden.name': 'پاسدار',
        'avatar.figure.warden.description': 'فرمی گنبدی با حضوری محکم.',
        'announcements.page.title': 'مرکز اعلانات',
        'announcements.page.eyebrow': 'LENYA • UPDATES',
        'announcements.page.heading': 'مرکز اعلانات',
        'announcements.page.description':
            'خبرها و اطلاعیه‌های رسمی لنیا در یک جا.',
        'announcements.page.unreadCount': '{count} خوانده‌نشده',
        'announcements.page.totalCount': '{count} اعلان',
        'announcements.page.action.markAllRead': 'خواندن همه',
        'announcements.page.setup.title': 'راه‌اندازی مرکز اعلانات کامل نشده است',
        'announcements.page.setup.description':
            'جدول‌های موردنیاز هنوز در پایگاه داده این محیط ایجاد نشده‌اند. برای فعال‌شدن این بخش، دستور زیر را در پوشه اصلی پروژه اجرا کنید:',
        'announcements.page.status.new': 'جدید',
        'announcements.page.status.read': 'خوانده‌شده',
        'announcements.page.action.markRead': 'خواندم',
        'announcements.page.bulk.selected': '{count} انتخاب‌شده',
        'announcements.page.bulk.available':
            '{count} اعلان خوانده‌نشده قابل انتخاب در این صفحه',
        'announcements.page.bulk.clear': 'پاک‌کردن انتخاب',
        'announcements.page.bulk.toolbar': 'عملیات گروهی اعلان‌ها',
        'announcements.page.bulk.selectAll':
            'انتخاب اعلان‌های خوانده‌نشده قابل پردازش',
        'announcements.page.bulk.archiveSelected': 'بایگانی موارد انتخاب‌شده',
        'announcements.page.bulk.archiveConfirmTitle': 'تأیید بایگانی گروهی',
        'announcements.page.bulk.archiveConfirmDescription':
            'اعلان‌های انتخاب‌شده به بایگانی منتقل می‌شوند. اعلان‌های امنیتی اجباری در این عملیات قابل انتخاب یا تغییر نیستند.',
        'announcements.page.bulk.archiveConfirmAction': 'انتقال به بایگانی',
        'announcements.page.bulk.archiveWarning':
            'بایگانی قابل بازگردانی است؛ محتوای اعلان حذف نمی‌شود و پیام‌های امنیتی دست‌نخورده می‌مانند.',
        'announcements.page.bulk.archived': 'بایگانی‌شده: {count}',
        'announcements.page.bulk.markSelectedRead': 'خوانده‌شدن موارد انتخاب‌شده',
        'announcements.page.bulk.selectItem': 'انتخاب اعلان: {title}',
        'announcements.page.bulk.confirmTitle': 'تأیید خوانده‌شدن گروهی',
        'announcements.page.bulk.confirmDescription':
            'اعلان‌های انتخاب‌شده به‌عنوان خوانده‌شده ثبت می‌شوند. فقط اعلان‌های متعلق به حساب شما تغییر می‌کنند.',
        'announcements.page.bulk.confirmAction': 'علامت‌گذاری به‌عنوان خوانده‌شده',
        'announcements.page.bulk.cancel': 'بازگشت',
        'announcements.page.bulk.warning':
            'این عملیات فقط وضعیت خواندن را تغییر می‌دهد؛ محتوای اعلان‌ها حذف نخواهد شد.',
        'announcements.page.bulk.resultTitle': 'نتیجه عملیات گروهی اعلان‌ها',
        'announcements.page.bulk.requested': '{count} مورد بررسی شد',
        'announcements.page.bulk.updated': 'خوانده‌شده: {count}',
        'announcements.page.bulk.unchanged': 'بدون تغییر: {count}',
        'announcements.page.bulk.failed': 'ناموفق: {count}',
        'announcements.page.empty.title': 'صندوق اعلانات خالی است',
        'announcements.page.empty.description':
            'هر زمان اطلاعیه‌ای برایت ارسال شود، اینجا می‌بینی.',
        'announcements.page.search.label': 'جست‌وجو در اعلان‌ها',
        'announcements.page.search.placeholder':
            'عنوان یا متن اعلان را جست‌وجو کنید',
        'announcements.page.search.submit': 'جست‌وجو',
        'announcements.page.category.label': 'دسته‌بندی اعلان‌ها',
        'announcements.page.category.all': 'همه دسته‌بندی‌ها',
        'announcements.page.view.aria': 'فیلتر اعلان‌ها',
        'announcements.page.view.all': 'همه',
        'announcements.page.view.unread': 'خوانده‌نشده',
        'announcements.page.view.archived': 'بایگانی',
        'announcements.page.action.archive': 'بایگانی',
        'announcements.page.action.restore': 'بازگردانی',
        'announcements.page.archive.success': 'اعلان به بایگانی منتقل شد.',
        'announcements.page.archive.error':
            'بایگانی اعلان انجام نشد. دوباره تلاش کنید.',
        'announcements.page.restore.success':
            'اعلان به صندوق ورودی بازگردانده شد.',
        'announcements.page.restore.error':
            'بازگردانی اعلان انجام نشد. دوباره تلاش کنید.',
        'announcements.page.empty.search.title': 'نتیجه‌ای پیدا نشد',
        'announcements.page.empty.search.description':
            'عبارت جست‌وجو را تغییر دهید و دوباره تلاش کنید.',
        'announcements.page.empty.archive.title': 'بایگانی خالی است',
        'announcements.page.empty.archive.description':
            'اعلان‌های بایگانی‌شده اینجا نمایش داده می‌شوند.',
        'announcements.page.pagination.aria': 'صفحه‌بندی اعلانات',
        'announcements.page.pagination.previous': 'قبلی',
        'announcements.page.pagination.next': 'بعدی',
        'personalFinance.navigation.overview': 'نمای کلی',
        'personalFinance.navigation.accounts': 'حساب‌ها و دارایی‌ها',
        'personalFinance.navigation.transactions': 'تراکنش‌ها',
        'personalFinance.navigation.budgets': 'بودجه‌بندی',
        'personalFinance.navigation.goals': 'اهداف پس‌انداز',
        'personalFinance.navigation.recurring': 'تکرارشونده‌ها',
        'personalFinance.navigation.calendar': 'تقویم مالی',
        'personalFinance.navigation.reports': 'گزارش‌ها',
        'personalFinance.transactions.title': 'تراکنش‌ها',
        'personalFinance.transactions.subtitle':
            'دفتر درآمد، هزینه و انتقال‌های فضای شخصی «{workspace}».',
        'personalFinance.transactions.actions.create': 'ثبت تراکنش',
        'personalFinance.transactions.actions.addCategory': 'افزودن دسته‌بندی',
        'personalFinance.transactions.actions.cancel': 'انصراف',
        'personalFinance.transactions.category.title': 'افزودن دسته‌بندی',
        'personalFinance.transactions.category.description':
            'نوع، نام، نماد و رنگ دسته را یک‌جا انتخاب کنید؛ پس از ذخیره، دسته فوراً اضافه و انتخاب می‌شود.',
        'personalFinance.transactions.category.type': 'نوع دسته‌بندی',
        'personalFinance.transactions.category.typePlaceholder':
            'انتخاب نوع دسته‌بندی',
        'personalFinance.transactions.category.typeMenu':
            'نوع دسته‌بندی را انتخاب کنید',
        'personalFinance.transactions.category.expenseDescription':
            'مخارج، خریدها و پرداخت‌ها',
        'personalFinance.transactions.category.incomeDescription':
            'حقوق، فروش و سایر دریافتی‌ها',
        'personalFinance.transactions.category.name': 'نام دسته‌بندی',
        'personalFinance.transactions.category.namePlaceholder':
            'مثلاً خوراک یا حقوق',
        'personalFinance.transactions.category.iconLabel': 'نماد دسته‌بندی',
        'personalFinance.transactions.category.iconSelect': 'انتخاب آیکون',
        'personalFinance.transactions.category.iconOption':
            'انتخاب آیکون {name}',
        'personalFinance.transactions.category.colorLabel': 'رنگ دسته‌بندی',
        'personalFinance.transactions.category.colorSelect': 'انتخاب رنگ',
        'personalFinance.transactions.category.colorOption':
            'انتخاب رنگ {color}',
        'personalFinance.transactions.category.saving': 'در حال ذخیره…',
        'personalFinance.transactions.category.create': 'ساخت و افزودن دسته',
        'personalFinance.transactions.category.toast.notFound':
            'دسته‌بندی ذخیره شد، اما در فهرست پیدا نشد. صفحه را تازه‌سازی کنید.',
        'personalFinance.transactions.category.toast.created':
            'دسته‌بندی «{name}» با موفقیت ساخته شد.',
        'personalFinance.transactions.category.toast.createdDescription':
            'از وقتی که برای نظم مالی‌تان می‌گذارید، سپاسگزاریم.',
        'personalFinance.transactions.category.toast.refreshFailed':
            'دسته ذخیره شد، اما دریافت فهرست تازه ناموفق بود. صفحه را تازه‌سازی کنید.',
        'personalFinance.transactions.category.toast.saveFailed':
            'ذخیره دسته‌بندی انجام نشد.',
        'personalFinance.transactions.form.title': 'ثبت تراکنش جدید',
        'personalFinance.transactions.form.description':
            'ثبت نهایی در دفترکل دوطرفه انجام می‌شود و پس از ثبت قابل ویرایش یا حذف نیست؛ اصلاح با ثبت معکوس انجام می‌شود.',
        'personalFinance.transactions.form.type': 'نوع تراکنش',
        'personalFinance.transactions.form.typePlaceholder':
            'انتخاب نوع تراکنش',
        'personalFinance.transactions.form.typeMenu': 'نوع حرکت مالی',
        'personalFinance.transactions.form.expenseDescription':
            'ثبت پرداخت‌ها و مخارج',
        'personalFinance.transactions.form.incomeDescription':
            'ثبت دریافتی‌ها و ورودی‌ها',
        'personalFinance.transactions.form.transferLabel': 'انتقال بین حساب‌ها',
        'personalFinance.transactions.form.transferDescription':
            'جابجایی وجه بدون ثبت درآمد یا هزینه',
        'personalFinance.transactions.form.amount': 'مبلغ',
        'personalFinance.transactions.form.sourceAccount': 'حساب مبدا',
        'personalFinance.transactions.form.sourceAccountPlaceholder':
            'انتخاب حساب مبدا',
        'personalFinance.transactions.form.sourceAccountMenu': 'حساب‌های شما',
        'personalFinance.transactions.form.sourceAccountEmpty':
            'ابتدا یک حساب فعال ایجاد کنید.',
        'personalFinance.transactions.form.sourceAccountHint':
            'حساب فعال · واحد پول {currency}',
        'personalFinance.transactions.form.destinationAccount': 'حساب مقصد',
        'personalFinance.transactions.form.destinationAccountPlaceholder':
            'انتخاب حساب مقصد',
        'personalFinance.transactions.form.destinationAccountMenu':
            'حساب‌های هم‌واحد',
        'personalFinance.transactions.form.destinationAccountEmpty':
            'حسابی با واحد پول مشابه موجود نیست.',
        'personalFinance.transactions.form.destinationAccountHint':
            'حساب مقصد · واحد پول {currency}',
        'personalFinance.transactions.form.categoryAria': 'دسته‌بندی',
        'personalFinance.transactions.form.categoryRequired':
            'برای ثبت درآمد یا هزینه، یک دسته انتخاب کنید.',
        'personalFinance.transactions.form.currency': 'واحد پول',
        'personalFinance.transactions.form.currencyPlaceholder':
            'با انتخاب حساب تعیین می‌شود',
        'personalFinance.transactions.form.dateTime': 'تاریخ و زمان',
        'personalFinance.transactions.form.descriptionLabel': 'شرح (اختیاری)',
        'personalFinance.transactions.form.descriptionPlaceholder':
            'شرح کوتاه تراکنش',
        'personalFinance.transactions.form.saving': 'در حال ثبت…',
        'personalFinance.transactions.form.submit': 'ثبت در دفتر مالی',
        'personalFinance.transactions.form.accountRequired':
            'ابتدا یک حساب فعال ایجاد کنید.',
        'personalFinance.transactions.ledger.title': 'دفتر تراکنش‌ها',
        'personalFinance.transactions.ledger.description':
            '{count} ثبت مالی در فضای شخصی',
        'personalFinance.transactions.ledger.searchPlaceholder':
            'جست‌وجوی شرح، حساب یا دسته…',
        'personalFinance.transactions.ledger.searchAria': 'جست‌وجوی تراکنش',
        'personalFinance.transactions.ledger.typeFilterAria':
            'فیلتر نوع تراکنش',
        'personalFinance.transactions.ledger.typeFilterPlaceholder':
            'همه انواع',
        'personalFinance.transactions.ledger.typeFilterMenu': 'نمایش تراکنش‌ها',
        'personalFinance.transactions.ledger.all': 'همه',
        'personalFinance.transactions.ledger.allDescription':
            'نمایش تمام تراکنش‌ها',
        'personalFinance.transactions.ledger.incomeDescription':
            'دریافتی‌ها و ورودی‌ها',
        'personalFinance.transactions.ledger.expenseDescription':
            'پرداخت‌ها و مخارج',
        'personalFinance.transactions.ledger.transferDescription':
            'جابجایی بین حساب‌ها',
        'personalFinance.transactions.ledger.reversalDescription':
            'تراکنش‌های معکوس‌شده',
        'personalFinance.transactions.ledger.apply': 'اعمال فیلتر',
        'personalFinance.transactions.ledger.clear': 'پاک کردن فیلترها',
        'personalFinance.transactions.entry.reversed': 'برگشت خورده',
        'personalFinance.transactions.entry.reversalOf': 'برگشت ثبت #{id}',
        'personalFinance.transactions.entry.noDescription': 'بدون شرح',
        'personalFinance.transactions.reverse.reasonPlaceholder':
            'دلیل برگشت (اختیاری)',
        'personalFinance.transactions.reverse.confirm': 'تأیید برگشت',
        'personalFinance.transactions.reverse.action': 'برگشت تراکنش',
        'personalFinance.transactions.empty.title':
            'تراکنشی برای نمایش وجود ندارد.',
        'personalFinance.transactions.empty.description':
            'با ثبت اولین درآمد، هزینه یا انتقال، دفتر مالی شخصی شما تکمیل می‌شود.',
        'personalFinance.transactions.pagination': 'صفحه‌بندی تراکنش‌ها',
        'personalFinance.shell.titleSuffix': 'امور مالی شخصی لنیا',
        'personalFinance.shell.brandSubtitle': 'امور مالی شخصی',
        'personalFinance.shell.navigationLabel': 'ناوبری امور مالی شخصی',
        'personalFinance.shell.connectedTitle': 'اتصال به دفتر مالی',
        'personalFinance.shell.demoTitle': 'محیط آزمایشی',
        'personalFinance.shell.connectedDescription':
            'اطلاعات این بخش از دفتر مالی فضای شخصی دریافت می‌شود. مبالغ هر ارز جداگانه نمایش داده می‌شوند.',
        'personalFinance.shell.demoDescription':
            'اعداد و رویدادهای این بخش نمونه‌اند و نماینده وضعیت مالی واقعی نیستند.',
        'personalFinance.shell.statusConnected': 'متصل به دفتر مالی',
        'personalFinance.shell.statusDemo': 'نمونه نمایشی',
        'personalFinance.shell.demoNotice':
            'داده‌ها و مبالغ این محیط کاملاً ساختگی‌اند. هیچ تراکنش، پرداخت، انتقال یا تغییری ذخیره نمی‌شود.',
        'personalFinance.shell.footerLive':
            'اطلاعات این صفحه از دفترکل و حساب‌های فضای شخصی شما خوانده می‌شود.',
        'personalFinance.shell.footerDemo':
            'نسخه نمایشی Personal Finance · مبالغ بدون تعیین ارز · اتصال به هسته مالی هنوز انجام نشده است.',
        'personalFinance.shell.tableEmpty': 'موردی برای نمایش وجود ندارد.',
        'personalFinance.shell.progressDefault': 'پیشرفت',
        'personalFinance.shell.cashflowIncome': 'درآمد نمونه',
        'personalFinance.shell.cashflowExpense': 'هزینه نمونه',
        'personalFinance.shell.cashflowAria':
            'نمودار نمونه روند درآمد و هزینه در دوازده بازه',
        'personalFinance.shell.cashflowStart': 'ابتدای دوره',
        'personalFinance.shell.cashflowMiddle': 'میانه دوره',
        'personalFinance.shell.cashflowEnd': 'پایان دوره',
        'personalFinance.shell.disabledAction':
            'پس از اتصال هسته مالی فعال می‌شود.',
        'personalFinance.overview.title': 'نمای کلی مالی',
        'personalFinance.overview.subtitle':
            'نمای مالی فضای شخصی «{workspace}» با احتساب درآمد و هزینه همه کسب‌وکارهای متعلق به شما',
        'personalFinance.overview.income': 'درآمد ماه جاری · {currency}',
        'personalFinance.overview.expense': 'هزینه ماه جاری · {currency}',
        'personalFinance.overview.net': 'خالص جریان · {currency}',
        'personalFinance.overview.period': '{from} تا {to}',
        'personalFinance.overview.refundHint': 'پس از کسر برگشت‌های ثبت‌شده',
        'personalFinance.overview.netHint': 'درآمد منهای هزینه',
        'personalFinance.overview.emptyMonth':
            'هنوز تراکنش مالی در ماه جاری ثبت نشده است.',
        'personalFinance.overview.workspacesAria':
            'فضاهای کاری لحاظ‌شده در نمای مالی',
        'personalFinance.overview.workspacesHeading':
            'فضاهای لحاظ‌شده در این گزارش:',
        'personalFinance.overview.workspacePersonal': 'شخصی',
        'personalFinance.overview.workspaceBusiness': 'کسب‌وکار',
        'personalFinance.overview.accountsTitle': 'حساب‌های مالی یکپارچه',
        'personalFinance.overview.accountsDescription':
            'هر حساب بانکی مشترک فقط یک‌بار نمایش داده می‌شود؛ مانده از همه کسب‌وکارهای متعلق به شما محاسبه می‌شود و ارزها با هم جمع نمی‌شوند.',
        'personalFinance.overview.accountType.cash': 'نقدی',
        'personalFinance.overview.accountType.bank': 'بانکی',
        'personalFinance.overview.accountType.wallet': 'کیف پول',
        'personalFinance.overview.accountType.other': 'سایر',
        'personalFinance.overview.accountShared': 'مشترک بین فضاها',
        'personalFinance.overview.accountInactive': 'غیرفعال',
        'personalFinance.overview.accountSourceWorkspaces':
            'فضاهای متصل: {workspaces}',
        'personalFinance.overview.accountsEmpty':
            'هنوز حساب مالی ایجاد نشده است.',
        'personalFinance.overview.budgetsTitle': 'بودجه‌های فعال',
        'personalFinance.overview.budgetsDescription':
            'مصرف واقعی از تراکنش‌های دفترکل و در محدوده دوره هر بودجه محاسبه می‌شود.',
        'personalFinance.overview.budgetPeriod': '{from} تا {to}',
        'personalFinance.overview.budgetsEmpty':
            'بودجه فعالی برای نمایش وجود ندارد.',
        'personalFinance.overview.transactionsTitle': 'تراکنش‌های اخیر',
        'personalFinance.overview.transactionsDescription':
            'آخرین درآمدها و هزینه‌های ثبت‌شده در فضای شخصی و کسب‌وکارهای متعلق به شما',
        'personalFinance.overview.transactionsEmpty':
            'هنوز تراکنشی ثبت نشده است.',
        'personalFinance.overview.transactionType.income': 'درآمد',
        'personalFinance.overview.transactionType.expense': 'هزینه',
        'personalFinance.overview.transactionType.transfer': 'انتقال',
        'personalFinance.overview.transactionType.reversal': 'برگشت',
        'personalFinance.overview.transactionWorkspacePersonal': 'فضای شخصی',
        'personalFinance.overview.transactionCategoryUncategorized':
            'بدون دسته',
        'personalFinance.accounts.title': 'حساب‌ها و دارایی‌ها',
        'personalFinance.accounts.subtitle':
            'حساب‌های اصلی شما در فضای شخصی «{workspace}»؛ مانده‌ها با احتساب حساب‌های پیوندی کسب‌وکارهای متعلق به شما محاسبه می‌شوند.',
        'personalFinance.accounts.action.create': 'افزودن حساب',
        'personalFinance.accounts.metric.total': 'کل حساب‌ها',
        'personalFinance.accounts.metric.totalHint': 'حساب‌های ثبت‌شده',
        'personalFinance.accounts.metric.active': 'حساب‌های فعال',
        'personalFinance.accounts.metric.activeHint':
            'قابل استفاده برای ثبت تراکنش',
        'personalFinance.accounts.metric.currencies': 'واحدهای پول',
        'personalFinance.accounts.metric.currenciesHint':
            'مانده‌ها با هم جمع نمی‌شوند',
        'personalFinance.accounts.status.confirmDeactivate':
            'وضعیت حساب «{name}» غیرفعال شود؟',
        'personalFinance.accounts.status.confirmActivate':
            'حساب «{name}» دوباره فعال شود؟',
        'personalFinance.accounts.status.pending': 'در حال تغییر وضعیت حساب…',
        'personalFinance.accounts.status.deactivated': 'حساب غیرفعال شد.',
        'personalFinance.accounts.status.activated': 'حساب دوباره فعال شد.',
        'personalFinance.accounts.status.error':
            'تغییر وضعیت حساب انجام نشد. دوباره وضعیت و دسترسی را بررسی کنید.',
        'personalFinance.accounts.form.editTitle': 'ویرایش حساب',
        'personalFinance.accounts.form.createTitle': 'افزودن حساب',
        'personalFinance.accounts.form.description':
            'واحد پول باید کد سه‌حرفی ISO 4217 باشد؛ برای نمونه EUR یا USD.',
        'personalFinance.accounts.field.name': 'نام حساب',
        'personalFinance.accounts.field.type': 'نوع حساب',
        'personalFinance.accounts.field.currency': 'واحد پول',
        'personalFinance.accounts.field.institution': 'نام مؤسسه (اختیاری)',
        'personalFinance.accounts.field.reference': 'شناسه نمایشی (اختیاری)',
        'personalFinance.accounts.field.typeAria': 'نوع حساب',
        'personalFinance.accounts.field.typePlaceholder': 'انتخاب نوع حساب',
        'personalFinance.accounts.field.typeMenu': 'نوع حساب را انتخاب کنید',
        'personalFinance.accounts.option.bankDescription': 'حساب متصل به بانک',
        'personalFinance.accounts.option.cashDescription': 'وجه نقد در دسترس',
        'personalFinance.accounts.option.walletDescription':
            'کیف پول دیجیتال یا داخلی',
        'personalFinance.accounts.option.otherDescription': 'سایر حساب‌های مالی',
        'personalFinance.accounts.form.saving': 'در حال ذخیره…',
        'personalFinance.accounts.form.save': 'ذخیره حساب',
        'personalFinance.accounts.form.cancel': 'انصراف',
        'personalFinance.accounts.form.lockedHelp':
            'این حساب سابقه دفترکل دارد؛ برای حفظ صحت سوابق، نوع و واحد پول آن قفل شده‌اند. نام و اطلاعات نمایشی همچنان قابل ویرایش هستند.',
        'personalFinance.accounts.list.title': 'فهرست حساب‌ها',
        'personalFinance.accounts.list.description':
            'جست‌وجو و فیلتر حساب‌های متصل به دفترکل',
        'personalFinance.accounts.search.placeholder':
            'جست‌وجوی نام، واحد پول یا شناسه...',
        'personalFinance.accounts.search.aria': 'جست‌وجوی حساب',
        'personalFinance.accounts.filter.all': 'همه',
        'personalFinance.accounts.status.active': 'فعال',
        'personalFinance.accounts.status.inactive': 'غیرفعال',
        'personalFinance.accounts.institution.unknown': 'بدون مؤسسه ثبت‌شده',
        'personalFinance.accounts.sharedWorkspaces':
            'در کسب‌وکارهای شما: {workspaces}',
        'personalFinance.accounts.action.edit': 'ویرایش',
        'personalFinance.accounts.action.deactivate': 'غیرفعال‌سازی',
        'personalFinance.accounts.action.activate': 'فعال‌سازی',
        'personalFinance.accounts.state.saving': 'در حال ذخیره…',
        'personalFinance.accounts.empty': 'حسابی با این فیلتر پیدا نشد.',
        'personalFinance.budgets.title': 'بودجه‌بندی',
        'personalFinance.budgets.subtitle':
            'بودجه‌های فضای شخصی «{workspace}» با مصرف محاسبه‌شده از دفترکل.',
        'personalFinance.budgets.action.create': 'بودجه جدید',
        'personalFinance.budgets.metric.total': 'کل بودجه‌ها',
        'personalFinance.budgets.metric.totalHint': 'بودجه‌های ثبت‌شده',
        'personalFinance.budgets.metric.active': 'بودجه‌های فعال',
        'personalFinance.budgets.metric.activeHint': 'در حال پایش',
        'personalFinance.budgets.metric.exceeded': 'عبور از سقف',
        'personalFinance.budgets.metric.exceededHint': 'نیازمند بازبینی',
        'personalFinance.budgets.status.confirmArchive':
            'بودجه «{name}» بایگانی شود؟ داده‌های مصرف و سابقه آن حفظ می‌شوند.',
        'personalFinance.budgets.status.confirmReactivate':
            'بودجه «{name}» دوباره فعال شود؟',
        'personalFinance.budgets.status.pending': 'در حال تغییر وضعیت بودجه…',
        'personalFinance.budgets.status.archived': 'بودجه بایگانی شد.',
        'personalFinance.budgets.status.reactivated': 'بودجه دوباره فعال شد.',
        'personalFinance.budgets.status.error':
            'تغییر وضعیت بودجه انجام نشد. وضعیت و دسترسی را بررسی کنید.',
        'personalFinance.budgets.form.createTitle': 'ساخت بودجه جدید',
        'personalFinance.budgets.form.description':
            'مصرف بودجه از تراکنش‌های هزینه در دسته و بازه انتخابی محاسبه می‌شود؛ ارزهای متفاوت با هم جمع نمی‌شوند.',
        'personalFinance.budgets.form.noExpenseCategories':
            'هنوز دسته‌بندی هزینه فعالی ندارید. ابتدا در',
        'personalFinance.budgets.form.noExpenseCategoriesLink': 'صفحه تراکنش‌ها',
        'personalFinance.budgets.form.noExpenseCategoriesHint':
            'یک دسته هزینه ایجاد کنید.',
        'personalFinance.budgets.field.name': 'عنوان بودجه',
        'personalFinance.budgets.field.namePlaceholder': 'مثلاً هزینه‌های خانه',
        'personalFinance.budgets.field.target': 'سقف بودجه',
        'personalFinance.budgets.field.currency': 'واحد پول',
        'personalFinance.budgets.field.startDate': 'شروع دوره',
        'personalFinance.budgets.field.endDate': 'پایان دوره',
        'personalFinance.budgets.form.saving': 'در حال ذخیره…',
        'personalFinance.budgets.form.save': 'ذخیره بودجه',
        'personalFinance.budgets.form.cancel': 'انصراف',
        'personalFinance.budgets.list.title': 'بودجه‌های شخصی',
        'personalFinance.budgets.list.description':
            '{count} بودجه ثبت‌شده · مبالغ به تفکیک ارز',
        'personalFinance.budgets.status.active': 'فعال',
        'personalFinance.budgets.status.inactive': 'بایگانی‌شده',
        'personalFinance.budgets.period': '{from} تا {to}',
        'personalFinance.budgets.usage.active': 'مصرف بودجه',
        'personalFinance.budgets.usage.archived': 'آخرین مصرف ثبت‌شده',
        'personalFinance.budgets.usage.progress': 'مصرف بودجه {name}',
        'personalFinance.goals.progress': 'پیشرفت هدف {name}',
        'personalFinance.reports.expenseShare': 'سهم هزینه {name} {currency}',
        'personalFinance.budgets.amount.actual': 'مصرف واقعی',
        'personalFinance.budgets.amount.target': 'سقف تعیین‌شده',
        'personalFinance.budgets.amount.exceeded': 'بیش از سقف',
        'personalFinance.budgets.amount.remaining': 'باقی‌مانده',
        'personalFinance.budgets.action.saving': 'در حال ذخیره…',
        'personalFinance.budgets.action.archive': 'بایگانی بودجه',
        'personalFinance.budgets.action.reactivate': 'فعال‌سازی مجدد',
        'personalFinance.budgets.empty.title': 'هنوز بودجه‌ای ثبت نشده است.',
        'personalFinance.budgets.empty.description':
            'برای شروع، یک دسته هزینه و سقف بودجه آن را انتخاب کنید.',
        'personalFinance.budgets.empty.action': 'ساخت اولین بودجه',
        'personalFinance.goals.title': 'اهداف پس‌انداز',
        'personalFinance.goals.subtitle':
            'پیشرفت هدف‌ها از مانده واقعی حساب‌های انتخاب‌شده در دفترکل «{workspace}» محاسبه می‌شود.',
        'personalFinance.goals.action.new': 'هدف جدید',
        'personalFinance.goals.metric.active': 'هدف‌های فعال',
        'personalFinance.goals.metric.activeHint': 'حساب‌های اختصاص‌یافته',
        'personalFinance.goals.metric.completed': 'هدف‌های تکمیل‌شده',
        'personalFinance.goals.metric.completedHint': 'بر اساس مانده حساب',
        'personalFinance.goals.metric.accounts': 'حساب‌های قابل اتصال',
        'personalFinance.goals.metric.accountsHint': 'حساب فعال بدون هدف',
        'personalFinance.goals.status.archiveConfirm':
            'هدف «{name}» بایگانی شود؟ مانده حساب و تراکنش‌های آن تغییر نمی‌کنند.',
        'personalFinance.goals.status.activateConfirm':
            'هدف «{name}» دوباره فعال شود؟',
        'personalFinance.goals.status.updating': 'در حال تغییر وضعیت هدف…',
        'personalFinance.goals.status.archived': 'هدف بایگانی شد.',
        'personalFinance.goals.status.reactivated': 'هدف دوباره فعال شد.',
        'personalFinance.goals.status.error':
            'تغییر وضعیت هدف انجام نشد. وضعیت و دسترسی را بررسی کنید.',
        'personalFinance.goals.form.title': 'تعریف هدف پس‌انداز',
        'personalFinance.goals.form.description':
            'هر هدف به یک حساب اختصاصی متصل می‌شود. واریزها و برداشت‌های ثبت‌شده در همان حساب، پیشرفت هدف را به‌روز می‌کنند.',
        'personalFinance.goals.form.noAccounts':
            'حساب فعالِ بدون هدف در دسترس نیست. ابتدا در',
        'personalFinance.goals.form.accountsPage': 'صفحه حساب‌ها',
        'personalFinance.goals.form.noAccountsHint':
            'یک حساب پس‌انداز بسازید یا حسابی را آزاد کنید.',
        'personalFinance.goals.field.name': 'نام هدف',
        'personalFinance.goals.field.namePlaceholder': 'مثلاً صندوق اضطراری',
        'personalFinance.goals.field.account': 'حساب پس‌انداز',
        'personalFinance.goals.field.accountPlaceholder': 'انتخاب حساب پس‌انداز',
        'personalFinance.goals.field.accountMenu':
            'حساب مقصد پس‌انداز را انتخاب کنید',
        'personalFinance.goals.field.accountDescription':
            'حساب پس‌انداز · واحد پول {currency}',
        'personalFinance.goals.field.targetAmount': 'مبلغ هدف',
        'personalFinance.goals.field.targetDate': 'تاریخ هدف (اختیاری)',
        'personalFinance.goals.form.saving': 'در حال ذخیره…',
        'personalFinance.goals.form.save': 'ذخیره هدف',
        'personalFinance.goals.form.cancel': 'انصراف',
        'personalFinance.goals.list.title': 'هدف‌های پس‌انداز',
        'personalFinance.goals.list.description':
            '{count} هدف ثبت‌شده · مانده‌ها مستقیماً از دفترکل خوانده می‌شوند',
        'personalFinance.goals.status.completed': 'تکمیل‌شده',
        'personalFinance.goals.status.active': 'فعال',
        'personalFinance.goals.status.archivedLabel': 'بایگانی‌شده',
        'personalFinance.goals.card.dueDate': 'موعد',
        'personalFinance.goals.card.balance': 'مانده حساب',
        'personalFinance.goals.card.target': 'مبلغ هدف',
        'personalFinance.goals.card.percentComplete': '{value}٪ تکمیل',
        'personalFinance.goals.card.achieved': 'به هدف رسیده‌اید',
        'personalFinance.goals.card.remaining': 'باقی‌مانده: {amount}',
        'personalFinance.goals.card.archive': 'بایگانی هدف',
        'personalFinance.goals.card.activate': 'فعال‌سازی مجدد',
        'personalFinance.goals.empty.title': 'هنوز هدف پس‌اندازی ثبت نشده است.',
        'personalFinance.goals.empty.description':
            'یک حساب را به هدف اختصاص دهید؛ مانده فعلی و تراکنش‌های بعدی آن، پیشرفت را مشخص می‌کنند.',
        'personalFinance.goals.empty.action': 'ساخت اولین هدف',
        'personalFinance.reports.title': 'گزارش‌ها و تحلیل',
        'personalFinance.reports.subtitle':
            'درآمد، هزینه و ترکیب مخارج را از روی دفترکل واقعی بررسی کنید.',
        'personalFinance.reports.error.invalidRange':
            'بازه زمانی معتبر نیست؛ تاریخ شروع و پایان را بررسی کنید.',
        'personalFinance.reports.error.load':
            'امکان دریافت گزارش وجود نداشت. دوباره تلاش کنید.',
        'personalFinance.reports.action.export': 'خروجی CSV',
        'personalFinance.reports.filter.from': 'از تاریخ',
        'personalFinance.reports.filter.to': 'تا تاریخ',
        'personalFinance.reports.filter.apply': 'اعمال بازه',
        'personalFinance.reports.summary.currency': 'گزارش به ارز {currency}',
        'personalFinance.reports.summary.income': 'درآمد کل',
        'personalFinance.reports.summary.expense': 'هزینه کل',
        'personalFinance.reports.summary.net': 'خالص جریان مالی',
        'personalFinance.reports.summary.afterReversals':
            'پس از محاسبه اصلاح و برگشت‌ها',
        'personalFinance.reports.summary.netHint': 'درآمد منهای هزینه',
        'personalFinance.reports.summary.empty':
            'در این بازه تراکنش درآمد یا هزینه‌ای ثبت نشده است.',
        'personalFinance.reports.trend.title': 'روند ماهانه',
        'personalFinance.reports.trend.description':
            'مقایسه جریان ورودی و خروجی هر ماه، جداگانه برای هر ارز.',
        'personalFinance.reports.trend.income': 'درآمد',
        'personalFinance.reports.trend.expense': 'هزینه',
        'personalFinance.reports.trend.empty':
            'برای این بازه داده ماهانه‌ای وجود ندارد.',
        'personalFinance.reports.chart.incomeAria': 'درآمد {month}: {amount}',
        'personalFinance.reports.chart.incomeTitle': 'درآمد: {amount}',
        'personalFinance.reports.chart.expenseAria': 'هزینه {month}: {amount}',
        'personalFinance.reports.chart.expenseTitle': 'هزینه: {amount}',
        'personalFinance.reports.categories.title': 'ترکیب هزینه‌ها',
        'personalFinance.reports.categories.description':
            'سهم هر دسته فقط در میان هزینه‌های همان ارز محاسبه می‌شود.',
        'personalFinance.reports.categories.empty':
            'دسته هزینه‌ای در این بازه وجود ندارد.',
        'personalFinance.reports.categories.percentShare':
            '{value}٪ از هزینه‌های همین ارز',
        'personalFinance.reports.month.01': 'فروردین',
        'personalFinance.reports.month.02': 'اردیبهشت',
        'personalFinance.reports.month.03': 'خرداد',
        'personalFinance.reports.month.04': 'تیر',
        'personalFinance.reports.month.05': 'مرداد',
        'personalFinance.reports.month.06': 'شهریور',
        'personalFinance.reports.month.07': 'مهر',
        'personalFinance.reports.month.08': 'آبان',
        'personalFinance.reports.month.09': 'آذر',
        'personalFinance.reports.month.10': 'دی',
        'personalFinance.reports.month.11': 'بهمن',
        'personalFinance.reports.month.12': 'اسفند',
        'moneyInput.placeholder': 'مثلاً ۱٬۰۰۰٬۰۰۰',
        'moneyInput.currency.rial': 'ریال',
        'moneyInput.currency.amount': 'مبلغ',
        'moneyInput.helper': 'جداکنندهٔ سه‌رقمی خودکار',
        'moneyInput.suffix': 'مبلغ',
        'moneyInput.toman.title': 'نمایش به تومان',
        'moneyInput.toman.unit': 'تومان',
        'moneyInput.toman.rialEmpty':
            'با وارد کردن مبلغ ریالی، معادل آن اینجا نمایش داده می‌شود.',
        'moneyInput.toman.onlyRial':
            'معادل تومان فقط برای مبالغ ریالی محاسبه می‌شود.',
        'moneyInput.toman.noCurrency':
            'با تعیین واحد پول، وضعیت نمایش معادل مشخص می‌شود.',
        'moneyInput.error.invalid': 'مبلغ واردشده معتبر نیست.',
        'moneyInput.error.minimum': 'مبلغ باید حداقل {amount} باشد.',
        'moneyInput.error.maximum': 'مبلغ از سقف مجاز {amount} بیشتر است.',
        'personalFinance.calendar.title': 'تقویم مالی',
        'personalFinance.calendar.subtitle':
            'رویدادهای واقعی مالی فضای شخصی «{workspace}»',
        'personalFinance.calendar.month.title': 'برنامه ماهانه',
        'personalFinance.calendar.month.description':
            'تقویم تراکنش‌ها، مهلت اهداف پس‌انداز و تاریخ شروع یا پایان بودجه‌های فعال.',
        'personalFinance.calendar.previousMonth': 'ماه قبل',
        'personalFinance.calendar.nextMonth': 'ماه بعد',
        'personalFinance.calendar.dayEventCount': '{count} رویداد',
        'personalFinance.calendar.eventsFor': 'رویدادهای {date}',
        'personalFinance.calendar.eventsDescription':
            'اطلاعات از دفترکل، اهداف پس‌انداز و بودجه‌های فعال خوانده می‌شود.',
        'personalFinance.calendar.eventType.transaction': 'تراکنش ثبت‌شده',
        'personalFinance.calendar.eventType.goal': 'مهلت هدف پس‌انداز',
        'personalFinance.calendar.eventType.budget': 'بازه بودجه',
        'personalFinance.calendar.event.transaction.income': 'دریافت درآمد',
        'personalFinance.calendar.event.transaction.expense': 'ثبت هزینه',
        'personalFinance.calendar.event.transaction.transfer': 'انتقال وجه',
        'personalFinance.calendar.event.transaction.reversal': 'برگشت تراکنش',
        'personalFinance.calendar.event.transaction.default': 'تراکنش مالی',
        'personalFinance.calendar.event.goalDeadline': 'مهلت هدف: {name}',
        'personalFinance.calendar.event.budgetStart': 'شروع بودجه: {name}',
        'personalFinance.calendar.event.budgetEnd': 'پایان بودجه: {name}',
        'personalFinance.calendar.empty.title':
            'برای این روز رویدادی ثبت نشده است',
        'personalFinance.calendar.empty.description':
            'رویدادهای ماه را با جابه‌جایی بین ماه‌ها مرور کنید.',
        'bulkAction.preview.selectedCount': 'موارد انتخاب‌شده',
        'bulkAction.selection.limitReached':
            'به سقف انتخاب {count} مورد رسیدید؛ برای ادامه، موارد انتخاب‌شده را پاک کنید.',
        'bulkAction.preview.moreItems': 'و {count} مورد دیگر',
        'bulkAction.preview.processing': 'در حال اجرا...',
        'projects.bulk.selection': '{count} پروژه انتخاب شد',
        'projects.bulk.total': '{count} پروژه در این صفحه',
        'projects.bulk.clear': 'لغو انتخاب',
        'projects.bulk.aria': 'عملیات گروهی پروژه‌ها',
        'projects.bulk.selectAll': 'انتخاب همه پروژه‌های این صفحه',
        'projects.bulk.selectItem': 'انتخاب پروژه',
        'projects.bulk.export': 'دریافت خروجی',
        'projects.bulk.export.title': 'خروجی پروژه‌های انتخاب‌شده',
        'projects.bulk.export.description':
            'فقط اطلاعات پروژه‌هایی که در این فهرست و فضای کاری مجاز به مشاهده آن‌ها هستید، در فایل قرار می‌گیرند. اطلاعات مالی فقط با مجوز مشاهده مالی صادر می‌شود.',
        'projects.bulk.export.confirm': 'ساخت فایل CSV',
        'projects.bulk.export.cancel': 'بازگشت',
        'projects.bulk.tableAria': 'فهرست پروژه‌های فضای کاری',
        'adminIntelligence.customer.pageTitle': 'مشتری ۳۶۰',
        'adminIntelligence.customer.eyebrow': 'مشتری ۳۶۰ / حساب تأییدشده',
        'adminIntelligence.customer.description':
            'نمای تجمیعی حساب، عضویت‌ها، فضاهای کاری، اشتراک‌های متصل و تعاملات ساختاریافته ثبت‌شده در لنیا.',
        'adminIntelligence.customer.featureKicker': 'پذیرش قابلیت‌ها',
        'adminIntelligence.customer.featureAdoption':
            'استفاده از قابلیت‌ها در این حساب',
        'adminIntelligence.customer.analyticsDisabled': 'تحلیل غیرفعال',
        'adminIntelligence.customer.consentRequired':
            'رضایت تحلیل تجربه برای این حساب فعال نیست؛ بنابراین داده‌ای برای ارزیابی میزان استفاده از قابلیت‌ها جمع‌آوری نشده است.',
        'adminIntelligence.customer.featuresWithEvents': 'قابلیت دارای رویداد',
        'adminIntelligence.customer.trackedFeatures': 'قابلیت تحت ردیابی',
        'adminIntelligence.customer.unknownFeatureKeys': 'کلید خارج از کاتالوگ',
        'adminIntelligence.customer.partialCoverage':
            'این گزارش فقط رویدادهای ساختاریافته‌ای را نشان می‌دهد که با رضایت کاربر ثبت شده‌اند. «ثبت نشدن» به معنی اثبات استفاده نکردن نیست؛ پوشش ردیابی هنوز کامل نیست.',
        'adminIntelligence.customer.tableCaption':
            'گزارش زمان و تعداد استفاده از قابلیت‌های این حساب',
        'adminIntelligence.customer.feature': 'قابلیت',
        'adminIntelligence.customer.section': 'بخش',
        'adminIntelligence.customer.usageCount': 'تعداد استفاده',
        'adminIntelligence.customer.firstUse': 'اولین استفاده',
        'adminIntelligence.customer.lastUse': 'آخرین استفاده',
        'adminIntelligence.customer.dataStatus': 'وضعیت داده',
        'adminIntelligence.customer.usageRecorded': 'استفاده ثبت شده',
        'adminIntelligence.customer.noFeatureEvent': 'رویدادی ثبت نشده',
        'adminIntelligence.customer.unregisteredFeatures':
            'کلیدهای ثبت‌شده خارج از کاتالوگ',
        'adminIntelligence.customer.notAvailable': '—',
        'adminIntelligence.customer.recordedUses': '{count} استفاده ثبت‌شده',
        'adminIntelligence.customer.unknownFeatureSummary':
            '{count} بار · اولین بار: {first} · آخرین بار: {last}',
        'adminIntelligence.customer.platformAdmin': 'مدیر پلتفرم',
        'adminIntelligence.customer.account': 'حساب کاربری',
        'adminIntelligence.customer.memberSince': 'عضویت از {date}',
        'adminIntelligence.customer.reportDate': 'گزارش {date}',
        'adminIntelligence.customer.backToCustomers': 'بازگشت به فهرست مشتریان',
        'adminIntelligence.customer.emailNotSet': 'ایمیل ثبت نشده',
        'adminIntelligence.customer.metric.organizationMembership':
            'عضویت سازمانی',
        'adminIntelligence.customer.metric.organizationMembershipNote':
            'سازمان‌های دارای عضویت فعال',
        'adminIntelligence.customer.metric.workspaces': 'فضاهای کاری',
        'adminIntelligence.customer.metric.workspacesNote':
            'فضاهای قابل‌دسترسی و بایگانی‌نشده',
        'adminIntelligence.customer.metric.activeBranches': 'شعب فعال',
        'adminIntelligence.customer.metric.activeBranchesNote':
            'در فضاهای کاری قابل‌دسترسی',
        'adminIntelligence.customer.metric.trackedInteractions':
            'تعاملات ثبت‌شده',
        'adminIntelligence.customer.metric.trackedInteractionsNote':
            'فقط رویدادهای ساختاریافته',
        'adminIntelligence.customer.tenantKicker': 'سازمان و اشتراک',
        'adminIntelligence.customer.connectedOrganizations':
            'سازمان‌ها و اشتراک‌های متصل',
        'adminIntelligence.customer.noActiveOrganization':
            'عضویت سازمانی فعالی برای این حساب ثبت نشده است.',
        'adminIntelligence.customer.rolePrefix': 'نقش:',
        'adminIntelligence.customer.subscriptionNotRecorded': 'اشتراک ثبت نشده',
        'adminIntelligence.customer.planPrefix': 'پلن:',
        'adminIntelligence.customer.notDefined': 'تعریف نشده',
        'adminIntelligence.customer.startsAt': 'شروع: {date}',
        'adminIntelligence.customer.endsAt': 'پایان: {date}',
        'adminIntelligence.customer.renewalStopped': 'تمدید بعدی متوقف شده است',
        'adminIntelligence.customer.activityKicker': 'فعالیت حساب',
        'adminIntelligence.customer.latestActivity': 'آخرین تعاملات ثبت‌شده',
        'adminIntelligence.customer.noEvents': 'بدون رویداد',
        'adminIntelligence.customer.noProductEvents':
            'هنوز رویداد محصولی برای این حساب ثبت نشده است.',
        'adminIntelligence.customer.noModule': 'بدون ماژول',
        'adminIntelligence.customer.workspaceKicker': 'پروفایل فضای کاری',
        'adminIntelligence.customer.workspaceProfile':
            'فضاها، پروفایل کسب‌وکار و مجوز ماژول‌ها',
        'adminIntelligence.customer.workspaceCount': '{count} فضای کاری',
        'adminIntelligence.customer.noActiveWorkspaces':
            'فضای کاری فعالی با عضویت معتبر برای این حساب یافت نشد.',
        'adminIntelligence.customer.personalWorkspace': 'فضای شخصی',
        'adminIntelligence.customer.businessWorkspace': 'فضای کسب‌وکاری',
        'adminIntelligence.customer.profilePrefix': 'پروفایل:',
        'adminIntelligence.customer.organizationRolePrefix': 'نقش سازمانی:',
        'adminIntelligence.customer.activeBranchesPrefix': 'شعب فعال:',
        'adminIntelligence.customer.baseProfileModules':
            'ماژول‌های پایه پروفایل',
        'adminIntelligence.customer.noStandardProfile':
            'پروفایل استانداردی برای این فضا ثبت نشده است.',
        'adminIntelligence.customer.licensedModules': 'ماژول‌های مجاز در پلن',
        'adminIntelligence.customer.licensedModulesMissing':
            'فهرست مجوز ماژول‌ها در پلن متصل ثبت نشده است؛ فعال بودن آن‌ها استنباط نمی‌شود.',
        'adminIntelligence.customer.privacyNote':
            'این نمای مدیریتی فقط از عضویت‌ها و رویدادهای مجاز استفاده می‌کند؛ متن مکالمات شعله، رمزها، اطلاعات پرداخت و پرونده‌های خصوصی کارکنان در آن نمایش داده نمی‌شود.',
        'adminIntelligence.customer.role.owner': 'مالک',
        'adminIntelligence.customer.role.admin': 'مدیر',
        'adminIntelligence.customer.role.manager': 'مدیر فضای کاری',
        'adminIntelligence.customer.role.member': 'عضو',
        'adminIntelligence.customer.role.employee': 'کارمند',
        'adminIntelligence.customer.subscription.active': 'فعال',
        'adminIntelligence.customer.subscription.canceled': 'لغوشده',
        'adminIntelligence.customer.subscription.expired': 'منقضی',
        'adminIntelligence.customer.subscription.past_due': 'دارای بدهی',
        'adminIntelligence.customer.subscription.suspended': 'متوقف',
        'adminIntelligence.customer.event.user.registered': 'ثبت‌نام حساب',
        'adminIntelligence.customer.event.workspace.created': 'ایجاد فضای کاری',
        'adminIntelligence.customer.event.module.viewed': 'بازدید ماژول',
        'adminIntelligence.customer.event.feature.used': 'استفاده از قابلیت',
        'adminIntelligence.customer.module.auth': 'احراز هویت',
        'adminIntelligence.customer.module.dashboard': 'داشبورد',
        'adminIntelligence.customer.module.subscriptions': 'اشتراک‌ها',
        'adminIntelligence.customer.module.growth': 'رشد',
        'adminIntelligence.customer.module.personal-finance': 'مالی شخصی',
        'adminIntelligence.customer.module.workspace': 'فضای کاری',
        'adminIntelligence.customer.module.projects': 'پروژه‌ها',
        'adminIntelligence.customer.module.store': 'فروشگاه',
        'adminIntelligence.customer.module.operations': 'عملیات',
        'adminIntelligence.customer.module.manufacturing': 'تولید',
        'adminIntelligence.customer.module.restaurant': 'رستوران',
        'adminIntelligence.customer.module.hospitality': 'مهمان‌داری',
        'adminIntelligence.customer.module.gaming': 'گیمینگ',
        'adminIntelligence.customer.module.payroll': 'حقوق و دستمزد',
        'adminIntelligence.customer.module.reports': 'گزارش‌ها',
        'adminIntelligence.customer.module.settings': 'تنظیمات',
        'adminIntelligence.customer.module.members': 'اعضا',
        'adminIntelligence.customer.module.integrations': 'یکپارچه‌سازی‌ها',
        'adminIntelligence.customer.module.finance': 'مالی',
        'adminIntelligence.customer.module.branches': 'شعب',
        'adminIntelligence.customer.module.inventory': 'انبار',
        'adminIntelligence.customer.module.rental': 'اجاره',
        'adminIntelligence.customer.module.industry_workflows':
            'گردش‌کارهای تخصصی',
        'adminIntelligence.customer.feature.workspace.personal.provision':
            'راه‌اندازی فضای شخصی',
        'adminIntelligence.customer.feature.workspace.business.create':
            'ایجاد فضای کسب‌وکار',
        'adminIntelligence.customer.feature.workspace.branch.create':
            'ایجاد شعبه',
        'adminIntelligence.customer.feature.workspace.member.add':
            'ارسال دعوت عضو فضای کاری',
        'adminIntelligence.customer.feature.workspace.member.update':
            'مدیریت نقش و وضعیت عضو',
        'adminIntelligence.customer.feature.workspace.member.remove':
            'حذف دسترسی عضو',
        'adminIntelligence.customer.feature.workspace.role.create':
            'ساخت نقش سفارشی',
        'adminIntelligence.customer.feature.financial.account.create':
            'ایجاد حساب مالی',
        'adminIntelligence.customer.feature.financial.category.create':
            'ایجاد دسته‌بندی مالی شخصی',
        'adminIntelligence.customer.feature.workspace.financial-category.create':
            'ایجاد دسته‌بندی مالی فضای کاری',
        'adminIntelligence.customer.feature.workspace.cost-center.create':
            'ایجاد مرکز هزینه',
        'adminIntelligence.customer.feature.workspace.ledger.transaction.record':
            'ثبت تراکنش دفترکل فضای کاری',
        'adminIntelligence.customer.feature.financial.budget.create':
            'ایجاد بودجه',
        'adminIntelligence.customer.feature.financial.transaction.record':
            'ثبت تراکنش مالی شخصی',
        'adminIntelligence.customer.feature.personal-finance.saving-goal.create':
            'ایجاد هدف پس‌انداز',
        'adminIntelligence.customer.feature.gaming.payment.receive':
            'ثبت دریافت وجه نشست گیمینگ',
        'adminIntelligence.customer.feature.projects.project.create':
            'ایجاد پروژه پیمانکاری',
        'adminIntelligence.customer.feature.projects.contract_revision.approve':
            'تأیید اصلاحیه قرارداد',
        'adminIntelligence.customer.feature.projects.progress_report.approve':
            'تأیید گزارش پیشرفت',
        'adminIntelligence.customer.feature.projects.progress_report.reject':
            'بازگرداندن گزارش پیشرفت برای اصلاح',
        'adminIntelligence.customer.feature.projects.valuation.approve':
            'تأیید صورت‌وضعیت پروژه',
        'adminIntelligence.customer.feature.projects.stage_weights.approve':
            'تصویب وزن مراحل پروژه',
        'adminIntelligence.customer.feature.experience.contextual_help.view':
            'مشاهده راهنمای زمینه‌محور',
        'adminIntelligence.customer.feature.experience.contextual_help.dismiss':
            'بستن یا تکمیل راهنمای زمینه‌محور',
        'adminIntelligence.customer.feature.experience.onboarding.step.complete':
            'تکمیل مرحله شروع کار',
        'adminIntelligence.customer.feature.experience.onboarding.step.skip':
            'رد کردن مرحله شروع کار',
        'adminIntelligence.customer.feature.experience.feature_discovery.view':
            'مشاهده مرکز کشف قابلیت‌ها',
        'adminIntelligence.customer.feature.experience.feature_discovery.pin':
            'سنجاق قابلیت از مرکز کشف',
        'adminIntelligence.customer.feature.experience.feature_discovery.unpin':
            'برداشتن سنجاق قابلیت از مرکز کشف',
        'adminIntelligence.customer.feature.dashboard.layout.save':
            'ذخیره چیدمان داشبورد',
        'adminIntelligence.customer.feature.store.purchase.payment.record':
            'ثبت پرداخت خرید فروشگاه',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.record':
            'ثبت تسویه چک در دفترکل',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.allocate':
            'تسویه چندسندی چک',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.reverse':
            'برگشت سند تسویه چک',
        'adminIntelligence.customer.feature.workspace.cheque.status.transition':
            'تغییر وضعیت چک',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.create':
            'ثبت یادآوری سررسید چک',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.complete':
            'تکمیل یادآوری چک',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.cancel':
            'لغو یادآوری چک',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.read':
            'خواندن اعلان یادآوری چک',
        'adminIntelligence.customer.feature.workspace.cheque.holder.transfer':
            'انتقال دارنده چک و ثبت ظهرنویسی',
        'adminIntelligence.customer.feature.workspace.cheque.calendar.override.disable':
            'غیرفعال‌کردن استثنای تقویم چک',
        'adminIntelligence.customer.feature.workspace.financial_receivable.payment.receive':
            'ثبت دریافت مطالبات',
        'adminIntelligence.customer.feature.workspace.financial_payable.post':
            'ثبت سند پرداختنی در دفترکل',
        'adminIntelligence.customer.feature.workspace.financial_payable.payment.record':
            'ثبت پرداخت بدهی',
        'adminIntelligence.customer.feature.operations.inventory.adjustment':
            'ثبت تعدیل موجودی',
        'adminIntelligence.customer.feature.operations.inventory.transfer':
            'انتقال موجودی بین انبارها',
        'adminIntelligence.customer.feature.operations.inventory.stocktake':
            'ثبت موجودی‌گیری',
        'adminIntelligence.customer.feature.operations.purchase.receive':
            'دریافت محموله خرید',
        'adminIntelligence.customer.feature.operations.purchase.return':
            'ثبت مرجوعی خرید',
        'adminIntelligence.customer.feature.operations.sale.return':
            'ثبت مرجوعی فروش',
        'adminIntelligence.customer.feature.operations.sale.finalize':
            'نهایی‌سازی فروش',
        'adminIntelligence.customer.feature.operations.pos.finalize':
            'نهایی‌سازی فروش POS',
        'adminIntelligence.customer.feature.operations.cash.shift.open':
            'شروع شیفت صندوق',
        'adminIntelligence.customer.feature.operations.cash.shift.movement':
            'ثبت دریافت یا پرداخت صندوق',
        'adminIntelligence.customer.feature.operations.cash.shift.close':
            'بستن شیفت صندوق',
        'adminIntelligence.customer.feature.workspace.member.bulk_status.update':
            'تغییر گروهی وضعیت اعضای فضا',
        'adminIntelligence.customer.feature.workspace.invitation.bulk_revoke':
            'لغو گروهی دعوت‌نامه‌ها',
        'adminIntelligence.customer.feature.workspace.branch.member.bulk_status.update':
            'تغییر گروهی وضعیت اعضای شعبه',
        'adminIntelligence.customer.feature.workspace.announcement.bulk_mark_read':
            'خوانده‌شده کردن گروهی اعلان‌ها',
        'adminIntelligence.customer.feature.workspace.announcement.mark_read':
            'خوانده‌شده کردن یک اعلان',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.import':
            'ورود صورت‌حساب بانکی',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.match':
            'تطبیق تراکنش بانکی با دفترکل',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.cheque_match':
            'تطبیق تراکنش بانکی با چک',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.allocate':
            'تخصیص تراکنش بانکی به چند سند',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.ignore':
            'خروج تراکنش از صف تطبیق',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.restore':
            'بازگردانی تراکنش به صف تطبیق',
        'adminIntelligence.customer.profile.commercial.retail':
            'فروشگاه و خرده‌فروشی',
        'adminIntelligence.customer.profile.commercial.restaurant': 'رستوران',
        'adminIntelligence.customer.profile.commercial.cafe': 'کافه',
        'adminIntelligence.customer.profile.commercial.gaming_center':
            'گیم‌نت و مرکز بازی',
        'adminIntelligence.customer.profile.commercial.hotel': 'هتل',
        'adminIntelligence.customer.profile.commercial.guest_house':
            'اقامتگاه و مهمان‌پذیر',
        'adminIntelligence.customer.profile.commercial.rental_goods':
            'اجاره کالا',
        'adminIntelligence.customer.profile.commercial.auto_service':
            'مرکز خدمات خودرو',
        'adminIntelligence.customer.profile.commercial.sports_facility':
            'مجموعه ورزشی',
        'adminIntelligence.customer.profile.commercial.medical_practice':
            'مدیریت اداری مطب',
        'adminIntelligence.customer.profile.commercial.beauty_clinic':
            'کلینیک زیبایی',
        'adminIntelligence.customer.profile.commercial.insurance_agency':
            'دفتر نمایندگی بیمه',
        'adminIntelligence.customer.profile.commercial.distribution':
            'شرکت پخش و توزیع',
        'adminIntelligence.customer.profile.commercial.property_agency':
            'مشاور املاک',
        'adminIntelligence.customer.profile.commercial.hair_salon':
            'آرایشگاه و سالن خدمات',
        'adminIntelligence.customer.profile.commercial.car_wash': 'کارواش',
        'adminIntelligence.customer.profile.commercial.after_sales':
            'خدمات پس از فروش',
        'adminIntelligence.customer.profile.commercial.confectionery':
            'قنادی، آجیل و خشکبار',
        'adminIntelligence.customer.profile.commercial.supermarket':
            'سوپرمارکت',
        'adminIntelligence.customer.profile.commercial.iron': 'آهن‌فروشی',
        'adminIntelligence.customer.profile.commercial.tile_ceramic':
            'کاشی و سرامیک',
        'adminIntelligence.customer.profile.commercial.glass': 'شیشه‌فروشی',
        'adminIntelligence.customer.profile.commercial.paint_tools':
            'رنگ و ابزارفروشی',
        'adminIntelligence.customer.profile.commercial.building_materials':
            'مصالح و لوازم ساختمانی',
        'adminIntelligence.customer.profile.commercial.clothing': 'پوشاک',
        'adminIntelligence.customer.profile.commercial.bags_shoes': 'کیف و کفش',
        'adminIntelligence.customer.profile.commercial.eyewear': 'عینک‌فروشی',
        'adminIntelligence.customer.profile.commercial.textile_trade':
            'بازرگانی پارچه',
        'adminIntelligence.customer.profile.commercial.cosmetics':
            'لوازم آرایشی و بهداشتی',
        'adminIntelligence.customer.profile.commercial.auto_parts':
            'لوازم یدکی خودرو',
        'adminIntelligence.customer.profile.commercial.tire': 'فروش لاستیک',
        'adminIntelligence.customer.profile.commercial.battery': 'باطری‌فروشی',
        'adminIntelligence.customer.profile.commercial.computer_mobile':
            'کامپیوتر، موبایل و ماشین‌های اداری',
        'adminIntelligence.customer.profile.commercial.home_appliances':
            'لوازم خانگی',
        'adminIntelligence.customer.profile.commercial.electronics':
            'فروشگاه الکترونیک',
        'adminIntelligence.customer.profile.commercial.watch': 'فروشندگان ساعت',
        'adminIntelligence.customer.profile.commercial.gold_jewelry':
            'طلا و جواهرفروشی',
        'adminIntelligence.customer.profile.industrial.bakery_grains':
            'نان و فرآورده‌های غلات',
        'adminIntelligence.customer.profile.industrial.recycling':
            'بازیافت و ضایعات',
        'adminIntelligence.customer.profile.industrial.wood_mdf': 'چوب و MDF',
        'adminIntelligence.customer.profile.industrial.stone_processing':
            'سنگ‌بری و سنگ‌فروشی',
        'adminIntelligence.customer.profile.commercial.currency_exchange':
            'دفتر خدمات ارزی',
        'adminIntelligence.customer.profile.commercial.other_services':
            'سایر مشاغل خدماتی',
        'adminIntelligence.customer.profile.industrial.other_manufacturing':
            'سایر واحدهای تولیدی',
        'adminIntelligence.customer.profile.commercial.stationery':
            'لوازم‌التحریر و کمک‌آموزشی',
        'adminIntelligence.customer.profile.commercial.bedding': 'کالای خواب',
        'adminIntelligence.customer.profile.commercial.carpet': 'فرش و موکت',
        'adminIntelligence.customer.profile.commercial.protein_foods':
            'فرآورده‌های پروتئینی',
        'adminIntelligence.customer.profile.commercial.safety_equipment':
            'لوازم ایمنی و آتش‌نشانی',
        'adminIntelligence.customer.profile.commercial.haberdashery': 'خرازی',
        'adminIntelligence.customer.profile.commercial.medical_supplies':
            'لوازم پزشکی، آزمایشگاهی و دندانپزشکی',
        'adminIntelligence.customer.profile.commercial.trading_company':
            'شرکت بازرگانی',
        'adminIntelligence.customer.profile.commercial.china_crystal':
            'چینی، بلور و ظروف پذیرایی',
        'adminIntelligence.customer.profile.commercial.kitchenware':
            'لوازم و تجهیزات آشپزخانه',
        'adminIntelligence.customer.profile.commercial.baby_goods':
            'کالا و ملزومات کودک',
        'adminIntelligence.customer.profile.commercial.sporting_goods':
            'فروشگاه لوازم ورزشی',
        'adminIntelligence.customer.profile.commercial.handicrafts':
            'صنایع دستی و هنرهای کاربردی',
        'adminIntelligence.customer.profile.commercial.disposable_goods':
            'ظروف و ملزومات یک‌بارمصرف',
        'adminIntelligence.customer.profile.commercial.animal_feed':
            'فروش خوراک دام و طیور',
        'adminIntelligence.customer.profile.commercial.butcher':
            'قصابی و خرده‌فروشی گوشت',
        'adminIntelligence.customer.profile.commercial.print_copy_center':
            'چاپ، فتوکپی و خدمات تکثیر',
        'adminIntelligence.customer.profile.commercial.heating_cooling':
            'گرمایش، سرمایش و تهویه',
        'adminIntelligence.customer.profile.industrial.tannery':
            'دباغی و فرآوری چرم',
        'adminIntelligence.customer.profile.commercial.produce_market':
            'میوه و تره‌بار',
        'adminIntelligence.customer.profile.commercial.catering':
            'تهیه غذا و خدمات پذیرایی',
        'adminIntelligence.customer.profile.commercial.legacy':
            'سایر فعالیت‌های تجاری',
        'adminIntelligence.customer.profile.industrial.factory': 'کارخانه',
        'adminIntelligence.customer.profile.industrial.workshop':
            'کارگاه تولیدی',
        'adminIntelligence.customer.profile.industrial.production_unit':
            'واحد تولید',
        'adminIntelligence.customer.profile.industrial.assembly_unit':
            'واحد مونتاژ',
        'adminIntelligence.customer.profile.contracting.independent':
            'پیمانکار مستقل',
        'adminIntelligence.customer.profile.contracting.company':
            'شرکت پیمانکاری',
        'adminIntelligence.customer.profile.contracting.project_team':
            'مجموعه پروژه‌محور',
        'adminIntelligence.customer.module.project_accounting':
            'حسابداری پروژه',
        'adminIntelligence.index.title': 'مرکز هوشمندی لنیا',
        'adminIntelligence.index.description':
            'شناخت مبتنی بر داده از مشتریان، رفتار محصول و فرصت‌های رشد؛ بدون حدس، داده نمایشی یا ورود به محتوای خصوصی کاربران.',
        'adminIntelligence.index.platformAccess': 'دسترسی مدیریت پلتفرم',
        'adminIntelligence.index.updatedAt': 'به‌روزرسانی {date}',
        'adminIntelligence.index.navigationLabel': 'بخش‌های مرکز هوشمندی',
        'adminIntelligence.index.analyticsNavigation': 'ناوبری تحلیلی',
        'adminIntelligence.index.privacyNotice':
            'فقط داده‌های ضروری و ساختاریافته ذخیره می‌شوند. متن مکالمات شعله و محتوای آزاد کاربران وارد تحلیل بازاریابی نمی‌شود.',
        'adminIntelligence.index.customerSearch': 'جست‌وجوی نام یا ایمیل مشتری',
        'adminIntelligence.index.customers.cohortLabel': 'گروه حساب‌ها',
        'adminIntelligence.index.customers.cohort.all': 'همه حساب‌های فعال',
        'adminIntelligence.index.customers.cohort.new': 'حساب‌های جدید در بازه',
        'adminIntelligence.index.customers.cohort.active':
            'کاربران دارای رویداد رضایت‌محور در بازه',
        'adminIntelligence.index.customers.cohort.consented':
            'حساب‌های دارای رضایت تحلیل',
        'adminIntelligence.index.customers.cohortCounts.all': 'کل حساب‌های فعال',
        'adminIntelligence.index.customers.cohortCounts.new': 'حساب‌های جدید',
        'adminIntelligence.index.customers.cohortCounts.newNote':
            'ایجادشده در بازهٔ انتخاب‌شده',
        'adminIntelligence.index.customers.cohortCounts.active': 'کاربران فعال',
        'adminIntelligence.index.customers.cohortCounts.activeNote':
            'دارای رویداد رضایت‌محور در بازه',
        'adminIntelligence.index.customers.cohortCounts.consented':
            'دارای رضایت تحلیل',
        'adminIntelligence.index.customers.cohortCounts.consentedNote':
            'رضایت ثبت‌شده در حساب',
        'adminIntelligence.index.customers.cohortNote':
            'گروه‌ها هم‌پوشانی دارند. فعالیت فقط از رویدادهای ثبت‌شده با رضایت تحلیل و در بازهٔ انتخاب‌شده محاسبه می‌شود؛ نبود رویداد به معنی عدم استفاده نیست.',
        'adminIntelligence.index.customers.plan': 'پلن',
        'adminIntelligence.index.customers.plan.personal': 'شخصی',
        'adminIntelligence.index.customers.plan.business': 'کسب‌وکار',
        'adminIntelligence.index.customers.plan.growth': 'توسعه (قدیمی)',
        'adminIntelligence.index.customers.plan.start': 'شروع',
        'adminIntelligence.index.customers.plan.growth_3': 'رشد',
        'adminIntelligence.index.customers.plan.professional': 'حرفه‌ای',
        'adminIntelligence.index.customers.plan.enterprise': 'سازمانی',
        'adminIntelligence.index.customers.planBreakdownTitle':
            'اشتراک‌های فعال بر اساس پلن',
        'adminIntelligence.index.customers.planCountLabel': 'حساب',
        'adminIntelligence.index.customers.workspaceProfileBreakdownTitle':
            'فضاهای کسب‌وکار بر اساس نوع فعالیت',
        'adminIntelligence.index.customers.workspaceCountLabel': 'فضا',
        'adminIntelligence.index.customers.consentingMemberLabel':
            'عضو دارای رضایت',
        'adminIntelligence.index.customers.noPlanData':
            'اشتراک فعالی تا تاریخ پایان گزارش ثبت نشده است.',
        'adminIntelligence.index.customers.noWorkspaceProfileData':
            'فضای کسب‌وکاری با عضو فعال دارای رضایت ثبت نشده است.',
        'adminIntelligence.index.customers.dimensionMeasurementNote':
            'پلن‌ها بر اساس اشتراک فعال در تاریخ پایان گزارش شمرده می‌شوند. پروفایل‌ها فقط فضاهای کسب‌وکاری غیرآرشیوی با حداقل یک عضو فعال و دارای رضایت تحلیل را نشان می‌دهند؛ این اعداد وضعیت فعلی‌اند، نه فعالیت رویدادی در بازه انتخابی.',
        'adminIntelligence.index.customers.cohortTrendTitle':
            'روند روزانه ثبت‌نام و فعالیت',
        'adminIntelligence.index.customers.eventsInRange': 'رویدادها در بازه',
        'adminIntelligence.index.fromDate': 'از تاریخ',
        'adminIntelligence.index.toDate': 'تا تاریخ',
        'adminIntelligence.index.applyFilters': 'اعمال فیلتر',
        'adminIntelligence.index.downloadCsv': 'دریافت خروجی CSV',
        'adminIntelligence.index.csvPrivacy':
            'خروجی فقط شامل شاخص‌های تجمیعی و غیرهویتی است.',
        'adminIntelligence.index.section.overview': 'نمای کلی',
        'adminIntelligence.index.section.customers': 'شناخت مشتریان',
        'adminIntelligence.index.section.behavior': 'رفتار کاربران',
        'adminIntelligence.index.section.needs': 'کشف نیازها',
        'adminIntelligence.index.section.products': 'عملکرد محصولات',
        'adminIntelligence.index.section.growth': 'فروش و رشد',
        'adminIntelligence.index.section.flame': 'هوشمندی شعله',
        'adminIntelligence.index.section.health': 'سلامت مشتری',
        'adminIntelligence.index.section.opportunities': 'فرصت‌های رشد',
        'adminIntelligence.index.section.personalization': 'شخصی‌سازی',
        'adminIntelligence.index.section.feedback': 'بازخوردها',
        'adminIntelligence.index.section.trends': 'روندها',
        'adminIntelligence.index.section.experiments': 'آزمایش‌ها',
        'adminIntelligence.index.section.privacy': 'حریم خصوصی',
        'adminIntelligence.index.section.reports': 'گزارش‌ها',
        'adminIntelligence.index.status.available': 'داده ثبت‌شده',
        'adminIntelligence.index.status.insufficient': 'داده کافی وجود ندارد',
        'adminIntelligence.index.empty.noSyntheticData':
            'هیچ مقدار نمونه یا تخمینی به‌جای داده واقعی نمایش داده نمی‌شود.',
        'adminIntelligence.index.overview.noEvents':
            'هنوز رویدادی در بازه انتخاب‌شده ثبت نشده است.',
        'adminIntelligence.index.overview.trendAria':
            'تعداد رویدادهای ثبت‌شده در روزهای بازه انتخاب‌شده',
        'adminIntelligence.index.overview.noModuleData':
            'داده کافی برای مقایسه ماژول‌ها وجود ندارد.',
        'adminIntelligence.index.overview.views': 'مشاهده',
        'adminIntelligence.index.overview.users': 'کاربر',
        'adminIntelligence.index.overview.registeredUsers': 'کاربران ثبت‌شده',
        'adminIntelligence.index.overview.registeredUsersNote':
            'حساب‌های فعال موجود در سامانه',
        'adminIntelligence.index.overview.activeWorkspaces': 'فضاهای کاری فعال',
        'adminIntelligence.index.overview.activeWorkspacesNote':
            'فضاهای بایگانی‌نشده',
        'adminIntelligence.index.overview.organizations': 'سازمان‌ها',
        'adminIntelligence.index.overview.organizationsNote':
            'Tenantهای ثبت‌شده',
        'adminIntelligence.index.overview.behaviorEvents': 'رویدادهای رفتاری',
        'adminIntelligence.index.overview.selectedRange': 'در بازه انتخاب‌شده',
        'adminIntelligence.index.overview.subscriptions': 'اشتراک‌ها',
        'adminIntelligence.index.overview.subscriptionsNote':
            'رکوردهای اشتراک موجود',
        'adminIntelligence.index.overview.activityTrend': 'روند فعالیت ثبت‌شده',
        'adminIntelligence.index.overview.activeUsersCaption':
            'کاربر فعال در داده‌های ثبت‌شده',
        'adminIntelligence.index.overview.topModules': 'ماژول‌های پرتردد',
        'adminIntelligence.index.overview.latestEvents':
            'آخرین رویدادهای ثبت‌شده',
        'adminIntelligence.index.overview.noModule': 'بدون ماژول',
        'adminIntelligence.index.overview.subscriptionHealth': 'وضعیت اشتراک‌ها',
        'adminIntelligence.index.overview.noSubscriptionData':
            'داده‌ای برای وضعیت اشتراک‌ها وجود ندارد.',
        'adminIntelligence.index.customers.totalUsers': 'کل کاربران',
        'adminIntelligence.index.customers.totalUsersNote':
            'از جدول اصلی کاربران',
        'adminIntelligence.index.customers.usersWithEvents':
            'کاربران دارای رویداد',
        'adminIntelligence.index.customers.usersWithEventsNote':
            'فقط بر اساس رویدادهای ثبت‌شده',
        'adminIntelligence.index.customers.accountWorkspaceView':
            'نمای حساب‌ها و فضای کاری',
        'adminIntelligence.index.customers.maxResults': 'حداکثر ۵۰ نتیجه',
        'adminIntelligence.index.customers.noSearchResults':
            'مشتری‌ای مطابق جست‌وجو پیدا نشد.',
        'adminIntelligence.index.customers.customer': 'مشتری',
        'adminIntelligence.index.customers.workspaces': 'فضاها',
        'adminIntelligence.index.customers.organizations': 'سازمان‌ها',
        'adminIntelligence.index.customers.events': 'رویدادها',
        'adminIntelligence.index.customers.lastActivity': 'آخرین فعالیت',
        'adminIntelligence.index.customers.emailNotSet': 'ایمیل ثبت نشده',
        'adminIntelligence.index.customers.openCustomerProfile':
            'نمایه کامل مشتری',
        'adminIntelligence.index.customers.insufficientActivity':
            'اطلاعات حساب و عضویت‌ها موجود است، اما برای تحلیل تعامل هر مشتری هنوز رویداد کافی ثبت نشده است.',
        'adminIntelligence.index.event.page_view': 'بازدید صفحه',
        'adminIntelligence.index.event.cta_click': 'کلیک فراخوان',
        'adminIntelligence.index.event.lead_submit': 'ارسال درخواست',
        'adminIntelligence.index.event.demo_request': 'درخواست دمو',
        'adminIntelligence.index.event.trial_activation': 'فعال‌سازی آزمایشی',
        'adminIntelligence.index.event.purchase': 'خرید',
        'adminIntelligence.index.event.module.viewed': 'مشاهده ماژول',
        'adminIntelligence.index.event.feature.used': 'استفاده از قابلیت',
        'adminIntelligence.index.event.workflow.started': 'شروع گردش‌کار',
        'adminIntelligence.index.event.workflow.completed': 'تکمیل گردش‌کار',
        'adminIntelligence.index.event.workflow.failed': 'شکست گردش‌کار',
        'adminIntelligence.index.event.plan.comparison.viewed':
            'مشاهده مقایسه پلن‌ها',
        'adminIntelligence.index.event.checkout.started': 'شروع خرید اشتراک',
        'adminIntelligence.index.event.subscription.activated':
            'فعال‌سازی اشتراک',
        'adminIntelligence.index.event.subscription.upgraded': 'ارتقای اشتراک',
        'adminIntelligence.index.event.subscription.cancelled': 'لغو اشتراک',
        'adminIntelligence.index.event.flame.action.completed':
            'تکمیل عملیات شعله',
        'adminIntelligence.index.event.search.no_results': 'جست‌وجوی بدون نتیجه',
        'adminIntelligence.index.event.support.requested': 'درخواست پشتیبانی',

        'accountDeletion.review.title': 'بررسی درخواست حذف حساب',
        'accountDeletion.review.status.label': 'وضعیت',
        'accountDeletion.review.description':
            'اگر حساب سابقه عضویت یا مالکیت در Tenant، فضای کاری یا شعبه دارد، حذف فیزیکی تا تعیین تکلیف سوابق مشترک متوقف می‌شود. ثبت درخواست به معنی حذف فوری نیست و فقط برای بررسی دستی استفاده می‌شود.',
        'accountDeletion.review.status.pending': 'در انتظار بررسی',
        'accountDeletion.review.status.in_review': 'در حال بررسی',
        'accountDeletion.review.status.approved': 'تأیید برای رسیدگی دستی',
        'accountDeletion.review.requestedAt': 'تاریخ درخواست',
        'accountDeletion.review.cancel': 'لغو درخواست بررسی',
        'accountDeletion.review.submit': 'ثبت درخواست بررسی',
        'accountDeletion.review.submitting': 'در حال ثبت درخواست...',
        'workspace.rbac.title': 'نقش‌های سفارشی',
        'workspace.rbac.description':
            'برای هر نقش فقط دسترسی‌های موردنیاز را انتخاب کنید. مالکیت، مدیریت اعضا و کنترل اشتراک قابل واگذاری به نقش سفارشی نیست.',
        'workspace.rbac.permissionsTitle': 'مجوزهای اختصاصی فضای کاری',
        'workspace.rbac.permissionsDescription':
            'این مجوزها فقط در همین فضای کاری قابل انتخاب‌اند. نقش‌های سفارشی می‌توانند آن‌ها را دریافت کنند؛ برای محافظت از یک عملیات واقعی، کنترل سمت سرور آن عملیات نیز باید همین کلید مجوز را بررسی کند.',
        'workspace.rbac.definitionCodeLabel': 'شناسه انگلیسی مجوز',
        'workspace.rbac.definitionNameLabel': 'نام مجوز',
        'workspace.rbac.definitionDescriptionLabel': 'توضیحات مجوز',
        'workspace.rbac.definitionCreate': 'ایجاد مجوز اختصاصی',
        'workspace.rbac.definitionCreating': 'در حال ثبت...',
        'workspace.rbac.definitionDelete': 'حذف تعریف',
        'workspace.rbac.definitionDeleteTitle': 'حذف مجوز اختصاصی',
        'workspace.rbac.definitionDeleteDescription':
            'تعریف مجوز «{name}» حذف شود؟ حذف فقط زمانی ممکن است که هیچ نقش سفارشی از آن استفاده نکند.',
        'workspace.rbac.definitionCreated': 'تعریف مجوز اختصاصی ثبت شد.',
        'workspace.rbac.definitionDeleted': 'تعریف مجوز «{name}» حذف شد.',
        'workspace.rbac.definitionDeleteFailed':
            'حذف انجام نشد؛ ممکن است این مجوز هنوز در یک نقش سفارشی استفاده شود.',
        'workspace.rbac.roleNameLabel': 'نام نقش',
        'workspace.rbac.roleCreate': 'ایجاد نقش سفارشی',
        'workspace.rbac.roleCreating': 'در حال ذخیره...',
        'workspace.rbac.roleUpdate': 'ذخیره تغییرات نقش',
        'workspace.rbac.roleCancel': 'انصراف از ویرایش',
        'workspace.rbac.roleEdit': 'ویرایش',
        'workspace.rbac.roleCopy': 'کپی',
        'workspace.rbac.roleDelete': 'حذف نقش',
        'workspace.rbac.rolePermissionsCount': '{count} مجوز فعال',
        'workspace.rbac.roleEmpty': 'هنوز نقش سفارشی تعریف نشده است.',
        'workspace.rbac.roleCopySuffix': 'کپی',
        'workspace.rbac.roleCopyTitle': 'کپی نقش سفارشی',
        'workspace.rbac.roleCopyDescription':
            'برای نسخهٔ مستقل نقش «{name}» یک نام تازه انتخاب کنید. اعضا و دعوت‌نامه‌های نقش اصلی در نسخهٔ کپی‌شده منتقل نمی‌شوند.',
        'workspace.rbac.roleCopyName': 'نام نقش جدید',
        'workspace.rbac.roleCopySubmit': 'ساخت نسخه',
        'workspace.rbac.roleCopied': 'یک نسخه مستقل از نقش «{name}» ساخته شد.',
        'workspace.rbac.roleCopyFailed':
            'کپی نقش انجام نشد؛ نام یا مجوزهای نقش را بررسی کنید.',
        'workspace.rbac.roleDeleteTitle': 'حذف نقش سفارشی',
        'workspace.rbac.roleDeleteDescription':
            'نقش «{name}» حذف شود؟ نقش‌های استفاده‌شده تا زمان تغییر اعضا و دعوت‌نامه‌های مربوط قابل حذف نیستند.',
        'workspace.rbac.roleDeleted': 'نقش «{name}» حذف شد.',
        'workspace.rbac.roleDeleteFailed':
            'حذف نقش انجام نشد؛ ممکن است هنوز برای عضو یا دعوت‌نامه‌ای استفاده شده باشد.',
        'workspace.rbac.confirmCancel': 'بازگشت',
        'workspace.rbac.role.owner': 'مالک',
        'workspace.rbac.role.admin': 'مدیر ارشد',
        'workspace.rbac.role.manager': 'مدیر',
        'workspace.rbac.role.member': 'عضو',
        'workspace.rbac.role.custom': 'نقش سفارشی',
        'workspace.rbac.group.workspace': 'فضای کاری',
        'workspace.rbac.group.members': 'اعضا',
        'workspace.rbac.group.branches': 'شعب',
        'workspace.rbac.group.finance': 'مالی',
        'workspace.rbac.group.payroll': 'حقوق و دستمزد',
        'workspace.rbac.group.tax_invoices': 'صورتحساب الکترونیکی',
        'workspace.rbac.group.cheques': 'چک و عملیات بانکی',
        'workspace.rbac.group.operations': 'عملیات و انبار',
        'workspace.rbac.group.procurement': 'تدارکات سازمانی',
        'workspace.rbac.group.manufacturing': 'تولید و کارخانه',
        'workspace.rbac.group.projects': 'پروژه و پیمانکاری',
        'workspace.rbac.group.restaurant': 'رستوران',
        'workspace.rbac.group.gaming': 'گیمینگ',
        'workspace.rbac.group.store': 'فروشگاه',
        'workspace.rbac.group.hospitality': 'هتل و اقامتگاه',
        'workspace.rbac.group.industry_workflows': 'گردش‌کارهای تخصصی مشاغل',
        'workspace.rbac.group.rental': 'اجاره کالا',
        'workspace.rbac.group.reports': 'گزارش‌ها',
        'workspace.rbac.group.workspace_custom': 'مجوزهای اختصاصی فضای کاری',

        // Built-in Workspace permission labels.
        'workspace.rbac.permission.workspace.view': 'مشاهده فضای کاری',
        'workspace.rbac.permission.members.view': 'مشاهده اعضا و دعوت‌ها',
        'workspace.rbac.permission.branches.view': 'مشاهده شعب',
        'workspace.rbac.permission.branches.manage': 'مدیریت شعب',
        'workspace.rbac.permission.finance.view': 'مشاهده اطلاعات مالی',
        'workspace.rbac.permission.finance.manage': 'ثبت و مدیریت عملیات مالی',
        'workspace.rbac.permission.payroll.view':
            'مشاهده اطلاعات پایه پرسنل و قراردادها',
        'workspace.rbac.permission.payroll.compensation.view':
            'مشاهده مبالغ حقوق، کسورات و فیش‌های حقوقی',
        'workspace.rbac.permission.payroll.manage':
            'مدیریت پرسنل، قراردادها و حقوق',
        'workspace.rbac.permission.tax_invoices.view':
            'مشاهده صورتحساب‌های مالیاتی',
        'workspace.rbac.permission.tax_invoices.manage':
            'مدیریت و ارسال صورتحساب‌های مالیاتی',
        'workspace.rbac.permission.cheques.view': 'مشاهده چک‌ها و دسته‌چک‌ها',
        'workspace.rbac.permission.cheques.manage': 'مدیریت و تغییر وضعیت چک‌ها',
        'workspace.rbac.permission.operations.view': 'مشاهده عملیات و موجودی',
        'workspace.rbac.permission.operations.manage': 'مدیریت عملیات و موجودی',
        'workspace.rbac.permission.procurement.view': 'مشاهده درخواست‌های خرید',
        'workspace.rbac.permission.procurement.request':
            'ثبت و پیگیری درخواست خرید',
        'workspace.rbac.permission.procurement.approve':
            'تأیید یا بازگرداندن درخواست خرید',
        'workspace.rbac.permission.procurement.evaluate':
            'ثبت و ارزیابی پیشنهاد تأمین‌کننده',
        'workspace.rbac.permission.procurement.manage':
            'مدیریت سیاست و فرایند تدارکات',
        'workspace.rbac.permission.manufacturing.view':
            'مشاهده تولید و سفارش‌ها',
        'workspace.rbac.permission.manufacturing.manage':
            'مدیریت فرمول‌ها و تولید',
        'workspace.rbac.permission.projects.view': 'مشاهده پروژه‌ها و قراردادها',
        'workspace.rbac.permission.projects.manage':
            'مدیریت پروژه‌ها و قراردادها',
        'workspace.rbac.permission.restaurant.view': 'مشاهده اطلاعات رستوران',
        'workspace.rbac.permission.restaurant.manage': 'مدیریت عملیات رستوران',
        'workspace.rbac.permission.gaming.view': 'مشاهده مرکز بازی',
        'workspace.rbac.permission.gaming.manage': 'مدیریت عملیات روزانه گیم‌نت',
        'workspace.rbac.permission.gaming.configuration.manage':
            'مدیریت تعرفه‌ها، بسته‌ها و تنظیمات گیم‌نت',
        'workspace.rbac.permission.gaming.payments.receive':
            'دریافت وجه و ثبت پرداخت صورتحساب نشست',
        'workspace.rbac.permission.store.view': 'مشاهده عملیات فروشگاه',
        'workspace.rbac.permission.store.manage': 'مدیریت عملیات فروشگاه',
        'workspace.rbac.permission.hospitality.view': 'مشاهده اتاق‌ها و پذیرش',
        'workspace.rbac.permission.hospitality.manage':
            'مدیریت اتاق‌ها، رزروها و پذیرش',
        'workspace.rbac.permission.industry_workflows.view':
            'مشاهده گردش‌کارهای تخصصی شغل',
        'workspace.rbac.permission.industry_workflows.manage':
            'ثبت و مدیریت گردش‌کارهای تخصصی شغل',
        'workspace.rbac.permission.rental.view':
            'مشاهده دارایی‌ها، رزروها و قراردادهای اجاره',
        'workspace.rbac.permission.rental.manage':
            'مدیریت دارایی‌ها، رزرو، تحویل و بازگشت کالا',
        'workspace.rbac.permission.reports.view': 'مشاهده گزارش‌ها',
    },
    en: {
        'pwa.offline.message':
            'Your device appears to be offline. Displayed information may be out of date; actions that need the server will be available after you reconnect.',
        'pwa.update.available': 'A new Lenya version is ready.',
        'pwa.update.action': 'Update',
        'pwa.update.activated': 'The new version is active.',
        'pwa.update.reload': 'Reload',
        'pwa.install.description': 'Install Lenya on this device.',
        'pwa.install.action': 'Install app',
        'pwa.install.guideAction': 'Install guide',
        'pwa.install.guide.label': 'How to install Lenya on iPhone and iPad',
        'pwa.install.guide.instruction':
            'In Safari, open Share and choose “Add to Home Screen”. Review the Lenya name and icon before adding it.',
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
        'appearance.densityTitle': 'Dashboard density',
        'appearance.densityDescription':
            'Adjust dashboard card and section spacing for this account.',
        'appearance.densityLabel': 'Choose dashboard density',
        'appearance.densityComfortable': 'Comfortable',
        'appearance.densityComfortableDescription':
            'More spacing for a calmer, more open layout.',
        'appearance.densityCompact': 'Compact',
        'appearance.densityCompactDescription':
            'Less spacing without hiding content or shrinking text and controls.',
        'appearance.densitySaved': 'Dashboard density saved to your account.',
        'appearance.densityFailed':
            'The density preference could not be saved. Try again.',
        'workspace.settings.page.title': 'Settings · {name}',
        'workspace.settings.backToDashboard': 'Back to dashboard',
        'workspace.settings.heading': 'Workspace settings',
        'workspace.settings.description':
            "Manage the workspace's display details. Renaming does not change its internal identity or its links to the organization and financial records.",
        'workspace.settings.rename.title': 'Rename workspace',
        'workspace.settings.rename.description':
            'Edit the display name for this workspace.',
        'workspace.settings.name.label': 'Workspace name',
        'workspace.settings.name.help':
            "The workspace's internal address is updated automatically and remains unique.",
        'workspace.settings.slug.label': 'Readable identifier',
        'workspace.settings.slug.help':
            'The readable identifier is managed by the system and cannot be changed directly.',
        'workspace.settings.cancel': 'Cancel',
        'workspace.settings.save': 'Save changes',
        'workspace.settings.saving': 'Saving…',
        'workspace.settings.archive.title': 'Archive workspace',
        'workspace.settings.archive.description':
            'Archiving stops new records and changes in this workspace. Financial data, organization details, branches and history are retained. The owner can restore the workspace when quota is available.',
        'workspace.settings.archive.action': 'Archive workspace',
        'workspace.settings.archive.loading': 'Archiving…',
        'workspace.settings.archive.dialog.title': 'Archive this workspace?',
        'workspace.settings.archive.dialog.description':
            'New records and changes in “{name}” will stop, but financial data, organization details, branches and history will not be deleted. The owner can restore the workspace when quota is available.',
        'workspace.settings.archive.confirm': 'Confirm archive',
        'workspace.settings.copyLink': 'Copy workspace link',
        'workspace.settings.linkCopied': 'Workspace link copied.',
        'workspace.settings.linkCopyFailed':
            'Could not copy the link. Check the browser clipboard permission.',
        'workspace.financialReport.page.title': 'Financial report · {name}',
        'workspace.financialReport.backToLedger': 'Back to ledger',
        'workspace.financialReport.heading': 'Financial report',
        'workspace.financialReport.description':
            '{name} — income and expense report based on ledger entries',
        'workspace.financialReport.manageBudgets': 'Manage budgets',
        'workspace.financialReport.manageFixedAssets': 'Manage fixed assets',
        'workspace.financialReport.filters.title': 'Report filters',
        'workspace.financialReport.filters.description':
            'Choose a reporting period and branch.',
        'workspace.financialReport.filters.apply': 'Apply filters',
        'workspace.financialReport.filters.applying': 'Applying…',
        'workspace.financialReport.filters.clear': 'Clear',
        'workspace.financialReport.date.from': 'From date',
        'workspace.financialReport.date.to': 'To date',
        'workspace.financialReport.branch.label': 'Branch',
        'workspace.financialReport.branch.all': 'All branches',
        'workspace.financialReport.exportCsv': 'Download current report CSV',
        'workspace.financialReport.summary.title': 'Summary by currency',
        'workspace.financialReport.summary.incomeNet': 'Net income',
        'workspace.financialReport.summary.expenseNet': 'Net expenses',
        'workspace.financialReport.summary.net': 'Net result',
        'workspace.financialReport.summary.empty.title':
            'No transactions found for this period.',
        'workspace.financialReport.summary.empty.description':
            'Check the selected date range or branch.',
        'workspace.financialReport.categories.title': 'Category performance',
        'workspace.financialReport.categories.empty':
            'No financial categories were recorded for the selected filters.',
        'workspace.financialReport.item.type': 'Type',
        'workspace.financialReport.item.income': 'Income',
        'workspace.financialReport.item.expense': 'Expense',
        'workspace.financialReport.item.currency': 'Currency',
        'workspace.financialReport.item.netAmount': 'Net amount',
        'workspace.financialReport.table.category': 'Category',
        'workspace.financialReport.note':
            'Amounts are calculated from the ledger. Reversal entries are deducted from category totals and the income/expense summary; different currencies are shown separately.',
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
        'workspace.directory.pageTitle': "Workspaces",
        'workspace.directory.brand': "Lenya workspaces",
        'workspace.directory.heading': "Your workspaces",
        'workspace.directory.description': "Only workspaces with an active membership and verified access for your account are shown.",
        'workspace.directory.available': "Available workspaces",
        'workspace.directory.listLabel': "Workspaces you can access",
        'workspace.directory.active': "Active workspace",
        'workspace.directory.switching': "Switching…",
        'workspace.directory.current': "Current workspace",
        'workspace.directory.switch': "Switch to this workspace",
        'workspace.directory.emptyTitle': "No active workspaces available yet",
        'workspace.directory.emptyDescription': "After a workspace is created or an invitation is accepted and membership becomes active, it will appear here.",
        'workspace.directory.backToDashboard': "Back to dashboard",
        'navigation.workspace': 'Workspace navigation',
        'navigation.quick': 'Quick navigation',
        'navigation.openNavigation': 'Open navigation',
        'navigation.collapseNavigation': 'Collapse navigation',
        'navigation.activeWorkspace': 'Active workspace',
        'navigation.primary': 'Main navigation',
        'navigation.adminClubManagement': 'Manage Lenya Club',
        'navigation.adminMissionManagement': 'Manage missions & rewards',
        'navigation.industryPackManagement': 'Industry pack settings',
        'navigation.brandIdentity': 'Brand identity',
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
        'tenant.members.title': 'Manage account members',
        'tenant.members.description':
            'Manage membership in this Tenant. Suspension does not delete Workspace or Branch membership history.',
        'tenant.members.active': 'Active',
        'tenant.members.inactive': 'Inactive',
        'tenant.members.suspend': 'Suspend Tenant access',
        'tenant.members.restore': 'Restore Tenant access',
        'tenant.members.updating': 'Updating…',
        'tenant.members.statusUpdated': 'Member access status was updated.',
        'tenant.members.statusUpdateFailed': 'Could not update member access. Check permissions and your connection.',
        'tenant.members.disabledAccount':
            'The main account is disabled. Enable the account through account security before restoring Tenant access.',
        'tenant.members.workspaceSummary':
            '{active} active Workspaces · {inactive} inactive',
        'tenant.members.empty': 'There are no members to display.',
        'tenant.members.owner': 'Account owner',
        'tenant.members.member': 'Account member',
        'navigation.activeUsersAndPoints': 'Users and points wallet',
        'navigation.manageAnnouncements': 'Manage announcements',
        'navigation.adminOverview': 'Admin overview',
        'navigation.adminGrowth': 'Growth & marketing',
        'navigation.adminMissions': 'Missions & rewards',
        'navigation.adminArticles': 'Article publishing',
        'navigation.adminContent': 'Website content',
        'navigation.adminMedia': 'Media library',
        'navigation.adminPlans': 'Plans & subscriptions',
        'navigation.adminLeads': 'Sales leads',
        'navigation.adminCampaigns': 'Campaigns',
        'navigation.adminExperiments': 'Experiments',
        'navigation.adminDemos': 'Demo scenarios',
        'navigation.adminMarketingAssistant': 'Marketing assistant',
        'navigation.adminIndustries': 'Industries & categories',
        'navigation.current': 'Active',
        'navigation.currentLocation': 'You are here',
        'ai.formInteractive': 'Interactive form',
        'ai.selectOption': 'Choose an option',
        'ai.requiredField': 'This field is required.',
        'ai.requiredFieldsSummary':
            '{count} required fields are still incomplete.',
        'ai.reviewRequiredFields':
            'Complete the highlighted fields before requesting a preview.',
        'ai.saveDraft': 'Save draft',
        'ai.preview': 'Review and preview',
        'ai.savingDraft': 'Saving draft…',
        'ai.autoSavingDraft': 'Saving draft automatically…',
        'ai.autoSavedDraft': 'Draft changes saved automatically.',
        'ai.unsavedDraftChanges': 'Unsaved changes',
        'ai.autoSaveFailed': 'Automatic save failed. Use Save draft to retry.',
        'ai.preparingPreview': 'Preparing preview…',
        'ai.previewReceived':
            'A fresh preview was returned by the server. Review it.',
        'ai.draftSaved': 'Draft saved. No operation has been executed.',
        'ai.previewFallbackTitle': 'Form action preview',
        'ai.previewResult': 'Server preview result',
        'ai.previewFallbackDetails':
            'The server returned a preview, but there are no additional details to display.',
        'ai.previewStatus': 'Status',
        'ai.serverMissingFields': 'Incomplete fields on the server: {fields}',
        'ai.previewNotExecution':
            'Completing a form or viewing its preview does not execute the operation.',
        'ai.saveFailed': 'The draft could not be saved.',
        'workspace.item.001.title': 'Dashboard',
        'workspace.item.002.title': 'AI assistant',
        'workspace.item.003.title': 'Create business workspace',
        'workspace.item.004.title': 'Plans & features',
        'workspace.item.005.title': 'Compare plans',
        'workspace.item.006.title': 'Notifications',
        'workspace.item.007.title': 'Missions & rewards',
        'workspace.item.008.title': 'My profile',
        'workspace.item.009.title': 'Account security',
        'workspace.item.010.title': 'Appearance',
        'workspace.item.011.title': 'Financial overview',
        'workspace.item.012.title': 'Personal accounts',
        'workspace.item.013.title': 'Transactions',
        'workspace.item.014.title': 'Budgeting',
        'workspace.item.015.title': 'Savings goals',
        'workspace.item.016.title': 'Recurring transactions',
        'workspace.item.017.title': 'Finance calendar',
        'workspace.item.018.title': 'Personal reports',
        'workspace.item.019.title': 'Operations center',
        'workspace.item.020.title': 'Products & services',
        'workspace.item.021.title': 'Inventory',
        'workspace.item.022.title': 'Sales',
        'workspace.item.023.title': 'Purchasing',
        'workspace.item.024.title': 'Quick sale',
        'workspace.item.025.title': 'Contacts',
        'workspace.item.026.title': 'Cash register',
        'workspace.item.027.title': 'API tokens',
        'workspace.item.028.title': 'Webhooks',
        'workspace.item.029.title': 'Data exchange',
        'workspace.item.030.title': 'SMS service',
        'workspace.item.031.title': 'Store overview',
        'workspace.item.032.title': 'Products',
        'workspace.item.033.title': 'Store inventory',
        'workspace.item.034.title': 'Store purchases',
        'workspace.item.035.title': 'Store sales',
        'workspace.item.036.title': 'Orders',
        'workspace.item.037.title': 'Customers',
        'workspace.item.038.title': 'Suppliers',
        'workspace.item.039.title': 'Advanced catalog',
        'workspace.item.040.title': 'Purchase payments',
        'workspace.item.041.title': 'Store reports',
        'workspace.item.042.title': 'Production center',
        'workspace.item.043.title': 'Projects',
        'workspace.item.044.title': 'Project period reports',
        'workspace.item.045.title': 'Financial accounts',
        'workspace.item.046.title': 'General ledger',
        'workspace.item.047.title': 'Organization budgets',
        'workspace.item.048.title': 'Check management',
        'workspace.item.049.title': 'Check due dates',
        'workspace.item.050.title': 'Finance reminders',
        'workspace.item.051.title': 'Tax invoices',
        'workspace.item.052.title': 'Taxpayers & tax files',
        'workspace.item.053.title': 'Tax memory',
        'workspace.item.054.title': 'Payables',
        'workspace.item.055.title': 'Receivables',
        'workspace.item.056.title': 'Bank reconciliation',
        'workspace.item.057.title': 'Account balances',
        'workspace.item.058.title': 'Financial analysis',
        'workspace.item.059.title': 'Financial reports',
        'workspace.item.060.title': 'Customer club',
        'workspace.item.061.title': 'Payroll center',
        'workspace.item.062.title': 'Pay components',
        'workspace.item.063.title': 'Staff attendance',
        'workspace.item.064.title': 'Payroll reports',
        'workspace.item.065.title': 'Payroll adjustments',
        'workspace.item.066.title': 'Contract reviews',
        'workspace.item.067.title': 'Food & drink menu',
        'workspace.item.068.title': 'Dining room & tables',
        'workspace.item.069.title': 'POS & billing',
        'workspace.item.070.title': 'Kitchen queue',
        'workspace.item.071.title': 'Restaurant orders',
        'workspace.item.072.title': 'Table reservations',
        'workspace.item.073.title': 'Restaurant reports',
        'workspace.item.074.title': 'Gaming center',
        'workspace.item.075.title': 'Gaming sessions',
        'workspace.item.076.title': 'Stations',
        'workspace.item.077.title': 'Rate plans',
        'workspace.item.078.title': 'Reservations',
        'workspace.item.079.title': 'Waiting list',
        'workspace.item.080.title': 'Gaming reports',
        'workspace.item.081.title': 'Accommodation center',
        'workspace.item.082.title': 'Availability',
        'workspace.item.083.title': 'Availability calendar',
        'workspace.item.084.title': 'Reservations',
        'workspace.item.085.title': 'New reservation',
        'workspace.item.086.title': 'Rooms',
        'workspace.item.087.title': 'Room types',
        'workspace.item.088.title': 'Rates',
        'workspace.item.089.title': 'Guest check-in',
        'workspace.item.090.title': 'Guest account & bills',
        'workspace.item.091.title': 'Housekeeping',
        'workspace.item.092.title': 'Accommodation reports',
        'workspace.item.093.title': 'Workspace settings',
        'workspace.item.094.title': 'Organization profile',
        'workspace.item.095.title': 'Branch management',
        'workspace.item.096.title': 'Members & access',
        'workspace.item.097.title': 'Branch members',
        'workspace.item.098.title': 'Inter-branch transfers',
        'workspace.item.099.title': 'Branch reports',
        'workspace.item.100.title': 'Rental overview',
        'workspace.item.101.title': 'Rental assets',
        'workspace.item.102.title': 'Rental bookings',
        'workspace.item.103.title': 'Rental contracts',
        'featureDiscovery.navigation.title': 'Feature discovery',
        'featureDiscovery.navigation.description':
            'Browse the features available to this account and active workspace based on role, permissions and plan.',
        'featureDiscovery.title': 'Feature discovery',
        'featureDiscovery.description':
            'Browse the tools available in your active workspace and open the feature you need.',
        'featureDiscovery.scopeLabel':
            'Availability follows your account, role and current plan',
        'featureDiscovery.availableCount': '{count} available features',
        'featureDiscovery.visibleCount': '{count} features found',
        'featureDiscovery.searchPlaceholder':
            'Search features, tools or sections…',
        'featureDiscovery.allGroups': 'All sections',
        'featureDiscovery.pinnedHeading': 'Pinned features',
        'featureDiscovery.recentHeading': 'Recently opened',
        'featureDiscovery.frequentHeading': 'Frequently opened from navigation',
        'featureDiscovery.availableHeading': 'Available features',
        'featureDiscovery.openCount': 'Opened {count} times from navigation',
        'featureDiscovery.pin': 'Pin feature',
        'featureDiscovery.unpin': 'Unpin feature',
        'featureDiscovery.pinSaved': 'Feature pinned.',
        'featureDiscovery.unpinSaved': 'Feature unpinned.',
        'featureDiscovery.pinFailed': 'Could not save this pin. Try again.',
        'featureDiscovery.copyLink': 'Copy internal link',
        'featureDiscovery.linkCopied': 'Internal link copied.',
        'featureDiscovery.copyFailed':
            'Could not copy the internal link. Try again.',
        'featureDiscovery.emptyTitle': 'No features found',
        'featureDiscovery.emptyDescription':
            'Change the search text or selected section.',
        'featureDiscovery.noWorkspace':
            'Workspace tools appear after you select an active workspace you can access.',
        'featureDiscovery.branchSetupRequired':
            'Set up an active branch before opening this tool.',
        'workspace.group.01.title': 'Workspace',
        'workspace.group.02.title': 'Account',
        'workspace.group.03.title': 'Personal finance',
        'workspace.group.04.title': 'Operations',
        'workspace.group.05.title': 'Integrations',
        'workspace.group.06.title': 'Store',
        'workspace.group.07.title': 'Manufacturing',
        'workspace.group.08.title': 'Projects',
        'workspace.group.09.title': 'Finance & accounting',
        'workspace.group.10.title': 'Customer loyalty',
        'workspace.group.11.title': 'Payroll',
        'workspace.group.12.title': 'Gaming center',
        'workspace.group.13.title': 'Accommodation',
        'workspace.group.14.title': 'Organization',
        'navigation.skipToMain': 'Skip to main content',
        'navigation.goDashboard': 'Go to Lenya dashboard',
        'navigation.commandCenter': 'Command center',
        'navigation.switchTenant':
            'Switch account space; current space: {tenant}',
        'navigation.selectTenant': 'Choose account space',
        'navigation.commandCenterEyebrow': 'Lenya command center',
        'navigation.commandCenterTitle': 'Every tool, one place',
        'navigation.commandCenterDescription':
            'Search active workspace features and open an authorized destination directly. Only routes available in the selected workspace are shown.',
        'navigation.shortcutsActive': '{count} active shortcuts',
        'navigation.searchPlaceholder': 'Search features, sections or actions…',
        'navigation.searchResultCount': '{count} shortcut results',
        'navigation.globalSearchResults': 'Global search results',
        'navigation.globalSearchLoading': 'Searching accessible content...',
        'navigation.globalSearchError':
            'Global search is temporarily unavailable.',
        'navigation.globalSearchEmpty':
            'No matching accessible content was found.',
        'navigation.globalSearchCount': '{count} accessible results',
        'navigation.globalSearchType.documentation': 'Guide',
        'navigation.globalSearchType.project': 'Project',
        'navigation.globalSearchType.file': 'Project file',
        'navigation.globalSearchType.person': 'Workspace member',
        'navigation.globalSearchType.conversation': 'Conversation',
        'navigation.searchShortcuts': 'Search Lenya shortcuts',
        'navigation.emptySearchTitle': 'No results found',
        'navigation.emptySearchDescription':
            'Try another phrase or use a shorter section name.',
        'navigation.clearSearch': 'Clear search',
        'navigation.permissionScope':
            'Access is determined by the active workspace.',
        'navigation.keyboardShortcut': 'Keyboard shortcut: Ctrl / ⌘ + K',
        'navigation.pinnedShortcuts': 'Pinned shortcuts',
        'navigation.recentShortcuts': 'Recently used',
        'navigation.frequentShortcuts': 'Most used shortcuts',
        'navigation.pinShortcut': 'Pin {title}',
        'navigation.unpinShortcut': 'Unpin {title}',
        'navigation.shortcutPinned': 'Pinned “{title}”.',
        'navigation.shortcutUnpinned': 'Unpinned “{title}”.',
        'navigation.pinError':
            'Could not save the shortcut. You can pin up to 12 shortcuts.',
        'workspace.group.cafe.title': 'Cafe management',
        'workspace.group.restaurant.title': 'Restaurant management',
        'workspace.group.restaurant.description':
            'Branch operations, tables, orders and kitchen',
        'workspace.group.gaming.title': 'Gaming center management',
        'workspace.group.gaming.description':
            'Stations, sessions, rates and reservations',
        'workspace.group.hospitality.title': 'Accommodation management',
        'workspace.group.hospitality.description':
            'Rooms, reception, bookings and housekeeping',
        'dashboard.title': 'Lenya home',
        'dashboard.breadcrumb': 'Lenya home',
        'dashboard.profile.kicker': 'Personal profile',
        'dashboard.profile.account': 'My account',
        'dashboard.profile.subtitle':
            'Your personal view of the Lenya ecosystem',
        'dashboard.profile.email': 'Account email',
        'dashboard.profile.emailUnverified': 'Email is not verified yet',
        'dashboard.profile.joined': 'Member since',
        'dashboard.profile.localTime': 'Local time',
        'dashboard.profile.edit': 'Edit profile',
        'dashboard.layout.title': 'Dashboard layout',
        'dashboard.layout.description':
            'Arrange or hide cards. Your layout is saved only for your account.',
        'dashboard.layout.done': 'Finish editing',
        'dashboard.layout.customize': 'Customize',
        'dashboard.layout.editorHint':
            'Use the drag handle or the up and down buttons to reorder cards.',
        'dashboard.layout.undo': 'Undo',
        'forms.validation.required': '{field} is required.',
        'forms.validation.email': 'Enter a valid email address.',
        'forms.validation.phone': 'Enter a valid phone number.',
        'forms.validation.number': '{field} must be a valid number.',
        'forms.validation.decimal':
            '{field} must have at most {maxIntegerDigits} integer digits and {decimalPlaces} decimal places.',
        'forms.validation.date': 'Enter a valid date for {field}.',
        'forms.validation.minLength':
            '{field} must contain at least {min} characters.',
        'forms.validation.maxLength':
            '{field} must contain no more than {max} characters.',
        'forms.validation.min': '{field} must be at least {min}.',
        'forms.validation.max': '{field} must be no greater than {max}.',
        'forms.validation.afterOrEqual': '{field} must be on or after {other}.',
        'forms.validation.matches': '{field} does not match {other}.',
        'forms.validation.different': '{field} must be different from {other}.',
        'forms.validation.summary':
            'The form is incomplete or contains invalid values. Review the highlighted fields.',
        'forms.field.projectTitle': 'Project title',
        'forms.field.categoryName': 'Category name',
        'forms.field.categoryType': 'Category type',
        'financialCategoryPicker.add': 'Add category',
        'financialCategoryPicker.close': 'Close',
        'financialCategoryPicker.saving': 'Saving…',
        'financialCategoryPicker.save': 'Save category',
        'financialCategoryPicker.search': 'Search categories',
        'financialCategoryPicker.searchPlaceholder': 'Search categories…',
        'financialCategoryPicker.empty':
            'No category with this name was found.',
        'financialCategoryPicker.chooseIcon': 'Choose an icon',
        'financialCategoryPicker.chooseColor': 'Choose a color',
        'financialCategoryPicker.income': 'Income category',
        'financialCategoryPicker.expense': 'Expense category',
        'financialCategoryPicker.icon.house': 'Home',
        'financialCategoryPicker.icon.utensils': 'Food and dining',
        'financialCategoryPicker.icon.car-front': 'Vehicle and transport',
        'financialCategoryPicker.icon.heart-pulse': 'Health and care',
        'financialCategoryPicker.icon.graduation-cap': 'Education',
        'financialCategoryPicker.icon.gamepad-2': 'Entertainment and games',
        'financialCategoryPicker.icon.lightbulb': 'Utilities and bills',
        'financialCategoryPicker.icon.shirt': 'Clothing',
        'financialCategoryPicker.icon.smartphone': 'Mobile phone',
        'financialCategoryPicker.icon.plane': 'Travel',
        'financialCategoryPicker.icon.briefcase-business': 'Business',
        'financialCategoryPicker.icon.gift': 'Gifts',
        'financialCategoryPicker.icon.wallet': 'Wallet',
        'financialCategoryPicker.icon.shapes': 'Other',
        'financialCategoryPicker.color.teal': 'Teal',
        'financialCategoryPicker.color.amber': 'Amber',
        'financialCategoryPicker.color.blue': 'Blue',
        'financialCategoryPicker.color.rose': 'Rose',
        'financialCategoryPicker.color.violet': 'Violet',
        'financialCategoryPicker.color.cyan': 'Cyan',
        'financialCategoryPicker.color.green': 'Green',
        'financialCategoryPicker.color.pink': 'Pink',
        'financialCategoryPicker.color.slate': 'Slate',

        'branch.field.name': 'Branch name',
        'branch.field.phone': 'Phone',
        'branch.field.email': 'Email',
        'branch.field.countryCode': 'Country code (2 letters)',
        'branch.field.province': 'State / Province',
        'branch.field.city': 'City',
        'branch.field.address': 'Address',
        'branch.field.postalCode': 'Postal code',
        'branch.validation.fixErrors':
            'The form contains errors. Review the highlighted fields and try again.',
        'ledger.field.type': 'Transaction type',
        'ledger.field.amount': 'Amount',
        'ledger.field.currency': 'Currency',
        'ledger.field.account': 'Financial account',
        'ledger.field.sourceAccount': 'Source account',
        'ledger.field.destinationAccount': 'Destination account',
        'ledger.field.category': 'Category',
        'ledger.field.branch': 'Branch',
        'ledger.field.costCenter': 'Cost center',
        'ledger.field.occurredAt': 'Transaction date and time',
        'ledger.field.description': 'Description',
        'ledger.field.categoryName': 'Category name',
        'ledger.field.costCenterName': 'Cost center name',
        'ledger.type.income': 'Income',
        'ledger.type.expense': 'Expense',
        'ledger.type.transfer': 'Transfer',
        'ledger.validation.fixErrors':
            'The form is incomplete or contains invalid values. Review the highlighted fields.',
        'forms.field.branch': 'Branch',
        'forms.field.client': 'Client',
        'forms.field.contractor': 'Main contractor',
        'forms.field.costCenter': 'Cost center',
        'forms.field.location': 'Project location',
        'forms.field.startsOn': 'Start date',
        'forms.field.endsOn': 'End date',
        'forms.field.budget': 'Budget',
        'forms.field.inviteEmail': 'Invitee email',
        'forms.field.role': 'Role',
        'forms.field.customRoleName': 'Role name',
        'forms.field.rolePermissions': 'Role permissions',
        'forms.field.workspaceUser': 'Workspace user',
        'forms.field.branchRole': 'Branch role',
        'forms.field.accountName': 'Account name',
        'forms.field.accountType': 'Account type',
        'forms.field.bankInstitution': 'Bank or institution',
        'forms.field.referenceHint': 'Display reference',
        'forms.field.sharedAccount': 'Linked personal account',
        'forms.field.budgetName': 'Budget name',
        'forms.field.budgetCeiling': 'Budget limit',
        'forms.field.periodStart': 'Period start',
        'forms.field.periodEnd': 'Period end',
        'forms.field.amount': 'Amount',
        'forms.field.financialAccount': 'Source account',
        'forms.field.destinationAccount': 'Destination account',
        'forms.field.category': 'Category',
        'forms.field.currency': 'Currency',
        'forms.field.occurredAt': 'Date and time',
        'forms.field.description': 'Description',
        'forms.field.transactionType': 'Transaction type',
        'forms.validation.minItems':
            '{field} must contain at least {min} items.',
        'forms.validation.maxItems':
            '{field} must contain no more than {max} items.',
        'forms.validation.maxItemLength':
            'Each {field} item must not exceed {max} characters.',
        'forms.validation.uniqueItems':
            '{field} must not contain duplicate values.',
        'dashboard.layout.redo': 'Redo',
        'dashboard.layout.revert': 'Revert to saved layout',
        'dashboard.layout.reset': 'Reset layout',
        'dashboard.layout.save': 'Save layout',
        'dashboard.layout.saved': 'Dashboard layout saved.',
        'dashboard.layout.saveError': 'Could not save the dashboard layout.',
        'dashboard.layout.widgetMoved': '{title} moved to position {position}.',
        'dashboard.layout.widgetShown': '{title} is now visible.',
        'dashboard.layout.widgetHidden': '{title} is now hidden.',
        'dashboard.layout.layoutReset':
            'The layout was reset to its default arrangement.',
        'dashboard.layout.moveUp': 'Move {title} up',
        'dashboard.layout.moveDown': 'Move {title} down',
        'dashboard.layout.widthHalf': 'Half width',
        'dashboard.layout.widthFull': 'Full width',
        'dashboard.layout.setHalfWidth': 'Half width for {title}',
        'dashboard.layout.setFullWidth': 'Full width for {title}',
        'dashboard.layout.widgetWidthChanged': '{title} resized to {size}.',
        'dashboard.layout.show': 'Show',
        'dashboard.layout.hide': 'Hide',
        'dashboard.layout.hideWidget': 'Hide {title} widget',
        'dashboard.layout.showWidget': 'Show {title} widget',
        'dashboard.layout.drag': 'Move {title}',
        'dashboard.layout.widget.profile': 'Personal profile',
        'dashboard.layout.widget.activity': 'Activity calendar',
        'dashboard.layout.widget.onboarding': 'Getting started',
        'dashboard.layout.widget.active': 'Most active workspaces',
        'dashboard.layout.widget.insights': 'Activity insights',
        'dashboard.layout.widget.quickAccess': 'Quick access',
        'dashboard.layout.profile': 'Layout profile',
        'dashboard.layout.profileDefault': 'Default',
        'dashboard.layout.profileName': 'Profile name',
        'dashboard.layout.profileCreate': 'Create profile',
        'dashboard.layout.profileDelete': 'Delete profile',
        'dashboard.layout.profileLimit':
            'You can save up to five layout profiles.',
        'dashboard.layout.profileNewName': 'New layout',
        'dashboard.achievements.title': 'Earned achievements',
        'dashboard.achievements.all': 'All missions',
        'dashboard.achievements.award': 'Show achievement: {title}',
        'dashboard.achievements.points': '{count} points',
        'dashboard.achievements.completed': 'Completed',
        'dashboard.achievements.fallback':
            'This mission was completed successfully.',
        'dashboard.achievements.completedAt': 'Completed on:',
        'dashboard.achievements.empty':
            'No verified achievements have been recorded for your account yet. Complete Lenya missions to see your earned badges here.',
        'dashboard.active.kicker': 'Activity focus',
        'dashboard.active.title': 'My most active business workspaces',
        'dashboard.active.description':
            'Based on your successful actions during the last 30 days.',
        'dashboard.active.range': 'Last 30 days',
        'dashboard.active.count': 'Verified activity',
        'dashboard.active.days': 'Active days',
        'dashboard.active.lastActivity': 'Last activity:',
        'dashboard.active.enter': 'Open business workspace',
        'dashboard.active.emptyTitle': 'There is no activity to rank yet',
        'dashboard.active.emptyDescription':
            'After you perform verified actions in the business workspaces you can access, your most active workspaces will appear here.',
        'dashboard.insights.kicker': 'Performance overview',
        'dashboard.insights.title': 'My account insights',
        'dashboard.insights.period': 'Activity in the last 30 days',
        'dashboard.insights.workspaces.title': 'Authorized workspaces',
        'dashboard.insights.workspaces.caption':
            'Active workspaces you can access',
        'dashboard.insights.activities.title': 'Verified actions',
        'dashboard.insights.activities.caption': 'Actions recorded by you',
        'dashboard.insights.days.title': 'Active days',
        'dashboard.insights.days.caption': 'Days with verified activity',
        'dashboard.insights.missions.title': 'Completed missions',
        'dashboard.insights.missions.caption':
            'Completions recorded on this account',
        'dashboard.quick.kicker': 'Available tools',
        'dashboard.quick.title': 'Quick access',
        'dashboard.quick.description':
            'Shortcuts are selected using the permissions of your active workspace.',
        'dashboard.workspace.groupEmpty': 'No {title} yet.',
        'dashboard.workspace.accountLabel': 'Selected account',
        'dashboard.workspace.subscriptionLabel': 'Active subscription',
        'dashboard.workspace.subscriptionSummary':
            'Plan {plan} · Status {status}',
        'dashboard.workspace.subscriptionUnavailable':
            'Subscription information is unavailable',
        'dashboard.workspace.plans': 'Plans',
        'dashboard.workspace.emptyTitle': 'No active workspace yet',
        'dashboard.workspace.archivedDescription':
            'Archived workspaces are available in the separate archive. You can restore them when you have permission.',
        'dashboard.workspace.createDescription':
            'Get started by creating your first business workspace. Organization and branch details can be managed later in settings.',
        'dashboard.workspace.plansDescription':
            'Review the available plans to learn about business workspace creation.',
        'dashboard.workspace.createFirst': 'Create your first business',
        'workspace.create.field.name': 'Workspace name',
        'workspace.create.field.profile': 'Business activity',
        'workspace.create.field.organizationName': 'Organization name',
        'workspace.create.field.legalName': 'Legal name',
        'workspace.create.field.businessType': 'Business type',
        'workspace.create.field.industryType': 'Industry type',
        'workspace.create.field.contractingType': 'Contracting type',
        'workspace.create.field.registrationNumber': 'Registration number',
        'workspace.create.field.taxId': 'Tax ID',
        'workspace.create.field.email': 'Email',
        'workspace.create.field.phone': 'Phone',
        'workspace.create.field.website': 'Website',
        'workspace.create.field.countryCode': 'Country code',
        'workspace.create.field.province': 'State / Province',
        'workspace.create.field.city': 'City',
        'workspace.create.field.address': 'Address',
        'workspace.create.field.postalCode': 'Postal code',
        'workspace.create.field.timezone': 'Time zone',
        'workspace.create.field.currency': 'Currency',
        'workspace.create.field.optionalModules': 'Optional modules',
        'brand.field.displayName': 'Brand display name',
        'brand.field.slogan': 'Brand slogan',
        'brand.field.description': 'Business description',
        'brand.upload.required': 'Choose a logo image file.',
        'brand.upload.invalidType':
            'Only JPEG, PNG or WebP image files are accepted.',
        'brand.upload.tooLarge': 'The logo file must not exceed 5 MB.',
        'apiTokens.field.name': 'Connection name',
        'apiTokens.field.scopes': 'Token permissions',
        'apiTokens.field.expiresAt': 'Expiration date',
        'chequeReminders.field.cheque': 'Cheque',
        'chequeReminders.field.remindOn': 'Reminder date',
        'chequeReminders.field.note': 'Note',
        'chequeReminders.status.pending': 'Pending',
        'chequeReminders.status.completed': 'Completed',
        'chequeReminders.status.cancelled': 'Cancelled',
        'chequeReminders.confirm.complete':
            'Mark the reminder for cheque {cheque} as completed? This is a final status.',
        'chequeReminders.confirm.cancel':
            'Cancel the reminder for cheque {cheque}? Its history will be retained.',
        'chequeReminders.action.completed':
            'Reminder for cheque {cheque} marked as completed.',
        'chequeReminders.action.cancelled':
            'Reminder for cheque {cheque} was cancelled; its history was retained.',
        'chequeReminders.action.failed':
            'The reminder status could not be changed. Check its current state and your permissions.',
        'chequeReminders.inbox.markRead': 'Mark as read',
        'chequeReminders.inbox.readSuccess':
            'Reminder notification marked as read.',
        'chequeReminders.inbox.readFailed':
            'The notification could not be marked as read. Try again.',
        'chequeReminders.create.submit': 'Create reminder',
        'chequeReminders.create.saving': 'Saving…',
        'chequeReminders.create.success': 'Due-date reminder created.',
        'chequeReminders.create.failed':
            'The reminder could not be created. Check the form and your permissions.',
        'chequeReminders.action.complete': 'Complete',
        'chequeReminders.action.cancel': 'Cancel',
        'chequeReminders.action.saving': 'Saving…',
        'cheques.field.direction': 'Cheque direction',
        'cheques.field.chequeBook': 'Cheque book',
        'cheques.field.account': 'Bank account',
        'cheques.field.branch': 'Branch',
        'cheques.field.search': 'Search',
        'cheques.field.status': 'Cheque status',
        'cheques.field.perPage': 'Items per page',
        'cheques.field.number': 'Cheque number',
        'cheques.field.bank': 'Bank',
        'cheques.field.party': 'Payee / issuer',
        'cheques.field.amount': 'Amount',
        'cheques.field.currency': 'Currency',
        'cheques.field.exchangeRate': 'Exchange rate',
        'cheques.field.issueDate': 'Issue date',
        'cheques.field.dueDate': 'Due date',
        'cheques.field.payable': 'Payable document ID',
        'cheques.field.receivable': 'Receivable document ID',
        'cheques.field.reference': 'Reference',
        'cheques.field.note': 'Notes',
        'cheques.field.firstNumber': 'First number',
        'cheques.field.lastNumber': 'Last number',
        'cheques.field.accountReference':
            'Non-sensitive reference / last four digits',
        'cheques.field.series': 'Series',
        'cheques.field.holderName': 'New holder name',
        'cheques.field.holderReference': 'Holder reference',
        'cheques.field.transferType': 'Transfer type',
        'cheques.validation.numberOrder':
            'The last number must be greater than or equal to the first number.',
        'cheques.validation.numberFormat':
            'Cheque number may contain only English letters, digits and hyphens.',
        'cheques.validation.currency':
            'Currency code must be exactly three uppercase English letters.',
        'cheques.validation.accountReferenceDigits':
            'The account reference must contain no more than four digits. Do not enter the full account number.',
        'cheques.validation.bookRange':
            'A cheque-book range cannot contain more than 10,000 leaves.',
        'cheques.validation.holderDifferent':
            'The new holder must be different from the current holder.',
        'cheques.validation.holderReferenceDigits':
            'The holder reference must contain no more than four digits. Do not enter a full or sensitive identifier.',
        'cheques.validation.allocationSum':
            'The allocation total must exactly equal the cheque amount.',
        'cheques.validation.allocationUnique':
            'Select each document only once in the allocations.',
        'cheques.direction.incoming': 'incoming',
        'cheques.direction.outgoing': 'issued',
        'cheques.confirm.settle':
            'Finalize settlement of {direction} cheque {cheque} by posting it to the ledger? This action has financial impact.',
        'cheques.confirm.settleAllocations':
            'Finalize multi-document settlement of cheque {cheque} across {count} documents for an exact total of {amount} {currency}?',
        'cheques.confirm.reverseSettlement':
            'Reverse settlement of cheque {cheque} by posting a reversing ledger entry? This action has financial impact.',
        'cheques.settlement.recorded':
            'Settlement of cheque {cheque} was posted to the ledger.',
        'cheques.settlement.failed':
            'Settlement failed. Check the cheque status and financial permissions.',
        'cheques.settlement.allocated':
            'Allocations for cheque {cheque} were posted to the ledger.',
        'cheques.settlement.reversed':
            'Reversal of cheque {cheque} was posted to the ledger.',
        'cheques.field.reversalReason': 'Settlement reversal reason',
        'cheques.holder.transferType.endorsement': 'Endorsement',
        'cheques.holder.transferType.custody': 'Custody transfer',
        'cheques.confirm.holderTransfer':
            'Transfer cheque {cheque} from holder {from} to {to} using {type}? This action will be recorded in the cheque history.',
        'cheques.holder.transferred':
            'Holder transfer for cheque {cheque} was recorded.',
        'cheques.holder.transferFailed':
            'The holder transfer was not recorded. Check the cheque state and financial permissions.',
        'cheques.calendar.confirm.disableOverride':
            'Disable the calendar exception “{label}” on {date}? The day will return to the calendar default policy.',
        'cheques.status.registered': 'Registered',
        'cheques.status.deposited': 'Deposited',
        'cheques.status.issued': 'Issued',
        'cheques.status.cleared': 'Cleared',
        'cheques.status.returned': 'Returned',
        'cheques.status.voided': 'Voided',
        'cheques.confirm.transition':
            'Change cheque {cheque} from {from} to {to}? This change will be retained in its history.',
        'cheques.status.updated': 'Cheque {cheque} status changed to {status}.',
        'cheques.status.updateFailed':
            'Cheque status was not changed. Check its current state and your financial permissions.',
        'cheques.field.printTemplate': 'Print template name',
        'cheques.field.paperSize': 'Paper size',
        'cheques.field.headerText': 'Header text',
        'cheques.field.footerText': 'Footer text',
        'cheques.field.workingDays': 'Working days',
        'cheques.field.calendarDate': 'Override date',
        'cheques.field.calendarLabel': 'Override label',
        'cheques.field.calendarStatus': 'Day status',
        'cheques.calendar.title': 'Workspace working calendar',
        'cheques.calendar.description':
            'Shared working days used to calculate and move cheque due dates across this workspace.',
        'cheques.calendar.defaultPolicy':
            'Until the calendar is configured, all seven days are treated as working days.',
        'cheques.calendar.adjustmentPolicy':
            'A due date on a non-working day moves to the next working day.',
        'cheques.calendar.saveWorkingDays': 'Save working days',
        'cheques.calendar.overrideTitle': 'Calendar exceptions',
        'cheques.calendar.addOverride': 'Save exception',
        'cheques.calendar.workingDay': 'Working day',
        'cheques.calendar.holiday': 'Non-working day',
        'cheques.calendar.disableOverride': 'Disable exception',
        'cheques.calendar.noOverrides':
            'No calendar exceptions have been added.',
        'cheques.calendar.history': 'Calendar change history',
        'cheques.calendar.noEvents':
            'No calendar changes have been recorded yet.',
        'cheques.calendar.updatedAt': 'Last updated',
        'cheques.calendar.readOnly':
            'Only a workspace finance manager can change the shared calendar.',
        'cheques.calendar.requiresDays':
            'Save the weekly working days before adding date exceptions.',
        'cheques.calendar.event.created': 'Working calendar created',
        'cheques.calendar.event.workingDaysUpdated':
            'Weekly working days updated',
        'cheques.calendar.event.overrideCreated': 'Calendar exception added',
        'cheques.calendar.event.overrideUpdated': 'Calendar exception updated',
        'cheques.calendar.event.overrideReactivated':
            'Calendar exception reactivated',
        'cheques.calendar.event.overrideDisabled':
            'Calendar exception disabled',
        'cheques.calendar.weekday.monday': 'Monday',
        'cheques.calendar.weekday.tuesday': 'Tuesday',
        'cheques.calendar.weekday.wednesday': 'Wednesday',
        'cheques.calendar.weekday.thursday': 'Thursday',
        'cheques.calendar.weekday.friday': 'Friday',
        'cheques.calendar.weekday.saturday': 'Saturday',
        'cheques.calendar.weekday.sunday': 'Sunday',
        'cheques.calendar.savedDays': 'Working days saved.',
        'cheques.calendar.savedOverride': 'Calendar exception saved.',
        'cheques.calendar.disabledOverride': 'Calendar exception disabled.',
        'cheques.calendar.disableFailed':
            'The exception could not be disabled. Refresh the calendar and try again.',
        'branchTransfers.field.destinationBranch': 'Destination branch',
        'branchTransfers.field.reason': 'Transfer reason',
        'branchTransfers.field.notes': 'Additional notes',
        'branchTransfers.field.items': 'Transfer items',
        'branchTransfers.field.product': 'Product',
        'branchTransfers.field.sourceWarehouse': 'Source warehouse',
        'branchTransfers.field.destinationWarehouse': 'Destination warehouse',
        'branchTransfers.field.quantity': 'Quantity',
        'branchTransfers.validation.duplicateItem':
            'The same product and warehouse combination can only be added once per transfer.',
        'branchTransfers.validation.maxItems':
            'A transfer can contain at most 100 items.',
        'branchTransfers.validation.reasonMax':
            'The rejection or cancellation reason must not exceed 2,000 characters.',
        'financialPayment.field.amount': 'Payment / receipt amount',
        'financialPayment.field.account': 'Financial account',
        'financialPayment.field.exchangeRate': 'Exchange rate to base currency',
        'financialPayment.field.note': 'Payment / receipt note',
        'financialPayment.purchase.confirm':
            'Record a payment of {amount} {currency} for purchase order {order} in the ledger?',
        'financialPayment.purchase.result.saved':
            'Payment recorded in the ledger.',
        'financialPayment.purchase.result.failed':
            'Payment was not recorded. Check the order balance, financial permissions and server errors.',
        'operations.cash.confirm.openShift':
            'Open a cash shift with an opening balance of {amount} {currency}?',
        'operations.cash.confirm.movement.in':
            'Record a cash receipt of {amount} {currency} for shift #{shift}?',
        'operations.cash.confirm.movement.out':
            'Record a cash payment of {amount} {currency} from shift #{shift}?',
        'operations.cash.confirm.closeShift':
            'Close cash shift #{shift}? The final count and any balance difference will be retained in its history.',
        'operations.cash.result.opened': 'Cash shift opened.',
        'operations.cash.result.movement.in':
            'Cash receipt recorded for the shift.',
        'operations.cash.result.movement.out':
            'Cash payment recorded for the shift.',
        'operations.cash.result.closed':
            'Cash shift closed; the final count was retained in its history.',
        'operations.cash.result.alreadyRecorded':
            'This cash movement was already recorded. Refresh the shift list; do not submit it again.',
        'operations.result.processing': 'Saving operation…',
        'operations.result.saved': 'Operation completed successfully.',
        'operations.result.validationFailed': 'Validation failed.',
        'operations.result.receiptMissingAmount':
            'Enter a quantity or weight to receive.',
        'operations.result.posInvalidAmount':
            'The final POS amount must be greater than zero.',
        'operations.result.purchaseReturnInvalidQuantity':
            'Enter a valid purchase-return quantity within the remaining returnable amount for each item.',
        'operations.result.purchaseReturnFinancialRequired':
            'Enter a positive refund amount, a financial account and an income category to record the purchase refund.',
        'operations.result.purchaseReturnNoItems':
            'No items were selected for purchase return.',
        'operations.result.saleReturnInvalidQuantity':
            'Enter a valid sales-return quantity within the remaining returnable amount for each item.',
        'operations.result.saleReturnFinancialRequired':
            'Enter a positive refund amount, a financial account and an expense category to record the sales refund.',
        'operations.result.saleReturnNoItems':
            'No items were selected for sales return.',
        'financialPayment.receivable.status.open': 'Open',
        'financialPayment.receivable.status.partiallyPaid':
            'Partially received',
        'financialPayment.receivable.status.paid': 'Paid',
        'financialPayment.payable.status.draft': 'Draft',
        'financialPayment.payable.status.open': 'Open payable',
        'financialPayment.payable.status.partiallyPaid': 'Partially paid',
        'financialPayment.payable.status.paid': 'Paid',
        'financialPayment.payable.status.cancelled': 'No payable balance',
        'financialPayment.receivable.received':
            'Receipt and settlement entry for receivable {number} was recorded.',
        'financialPayment.receivable.receiveFailed':
            'The receipt was not recorded. Check the amount, currency and account.',
        'financialPayment.payable.posted':
            'Payable document {number} was posted to the ledger.',
        'financialPayment.payable.postFailed':
            'The payable could not be posted. Check the exchange rate and financial permissions.',
        'financialPayment.payable.paymentRecorded':
            'Payment for payable {number} was recorded.',
        'financialPayment.payable.paymentFailed':
            'The payment was not recorded. Check the remaining balance, account currency and exchange rate.',
        'financialPayment.paymentStatus.recorded': 'Payment recorded',
        'financialPayment.paymentStatus.reversed': 'Payment reversed',
        'financialPayment.action.receive': 'Record receipt',
        'financialPayment.action.receiving': 'Recording…',
        'financialPayment.action.postDocument': 'Post payable',
        'financialPayment.action.pay': 'Record payment',
        'financialPayment.action.processing': 'Recording…',
        'financialPayment.confirm.receiveReceivable':
            'Record receipt of {amount} {currency} for receivable {number} from the selected account in the ledger?',
        'financialPayment.confirm.postPayable':
            'Finalize payable {number} in the ledger using the displayed exchange rate?',
        'financialPayment.confirm.payPayable':
            'Record payment of {amount} {currency} for payable {number} from the selected account in the ledger?',
        'bankReconciliation.field.account': 'Bank account',
        'bankReconciliation.field.file': 'CSV file',
        'bankReconciliation.field.ledgerEntry': 'Ledger entry ID',
        'bankReconciliation.field.ignoreReason': 'Ignore reason',
        'bankReconciliation.field.allocations': 'Allocations',
        'bankReconciliation.field.allocationAmount': 'Allocation amount',
        'bankReconciliation.upload.required': 'Choose a CSV file.',
        'bankReconciliation.upload.format':
            'Only CSV or TXT files are accepted.',
        'bankReconciliation.upload.size': 'The file must not exceed 5 MB.',
        'bankReconciliation.validation.ignoreReasonRange':
            'The reason must be between 5 and 500 characters.',
        'bankReconciliation.validation.positiveLedgerEntryId':
            'The ledger entry ID must be a positive integer.',
        'bankReconciliation.confirm.match':
            'Match bank transaction {transaction} with ledger entry #{entry}? The account, amount, direction and date must match exactly.',
        'bankReconciliation.confirm.chequeMatch':
            'Match bank transaction {transaction} with its related settled cheque?',
        'bankReconciliation.confirm.ignore':
            'Remove bank transaction {transaction} from the reconciliation queue with this reason? The reason will be retained in its history.',
        'bankReconciliation.confirm.restore':
            'Return bank transaction {transaction} to the reconciliation queue?',
        'bankReconciliation.confirm.allocate':
            'Allocate bank transaction {transaction} across {count} ledger entries? The allocation total must exactly equal the bank transaction amount.',
        'dataExchange.field.duplicatePolicy': 'Duplicate data policy',
        'dataExchange.field.resource': 'Data type',
        'dataExchange.field.file': 'Import file',
        'dataExchange.field.format': 'Export format',
        'dataExchange.field.branch': 'Branch',
        'dataExchange.field.from': 'From date',
        'dataExchange.field.to': 'To date',
        'dataExchange.field.status': 'Status',
        'dataExchange.field.search': 'Search',
        'dataExchange.field.columns': 'Export columns',
        'dataExchange.upload.required': 'Choose an import file.',
        'dataExchange.upload.format':
            'Only CSV, TXT or XLSX files are accepted.',
        'dataExchange.upload.size': 'The import file must not exceed 10 MB.',
        'dashboard.workspace.viewPlans': 'View plans',
        'dashboard.workspace.sectionLabel': 'WORKSPACE OVERVIEW',
        'dashboard.workspace.sectionTitle': 'Your workspaces',
        'dashboard.workspace.sectionDescription':
            'Choose a workspace to open the tools and sections available to you there.',
        'dashboard.workspace.resultPrefix': 'Showing',
        'dashboard.workspace.unit': 'workspaces',
        'dashboard.workspace.searchPlaceholder':
            'Search workspace, organization or owner',
        'dashboard.workspace.searchAria': 'Search workspaces',
        'dashboard.workspace.sortLabel': 'Sort',
        'dashboard.workspace.sortAria': 'Sort workspaces',
        'dashboard.workspace.sortName': 'Workspace name',
        'dashboard.workspace.sortBranches': 'Branch count',
        'dashboard.workspace.resetFilters': 'Clear filters',
        'dashboard.workspace.filterAria': 'Filter workspace families',
        'dashboard.workspace.filterAll': 'All business workspaces',
        'dashboard.workspace.filterCommercial': 'Commercial',
        'dashboard.workspace.filterIndustrial': 'Industrial',
        'dashboard.workspace.filterContracting': 'Contracting',
        'dashboard.workspace.filterShared': 'Shared',
        'dashboard.workspace.noResultsTitle':
            'No workspace matches these filters',
        'dashboard.workspace.noResultsDescription':
            'Change your search phrase or selected workspace type to see more results.',
        'dashboard.workspace.showAll': 'Show all workspaces',
        'dashboard.workspace.personal.title': 'Personal workspace',
        'dashboard.workspace.personal.description':
            'Your permanent, free entry point for personal finance, independent of the selected plan or tenant.',
        'dashboard.workspace.commercial.title': 'Commercial workspaces',
        'dashboard.workspace.commercial.description':
            'Stores, restaurants, cafes, gaming centers, hotels and accommodation.',
        'dashboard.workspace.industrial.title': 'Industrial workspaces',
        'dashboard.workspace.industrial.description':
            'Factories, production workshops, manufacturing and assembly units.',
        'dashboard.workspace.contracting.title': 'Contracting workspaces',
        'dashboard.workspace.contracting.description':
            'Independent contractors, contracting firms and project-based organizations.',
        'dashboard.workspace.shared.title': 'Shared workspaces',
        'dashboard.workspace.shared.description':
            'Workspaces where you are a member but not the owner. Each card shows your role and the owner.',
        'dashboard.workspace.archived.title': 'Archived workspaces',
        'dashboard.workspace.archived.description':
            'These workspaces are no longer active. Only the owner of a workspace can restore it.',
        'dashboard.security.title':
            'Each workspace has its own scope and access rules.',
        'dashboard.security.description':
            'Financial, operational and management routes are shown according to the permissions the server grants for each workspace. Account and workspace switching use the existing secure flows.',
        'dashboard.profile.activityAria':
            'Personal profile and activity calendar',
        'workspace.card.role.owner': 'Owner',
        'workspace.card.role.admin': 'Administrator',
        'workspace.card.role.manager': 'Manager',
        'workspace.card.role.member': 'Member',
        'workspace.card.branch.first': 'Create first branch',
        'workspace.card.branch.activate': 'Activate branches',
        'workspace.card.branch.prepare': 'Set up branches',
        'workspace.card.open.manufacturing': 'Open production management',
        'workspace.card.open.projects': 'Open project management',
        'workspace.card.open.store': 'Open store dashboard',
        'workspace.card.open.cafe': 'Open cafe dashboard',
        'workspace.card.open.restaurant': 'Open restaurant dashboard',
        'workspace.card.open.gaming': 'Open gaming center dashboard',
        'workspace.card.open.hospitality': 'Open accommodation dashboard',
        'workspace.card.open.hotel': 'Open hotel dashboard',
        'workspace.card.badge.personal': 'Personal · Free forever',
        'workspace.card.badge.business': 'Business',
        'workspace.card.badge.archived': 'Archived',
        'workspace.card.badge.readOnly': 'Read only',
        'workspace.card.description.personal': 'Personal finance workspace',
        'workspace.card.description.business': 'Business management workspace',
        'workspace.card.badge.collaborative': 'Shared workspace',
        'workspace.card.badge.owned': 'Owned by you',
        'workspace.card.role.label': 'Your role: {role}',
        'workspace.card.owner.label': 'Owner: {owner}',
        'workspace.card.archived.note':
            'This workspace is archived. Organization and financial data have not been deleted; operations remain inactive until it is restored.',
        'workspace.card.restoring': 'Restoring…',
        'workspace.card.restore': 'Restore workspace',
        'workspace.card.restoreOwnerOnly':
            'The workspace owner must restore this workspace, and the current plan must have sufficient capacity.',
        'workspace.card.readOnly.subscription':
            'This workspace is read-only because of a subscription limit. Existing data is preserved; new operations become available when write access is restored.',
        'workspace.card.readOnly.access':
            'You have read-only access to this workspace. Contact its owner or manager to create or change information.',
        'workspace.card.personal': 'Personal workspace',
        'workspace.card.branches': 'Branches',
        'workspace.card.open.personalFinance': 'Open personal finance',
        'workspace.card.personalFinanceUnavailable':
            'Personal finance is not enabled on the current plan.',
        'workspace.card.open.financialAccounts': 'Financial accounts',
        'workspace.card.open.operations': 'Operations dashboard',
        'workspace.card.open.manufacturingModule':
            'Production and manufacturing',
        'workspace.card.open.projectsModule': 'Projects and contracting',
        'workspace.card.open.financialReports': 'Financial reports',
        'workspace.card.manage.workspaceSettings': 'Workspace settings',
        'workspace.card.manage.organizationSettings': 'Organization settings',
        'workspace.card.manage.branches': 'Manage branches',
        'workspace.card.manage.members': 'Manage members',
        'workspace.card.restoreDialog.title': 'Restore workspace?',
        'workspace.card.restoreDialog.description':
            'Restore “{name}” as an active workspace? Existing data will be preserved and will not be deleted.',
        'workspace.card.restoreDialog.cancel': 'Cancel',
        'workspace.switcher.label': 'Active account space',
        'workspace.switcher.unselected': 'No account space selected',
        'workspace.switcher.switching': 'Switching account space…',
        'workspace.switcher.secure':
            'Account spaces are switched through the existing secure flow.',
        'workspace.switcher.singleUnselected':
            'One account space is available. Select it to activate it.',
        'workspace.switcher.single':
            'Only one account space is currently available.',
        'workspace.switcher.none': 'No account space is available to select.',
        'workspace.quota.limitUnknown':
            'The plan does not provide a numeric limit for display.',
        'workspace.quota.aria': 'Business workspace quota status',
        'workspace.quota.title': 'Business workspace capacity',
        'workspace.quota.unit': 'business workspaces',
        'workspace.quota.noCapacity':
            'Creating business workspaces is not enabled on the current plan.',
        'workspace.quota.canCreate':
            'The current subscription allows you to create business workspaces.',
        'workspace.quota.cannotCreate':
            'Review plan details to learn about creating more workspaces.',
        'workspace.quota.viewPlans': 'View plans',
        'workspace.quota.planPrefix': 'Plan {name} · ',
        'workspace.branchDialog.actionCreate': 'Create first branch',
        'workspace.branchDialog.actionManage': 'Activate or manage branches',
        'workspace.branchDialog.actionView': 'View branch status',
        'workspace.branchDialog.title': 'Prepare a branch before continuing',
        'workspace.branchDialog.description':
            'At least one active branch is required to use this business workspace. The dashboard request has not been submitted yet.',
        'workspace.branchDialog.noBranches':
            'No branches have been created for this workspace yet.',
        'workspace.branchDialog.featureContext':
            'Activate a branch before continuing to: {feature}',
        'workspace.branchDialog.noActiveBranches':
            'No branch is active in this workspace. You can activate an existing branch.',
        'workspace.branchDialog.step.open': 'Open Branch Management.',
        'workspace.branchDialog.step.createOrActivate':
            'Create a branch if none exists; otherwise activate an inactive branch.',
        'workspace.branchDialog.step.reopen':
            'After activating a branch, return to the business dashboard.',
        'workspace.branchDialog.readOnly':
            'This workspace is read-only. The owner must restore write access through the subscription first.',
        'workspace.branchDialog.noPermission':
            'Your account cannot view or manage branches. Ask the workspace owner or manager to create or activate a branch.',
        'workspace.branchDialog.viewOnly':
            'You can view branch status. Ask the workspace owner or manager to create or activate a branch.',
        'workspace.branchDialog.dismiss': 'Not now',
        'onboarding.title': 'Get started with Lenya',
        'onboarding.description':
            'A few quick steps to explore your personal workspace. Complete each step now or come back to it later.',
        'onboarding.summary': '{completed} of {total} complete',
        'onboarding.progress': 'Setup progress',
        'onboarding.progressAria': 'Account setup progress',
        'onboarding.state.completed': 'Done',
        'onboarding.state.later': 'Later',
        'onboarding.state.restore': 'Restore',
        'onboarding.state.saving': 'Saving…',
        'onboarding.state.skipped': 'Deferred',
        'onboarding.message.missingToken':
            'Progress could not be saved. Please try again.',
        'onboarding.message.saved': 'This step was saved to your account.',
        'onboarding.message.failed':
            'Could not save your change. The previous state was restored.',
        'onboarding.step.profile.title': 'Complete your profile',
        'onboarding.step.profile.description':
            'Review your basic account details and contact methods.',
        'onboarding.step.profile.action': 'View profile',
        'onboarding.step.appearance.title': 'Personalize appearance',
        'onboarding.step.appearance.description':
            'Choose your preferred display mode and color palette.',
        'onboarding.step.appearance.action': 'Appearance settings',
        'onboarding.step.workspace.title': 'Explore your workspace',
        'onboarding.step.workspace.description':
            'Discover the personal and business workspaces available to you.',
        'onboarding.step.workspace.action': 'View workspaces',
        'onboarding.step.learning.title': 'Discover the learning center',
        'onboarding.step.learning.description':
            'Explore guides and learn how to use Lenya’s core features.',
        'onboarding.step.learning.action': 'Open learning center',
        'contextualHelp.button': 'Help',
        'contextualHelp.openAria': 'Help — Open contextual help for this page',
        'contextualHelp.tipsHeading': 'Useful tips',
        'contextualHelp.tourHeading': 'Quick walkthrough',
        'contextualHelp.progressAria': 'Page guide progress',
        'contextualHelp.stepCount': 'Step {current} of {total}',
        'contextualHelp.previous': 'Previous',
        'contextualHelp.next': 'Next',
        'contextualHelp.finish': 'Finish guide',
        'contextualHelp.dismissAuto':
            'Do not show this guide automatically again',
        'contextualHelp.spotlightAction': 'Spotlight this section',
        'contextualHelp.spotlightStarted':
            'The section for this step is highlighted briefly.',
        'contextualHelp.spotlightUnavailable':
            'The section for this step is not available on this page.',
        'contextualHelp.relatedGuide': 'Guide for this section',
        'contextualHelp.learningCenter': 'Open learning center',
        'contextualHelp.saved':
            'Your guide display preference was saved to your account.',
        'contextualHelp.local':
            'Account sync was unavailable; this guide will stay hidden for this session.',
        'contextualHelp.saving': 'Saving preference…',
        'contextualHelp.dashboard.title': 'Personal dashboard',
        'contextualHelp.dashboard.description':
            'Review your activity, workspaces and frequently used shortcuts from one place.',
        'contextualHelp.dashboard.tips':
            'Keep the cards you use most near the top.\nUse navigation or command search to find tools quickly.\nAdjust the allowed cards in the layout settings to fit your workflow.',
        'contextualHelp.dashboard.step.1.title': 'Review the overview',
        'contextualHelp.dashboard.step.1.description':
            'Check activity, notifications and summary information in the dashboard cards.',
        'contextualHelp.dashboard.step.2.title': 'Find a quick route',
        'contextualHelp.dashboard.step.2.description':
            'Use navigation or command search to reach a tool.',
        'contextualHelp.dashboard.step.3.title': 'Personalize the layout',
        'contextualHelp.dashboard.step.3.description':
            'Reorder or hide the cards that can be customized.',
        'contextualHelp.appearance.title': 'Appearance settings',
        'contextualHelp.appearance.description':
            "Set Lenya's display mode and color palette to match your preferences.",
        'contextualHelp.appearance.tips':
            "Choose light, dark or system mode separately from the color palette.\nThe palette changes interactive accents while preserving Lenya's visual identity.\nYour saved selection is restored on future visits.",
        'contextualHelp.appearance.step.1.title': 'Choose a display mode',
        'contextualHelp.appearance.step.1.description':
            'Select light, dark or follow-system mode.',
        'contextualHelp.appearance.step.2.title': 'Review the palette',
        'contextualHelp.appearance.step.2.description':
            'Choose a palette and preview its effect on buttons and indicators.',
        'contextualHelp.appearance.step.3.title': 'Save your settings',
        'contextualHelp.appearance.step.3.description':
            'Confirm account sync so your choice follows you across devices.',
        'contextualHelp.assistant.title': 'AI assistant',
        'contextualHelp.assistant.description':
            'Use the assistant to plan and complete work, then review its result before saving.',
        'contextualHelp.assistant.tips':
            'State your goal, constraints and expected output clearly.\nReview suggestions and action previews before execution.\nDo not skip confirmation for sensitive operations.',
        'contextualHelp.assistant.step.1.title': 'Define the goal',
        'contextualHelp.assistant.step.1.description':
            'Describe your request in natural language and provide enough context.',
        'contextualHelp.assistant.step.2.title': 'Review the plan',
        'contextualHelp.assistant.step.2.description':
            'Check the proposed actions and any approval steps.',
        'contextualHelp.assistant.step.3.title': 'Review the result',
        'contextualHelp.assistant.step.3.description':
            'Edit or approve the result; a manual path remains available.',
        'contextualHelp.finance.title': 'Personal finance',
        'contextualHelp.finance.description':
            'Review your financial information using the available filters and categories.',
        'contextualHelp.finance.tips':
            "Check the amount, date and category before recording a transaction.\nKeep date ranges and filters consistent when comparing reports.\nReview final values on the transaction's detail page.",
        'contextualHelp.finance.step.1.title': 'Choose a finance view',
        'contextualHelp.finance.step.1.description':
            'Open the income, expense or report section you need.',
        'contextualHelp.finance.step.2.title': 'Set the range',
        'contextualHelp.finance.step.2.description':
            'Apply the relevant date and category filters.',
        'contextualHelp.finance.step.3.title': 'Review the result',
        'contextualHelp.finance.step.3.description':
            'Check totals and details before making a decision.',
        'contextualHelp.workspace.title': 'Workspace',
        'contextualHelp.workspace.description':
            'Manage projects, members and workspace tools according to your role and permissions.',
        'contextualHelp.workspace.tips':
            "Grant access only to the people and roles that need it.\nReview the impact before changing ownership or deleting information.\nTrack project status from each project's dedicated page.",
        'contextualHelp.workspace.step.1.title': 'Check the active workspace',
        'contextualHelp.workspace.step.1.description':
            'Find the active environment and permitted sections in workspace navigation.',
        'contextualHelp.workspace.step.2.title': 'Review members and tasks',
        'contextualHelp.workspace.step.2.description':
            'Check the members, roles and activity available to you.',
        'contextualHelp.workspace.step.3.title': 'Review changes',
        'contextualHelp.workspace.step.3.description':
            'Verify the details and access level before saving important changes.',
        'contextualHelp.workspace.step.4.title': 'Manage account members',
        'contextualHelp.workspace.step.4.description':
            'Review members, roles and access; change an account’s status only when authorized.',
        'contextualHelp.admin.title': 'Administration center',
        'contextualHelp.admin.description':
            'Review administrative tools and reports within your authorized scope.',
        'contextualHelp.admin.tips':
            'Filter reports by a clear date range and scope.\nView user information only when your role and operational purpose allow it.\nSensitive actions should require confirmation and an auditable history.',
        'contextualHelp.admin.step.1.title': 'Choose the scope',
        'contextualHelp.admin.step.1.description':
            'Select the administrative section and account or workspace scope.',
        'contextualHelp.admin.step.2.title': 'Filter the report',
        'contextualHelp.admin.step.2.description':
            'Choose the date range and metrics before analysis.',
        'contextualHelp.admin.step.3.title': 'Review the action',
        'contextualHelp.admin.step.3.description':
            'Check permission and impact, then submit the permitted action.',
        'contextualHelp.general.title': 'Page guide',
        'contextualHelp.general.description':
            'Use these tips to understand the page and complete actions more safely.',
        'contextualHelp.general.tips':
            'The page title and breadcrumb show where you are.\nUse contextual menus and command search to find more options.\nStatus messages explain the result and the next step.',
        'contextualHelp.general.step.1.title': 'Understand the page',
        'contextualHelp.general.step.1.description':
            'Review the title, description and main sections.',
        'contextualHelp.general.step.2.title': 'Choose an action',
        'contextualHelp.general.step.2.description':
            'Use the controls available to your account.',
        'contextualHelp.general.step.3.title': 'Check the result',
        'contextualHelp.general.step.3.description':
            'Read the success or error message and adjust if needed.',
        'ownership.title': 'Ownership transfer requests',
        'ownership.description':
            'Workspace ownership changes only after your confirmation and password re-entry. Requests expire after 72 hours.',
        'ownership.success.accepted':
            'Workspace ownership has been transferred to you.',
        'ownership.success.declined':
            'The ownership transfer request was declined.',
        'ownership.error.submit':
            'Could not submit your response. Check the request status and password.',
        'ownership.pending': 'Submitting response…',
        'ownership.error.tenantSwitch':
            'Could not activate the account space associated with this request.',
        'ownership.confirm.decline':
            'Decline the ownership transfer for “{workspace}” from {sender}? Current ownership will remain unchanged.',
        'ownership.fallback.workspace': 'Workspace',
        'ownership.fallback.owner': 'Current owner',
        'ownership.request.from': 'Request from {sender}',
        'ownership.request.accountSpace': 'Account space: {tenant}',
        'ownership.request.expiresIn': 'Respond by:',
        'ownership.action.accept': 'Accept ownership',
        'ownership.action.decline': 'Decline request',
        'ownership.dialog.title': 'Verify your identity to accept ownership',
        'ownership.dialog.description':
            'By accepting, you become the owner of “{workspace}” and the previous owner remains an administrator. The account space and its subscription are not transferred.',
        'ownership.password.label': 'Your current password',
        'ownership.password.required': 'Enter your current password.',
        'ownership.dialog.cancel': 'Cancel',
        'ownership.dialog.confirm': 'Verify and accept',
        'ownership.dialog.submitting': 'Submitting…',
        'activity.title': 'My activity path',
        'activity.heading': 'Your activity footprint in Lenya',
        'activity.description':
            'Real actions recorded in your account, day by day and at a glance.',
        'activity.stats.aria': 'Activity statistics for the selected range',
        'activity.stats.activeDays': 'Active days',
        'activity.stats.totalActivities': 'Recorded activities',
        'activity.stats.currentStreak': 'Current streak',
        'activity.stats.longestStreak': 'Longest streak',
        'activity.stats.currentMonth': 'Activity this month',
        'activity.stats.activePercentage': 'Active days in range',
        'activity.unit.days': 'days',
        'activity.calendar.title': 'Contribution calendar',
        'activity.calendar.totalCount':
            '{count} activities in the last {range} days',
        'activity.calendar.range.30': '30 days',
        'activity.calendar.range.90': '90 days',
        'activity.calendar.range.365': '12 months',
        'activity.calendar.range.aria': 'Chart time range',
        'activity.calendar.aria': 'Activity calendar',
        'activity.calendar.loading': 'Loading activity calendar…',
        'activity.calendar.error': 'Could not load activity history.',
        'activity.calendar.retry': 'Try again',
        'activity.calendar.setupRequired':
            'Activity history will be available after the database is updated.',
        'activity.calendar.outsideRange': 'Outside the selected range',
        'activity.calendar.intensity': 'Intensity: {level}',
        'activity.calendar.noActivity': 'No activity',
        'activity.calendar.dayDescription':
            '{date} · {count} activities · Intensity: {level} · {types}',
        'activity.legend.less': 'Less',
        'activity.legend.more': 'More',
        'activity.empty':
            'No meaningful activity has been recorded in this range yet. This calendar updates as you perform real actions in Lenya.',
        'activity.details.title': 'Selected day details',
        'activity.details.close': 'Close day details',
        'activity.details.loading': 'Loading this day’s activity…',
        'activity.details.error': 'Could not load this day’s details.',
        'activity.details.none': 'No activity was recorded on this day.',
        'activity.footnote.validActions': 'Only real, successful actions',
        'activity.footnote.excludesViews':
            'Sign-ins and page views are excluded',
        'activity.intensity.none': 'No activity',
        'activity.intensity.low': 'Low',
        'activity.intensity.medium': 'Medium',
        'activity.intensity.high': 'High',
        'activity.intensity.veryHigh': 'Very high',
        'activity.category.finance': 'Financial and accounting activity',
        'activity.category.workspace': 'Workspace management',
        'activity.category.restaurant': 'Restaurant management',
        'activity.category.gaming': 'Gaming center management',
        'activity.category.manufacturing': 'Manufacturing management',
        'activity.category.projects': 'Project management',
        'activity.category.general': 'Lenya activity',
        'activity.event.workspace.updated': 'Updated workspace',
        'activity.event.workspace.archived': 'Archived workspace',
        'activity.event.workspace.restored': 'Restored workspace',
        'activity.event.workspace.organization.updated':
            'Updated organization details',
        'activity.event.workspace.role.created': 'Created a role',
        'activity.event.workspace.role.deleted': 'Deleted a role',
        'activity.event.workspace.member.added': 'Added a member',
        'activity.event.workspace.member.updated': 'Updated member access',
        'activity.event.workspace.member.reactivated': 'Reactivated a member',
        'activity.event.workspace.member.removed': 'Removed a member',
        'activity.event.workspace.invitation.created': 'Sent an invitation',
        'activity.event.workspace.invitation.accepted':
            'Accepted an invitation',
        'activity.event.workspace.invitation.revoked': 'Revoked an invitation',
        'activity.event.workspace.branch.created': 'Created a branch',
        'activity.event.workspace.branch.updated': 'Updated a branch',
        'activity.event.workspace.branch.deleted': 'Deleted a branch',
        'activity.event.financial.transaction.recorded':
            'Recorded a financial transaction',
        'activity.event.financial.transaction.reversed':
            'Reversed a financial transaction',
        'activity.event.financial.account.created':
            'Created a financial account',
        'activity.event.financial.account.updated':
            'Updated a financial account',
        'activity.event.financial.budget.created': 'Created a budget',
        'activity.event.financial.saving_goal.created':
            'Created a savings goal',
        'activity.event.payroll.employee.created': 'Added an employee',
        'activity.event.payroll.contract.created': 'Created a contract',
        'activity.event.payroll.run.approved': 'Approved a payroll run',
        'activity.event.tax_invoice.profile.saved':
            'Saved tax invoice settings',
        'activity.event.restaurant.order.created': 'Created a restaurant order',
        'activity.event.restaurant.order.status_changed':
            'Updated order status',
        'activity.event.restaurant.reservation.created':
            'Created a reservation',
        'activity.event.gaming.session.started': 'Started a gaming session',
        'activity.event.gaming.session.ended': 'Ended a gaming session',
        'activity.event.manufacturing.production_order.created':
            'Created a production order',
        'activity.event.manufacturing.production_order.status_changed':
            'Updated production order status',
        'activity.event.projects.project.created': 'Created a project',
        'workspace.project.stageEdit.open': 'Edit',
        'workspace.project.stageEdit.formLabel': 'Edit project stage',
        'workspace.project.stageEdit.immutableCode': 'The recorded stage code is fixed and cannot be changed.',
        'workspace.project.stageEdit.title': 'Stage title',
        'workspace.project.stageEdit.parent': 'Parent stage (optional)',
        'workspace.project.stageEdit.weight': 'Weight (%)',
        'workspace.project.stageEdit.budget': 'Budget ({currency})',
        'workspace.project.stageEdit.plannedStart': 'Planned start',
        'workspace.project.stageEdit.plannedFinish': 'Planned finish',
        'workspace.project.stageEdit.save': 'Save changes',
        'workspace.project.stageEdit.cancel': 'Cancel',
        'activity.event.projects.progress.submitted':
            'Submitted a progress report',
        'activity.event.projects.valuation.created':
            'Created a project valuation',
        'branch.switcher.label': 'Active branch',
        'branch.switcher.aria': 'Select active branch',
        'branch.switcher.main': 'Main branch',
        'workspace.onboardingStepper.aria': 'Business workspace setup steps',
        'workspace.onboardingStepper.position': 'Step {current} of {total}',
        'workspace.onboardingStepper.announce':
            'Step {current} of {total}: {step}',
        'branch.card.main': 'Main branch',
        'branch.card.status.active': 'Active',
        'branch.card.status.inactive': 'Inactive',
        'branch.card.code': 'Branch code: {code}',
        'branch.card.postalCode': 'Postal code: {code}',
        'branch.card.staff': 'Staff',
        'branch.card.transfers': 'Transfers',
        'branch.card.operations.restaurant': 'Restaurant operations',
        'branch.card.operations.gaming': 'Gaming center operations',
        'branch.card.operations.hospitality': 'Hotel operations',
        'branch.card.edit': 'Edit',
        'branch.card.delete': 'Delete',
        'branch.card.deleteMainTitle':
            'Deleting the main branch requires selecting a replacement branch first',
        'branch.card.staffAria': 'Staff list for branch {name}',
        'branch.card.transfersAria': 'Branch {name} transfers',
        'branch.card.editAria': 'Edit branch {name}',
        'branch.card.deleteAria': 'Delete branch {name}',
        'notifications.aria.unread': '{count} unread notifications',
        'notifications.aria.default': 'Notifications',
        'notifications.summary.unread': '{count} unread notifications',
        'notifications.summary.allRead': 'You’re all caught up',
        'notifications.counter.overflow': '99+',
        'notifications.title': 'Notifications',
        'notifications.action.markAllRead': 'Mark all read',
        'notifications.markAllRead.success':
            'All unread notifications were marked as read.',
        'notifications.markAllRead.error':
            'Notifications could not be marked as read. Check your connection and try again.',
        'notifications.markRead.success': 'Notification marked as read.',
        'notifications.markRead.error':
            'The notification could not be marked as read. Please try again.',
        'notifications.empty.title': 'No notifications yet',
        'notifications.empty.description':
            'Important account updates will appear here.',
        'notifications.action.viewAll': 'View all notifications',
        'workspace.group.01.description':
            'Quick access to shared account and workspace tools',
        'workspace.group.02.description':
            'Manage your profile, security, and application appearance',
        'workspace.item.001.description':
            'Overview of workspaces, subscription, and account status',
        'workspace.item.002.description':
            'Chat with Lenya AI to analyze information and complete smart tasks',
        'workspace.item.003.description':
            'Create a new business workspace for your organization',
        'workspace.item.004.description':
            'Review your current plan and enabled capabilities',
        'workspace.item.005.description':
            'Compare subscription features, capacity, and pricing',
        'workspace.item.006.description':
            'Read important account announcements and messages',
        'workspace.item.007.description':
            'Track active missions and earned points',
        'workspace.item.008.description':
            'Update your personal details and contact information',
        'workspace.item.009.description':
            'Manage your password, sessions, and sign-in methods',
        'workspace.item.010.description':
            'Choose a display mode and customize Lenya’s appearance',
        'workspace.group.03.description':
            'Manage everyday finances, planning, and reports',
        'workspace.group.04.description':
            'Sales, purchasing, inventory, and cash-register workflows',
        'workspace.item.011.description':
            'Overview of income, expenses, and financial status',
        'workspace.item.012.description':
            'Accounts and places where balances are held',
        'workspace.item.013.description':
            'Record and review income and expenses',
        'workspace.item.014.description': 'Manage budgets and spending limits',
        'workspace.item.015.description': 'Create and track financial goals',
        'workspace.item.016.description':
            'Manage recurring payments and receipts',
        'workspace.item.017.description': 'Financial events and due dates',
        'workspace.item.018.description':
            'Analyze and export financial reports',
        'workspace.item.019.description': 'Live view of workspace activity',
        'workspace.item.020.description':
            'Catalog of products, services, and units',
        'workspace.item.021.description':
            'Stock levels, item movements, and transfers',
        'workspace.item.022.description': 'Sales orders and sales returns',
        'workspace.item.023.description': 'Purchase orders and goods receiving',
        'workspace.item.024.description': 'Point of sale and quick order entry',
        'workspace.item.025.description': 'Customers and suppliers',
        'workspace.item.026.description':
            'Cash-register shifts and payment collection or disbursement',
        'workspace.group.05.description':
            'Secure data exchange, external integrations, and audience communications',
        'workspace.group.06.description':
            'Retail tools for catalog, orders, sales, and store operations',
        'workspace.group.07.description':
            'Production planning, manufacturing orders, and cost tracking',
        'workspace.group.08.description':
            'Manage projects, contracts, and periodic progress reports',
        'workspace.group.09.description':
            'Accounts, general ledger, budgets, and financial reports',
        'workspace.item.027.description':
            'Manage application permissions and external connections',
        'workspace.item.028.description':
            'Configure events, triggers, and automated deliveries',
        'workspace.item.029.description':
            'Import, export, and transfer workspace data safely',
        'workspace.item.030.description':
            'Manage SMS messages, templates, and audience consent',
        'workspace.item.031.description':
            'Overview of the store and access to daily operations',
        'workspace.item.032.description':
            'Manage product catalogs and item details',
        'workspace.item.033.description':
            'Control stock levels and review inventory movements',
        'workspace.item.034.description':
            'Manage suppliers and purchase orders',
        'workspace.item.035.description':
            'Record sales and track sales operations',
        'workspace.item.036.description':
            'Track orders from creation through completion',
        'workspace.item.037.description':
            'Manage customer profiles and contact information',
        'workspace.item.038.description':
            'Manage supplier records and their details',
        'workspace.item.039.description':
            'Manage product variants, pricing, and stock reservations',
        'workspace.item.040.description':
            'Record and track payments for purchase orders',
        'workspace.item.041.description':
            'Analyze sales performance and inventory status',
        'workspace.item.042.description':
            'Open the manufacturing and factory management workspace',
        'workspace.item.043.description':
            'Overview of projects and their execution status',
        'workspace.item.044.description':
            'Review performance and progress over selected periods',
        'workspace.item.045.description':
            'Manage financial accounts, cash registers, and balances',
        'workspace.item.046.description':
            'Record and review general-ledger events and documents',
        'workspace.item.047.description': 'Plan budgets and monitor spending',
        'workspace.item.048.description':
            'Record and track incoming and outgoing cheques',
        'workspace.item.049.description':
            'Review cheque maturity dates and aging',
        'workspace.item.050.description':
            'Get due-date reminders and track financial obligations',
        'workspace.item.051.description':
            'Manage and track electronic tax invoices',
        'workspace.item.052.description':
            'Maintain tax registration details and records',
        'workspace.item.053.description':
            'Review fiscal memories and invoice submission status',
        'workspace.item.054.description':
            'Manage amounts payable and payments to counterparties',
        'workspace.item.055.description':
            'Manage receivables and collections from counterparties',
        'workspace.item.056.description':
            'Match bank activity with financial records and transactions',
        'workspace.item.057.description':
            'Review account balances and liquidity status',
        'workspace.item.058.description':
            'Analyze trends and incoming and outgoing cash flow',
        'workspace.item.059.description':
            'Access consolidated and analytical financial reports',
        'workspace.group.10.description':
            'Manage loyalty programs, members, tiers, and campaigns',
        'workspace.group.11.description':
            'Manage employees, contracts, and the payroll cycle',
        'workspace.item.060.description':
            'Manage loyalty members and customer membership tiers',
        'workspace.item.061.description':
            'Define customer rewards, points, and loyalty rules',
        'workspace.item.062.description':
            'Manage base pay items, benefits, and deductions',
        'workspace.item.063.description':
            'Record and review staff attendance, shifts, and time entries',
        'workspace.item.064.description':
            'Review payroll calculations, deductions, and payment amounts',
        'workspace.item.065.description':
            'Review payroll corrections and adjustments',
        'workspace.item.066.description':
            'Review employee contract history and revisions',
        'workspace.item.067.description':
            'Manage restaurant menu categories and items',
        'workspace.item.068.description':
            'View the dining floor, tables, and service status',
        'workspace.item.069.description':
            'Prepare table bills and settle orders',
        'workspace.item.070.description':
            'Track kitchen orders waiting to be prepared',
        'workspace.item.071.description':
            'Manage and follow up on recorded orders',
        'workspace.item.072.description':
            'Manage customer reservations and requests',
        'workspace.item.073.description':
            'Review restaurant sales and operational performance',
        'workspace.item.074.description':
            'Open the gaming center management workspace',
        'workspace.item.075.description':
            'Manage active and completed gaming sessions',
        'workspace.item.076.description': 'Review and manage gaming stations',
        'workspace.item.077.description':
            'Configure gaming rates and time packages',
        'workspace.item.078.description':
            'Manage station reservations and time slots',
        'workspace.item.079.description':
            'Manage customers waiting in the queue',
        'workspace.item.080.description':
            'Analyze gaming sessions and station performance',
        'workspace.group.14.description':
            'Configure the organization, branches, members, and reports',
        'workspace.group.rental.description':
            'Manage rentable assets, reservations, contracts, handover, and returns',
        'workspace.item.081.description':
            'Hotel and lodging operations, rooms, and guest check-in',
        'workspace.item.082.description':
            'Check room availability and bookable capacity',
        'workspace.item.083.description':
            'Calendar view of reservations and lodging capacity',
        'workspace.item.084.description':
            'Manage reservations and guest stay details',
        'workspace.item.085.description':
            'Create a new reservation for a guest',
        'workspace.item.086.description':
            'Manage the room list and room status',
        'workspace.item.087.description': 'Define and manage room categories',
        'workspace.item.088.description': 'Configure lodging rates and pricing',
        'workspace.item.089.description':
            'Record guest arrivals and manage check-in',
        'workspace.item.090.description':
            'Manage guest bills, services, and charges',
        'workspace.item.091.description':
            'Track room preparation and housekeeping tasks',
        'workspace.item.092.description':
            'Analyze reservations, occupancy, and lodging revenue',
        'workspace.item.093.description': 'Workspace details and configuration',
        'workspace.item.094.description':
            'Business identity and organization details',
        'workspace.item.095.description':
            'Manage branches, locations, and operational information',
        'workspace.item.096.description':
            'Workspace members, invitations, and roles',
        'workspace.item.097.description':
            'Manage staff and access within the selected branch',
        'workspace.item.098.description':
            'Track inventory transfers between branches',
        'projects.confirm.approveContractRevision':
            'Approve contract revision {revision}? This revision will become the basis for subsequent project operations.',
        'projects.confirm.approveProgress':
            'Approve progress report {report} using weighted calculations? This approval will be recorded in the project history.',
        'projects.confirm.rejectProgress':
            'Return progress report {report} for correction? Recorded reason: {reason}',
        'projects.prompt.progressRejectionReason':
            'Enter the reason for returning this progress report for correction:',
        'projects.validation.progressRejectionReason':
            'The reason must contain at least 5 characters.',
        'projects.confirm.approveValuation':
            'Approve valuation {valuation} and post its accounting document to the shared ledger? This action has financial impact.',
        'projects.confirm.approveStageWeights':
            'Finalize stage weights for project “{project}”? Progress calculations will use these weights.',
        'workspace.item.099.description':
            'Review branch performance and status',
        'workspace.item.100.description':
            'Open the rental management workspace',
        'workspace.item.101.description': 'Manage the list of rentable assets',
        'workspace.item.102.description':
            'Create and track reservations for rental assets',
        'workspace.item.103.description':
            'Manage rental agreements and handover terms',
        'profile.page.title': 'Profile settings',
        'profile.heading.title': 'Profile information',
        'profile.heading.description':
            'Manage your account name and email address.',
        'profile.verification.title': 'Your account email is not verified',
        'profile.verification.description':
            'To access your workspace, open the verification link sent to your email. You can request a new link if needed.',
        'profile.verification.sent': 'A new verification link has been sent.',
        'profile.verification.aria': 'Resend verification email',
        'profile.verification.resend': 'Resend verification link',
        'profile.field.name': 'Name',
        'profile.field.namePlaceholder': 'Full name',
        'profile.field.email': 'Email',
        'profile.field.currentPassword': 'Current password',
        'profile.field.currentPasswordPlaceholder': 'Current password',
        'profile.field.currentPasswordHelp':
            'Your current password is required to change your email.',
        'profile.action.save': 'Save changes',
        'privacy.page.title': 'Privacy and usage data',
        'privacy.heading.description':
            'Choose and manage the structured events recorded to improve the product experience.',
        'privacy.analytics.title': 'Product usage analytics',
        'privacy.analytics.description':
            'This choice is optional and is off by default. Structured events help us understand how modules and features are used; your personal content is not included in analytics.',
        'privacy.analytics.enabled': 'Usage analytics are enabled',
        'privacy.analytics.disabled': 'Usage analytics are off',
        'privacy.action.saving': 'Saving…',
        'privacy.action.disable': 'Disable and delete analytics history',
        'privacy.action.enable': 'Agree and enable usage analytics',
        'privacy.action.savedEnabled':
            'Usage analytics consent has been enabled.',
        'privacy.action.savedDisabled':
            'Usage analytics consent was disabled and this account’s analytics history was deleted.',
        'privacy.action.failed':
            'The privacy setting could not be saved. Please try again.',
        'privacy.export.confirm':
            'Prepare a downloadable copy of your private account data? You may be asked to confirm your password again.',
        'privacy.export.reauth':
            'You may be asked to confirm your account password again before downloading the file.',
        'privacy.consentDate': 'Consent enabled at: {date}',
        'privacy.recorded.title': 'What information is recorded?',
        'privacy.recorded.event':
            'The event name and the structured module or feature used.',
        'privacy.recorded.context':
            'Event time and its association with the active account, tenant, and workspace.',
        'privacy.recorded.session':
            'Session identifiers are stored as HMAC only, never as raw session IDs.',
        'privacy.recorded.examples':
            'Example events include viewing a module, creating a workspace, and creating a branch.',
        'privacy.retention': 'Analytics event retention: {days} days',
        'privacy.notRecorded.title':
            'What information is not stored in these analytics?',
        'privacy.notRecorded.conversations':
            'Flame conversation text, messages, files, and your private content.',
        'privacy.notRecorded.credentials':
            'Passwords, tokens, card information, and payment amounts.',
        'privacy.notRecorded.search':
            'Search terms, free-form form text, full page URLs, and IP addresses.',
        'privacy.notRecorded.ai':
            'Private arguments and results from AI tools.',
        'privacy.export.title': 'Download a copy of your account data',
        'privacy.export.description':
            'Download a JSON file containing your account details and Tenant, Workspace, and Branch membership history. Shared operational and financial records are not included.',
        'privacy.export.action': 'Download account data',
        'privacy.export.scope':
            'To protect other members, this export excludes AI conversation content, shared financial and operational records, audit-event details, and sign-in or security recovery secrets.',
        'privacy.sessions.title': 'Sessions and account recovery',
        'privacy.sessions.description':
            'Review signed-in devices and active sessions, change your password, and manage two-factor authentication and passkeys in security settings.',
        'privacy.sessions.action': 'Manage security and sessions',
        'privacy.account.title': 'Account information and data deletion',
        'privacy.account.description':
            'Review your profile information and account deletion eligibility. Permanent deletion is available only when ownership and membership history can be safely resolved.',
        'privacy.account.action': 'View account settings',
        'privacy.disableNotice':
            'When this option is turned off, existing analytics events for this account are deleted and no new events are recorded. Workspace operational data, financial records, subscriptions, and Flame conversations are not part of this deletion.',
        'feedback.page.title': 'Lenya product feedback',
        'feedback.heading.title': 'Product feedback',
        'feedback.heading.description':
            'Share your opinion with the Lenya team using a few structured choices.',
        'feedback.success':
            'Your feedback has been submitted. Thank you for taking part.',
        'feedback.rating.label': 'How satisfied are you with Lenya overall?',
        'feedback.rating.aria': 'Satisfaction rating from one to five',
        'feedback.category.label': 'Feedback category',
        'feedback.category.placeholder': 'Choose a category',
        'feedback.module.label': 'Related module (optional)',
        'feedback.feature.label': 'Related feature (optional)',
        'feedback.none': 'None selected',
        'feedback.privacyNotice':
            'This form collects only a rating and structured categories. It does not collect free text, phone numbers, or payment information. Submitting feedback does not depend on behavioral analytics consent.',
        'feedback.action.submitting': 'Submitting…',
        'feedback.action.submit': 'Submit feedback',
        'feedback.category.missing_feature': 'Missing feature',
        'feedback.category.ease_of_use': 'Ease of use',
        'feedback.category.performance': 'Performance',
        'feedback.category.reliability': 'Reliability and errors',
        'feedback.category.support': 'Help or support needed',
        'feedback.category.billing': 'Subscription and billing',
        'feedback.category.other': 'Other',
        'feedback.module.dashboard': 'Dashboard',
        'feedback.module.subscriptions': 'Subscriptions',
        'feedback.module.growth': 'Growth',
        'feedback.module.personalFinance': 'Personal finance',
        'feedback.module.workspace': 'Workspace',
        'feedback.module.projects': 'Projects',
        'feedback.module.store': 'Store',
        'feedback.module.operations': 'Operations',
        'feedback.module.manufacturing': 'Manufacturing',
        'feedback.module.restaurant': 'Restaurant',
        'feedback.module.hospitality': 'Hospitality',
        'feedback.module.gaming': 'Gaming',
        'feedback.module.payroll': 'Payroll',
        'feedback.module.reports': 'Reports',
        'feedback.module.settings': 'Settings',
        'feedback.module.members': 'Members',
        'feedback.module.integrations': 'Integrations',
        'feedback.feature.workspacePersonal': 'Set up a personal workspace',
        'feedback.feature.workspaceBusiness': 'Create a business workspace',
        'feedback.feature.workspaceBranch': 'Create a branch',
        'settings.layout.title': 'Account settings',
        'settings.layout.description':
            'Manage personal information, security, and account appearance',
        'settings.layout.navAria': 'Account settings sections',
        'settings.nav.profile': 'Profile',
        'settings.nav.avatar': 'Choose avatar',
        'settings.nav.security': 'Security',
        'settings.nav.privacy': 'Privacy and data',
        'settings.nav.feedback': 'Product feedback',
        'settings.nav.appearance': 'Appearance',
        'settings.nav.notifications': 'Notifications',
        'notificationsSettings.page.title': 'Notification settings',
        'notificationsSettings.page.description':
            'Choose which categories of announcements appear in your inbox.',
        'notificationsSettings.section.title': 'Delivery preferences',
        'notificationsSettings.section.description':
            'These choices apply to new announcements and are private to your account.',
        'notificationsSettings.category.product.title': 'Product updates',
        'notificationsSettings.category.product.description':
            'New features, releases and product news.',
        'notificationsSettings.category.workspace.title': 'Workspace activity',
        'notificationsSettings.category.workspace.description':
            'Invitations, member changes and general workspace notices.',
        'notificationsSettings.category.billing.title':
            'Subscription and billing',
        'notificationsSettings.category.billing.description':
            'Renewal reminders, invoices and payment status.',
        'notificationsSettings.category.security.title': 'Account security',
        'notificationsSettings.category.security.description':
            'Sign-ins and security events; these notices are always enabled.',
        'notificationsSettings.action.save': 'Save preferences',
        'notificationsSettings.action.saving': 'Saving…',
        'notificationsSettings.action.saved': 'Notification preferences saved.',
        'notificationsSettings.action.failed':
            'Could not save notification preferences. Try again.',
        'notificationsSettings.mandatory': 'Always on',
        'notifications.category.product': 'Product',
        'notifications.category.workspace': 'Workspace',
        'notifications.category.billing': 'Billing',
        'notifications.category.security': 'Security',
        'security.page.title': 'Security settings',
        'security.password.title': 'Change password',
        'security.password.description':
            'Use a long, hard-to-guess password to protect your account.',
        'security.password.current': 'Current password',
        'security.password.currentPlaceholder': 'Current password',
        'security.password.new': 'New password',
        'security.password.newPlaceholder': 'New password',
        'security.password.confirm': 'Confirm password',
        'security.password.confirmPlaceholder': 'Confirm password',
        'security.password.save': 'Save password',
        'security.password.show': 'Show password',
        'security.password.hide': 'Hide password',
        'security.sessions.title': 'Active sessions',
        'security.sessions.description':
            'Review devices signed in to your account and end sessions you do not recognize.',
        'security.sessions.currentDevice': 'This device',
        'security.sessions.signedInDevice': 'Signed-in device',
        'security.sessions.current': 'Current session',
        'security.sessions.unknownDevice': 'Unknown device',
        'security.sessions.unknownIp': 'Unknown IP address',
        'security.sessions.lastActive': 'Last active: {date}',
        'security.sessions.end': 'End session',
        'security.sessions.confirmEndPrompt':
            'End this session? The device will need to sign in again.',
        'security.sessions.confirmLogoutAllPrompt':
            'End every session, including this one? You will be signed out after this action.',
        'security.sessions.currentPassword': 'Current password',
        'security.sessions.confirmEnd': 'Confirm end session',
        'security.sessions.empty':
            'No database-backed active session was found.',
        'security.sessions.logoutAll': 'Log out of all devices',
        'security.sessions.confirmLogoutAll': 'Confirm log out of all devices',
        'security.sessions.logoutWarning':
            'This also signs you out of the current device. Your current password is required to continue.',
        'security.sessions.unavailable':
            'Session management is unavailable in this environment because the Laravel database session driver is not in use.',
        'security.delete.title': 'Delete account',
        'security.delete.descriptionAllowed':
            'Delete your account after confirming your password.',
        'security.delete.descriptionBlocked':
            'Your account cannot be deleted while it is connected to a workspace.',
        'security.delete.warningTitle': 'Warning',
        'security.delete.warningDescription':
            'Proceed carefully; this action cannot be undone.',
        'security.delete.action.open': 'Delete account',
        'security.delete.dialog.title':
            'Are you sure you want to delete your account?',
        'security.delete.dialog.description':
            'After deletion, your account information and associated resources will be permanently removed. Enter your password to confirm this action.',
        'security.delete.password': 'Password',
        'security.delete.passwordPlaceholder': 'Password',
        'security.delete.cancel': 'Cancel',
        'security.delete.confirm': 'Delete account',
        'security.delete.blocked.title':
            'Account deletion is currently unavailable',
        'security.delete.blocked.description':
            'Your account is connected to one or more workspaces. To protect their records, transfer ownership and resolve workspace memberships before requesting account deletion.',
        'security.twoFactor.title': 'Two-factor authentication',
        'security.twoFactor.description':
            'Manage two-factor sign-in settings for your account.',
        'security.twoFactor.enabledDescription':
            'A secure one-time code will be requested when you sign in. Get this code from a TOTP-compatible authenticator app on your phone.',
        'security.twoFactor.disable': 'Disable two-factor authentication',
        'security.twoFactor.enableDescription':
            'When enabled, two-factor authentication asks for a secure code at sign-in. Get the code from a TOTP-compatible authenticator app on your phone.',
        'security.twoFactor.continueSetup': 'Continue setup',
        'security.twoFactor.enable': 'Enable two-factor authentication',
        'security.twoFactor.recovery.title': 'Two-factor recovery codes',
        'security.twoFactor.recovery.description':
            'Recovery codes help when you cannot access your two-factor device. Keep them in a secure password manager.',
        'security.twoFactor.recovery.hide': 'Hide',
        'security.twoFactor.recovery.show': 'Show',
        'security.twoFactor.recovery.regenerate': 'Regenerate codes',
        'security.twoFactor.recovery.aria': 'Recovery codes',
        'security.twoFactor.recovery.loading': 'Loading recovery codes',
        'security.twoFactor.recovery.warning':
            'Each recovery code can be used once to sign in and is removed after use. Use the regenerate option above to get new codes.',
        'security.twoFactor.modal.manualEntry': 'Or enter the code manually',
        'security.twoFactor.modal.setupKey': 'Setup key',
        'security.twoFactor.modal.copyKey': 'Copy setup key',
        'security.twoFactor.modal.code': 'Two-factor authentication code',
        'security.twoFactor.modal.back': 'Back',
        'security.twoFactor.modal.confirm': 'Verify',
        'security.twoFactor.modal.successTitle':
            'Two-factor authentication enabled',
        'security.twoFactor.modal.successDescription':
            'Two-factor authentication is enabled. Scan the QR code or enter the setup key in your authenticator app.',
        'security.twoFactor.modal.close': 'Close',
        'security.twoFactor.modal.verifyTitle': 'Verify authenticator code',
        'security.twoFactor.modal.verifyDescription':
            'Enter the six-digit code from your authenticator app.',
        'security.twoFactor.modal.next': 'Continue',
        'security.twoFactor.modal.enableTitle':
            'Enable two-factor authentication',
        'security.twoFactor.modal.enableDescription':
            'To finish setup, scan the QR code or enter the setup key in your authenticator app.',
        'security.passkeys.title': 'Passkeys',
        'security.passkeys.description':
            'Manage your account passkeys for passwordless sign-in.',
        'security.passkeys.empty.title': 'No passkeys have been registered yet',
        'security.passkeys.empty.description':
            'Add a passkey to sign in without a password.',
        'security.passkeys.action.add': 'Add passkey',
        'security.passkeys.unsupported':
            'This browser does not support passkeys.',
        'security.passkeys.name': 'Passkey name',
        'security.passkeys.namePlaceholder': 'For example: laptop or phone',
        'security.passkeys.nameHint':
            'Choose a name so you can recognize this passkey later.',
        'security.passkeys.action.register': 'Register passkey',
        'security.passkeys.action.registering': 'Registering…',
        'security.passkeys.cancel': 'Cancel',
        'security.passkeys.action.delete': 'Delete passkey',
        'security.passkeys.deleteTitle': 'Delete passkey',
        'security.passkeys.deleteDescription':
            'Delete the passkey “{name}”? You will no longer be able to use it to sign in.',
        'security.passkeys.deleting': 'Deleting…',
        'security.passkeys.added': 'Added {date}',
        'security.passkeys.lastUsed': 'Last used {date}',
        'common.error.title': 'Something went wrong.',
        'avatar.page.title': 'Choose an avatar',
        'avatar.heading.description':
            'Unlock Visi characters as you progress through Lenya Club.',
        'avatar.preview.aria': 'Selected avatar preview',
        'avatar.selected': 'Your selected character',
        'avatar.description':
            'Expressions, natural movements, and text reactions are enabled for every unlocked character.',
        'avatar.xp': 'Your experience: {xp} XP',
        'avatar.livePreview': 'Live assistant avatar preview',
        'avatar.gallery.title': 'Visi characters',
        'avatar.gallery.description':
            'Complete missions and learning activities to unlock more characters.',
        'avatar.gallery.unlockedCount': '{unlocked} of {total} unlocked',
        'avatar.requirement.locked': 'Requires {xp} XP',
        'avatar.requirement.base': 'Starter character',
        'avatar.requirement.unlocked': 'Unlocked at {xp} XP',
        'avatar.save.pending': 'Saving…',
        'avatar.save.action': 'Save avatar',
        'avatar.save.error': 'Could not save your avatar.',
        'avatar.save.unsaved': 'Your new selection has not been saved yet.',
        'avatar.save.saved': 'Your current avatar is saved.',
        'avatar.figure.keeper.name': 'Keeper',
        'avatar.figure.keeper.description':
            'A calm form with a small head and broad body.',
        'avatar.figure.visitor.name': 'Companion',
        'avatar.figure.visitor.description':
            'A soft, balanced face for conversation.',
        'avatar.figure.sprout.name': 'Sprout',
        'avatar.figure.sprout.description':
            'A friendly character with a more expressive face.',
        'avatar.figure.sentinel.name': 'Sentinel',
        'avatar.figure.sentinel.description': 'A sturdy, geometric structure.',
        'avatar.figure.lantern.name': 'Lantern',
        'avatar.figure.lantern.description':
            'A compact face with a column-like form.',
        'avatar.figure.flame.name': 'Flame',
        'avatar.figure.flame.description':
            'The familiar flame character with a dynamic form.',
        'avatar.figure.warden.name': 'Warden',
        'avatar.figure.warden.description':
            'A domed form with a strong presence.',
        'announcements.page.title': 'Announcements',
        'announcements.page.eyebrow': 'LENYA • UPDATES',
        'announcements.page.heading': 'Notification center',
        'announcements.page.description':
            'Official Lenya news and announcements in one place.',
        'announcements.page.unreadCount': '{count} unread',
        'announcements.page.totalCount': '{count} announcements',
        'announcements.page.action.markAllRead': 'Mark all as read',
        'announcements.page.setup.title':
            'Notification center setup is incomplete',
        'announcements.page.setup.description':
            'The required tables have not yet been created in this environment. Run the following command from the project root to enable this area:',
        'announcements.page.status.new': 'New',
        'announcements.page.status.read': 'Read',
        'announcements.page.action.markRead': 'Mark as read',
        'announcements.page.bulk.selected': '{count} selected',
        'announcements.page.bulk.available':
            '{count} eligible unread announcements on this page',
        'announcements.page.bulk.clear': 'Clear selection',
        'announcements.page.bulk.toolbar': 'Announcement bulk actions',
        'announcements.page.bulk.selectAll':
            'Select eligible unread announcements',
        'announcements.page.bulk.archiveSelected': 'Archive selected',
        'announcements.page.bulk.archiveConfirmTitle': 'Confirm bulk archive',
        'announcements.page.bulk.archiveConfirmDescription':
            'The selected announcements will be moved to your archive. Mandatory security announcements cannot be selected or changed by this action.',
        'announcements.page.bulk.archiveConfirmAction': 'Move to archive',
        'announcements.page.bulk.archiveWarning':
            'Archiving is reversible; announcement content is not deleted and security notices remain untouched.',
        'announcements.page.bulk.archived': 'Archived: {count}',
        'announcements.page.bulk.markSelectedRead': 'Mark selected as read',
        'announcements.page.bulk.selectItem': 'Select announcement: {title}',
        'announcements.page.bulk.confirmTitle': 'Confirm bulk mark as read',
        'announcements.page.bulk.confirmDescription':
            'The selected announcements will be marked as read. Only announcements assigned to your account can be changed.',
        'announcements.page.bulk.confirmAction': 'Mark as read',
        'announcements.page.bulk.cancel': 'Back',
        'announcements.page.bulk.warning':
            'This changes only read status; announcement content will not be deleted.',
        'announcements.page.bulk.resultTitle': 'Bulk announcement result',
        'announcements.page.bulk.requested': '{count} reviewed',
        'announcements.page.bulk.updated': 'Marked read: {count}',
        'announcements.page.bulk.unchanged': 'Unchanged: {count}',
        'announcements.page.bulk.failed': 'Failed: {count}',
        'announcements.page.empty.title': 'Your inbox is empty',
        'announcements.page.empty.description':
            'When an announcement is sent to you, it will appear here.',
        'announcements.page.search.label': 'Search announcements',
        'announcements.page.search.placeholder':
            'Search announcement title or message',
        'announcements.page.search.submit': 'Search',
        'announcements.page.category.label': 'Announcement category',
        'announcements.page.category.all': 'All categories',
        'announcements.page.view.aria': 'Filter announcements',
        'announcements.page.view.all': 'All',
        'announcements.page.view.unread': 'Unread',
        'announcements.page.view.archived': 'Archived',
        'announcements.page.action.archive': 'Archive',
        'announcements.page.action.restore': 'Restore',
        'announcements.page.archive.success':
            'Announcement moved to your archive.',
        'announcements.page.archive.error':
            'The announcement could not be archived. Try again.',
        'announcements.page.restore.success':
            'Announcement restored to your inbox.',
        'announcements.page.restore.error':
            'The announcement could not be restored. Try again.',
        'announcements.page.empty.search.title': 'No matching announcements',
        'announcements.page.empty.search.description':
            'Change your search phrase and try again.',
        'announcements.page.empty.archive.title': 'Your archive is empty',
        'announcements.page.empty.archive.description':
            'Announcements you archive will appear here.',
        'announcements.page.pagination.aria': 'Announcements pagination',
        'announcements.page.pagination.previous': 'Previous',
        'announcements.page.pagination.next': 'Next',
        'personalFinance.navigation.overview': 'Overview',
        'personalFinance.navigation.accounts': 'Accounts & assets',
        'personalFinance.navigation.transactions': 'Transactions',
        'personalFinance.navigation.budgets': 'Budgets',
        'personalFinance.navigation.goals': 'Savings goals',
        'personalFinance.navigation.recurring': 'Recurring',
        'personalFinance.navigation.calendar': 'Financial calendar',
        'personalFinance.navigation.reports': 'Reports',
        'personalFinance.transactions.title': 'Transactions',
        'personalFinance.transactions.subtitle':
            'A ledger of income, expenses and transfers in the personal workspace “{workspace}”.',
        'personalFinance.transactions.actions.create': 'Record transaction',
        'personalFinance.transactions.actions.addCategory': 'Add category',
        'personalFinance.transactions.actions.cancel': 'Cancel',
        'personalFinance.transactions.category.title': 'Add category',
        'personalFinance.transactions.category.description':
            'Choose the category type, name, icon and color. The saved category is immediately added and selected.',
        'personalFinance.transactions.category.type': 'Category type',
        'personalFinance.transactions.category.typePlaceholder':
            'Choose a category type',
        'personalFinance.transactions.category.typeMenu':
            'Choose the category type',
        'personalFinance.transactions.category.expenseDescription':
            'Purchases, bills and other expenses',
        'personalFinance.transactions.category.incomeDescription':
            'Salary, sales and other income',
        'personalFinance.transactions.category.name': 'Category name',
        'personalFinance.transactions.category.namePlaceholder':
            'For example, groceries or salary',
        'personalFinance.transactions.category.iconLabel': 'Category icon',
        'personalFinance.transactions.category.iconSelect': 'Choose an icon',
        'personalFinance.transactions.category.iconOption':
            'Choose the {name} icon',
        'personalFinance.transactions.category.colorLabel': 'Category color',
        'personalFinance.transactions.category.colorSelect': 'Choose a color',
        'personalFinance.transactions.category.colorOption':
            'Choose color {color}',
        'personalFinance.transactions.category.saving': 'Saving…',
        'personalFinance.transactions.category.create':
            'Create and add category',
        'personalFinance.transactions.category.toast.notFound':
            'The category was saved but could not be found in the list. Refresh the page.',
        'personalFinance.transactions.category.toast.created':
            'Category “{name}” created successfully.',
        'personalFinance.transactions.category.toast.createdDescription':
            'Thank you for keeping your finances organized.',
        'personalFinance.transactions.category.toast.refreshFailed':
            'The category was saved, but the latest list could not be loaded. Refresh the page.',
        'personalFinance.transactions.category.toast.saveFailed':
            'The category could not be saved.',
        'personalFinance.transactions.form.title': 'Record a new transaction',
        'personalFinance.transactions.form.description':
            'The transaction is posted to the double-entry ledger. It cannot be edited or deleted afterward; corrections are made through a reversal.',
        'personalFinance.transactions.form.type': 'Transaction type',
        'personalFinance.transactions.form.typePlaceholder':
            'Choose a transaction type',
        'personalFinance.transactions.form.typeMenu': 'Financial movement type',
        'personalFinance.transactions.form.expenseDescription':
            'Record payments and expenses',
        'personalFinance.transactions.form.incomeDescription':
            'Record receipts and incoming funds',
        'personalFinance.transactions.form.transferLabel':
            'Transfer between accounts',
        'personalFinance.transactions.form.transferDescription':
            'Move funds without recording income or expense',
        'personalFinance.transactions.form.amount': 'Amount',
        'personalFinance.transactions.form.sourceAccount': 'Source account',
        'personalFinance.transactions.form.sourceAccountPlaceholder':
            'Choose a source account',
        'personalFinance.transactions.form.sourceAccountMenu': 'Your accounts',
        'personalFinance.transactions.form.sourceAccountEmpty':
            'Create an active account first.',
        'personalFinance.transactions.form.sourceAccountHint':
            'Active account · currency {currency}',
        'personalFinance.transactions.form.destinationAccount':
            'Destination account',
        'personalFinance.transactions.form.destinationAccountPlaceholder':
            'Choose a destination account',
        'personalFinance.transactions.form.destinationAccountMenu':
            'Accounts with the same currency',
        'personalFinance.transactions.form.destinationAccountEmpty':
            'No account with the same currency is available.',
        'personalFinance.transactions.form.destinationAccountHint':
            'Destination account · currency {currency}',
        'personalFinance.transactions.form.categoryAria': 'Category',
        'personalFinance.transactions.form.categoryRequired':
            'Choose a category to record income or an expense.',
        'personalFinance.transactions.form.currency': 'Currency',
        'personalFinance.transactions.form.currencyPlaceholder':
            'Set automatically from the selected account',
        'personalFinance.transactions.form.dateTime': 'Date and time',
        'personalFinance.transactions.form.descriptionLabel':
            'Description (optional)',
        'personalFinance.transactions.form.descriptionPlaceholder':
            'Brief transaction description',
        'personalFinance.transactions.form.saving': 'Saving…',
        'personalFinance.transactions.form.submit': 'Post to financial ledger',
        'personalFinance.transactions.form.accountRequired':
            'Create an active account first.',
        'personalFinance.transactions.ledger.title': 'Transaction ledger',
        'personalFinance.transactions.ledger.description':
            '{count} financial entries in the personal workspace',
        'personalFinance.transactions.ledger.searchPlaceholder':
            'Search descriptions, accounts or categories…',
        'personalFinance.transactions.ledger.searchAria': 'Search transactions',
        'personalFinance.transactions.ledger.typeFilterAria':
            'Filter by transaction type',
        'personalFinance.transactions.ledger.typeFilterPlaceholder':
            'All types',
        'personalFinance.transactions.ledger.typeFilterMenu':
            'Show transactions',
        'personalFinance.transactions.ledger.all': 'All',
        'personalFinance.transactions.ledger.allDescription':
            'Show all transactions',
        'personalFinance.transactions.ledger.incomeDescription':
            'Receipts and incoming funds',
        'personalFinance.transactions.ledger.expenseDescription':
            'Payments and expenses',
        'personalFinance.transactions.ledger.transferDescription':
            'Transfers between accounts',
        'personalFinance.transactions.ledger.reversalDescription':
            'Reversed transactions',
        'personalFinance.transactions.ledger.apply': 'Apply filters',
        'personalFinance.transactions.ledger.clear': 'Clear filters',
        'personalFinance.transactions.entry.reversed': 'Reversed',
        'personalFinance.transactions.entry.reversalOf':
            'Reversal of entry #{id}',
        'personalFinance.transactions.entry.noDescription': 'No description',
        'personalFinance.transactions.reverse.reasonPlaceholder':
            'Reason for reversal (optional)',
        'personalFinance.transactions.reverse.confirm': 'Confirm reversal',
        'personalFinance.transactions.reverse.action': 'Reverse transaction',
        'personalFinance.transactions.empty.title':
            'No transactions to display.',
        'personalFinance.transactions.empty.description':
            'Record your first income, expense or transfer to start your personal ledger.',
        'personalFinance.transactions.pagination': 'Transaction pagination',
        'personalFinance.shell.titleSuffix': 'Lenya personal finance',
        'personalFinance.shell.brandSubtitle': 'Personal finance',
        'personalFinance.shell.navigationLabel': 'Personal finance navigation',
        'personalFinance.shell.connectedTitle': 'Connected to financial ledger',
        'personalFinance.shell.demoTitle': 'Demo environment',
        'personalFinance.shell.connectedDescription':
            'This area reads data from your personal workspace ledger. Amounts are shown separately for each currency.',
        'personalFinance.shell.demoDescription':
            'Numbers and events in this area are examples and do not represent real financial status.',
        'personalFinance.shell.statusConnected': 'Connected to ledger',
        'personalFinance.shell.statusDemo': 'Demo',
        'personalFinance.shell.demoNotice':
            'All data and amounts in this environment are fictitious. No transaction, payment, transfer, or change is saved.',
        'personalFinance.shell.footerLive':
            'This page reads data from your personal workspace ledger and accounts.',
        'personalFinance.shell.footerDemo':
            'Personal Finance demo · Currency is illustrative · Core finance connection is not yet enabled.',
        'personalFinance.shell.tableEmpty': 'Nothing to display.',
        'personalFinance.shell.progressDefault': 'Progress',
        'personalFinance.shell.cashflowIncome': 'Sample income',
        'personalFinance.shell.cashflowExpense': 'Sample expense',
        'personalFinance.shell.cashflowAria':
            'Sample chart of income and expenses across twelve periods',
        'personalFinance.shell.cashflowStart': 'Start of period',
        'personalFinance.shell.cashflowMiddle': 'Middle of period',
        'personalFinance.shell.cashflowEnd': 'End of period',
        'personalFinance.shell.disabledAction':
            'Available after the financial core is connected.',
        'personalFinance.overview.title': 'Financial overview',
        'personalFinance.overview.subtitle':
            'Financial view for personal space “{workspace}”, including income and expenses from all businesses you own',
        'personalFinance.overview.income': 'Current month income · {currency}',
        'personalFinance.overview.expense':
            'Current month expenses · {currency}',
        'personalFinance.overview.net': 'Net cash flow · {currency}',
        'personalFinance.overview.period': '{from} to {to}',
        'personalFinance.overview.refundHint': 'After recorded reversals',
        'personalFinance.overview.netHint': 'Income minus expenses',
        'personalFinance.overview.emptyMonth':
            'No financial transactions have been recorded this month yet.',
        'personalFinance.overview.workspacesAria':
            'Workspaces included in the financial overview',
        'personalFinance.overview.workspacesHeading':
            'Workspaces included in this report:',
        'personalFinance.overview.workspacePersonal': 'Personal',
        'personalFinance.overview.workspaceBusiness': 'Business',
        'personalFinance.overview.accountsTitle': 'Unified financial accounts',
        'personalFinance.overview.accountsDescription':
            'Each shared bank account is listed once. Balances are calculated across all businesses you own, and currencies are not combined.',
        'personalFinance.overview.accountType.cash': 'Cash',
        'personalFinance.overview.accountType.bank': 'Bank',
        'personalFinance.overview.accountType.wallet': 'Wallet',
        'personalFinance.overview.accountType.other': 'Other',
        'personalFinance.overview.accountShared': 'Shared across workspaces',
        'personalFinance.overview.accountInactive': 'Inactive',
        'personalFinance.overview.accountSourceWorkspaces':
            'Connected workspaces: {workspaces}',
        'personalFinance.overview.accountsEmpty':
            'No financial account has been created yet.',
        'personalFinance.overview.budgetsTitle': 'Active budgets',
        'personalFinance.overview.budgetsDescription':
            'Actual usage is calculated from ledger transactions within each budget period.',
        'personalFinance.overview.budgetPeriod': '{from} to {to}',
        'personalFinance.overview.budgetsEmpty':
            'There are no active budgets to show.',
        'personalFinance.overview.transactionsTitle': 'Recent transactions',
        'personalFinance.overview.transactionsDescription':
            'Latest income and expenses recorded in your personal space and businesses you own',
        'personalFinance.overview.transactionsEmpty':
            'No transactions have been recorded yet.',
        'personalFinance.overview.transactionType.income': 'Income',
        'personalFinance.overview.transactionType.expense': 'Expense',
        'personalFinance.overview.transactionType.transfer': 'Transfer',
        'personalFinance.overview.transactionType.reversal': 'Reversal',
        'personalFinance.overview.transactionWorkspacePersonal':
            'Personal space',
        'personalFinance.overview.transactionCategoryUncategorized':
            'Uncategorized',
        'personalFinance.accounts.title': 'Accounts & assets',
        'personalFinance.accounts.subtitle':
            'Your core accounts in personal space “{workspace}”; balances include linked accounts across businesses you own.',
        'personalFinance.accounts.action.create': 'Add account',
        'personalFinance.accounts.metric.total': 'Total accounts',
        'personalFinance.accounts.metric.totalHint': 'Registered accounts',
        'personalFinance.accounts.metric.active': 'Active accounts',
        'personalFinance.accounts.metric.activeHint':
            'Available for transactions',
        'personalFinance.accounts.metric.currencies': 'Currencies',
        'personalFinance.accounts.metric.currenciesHint':
            'Balances are not combined',
        'personalFinance.accounts.status.confirmDeactivate':
            'Deactivate account “{name}”?',
        'personalFinance.accounts.status.confirmActivate':
            'Reactivate account “{name}”?',
        'personalFinance.accounts.status.pending': 'Changing account status…',
        'personalFinance.accounts.status.deactivated': 'Account deactivated.',
        'personalFinance.accounts.status.activated': 'Account reactivated.',
        'personalFinance.accounts.status.error':
            'Could not change account status. Check the current status and your access.',
        'personalFinance.accounts.form.editTitle': 'Edit account',
        'personalFinance.accounts.form.createTitle': 'Add account',
        'personalFinance.accounts.form.description':
            'Currency must be a three-letter ISO 4217 code, for example EUR or USD.',
        'personalFinance.accounts.field.name': 'Account name',
        'personalFinance.accounts.field.type': 'Account type',
        'personalFinance.accounts.field.currency': 'Currency',
        'personalFinance.accounts.field.institution':
            'Institution name (optional)',
        'personalFinance.accounts.field.reference':
            'Display reference (optional)',
        'personalFinance.accounts.field.typeAria': 'Account type',
        'personalFinance.accounts.field.typePlaceholder': 'Select account type',
        'personalFinance.accounts.field.typeMenu': 'Choose an account type',
        'personalFinance.accounts.option.bankDescription':
            'Bank-linked account',
        'personalFinance.accounts.option.cashDescription': 'Cash on hand',
        'personalFinance.accounts.option.walletDescription':
            'Digital or internal wallet',
        'personalFinance.accounts.option.otherDescription':
            'Other financial account types',
        'personalFinance.accounts.form.saving': 'Saving…',
        'personalFinance.accounts.form.save': 'Save account',
        'personalFinance.accounts.form.cancel': 'Cancel',
        'personalFinance.accounts.form.lockedHelp':
            'This account has ledger history. Its type and currency are locked to preserve accounting integrity. The name and display details can still be edited.',
        'personalFinance.accounts.list.title': 'Account list',
        'personalFinance.accounts.list.description':
            'Search and filter accounts connected to the ledger',
        'personalFinance.accounts.search.placeholder':
            'Search name, currency, or reference…',
        'personalFinance.accounts.search.aria': 'Search accounts',
        'personalFinance.accounts.filter.all': 'All',
        'personalFinance.accounts.status.active': 'Active',
        'personalFinance.accounts.status.inactive': 'Inactive',
        'personalFinance.accounts.institution.unknown':
            'No institution recorded',
        'personalFinance.accounts.sharedWorkspaces':
            'Across your businesses: {workspaces}',
        'personalFinance.accounts.action.edit': 'Edit',
        'personalFinance.accounts.action.deactivate': 'Deactivate',
        'personalFinance.accounts.action.activate': 'Activate',
        'personalFinance.accounts.state.saving': 'Saving…',
        'personalFinance.accounts.empty': 'No accounts match this filter.',
        'personalFinance.budgets.title': 'Budgets',
        'personalFinance.budgets.subtitle':
            'Budgets in personal space “{workspace}”, with usage calculated from the ledger.',
        'personalFinance.budgets.action.create': 'New budget',
        'personalFinance.budgets.metric.total': 'Total budgets',
        'personalFinance.budgets.metric.totalHint': 'Registered budgets',
        'personalFinance.budgets.metric.active': 'Active budgets',
        'personalFinance.budgets.metric.activeHint': 'Currently monitored',
        'personalFinance.budgets.metric.exceeded': 'Over budget',
        'personalFinance.budgets.metric.exceededHint': 'Needs review',
        'personalFinance.budgets.status.confirmArchive':
            'Archive budget “{name}”? Usage data and history will be preserved.',
        'personalFinance.budgets.status.confirmReactivate':
            'Reactivate budget “{name}”?',
        'personalFinance.budgets.status.pending': 'Changing budget status…',
        'personalFinance.budgets.status.archived': 'Budget archived.',
        'personalFinance.budgets.status.reactivated': 'Budget reactivated.',
        'personalFinance.budgets.status.error':
            'Could not change the budget status. Check its status and your access.',
        'personalFinance.budgets.form.createTitle': 'Create a budget',
        'personalFinance.budgets.form.description':
            'Budget usage is calculated from expense transactions in the selected category and date range. Different currencies are not combined.',
        'personalFinance.budgets.form.noExpenseCategories':
            'You do not have an active expense category yet. First go to',
        'personalFinance.budgets.form.noExpenseCategoriesLink':
            'the transactions page',
        'personalFinance.budgets.form.noExpenseCategoriesHint':
            'and create an expense category.',
        'personalFinance.budgets.field.name': 'Budget name',
        'personalFinance.budgets.field.namePlaceholder':
            'For example, household expenses',
        'personalFinance.budgets.field.target': 'Budget limit',
        'personalFinance.budgets.field.currency': 'Currency',
        'personalFinance.budgets.field.startDate': 'Period start',
        'personalFinance.budgets.field.endDate': 'Period end',
        'personalFinance.budgets.form.saving': 'Saving…',
        'personalFinance.budgets.form.save': 'Save budget',
        'personalFinance.budgets.form.cancel': 'Cancel',
        'personalFinance.budgets.list.title': 'Personal budgets',
        'personalFinance.budgets.list.description':
            '{count} budgets recorded · amounts are grouped by currency',
        'personalFinance.budgets.status.active': 'Active',
        'personalFinance.budgets.status.inactive': 'Archived',
        'personalFinance.budgets.period': '{from} to {to}',
        'personalFinance.budgets.usage.active': 'Budget usage',
        'personalFinance.budgets.usage.archived': 'Last recorded usage',
        'personalFinance.budgets.usage.progress': 'Budget usage for {name}',
        'personalFinance.goals.progress': 'Progress for goal {name}',
        'personalFinance.reports.expenseShare':
            'Expense share for {name} {currency}',
        'personalFinance.budgets.amount.actual': 'Actual usage',
        'personalFinance.budgets.amount.target': 'Budget limit',
        'personalFinance.budgets.amount.exceeded': 'Over limit',
        'personalFinance.budgets.amount.remaining': 'Remaining',
        'personalFinance.budgets.action.saving': 'Saving…',
        'personalFinance.budgets.action.archive': 'Archive budget',
        'personalFinance.budgets.action.reactivate': 'Reactivate',
        'personalFinance.budgets.empty.title':
            'No budgets have been created yet.',
        'personalFinance.budgets.empty.description':
            'To get started, choose an expense category and set its budget limit.',
        'personalFinance.budgets.empty.action': 'Create your first budget',
        'personalFinance.goals.title': 'Savings goals',
        'personalFinance.goals.subtitle':
            'Goal progress is calculated from the actual balances of the selected ledger accounts in “{workspace}”.',
        'personalFinance.goals.action.new': 'New goal',
        'personalFinance.goals.metric.active': 'Active goals',
        'personalFinance.goals.metric.activeHint': 'Assigned accounts',
        'personalFinance.goals.metric.completed': 'Completed goals',
        'personalFinance.goals.metric.completedHint':
            'Based on account balance',
        'personalFinance.goals.metric.accounts': 'Available accounts',
        'personalFinance.goals.metric.accountsHint':
            'Active accounts without a goal',
        'personalFinance.goals.status.archiveConfirm':
            'Archive “{name}”? The account balance and its transactions will not change.',
        'personalFinance.goals.status.activateConfirm': 'Reactivate “{name}”?',
        'personalFinance.goals.status.updating': 'Updating goal status…',
        'personalFinance.goals.status.archived': 'Goal archived.',
        'personalFinance.goals.status.reactivated': 'Goal reactivated.',
        'personalFinance.goals.status.error':
            'Could not update the goal. Check its status and your access.',
        'personalFinance.goals.form.title': 'Create a savings goal',
        'personalFinance.goals.form.description':
            'Each goal is linked to one dedicated account. Deposits and withdrawals recorded in that account update its progress.',
        'personalFinance.goals.form.noAccounts':
            'No active unassigned account is available. First visit',
        'personalFinance.goals.form.accountsPage': 'the accounts page',
        'personalFinance.goals.form.noAccountsHint':
            'to create a savings account or free an existing one.',
        'personalFinance.goals.field.name': 'Goal name',
        'personalFinance.goals.field.namePlaceholder':
            'For example, emergency fund',
        'personalFinance.goals.field.account': 'Savings account',
        'personalFinance.goals.field.accountPlaceholder':
            'Select a savings account',
        'personalFinance.goals.field.accountMenu':
            'Choose the destination savings account',
        'personalFinance.goals.field.accountDescription':
            'Savings account · {currency}',
        'personalFinance.goals.field.targetAmount': 'Target amount',
        'personalFinance.goals.field.targetDate': 'Target date (optional)',
        'personalFinance.goals.form.saving': 'Saving…',
        'personalFinance.goals.form.save': 'Save goal',
        'personalFinance.goals.form.cancel': 'Cancel',
        'personalFinance.goals.list.title': 'Savings goals',
        'personalFinance.goals.list.description':
            '{count} goals recorded · balances are read directly from the ledger',
        'personalFinance.goals.status.completed': 'Completed',
        'personalFinance.goals.status.active': 'Active',
        'personalFinance.goals.status.archivedLabel': 'Archived',
        'personalFinance.goals.card.dueDate': 'Due date',
        'personalFinance.goals.card.balance': 'Account balance',
        'personalFinance.goals.card.target': 'Target amount',
        'personalFinance.goals.card.percentComplete': '{value}% complete',
        'personalFinance.goals.card.achieved': 'Target reached',
        'personalFinance.goals.card.remaining': 'Remaining: {amount}',
        'personalFinance.goals.card.archive': 'Archive goal',
        'personalFinance.goals.card.activate': 'Reactivate',
        'personalFinance.goals.empty.title': 'No savings goals yet.',
        'personalFinance.goals.empty.description':
            'Assign an account to a goal. Its current balance and future transactions determine progress.',
        'personalFinance.goals.empty.action': 'Create your first goal',
        'personalFinance.reports.title': 'Reports & analysis',
        'personalFinance.reports.subtitle':
            'Review income, expenses and spending mix from the live ledger.',
        'personalFinance.reports.error.invalidRange':
            'The date range is invalid. Check the start and end dates.',
        'personalFinance.reports.error.load':
            'The report could not be loaded. Try again.',
        'personalFinance.reports.action.export': 'Export CSV',
        'personalFinance.reports.filter.from': 'From',
        'personalFinance.reports.filter.to': 'To',
        'personalFinance.reports.filter.apply': 'Apply range',
        'personalFinance.reports.summary.currency': 'Report in {currency}',
        'personalFinance.reports.summary.income': 'Total income',
        'personalFinance.reports.summary.expense': 'Total expenses',
        'personalFinance.reports.summary.net': 'Net cash flow',
        'personalFinance.reports.summary.afterReversals':
            'After adjustments and reversals',
        'personalFinance.reports.summary.netHint': 'Income minus expenses',
        'personalFinance.reports.summary.empty':
            'No income or expense transactions were recorded in this period.',
        'personalFinance.reports.trend.title': 'Monthly trend',
        'personalFinance.reports.trend.description':
            'Compare monthly inflows and outflows separately for each currency.',
        'personalFinance.reports.trend.income': 'Income',
        'personalFinance.reports.trend.expense': 'Expenses',
        'personalFinance.reports.trend.empty':
            'There is no monthly data for this period.',
        'personalFinance.reports.chart.incomeAria': 'Income {month}: {amount}',
        'personalFinance.reports.chart.incomeTitle': 'Income: {amount}',
        'personalFinance.reports.chart.expenseAria':
            'Expenses {month}: {amount}',
        'personalFinance.reports.chart.expenseTitle': 'Expenses: {amount}',
        'personalFinance.reports.categories.title': 'Expense breakdown',
        'personalFinance.reports.categories.description':
            'Each category’s share is calculated only against expenses in the same currency.',
        'personalFinance.reports.categories.empty':
            'There are no expense categories in this period.',
        'personalFinance.reports.categories.percentShare':
            '{value}% of this currency’s expenses',
        'personalFinance.reports.month.01': 'Farvardin',
        'personalFinance.reports.month.02': 'Ordibehesht',
        'personalFinance.reports.month.03': 'Khordad',
        'personalFinance.reports.month.04': 'Tir',
        'personalFinance.reports.month.05': 'Mordad',
        'personalFinance.reports.month.06': 'Shahrivar',
        'personalFinance.reports.month.07': 'Mehr',
        'personalFinance.reports.month.08': 'Aban',
        'personalFinance.reports.month.09': 'Azar',
        'personalFinance.reports.month.10': 'Dey',
        'personalFinance.reports.month.11': 'Bahman',
        'personalFinance.reports.month.12': 'Esfand',
        'moneyInput.placeholder': 'For example, 1,000,000',
        'moneyInput.currency.rial': 'Iranian rial',
        'moneyInput.currency.amount': 'Amount',
        'moneyInput.helper': 'Thousands separators are added automatically',
        'moneyInput.suffix': 'Amount',
        'moneyInput.toman.title': 'Toman equivalent',
        'moneyInput.toman.unit': 'tomans',
        'moneyInput.toman.rialEmpty':
            'Enter an amount in rial to see its toman equivalent.',
        'moneyInput.toman.onlyRial':
            'The toman equivalent is available only for rial amounts.',
        'moneyInput.toman.noCurrency':
            'Choose a currency to determine whether an equivalent is available.',
        'moneyInput.error.invalid': 'Enter a valid amount.',
        'moneyInput.error.minimum': 'Amount must be at least {amount}.',
        'moneyInput.error.maximum': 'Amount cannot exceed {amount}.',
        'personalFinance.calendar.title': 'Financial calendar',
        'personalFinance.calendar.subtitle':
            'Real financial events in personal workspace “{workspace}”',
        'personalFinance.calendar.month.title': 'Monthly schedule',
        'personalFinance.calendar.month.description':
            'A calendar of transactions, savings-goal deadlines, and active budget start or end dates.',
        'personalFinance.calendar.previousMonth': 'Previous month',
        'personalFinance.calendar.nextMonth': 'Next month',
        'personalFinance.calendar.dayEventCount': '{count} events',
        'personalFinance.calendar.eventsFor': 'Events for {date}',
        'personalFinance.calendar.eventsDescription':
            'Events are read from the ledger, savings goals, and active budgets.',
        'personalFinance.calendar.eventType.transaction':
            'Recorded transaction',
        'personalFinance.calendar.eventType.goal': 'Savings-goal deadline',
        'personalFinance.calendar.eventType.budget': 'Budget period',
        'personalFinance.calendar.event.transaction.income': 'Income received',
        'personalFinance.calendar.event.transaction.expense':
            'Expense recorded',
        'personalFinance.calendar.event.transaction.transfer': 'Funds transfer',
        'personalFinance.calendar.event.transaction.reversal':
            'Transaction reversal',
        'personalFinance.calendar.event.transaction.default':
            'Financial transaction',
        'personalFinance.calendar.event.goalDeadline': 'Goal deadline: {name}',
        'personalFinance.calendar.event.budgetStart': 'Budget starts: {name}',
        'personalFinance.calendar.event.budgetEnd': 'Budget ends: {name}',
        'personalFinance.calendar.empty.title':
            'No events scheduled for this day',
        'personalFinance.calendar.empty.description':
            'Browse the month by moving between calendar months.',
        'bulkAction.preview.selectedCount': 'Selected items',
        'bulkAction.selection.limitReached':
            'You have reached the {count}-item selection limit. Clear the selection to continue.',
        'bulkAction.preview.moreItems': 'and {count} more',
        'bulkAction.preview.processing': 'Processing...',
        'projects.bulk.selection': '{count} projects selected',
        'projects.bulk.total': '{count} projects on this page',
        'projects.bulk.clear': 'Clear selection',
        'projects.bulk.aria': 'Project bulk actions',
        'projects.bulk.selectAll': 'Select all projects on this page',
        'projects.bulk.selectItem': 'Select project',
        'projects.bulk.export': 'Export',
        'projects.bulk.export.title': 'Export selected projects',
        'projects.bulk.export.description':
            'Only projects you can access in this workspace are included. Financial values are included only when you have finance-view permission.',
        'projects.bulk.export.confirm': 'Create CSV file',
        'projects.bulk.export.cancel': 'Back',
        'projects.bulk.tableAria': 'Workspace projects',
        'adminIntelligence.customer.pageTitle': 'Customer 360',
        'adminIntelligence.customer.eyebrow': 'CUSTOMER 360 / VERIFIED ACCOUNT',
        'adminIntelligence.customer.description':
            'A consolidated view of the account, memberships, workspaces, subscriptions and structured product activity recorded in Lenya.',
        'adminIntelligence.customer.featureKicker': 'FEATURE ADOPTION',
        'adminIntelligence.customer.featureAdoption':
            'Feature usage for this account',
        'adminIntelligence.customer.analyticsDisabled': 'Analytics disabled',
        'adminIntelligence.customer.consentRequired':
            'Experience analytics consent is not enabled for this account, so feature-usage data has not been collected.',
        'adminIntelligence.customer.featuresWithEvents': 'Features with events',
        'adminIntelligence.customer.trackedFeatures': 'Tracked features',
        'adminIntelligence.customer.unknownFeatureKeys': 'Uncatalogued keys',
        'adminIntelligence.customer.partialCoverage':
            'This report includes only structured events recorded with user consent. An unobserved feature is not proof of non-use; tracking coverage is not yet complete.',
        'adminIntelligence.customer.tableCaption':
            'Feature usage counts and timestamps for this account',
        'adminIntelligence.customer.feature': 'Feature',
        'adminIntelligence.customer.section': 'Module',
        'adminIntelligence.customer.usageCount': 'Uses',
        'adminIntelligence.customer.firstUse': 'First use',
        'adminIntelligence.customer.lastUse': 'Last use',
        'adminIntelligence.customer.dataStatus': 'Data status',
        'adminIntelligence.customer.usageRecorded': 'Usage recorded',
        'adminIntelligence.customer.noFeatureEvent': 'No event recorded',
        'adminIntelligence.customer.unregisteredFeatures':
            'Recorded keys outside the catalog',
        'adminIntelligence.customer.notAvailable': '—',
        'adminIntelligence.customer.recordedUses': '{count} recorded uses',
        'adminIntelligence.customer.unknownFeatureSummary':
            '{count} uses · First: {first} · Last: {last}',
        'adminIntelligence.customer.platformAdmin': 'Platform administrator',
        'adminIntelligence.customer.account': 'User account',
        'adminIntelligence.customer.memberSince': 'Member since {date}',
        'adminIntelligence.customer.reportDate': 'Report {date}',
        'adminIntelligence.customer.backToCustomers': 'Back to customer list',
        'adminIntelligence.customer.emailNotSet': 'Email not provided',
        'adminIntelligence.customer.metric.organizationMembership':
            'Organization memberships',
        'adminIntelligence.customer.metric.organizationMembershipNote':
            'Tenants with active membership',
        'adminIntelligence.customer.metric.workspaces': 'Workspaces',
        'adminIntelligence.customer.metric.workspacesNote':
            'Accessible, non-archived workspaces',
        'adminIntelligence.customer.metric.activeBranches': 'Active branches',
        'adminIntelligence.customer.metric.activeBranchesNote':
            'Across accessible workspaces',
        'adminIntelligence.customer.metric.trackedInteractions':
            'Recorded interactions',
        'adminIntelligence.customer.metric.trackedInteractionsNote':
            'Structured events only',
        'adminIntelligence.customer.tenantKicker': 'TENANT & SUBSCRIPTION',
        'adminIntelligence.customer.connectedOrganizations':
            'Connected organizations and subscriptions',
        'adminIntelligence.customer.noActiveOrganization':
            'No active organization membership is recorded for this account.',
        'adminIntelligence.customer.rolePrefix': 'Role:',
        'adminIntelligence.customer.subscriptionNotRecorded':
            'No subscription recorded',
        'adminIntelligence.customer.planPrefix': 'Plan:',
        'adminIntelligence.customer.notDefined': 'Not defined',
        'adminIntelligence.customer.startsAt': 'Starts: {date}',
        'adminIntelligence.customer.endsAt': 'Ends: {date}',
        'adminIntelligence.customer.renewalStopped':
            'The next renewal is scheduled to stop',
        'adminIntelligence.customer.activityKicker': 'ACCOUNT ACTIVITY',
        'adminIntelligence.customer.latestActivity': 'Latest recorded activity',
        'adminIntelligence.customer.noEvents': 'No events',
        'adminIntelligence.customer.noProductEvents':
            'No product events have been recorded for this account yet.',
        'adminIntelligence.customer.noModule': 'No module',
        'adminIntelligence.customer.workspaceKicker': 'WORKSPACE PROFILE',
        'adminIntelligence.customer.workspaceProfile':
            'Workspaces, business profiles and module entitlements',
        'adminIntelligence.customer.workspaceCount': '{count} workspaces',
        'adminIntelligence.customer.noActiveWorkspaces':
            'No active workspace with valid membership was found for this account.',
        'adminIntelligence.customer.personalWorkspace': 'Personal workspace',
        'adminIntelligence.customer.businessWorkspace': 'Business workspace',
        'adminIntelligence.customer.profilePrefix': 'Profile:',
        'adminIntelligence.customer.organizationRolePrefix':
            'Organization role:',
        'adminIntelligence.customer.activeBranchesPrefix': 'Active branches:',
        'adminIntelligence.customer.baseProfileModules': 'Base profile modules',
        'adminIntelligence.customer.noStandardProfile':
            'No standard profile is recorded for this workspace.',
        'adminIntelligence.customer.licensedModules':
            'Modules allowed by the plan',
        'adminIntelligence.customer.licensedModulesMissing':
            'No module entitlement list is recorded for the connected plan; activation is not inferred.',
        'adminIntelligence.customer.privacyNote':
            'This administrative view uses only permitted membership and event data. Flame conversation text, passwords, payment details and employees’ private records are not displayed.',
        'adminIntelligence.customer.role.owner': 'Owner',
        'adminIntelligence.customer.role.admin': 'Administrator',
        'adminIntelligence.customer.role.manager': 'Workspace manager',
        'adminIntelligence.customer.role.member': 'Member',
        'adminIntelligence.customer.role.employee': 'Employee',
        'adminIntelligence.customer.subscription.active': 'Active',
        'adminIntelligence.customer.subscription.canceled': 'Canceled',
        'adminIntelligence.customer.subscription.expired': 'Expired',
        'adminIntelligence.customer.subscription.past_due': 'Past due',
        'adminIntelligence.customer.subscription.suspended': 'Suspended',
        'adminIntelligence.customer.event.user.registered':
            'Account registered',
        'adminIntelligence.customer.event.workspace.created':
            'Workspace created',
        'adminIntelligence.customer.event.module.viewed': 'Module viewed',
        'adminIntelligence.customer.event.feature.used': 'Feature used',
        'adminIntelligence.customer.module.auth': 'Authentication',
        'adminIntelligence.customer.module.dashboard': 'Dashboard',
        'adminIntelligence.customer.module.subscriptions': 'Subscriptions',
        'adminIntelligence.customer.module.growth': 'Growth',
        'adminIntelligence.customer.module.personal-finance':
            'Personal finance',
        'adminIntelligence.customer.module.workspace': 'Workspace',
        'adminIntelligence.customer.module.projects': 'Projects',
        'adminIntelligence.customer.module.store': 'Store',
        'adminIntelligence.customer.module.operations': 'Operations',
        'adminIntelligence.customer.module.manufacturing': 'Manufacturing',
        'adminIntelligence.customer.module.restaurant': 'Restaurant',
        'adminIntelligence.customer.module.hospitality': 'Hospitality',
        'adminIntelligence.customer.module.gaming': 'Gaming',
        'adminIntelligence.customer.module.payroll': 'Payroll',
        'adminIntelligence.customer.module.reports': 'Reports',
        'adminIntelligence.customer.module.settings': 'Settings',
        'adminIntelligence.customer.module.members': 'Members',
        'adminIntelligence.customer.module.integrations': 'Integrations',
        'adminIntelligence.customer.module.finance': 'Finance',
        'adminIntelligence.customer.module.branches': 'Branches',
        'adminIntelligence.customer.module.inventory': 'Inventory',
        'adminIntelligence.customer.module.rental': 'Rental',
        'adminIntelligence.customer.module.industry_workflows':
            'Industry workflows',
        'adminIntelligence.customer.feature.workspace.personal.provision':
            'Set up personal workspace',
        'adminIntelligence.customer.feature.workspace.business.create':
            'Create business workspace',
        'adminIntelligence.customer.feature.workspace.branch.create':
            'Create branch',
        'adminIntelligence.customer.feature.workspace.member.add':
            'Invite workspace member',
        'adminIntelligence.customer.feature.workspace.member.update':
            'Manage member role and status',
        'adminIntelligence.customer.feature.workspace.member.remove':
            'Remove member access',
        'adminIntelligence.customer.feature.workspace.role.create':
            'Create custom role',
        'adminIntelligence.customer.feature.financial.account.create':
            'Create financial account',
        'adminIntelligence.customer.feature.financial.category.create':
            'Create personal finance category',
        'adminIntelligence.customer.feature.workspace.financial-category.create':
            'Create workspace finance category',
        'adminIntelligence.customer.feature.workspace.cost-center.create':
            'Create cost center',
        'adminIntelligence.customer.feature.workspace.ledger.transaction.record':
            'Record workspace ledger transaction',
        'adminIntelligence.customer.feature.financial.budget.create':
            'Create budget',
        'adminIntelligence.customer.feature.financial.transaction.record':
            'Record personal finance transaction',
        'adminIntelligence.customer.feature.personal-finance.saving-goal.create':
            'Create savings goal',
        'adminIntelligence.customer.feature.gaming.payment.receive':
            'Record gaming session payment',
        'adminIntelligence.customer.feature.projects.project.create':
            'Create contracting project',
        'adminIntelligence.customer.feature.projects.contract_revision.approve':
            'Approve contract revision',
        'adminIntelligence.customer.feature.projects.progress_report.approve':
            'Approve progress report',
        'adminIntelligence.customer.feature.projects.progress_report.reject':
            'Return progress report for revision',
        'adminIntelligence.customer.feature.projects.valuation.approve':
            'Approve project valuation',
        'adminIntelligence.customer.feature.projects.stage_weights.approve':
            'Approve project stage weights',
        'adminIntelligence.customer.feature.experience.contextual_help.view':
            'View contextual help',
        'adminIntelligence.customer.feature.experience.contextual_help.dismiss':
            'Dismiss or complete contextual help',
        'adminIntelligence.customer.feature.experience.onboarding.step.complete':
            'Complete onboarding step',
        'adminIntelligence.customer.feature.experience.onboarding.step.skip':
            'Skip onboarding step',
        'adminIntelligence.customer.feature.experience.feature_discovery.view':
            'View Feature Discovery Hub',
        'adminIntelligence.customer.feature.experience.feature_discovery.pin':
            'Pin feature from Discovery Hub',
        'adminIntelligence.customer.feature.experience.feature_discovery.unpin':
            'Unpin feature from Discovery Hub',
        'adminIntelligence.customer.feature.dashboard.layout.save':
            'Save dashboard layout',
        'adminIntelligence.customer.feature.store.purchase.payment.record':
            'Record store purchase payment',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.record':
            'Record cheque settlement in ledger',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.allocate':
            'Allocate cheque settlement across documents',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.reverse':
            'Reverse cheque settlement entry',
        'adminIntelligence.customer.feature.workspace.cheque.status.transition':
            'Change cheque status',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.create':
            'Create cheque due-date reminder',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.complete':
            'Complete cheque reminder',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.cancel':
            'Cancel cheque reminder',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.read':
            'Read cheque reminder notification',
        'adminIntelligence.customer.feature.workspace.cheque.holder.transfer':
            'Transfer cheque holder and record endorsement',
        'adminIntelligence.customer.feature.workspace.cheque.calendar.override.disable':
            'Disable cheque calendar exception',
        'adminIntelligence.customer.feature.workspace.financial_receivable.payment.receive':
            'Record receivables payment',
        'adminIntelligence.customer.feature.workspace.financial_payable.post':
            'Post accounts payable entry to ledger',
        'adminIntelligence.customer.feature.workspace.financial_payable.payment.record':
            'Record debt payment',
        'adminIntelligence.customer.feature.operations.inventory.adjustment':
            'Record inventory adjustment',
        'adminIntelligence.customer.feature.operations.inventory.transfer':
            'Transfer inventory between warehouses',
        'adminIntelligence.customer.feature.operations.inventory.stocktake':
            'Record stocktake',
        'adminIntelligence.customer.feature.operations.purchase.receive':
            'Receive purchase shipment',
        'adminIntelligence.customer.feature.operations.purchase.return':
            'Record purchase return',
        'adminIntelligence.customer.feature.operations.sale.return':
            'Record sales return',
        'adminIntelligence.customer.feature.operations.sale.finalize':
            'Finalize sale',
        'adminIntelligence.customer.feature.operations.pos.finalize':
            'Finalize POS sale',
        'adminIntelligence.customer.feature.operations.cash.shift.open':
            'Open cash shift',
        'adminIntelligence.customer.feature.operations.cash.shift.movement':
            'Record cash receipt or payment',
        'adminIntelligence.customer.feature.operations.cash.shift.close':
            'Close cash shift',
        'adminIntelligence.customer.feature.workspace.member.bulk_status.update':
            'Bulk update workspace member status',
        'adminIntelligence.customer.feature.workspace.invitation.bulk_revoke':
            'Bulk revoke invitations',
        'adminIntelligence.customer.feature.workspace.branch.member.bulk_status.update':
            'Bulk update branch member status',
        'adminIntelligence.customer.feature.workspace.announcement.bulk_mark_read':
            'Mark announcements as read in bulk',
        'adminIntelligence.customer.feature.workspace.announcement.mark_read':
            'Mark announcement as read',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.import':
            'Import bank statement',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.match':
            'Match bank transaction to ledger',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.cheque_match':
            'Match bank transaction to cheque',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.allocate':
            'Allocate bank transaction across multiple documents',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.ignore':
            'Remove transaction from matching queue',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.restore':
            'Restore transaction to matching queue',
        'adminIntelligence.customer.profile.commercial.retail': 'Retail',
        'adminIntelligence.customer.profile.commercial.restaurant':
            'Restaurant',
        'adminIntelligence.customer.profile.commercial.cafe': 'Cafe',
        'adminIntelligence.customer.profile.commercial.gaming_center':
            'Gaming Center',
        'adminIntelligence.customer.profile.commercial.hotel': 'Hotel',
        'adminIntelligence.customer.profile.commercial.guest_house':
            'Guest House',
        'adminIntelligence.customer.profile.commercial.rental_goods':
            'Rental Goods',
        'adminIntelligence.customer.profile.commercial.auto_service':
            'Auto Service',
        'adminIntelligence.customer.profile.commercial.sports_facility':
            'Sports Facility',
        'adminIntelligence.customer.profile.commercial.medical_practice':
            'Medical Practice',
        'adminIntelligence.customer.profile.commercial.beauty_clinic':
            'Beauty Clinic',
        'adminIntelligence.customer.profile.commercial.insurance_agency':
            'Insurance Agency',
        'adminIntelligence.customer.profile.commercial.distribution':
            'Distribution',
        'adminIntelligence.customer.profile.commercial.property_agency':
            'Real Estate Agency',
        'adminIntelligence.customer.profile.commercial.hair_salon':
            'Hair Salon',
        'adminIntelligence.customer.profile.commercial.car_wash': 'Car Wash',
        'adminIntelligence.customer.profile.commercial.after_sales':
            'After-sales Service',
        'adminIntelligence.customer.profile.commercial.confectionery':
            'Confectionery & Nuts',
        'adminIntelligence.customer.profile.commercial.supermarket':
            'Supermarket',
        'adminIntelligence.customer.profile.commercial.iron': 'Iron Merchant',
        'adminIntelligence.customer.profile.commercial.tile_ceramic':
            'Tile & Ceramic',
        'adminIntelligence.customer.profile.commercial.glass': 'Glass Merchant',
        'adminIntelligence.customer.profile.commercial.paint_tools':
            'Paint & Tools',
        'adminIntelligence.customer.profile.commercial.building_materials':
            'Building Materials',
        'adminIntelligence.customer.profile.commercial.clothing': 'Apparel',
        'adminIntelligence.customer.profile.commercial.bags_shoes':
            'Bags & Shoes',
        'adminIntelligence.customer.profile.commercial.eyewear': 'Eyewear',
        'adminIntelligence.customer.profile.commercial.textile_trade':
            'Textile Trade',
        'adminIntelligence.customer.profile.commercial.cosmetics':
            'Cosmetics & Personal Care',
        'adminIntelligence.customer.profile.commercial.auto_parts':
            'Auto Parts',
        'adminIntelligence.customer.profile.commercial.tire': 'Tire Sales',
        'adminIntelligence.customer.profile.commercial.battery':
            'Battery Sales',
        'adminIntelligence.customer.profile.commercial.computer_mobile':
            'Computer & Mobile',
        'adminIntelligence.customer.profile.commercial.home_appliances':
            'Home Appliances',
        'adminIntelligence.customer.profile.commercial.electronics':
            'Electronics',
        'adminIntelligence.customer.profile.commercial.watch': 'Watch Retail',
        'adminIntelligence.customer.profile.commercial.gold_jewelry':
            'Jewelry Retail',
        'adminIntelligence.customer.profile.industrial.bakery_grains':
            'Bakery & Grains',
        'adminIntelligence.customer.profile.industrial.recycling': 'Recycling',
        'adminIntelligence.customer.profile.industrial.wood_mdf': 'Wood & MDF',
        'adminIntelligence.customer.profile.industrial.stone_processing':
            'Stone Processing',
        'adminIntelligence.customer.profile.commercial.currency_exchange':
            'Currency Exchange Services',
        'adminIntelligence.customer.profile.commercial.other_services':
            'Other Service Businesses',
        'adminIntelligence.customer.profile.industrial.other_manufacturing':
            'Other Manufacturing',
        'adminIntelligence.customer.profile.commercial.stationery':
            'Stationery & Educational Supplies',
        'adminIntelligence.customer.profile.commercial.bedding':
            'Bedding Retail',
        'adminIntelligence.customer.profile.commercial.carpet': 'Carpet & Rugs',
        'adminIntelligence.customer.profile.commercial.protein_foods':
            'Protein Food Retail',
        'adminIntelligence.customer.profile.commercial.safety_equipment':
            'Safety Equipment Retail',
        'adminIntelligence.customer.profile.commercial.haberdashery':
            'Haberdashery',
        'adminIntelligence.customer.profile.commercial.medical_supplies':
            'Medical & Dental Supplies',
        'adminIntelligence.customer.profile.commercial.trading_company':
            'Trading Company',
        'adminIntelligence.customer.profile.commercial.china_crystal':
            'Porcelain & Glassware',
        'adminIntelligence.customer.profile.commercial.kitchenware':
            'Kitchenware',
        'adminIntelligence.customer.profile.commercial.baby_goods':
            'Baby Goods',
        'adminIntelligence.customer.profile.commercial.sporting_goods':
            'Sporting Goods Retail',
        'adminIntelligence.customer.profile.commercial.handicrafts':
            'Handicrafts',
        'adminIntelligence.customer.profile.commercial.disposable_goods':
            'Disposable Goods',
        'adminIntelligence.customer.profile.commercial.animal_feed':
            'Animal Feed Retail',
        'adminIntelligence.customer.profile.commercial.butcher':
            'Butcher & Meat Retail',
        'adminIntelligence.customer.profile.commercial.print_copy_center':
            'Print & Copy Center',
        'adminIntelligence.customer.profile.commercial.heating_cooling':
            'Heating, Cooling & HVAC',
        'adminIntelligence.customer.profile.industrial.tannery':
            'Tannery & Leather Processing',
        'adminIntelligence.customer.profile.commercial.produce_market':
            'Fruit & Vegetable Market',
        'adminIntelligence.customer.profile.commercial.catering':
            'Catering Services',
        'adminIntelligence.customer.profile.commercial.legacy':
            'Other Commercial',
        'adminIntelligence.customer.profile.industrial.factory': 'Factory',
        'adminIntelligence.customer.profile.industrial.workshop': 'Workshop',
        'adminIntelligence.customer.profile.industrial.production_unit':
            'Production Unit',
        'adminIntelligence.customer.profile.industrial.assembly_unit':
            'Assembly Unit',
        'adminIntelligence.customer.profile.contracting.independent':
            'Independent Contractor',
        'adminIntelligence.customer.profile.contracting.company':
            'Contracting Company',
        'adminIntelligence.customer.profile.contracting.project_team':
            'Project-based Organization',
        'adminIntelligence.customer.module.project_accounting':
            'Project accounting',
        'adminIntelligence.index.title': 'Lenya Intelligence Center',
        'adminIntelligence.index.description':
            'Data-led insight into customers, product behaviour and growth opportunities—without guesswork, demo data or access to private user content.',
        'adminIntelligence.index.platformAccess':
            'Platform administration access',
        'adminIntelligence.index.updatedAt': 'Updated {date}',
        'adminIntelligence.index.navigationLabel':
            'Intelligence Center sections',
        'adminIntelligence.index.analyticsNavigation': 'Analytics navigation',
        'adminIntelligence.index.privacyNotice':
            'Only necessary structured data is stored. Flame conversation text and users’ free-form content are not included in marketing analytics.',
        'adminIntelligence.index.customerSearch':
            'Search customer name or email',
        'adminIntelligence.index.customers.cohortLabel': 'Account cohort',
        'adminIntelligence.index.customers.cohort.all': 'All active accounts',
        'adminIntelligence.index.customers.cohort.new': 'New accounts in range',
        'adminIntelligence.index.customers.cohort.active':
            'Users with consented events in range',
        'adminIntelligence.index.customers.cohort.consented':
            'Accounts with analytics consent',
        'adminIntelligence.index.customers.cohortCounts.all':
            'All active accounts',
        'adminIntelligence.index.customers.cohortCounts.new': 'New accounts',
        'adminIntelligence.index.customers.cohortCounts.newNote':
            'Created in the selected date range',
        'adminIntelligence.index.customers.cohortCounts.active': 'Active users',
        'adminIntelligence.index.customers.cohortCounts.activeNote':
            'Consented events in the selected range',
        'adminIntelligence.index.customers.cohortCounts.consented':
            'Analytics consent',
        'adminIntelligence.index.customers.cohortCounts.consentedNote':
            'Current account consent setting',
        'adminIntelligence.index.customers.cohortNote':
            'Cohorts overlap. Activity uses only consented events in the selected date range; no observed event is not evidence of non-use.',
        'adminIntelligence.index.customers.plan': 'Plan',
        'adminIntelligence.index.customers.plan.personal': 'Personal',
        'adminIntelligence.index.customers.plan.business': 'Business (legacy)',
        'adminIntelligence.index.customers.plan.growth': 'Growth (legacy)',
        'adminIntelligence.index.customers.plan.start': 'Start',
        'adminIntelligence.index.customers.plan.growth_3':
            'Growth (3 workspaces)',
        'adminIntelligence.index.customers.plan.professional': 'Professional',
        'adminIntelligence.index.customers.plan.enterprise': 'Enterprise',
        'adminIntelligence.index.customers.planBreakdownTitle':
            'Active subscriptions by plan',
        'adminIntelligence.index.customers.planCountLabel': 'accounts',
        'adminIntelligence.index.customers.workspaceProfileBreakdownTitle':
            'Business workspaces by profile',
        'adminIntelligence.index.customers.workspaceCountLabel': 'workspaces',
        'adminIntelligence.index.customers.consentingMemberLabel':
            'consenting members',
        'adminIntelligence.index.customers.noPlanData':
            'No active subscriptions were found by the report end date.',
        'adminIntelligence.index.customers.noWorkspaceProfileData':
            'No business workspace with an active consenting member was found.',
        'adminIntelligence.index.customers.dimensionMeasurementNote':
            'Plans are counted when their subscription is active at the report end date. Profiles include only non-archived business workspaces with at least one active member who consented to analytics; these are current-state aggregates, not activity events in the selected window.',
        'adminIntelligence.index.customers.cohortTrendTitle':
            'Daily sign-ups and activity',
        'adminIntelligence.index.customers.eventsInRange': 'Events in range',
        'adminIntelligence.index.fromDate': 'From date',
        'adminIntelligence.index.toDate': 'To date',
        'adminIntelligence.index.applyFilters': 'Apply filters',
        'adminIntelligence.index.downloadCsv': 'Download CSV export',
        'adminIntelligence.index.csvPrivacy':
            'The export contains aggregated, non-identifying metrics only.',
        'adminIntelligence.index.section.overview': 'Overview',
        'adminIntelligence.index.section.customers': 'Customer insights',
        'adminIntelligence.index.section.behavior': 'User behaviour',
        'adminIntelligence.index.section.needs': 'Needs discovery',
        'adminIntelligence.index.section.products': 'Product performance',
        'adminIntelligence.index.section.growth': 'Sales and growth',
        'adminIntelligence.index.section.flame': 'Flame intelligence',
        'adminIntelligence.index.section.health': 'Customer health',
        'adminIntelligence.index.section.opportunities': 'Growth opportunities',
        'adminIntelligence.index.section.personalization': 'Personalization',
        'adminIntelligence.index.section.feedback': 'Feedback',
        'adminIntelligence.index.section.trends': 'Trends',
        'adminIntelligence.index.section.experiments': 'Experiments',
        'adminIntelligence.index.section.privacy': 'Privacy',
        'adminIntelligence.index.section.reports': 'Reports',
        'adminIntelligence.index.status.available': 'Data recorded',
        'adminIntelligence.index.status.insufficient': 'Insufficient data',
        'adminIntelligence.index.empty.noSyntheticData':
            'Sample or estimated values are never shown as real data.',
        'adminIntelligence.index.overview.noEvents':
            'No events have been recorded in the selected range yet.',
        'adminIntelligence.index.overview.trendAria':
            'Number of events recorded on each day in the selected range',
        'adminIntelligence.index.overview.noModuleData':
            'There is not enough data to compare modules.',
        'adminIntelligence.index.overview.views': 'views',
        'adminIntelligence.index.overview.users': 'users',
        'adminIntelligence.index.overview.registeredUsers': 'Registered users',
        'adminIntelligence.index.overview.registeredUsersNote':
            'Active accounts in the system',
        'adminIntelligence.index.overview.activeWorkspaces':
            'Active workspaces',
        'adminIntelligence.index.overview.activeWorkspacesNote':
            'Non-archived workspaces',
        'adminIntelligence.index.overview.organizations': 'Organizations',
        'adminIntelligence.index.overview.organizationsNote':
            'Registered tenants',
        'adminIntelligence.index.overview.behaviorEvents': 'Behaviour events',
        'adminIntelligence.index.overview.selectedRange': 'In selected range',
        'adminIntelligence.index.overview.subscriptions': 'Subscriptions',
        'adminIntelligence.index.overview.subscriptionsNote':
            'Existing subscription records',
        'adminIntelligence.index.overview.activityTrend':
            'Recorded activity trend',
        'adminIntelligence.index.overview.activeUsersCaption':
            'active users in recorded data',
        'adminIntelligence.index.overview.topModules': 'Most-viewed modules',
        'adminIntelligence.index.overview.latestEvents':
            'Latest recorded events',
        'adminIntelligence.index.overview.noModule': 'No module',
        'adminIntelligence.index.overview.subscriptionHealth':
            'Subscription status',
        'adminIntelligence.index.overview.noSubscriptionData':
            'No subscription status data is available.',
        'adminIntelligence.index.customers.totalUsers': 'Total users',
        'adminIntelligence.index.customers.totalUsersNote':
            'From the main users table',
        'adminIntelligence.index.customers.usersWithEvents':
            'Users with events',
        'adminIntelligence.index.customers.usersWithEventsNote':
            'Based only on recorded events',
        'adminIntelligence.index.customers.accountWorkspaceView':
            'Accounts and workspaces',
        'adminIntelligence.index.customers.maxResults': 'Up to 50 results',
        'adminIntelligence.index.customers.noSearchResults':
            'No customers match your search.',
        'adminIntelligence.index.customers.customer': 'Customer',
        'adminIntelligence.index.customers.workspaces': 'Workspaces',
        'adminIntelligence.index.customers.organizations': 'Organizations',
        'adminIntelligence.index.customers.events': 'Events',
        'adminIntelligence.index.customers.lastActivity': 'Last activity',
        'adminIntelligence.index.customers.emailNotSet': 'Email not provided',
        'adminIntelligence.index.customers.openCustomerProfile':
            'Open customer profile',
        'adminIntelligence.index.customers.insufficientActivity':
            'Account and membership data is available, but not enough events have been recorded to analyse each customer’s engagement.',
        'adminIntelligence.index.event.page_view': 'Page viewed',
        'adminIntelligence.index.event.cta_click': 'Call-to-action clicked',
        'adminIntelligence.index.event.lead_submit': 'Lead submitted',
        'adminIntelligence.index.event.demo_request': 'Demo requested',
        'adminIntelligence.index.event.trial_activation': 'Trial activated',
        'adminIntelligence.index.event.purchase': 'Purchase',
        'adminIntelligence.index.event.module.viewed': 'Module viewed',
        'adminIntelligence.index.event.feature.used': 'Feature used',
        'adminIntelligence.index.event.workflow.started': 'Workflow started',
        'adminIntelligence.index.event.workflow.completed':
            'Workflow completed',
        'adminIntelligence.index.event.workflow.failed': 'Workflow failed',
        'adminIntelligence.index.event.plan.comparison.viewed':
            'Plan comparison viewed',
        'adminIntelligence.index.event.checkout.started': 'Checkout started',
        'adminIntelligence.index.event.subscription.activated':
            'Subscription activated',
        'adminIntelligence.index.event.subscription.upgraded':
            'Subscription upgraded',
        'adminIntelligence.index.event.subscription.cancelled':
            'Subscription cancelled',
        'adminIntelligence.index.event.flame.action.completed':
            'Flame action completed',
        'adminIntelligence.index.event.search.no_results':
            'Search returned no results',
        'adminIntelligence.index.event.support.requested': 'Support requested',

        'accountDeletion.review.title': 'Account deletion review',
        'accountDeletion.review.status.label': 'Status',
        'accountDeletion.review.description':
            'If the account has Tenant, Workspace, or Branch membership or ownership history, physical deletion remains blocked until shared records are reviewed. A request starts a manual review; it does not delete the account.',
        'accountDeletion.review.status.pending': 'Pending review',
        'accountDeletion.review.status.in_review': 'Under review',
        'accountDeletion.review.status.approved':
            'Approved for manual processing',
        'accountDeletion.review.requestedAt': 'Requested',
        'accountDeletion.review.cancel': 'Cancel review request',
        'accountDeletion.review.submit': 'Request a review',
        'accountDeletion.review.submitting': 'Submitting request...',
        'workspace.rbac.title': 'Custom roles',
        'workspace.rbac.description':
            'Choose only the access each role needs. Workspace ownership, member administration and subscription control cannot be delegated to custom roles.',
        'workspace.rbac.permissionsTitle': 'Workspace-specific permissions',
        'workspace.rbac.permissionsDescription':
            'These permissions are selectable only in this Workspace and may be granted to custom roles. A real operation is protected only when its server-side authorization also checks the same permission key.',
        'workspace.rbac.definitionCodeLabel': 'Permission code',
        'workspace.rbac.definitionNameLabel': 'Permission name',
        'workspace.rbac.definitionDescriptionLabel': 'Description',
        'workspace.rbac.definitionCreate': 'Create custom permission',
        'workspace.rbac.definitionCreating': 'Saving...',
        'workspace.rbac.definitionDelete': 'Delete definition',
        'workspace.rbac.definitionDeleteTitle': 'Delete custom permission',
        'workspace.rbac.definitionDeleteDescription':
            'Delete the permission definition “{name}”? It can only be removed when no custom role uses it.',
        'workspace.rbac.definitionCreated':
            'Custom permission definition created.',
        'workspace.rbac.definitionDeleted':
            'Permission definition “{name}” deleted.',
        'workspace.rbac.definitionDeleteFailed':
            'Could not delete the definition. A custom role may still use this permission.',
        'workspace.rbac.roleNameLabel': 'Role name',
        'workspace.rbac.roleCreate': 'Create custom role',
        'workspace.rbac.roleCreating': 'Saving...',
        'workspace.rbac.roleUpdate': 'Save role changes',
        'workspace.rbac.roleCancel': 'Cancel editing',
        'workspace.rbac.roleEdit': 'Edit',
        'workspace.rbac.roleCopy': 'Copy',
        'workspace.rbac.roleDelete': 'Delete role',
        'workspace.rbac.rolePermissionsCount': '{count} active permissions',
        'workspace.rbac.roleEmpty': 'No custom roles have been defined yet.',
        'workspace.rbac.roleCopySuffix': 'copy',
        'workspace.rbac.roleCopyTitle': 'Copy custom role',
        'workspace.rbac.roleCopyDescription':
            'Choose a new name for an independent copy of “{name}”. Members and invitations assigned to the original role are not copied.',
        'workspace.rbac.roleCopyName': 'New role name',
        'workspace.rbac.roleCopySubmit': 'Create copy',
        'workspace.rbac.roleCopied':
            'An independent copy of “{name}” was created.',
        'workspace.rbac.roleCopyFailed':
            'Could not copy the role. Check its name and permissions.',
        'workspace.rbac.roleDeleteTitle': 'Delete custom role',
        'workspace.rbac.roleDeleteDescription':
            'Delete the role “{name}”? A role cannot be deleted while members or invitations still use it.',
        'workspace.rbac.roleDeleted': 'Role “{name}” deleted.',
        'workspace.rbac.roleDeleteFailed':
            'Could not delete the role. A member or invitation may still use it.',
        'workspace.rbac.confirmCancel': 'Cancel',
        'workspace.rbac.role.owner': 'Owner',
        'workspace.rbac.role.admin': 'Administrator',
        'workspace.rbac.role.manager': 'Manager',
        'workspace.rbac.role.member': 'Member',
        'workspace.rbac.role.custom': 'Custom role',
        'workspace.rbac.group.workspace': 'Workspace',
        'workspace.rbac.group.members': 'Members',
        'workspace.rbac.group.branches': 'Branches',
        'workspace.rbac.group.finance': 'Finance',
        'workspace.rbac.group.payroll': 'Payroll',
        'workspace.rbac.group.tax_invoices': 'Electronic tax invoices',
        'workspace.rbac.group.cheques': 'Cheques and banking',
        'workspace.rbac.group.operations': 'Operations and inventory',
        'workspace.rbac.group.procurement': 'Procurement',
        'workspace.rbac.group.manufacturing': 'Manufacturing',
        'workspace.rbac.group.projects': 'Projects and contracting',
        'workspace.rbac.group.restaurant': 'Restaurant',
        'workspace.rbac.group.gaming': 'Gaming',
        'workspace.rbac.group.store': 'Store',
        'workspace.rbac.group.hospitality': 'Hospitality',
        'workspace.rbac.group.industry_workflows': 'Industry workflows',
        'workspace.rbac.group.rental': 'Rental',
        'workspace.rbac.group.reports': 'Reports',
        'workspace.rbac.group.workspace_custom':
            'Workspace-specific permissions',

        // Built-in Workspace permission labels.
        'workspace.rbac.permission.workspace.view': 'View Workspace',
        'workspace.rbac.permission.members.view':
            'View members and invitations',
        'workspace.rbac.permission.branches.view': 'View branches',
        'workspace.rbac.permission.branches.manage': 'Manage branches',
        'workspace.rbac.permission.finance.view': 'View financial information',
        'workspace.rbac.permission.finance.manage':
            'Record and manage financial operations',
        'workspace.rbac.permission.payroll.view':
            'View employee profiles and contracts',
        'workspace.rbac.permission.payroll.compensation.view':
            'View salary amounts, deductions and payslips',
        'workspace.rbac.permission.payroll.manage':
            'Manage employees, contracts and payroll',
        'workspace.rbac.permission.tax_invoices.view': 'View tax invoices',
        'workspace.rbac.permission.tax_invoices.manage':
            'Manage and submit tax invoices',
        'workspace.rbac.permission.cheques.view':
            'View cheques and cheque books',
        'workspace.rbac.permission.cheques.manage':
            'Manage cheques and their status',
        'workspace.rbac.permission.operations.view':
            'View operations and inventory',
        'workspace.rbac.permission.operations.manage':
            'Manage operations and inventory',
        'workspace.rbac.permission.procurement.view': 'View purchase requests',
        'workspace.rbac.permission.procurement.request':
            'Create and track purchase requests',
        'workspace.rbac.permission.procurement.approve':
            'Approve or return purchase requests',
        'workspace.rbac.permission.procurement.evaluate':
            'Record and evaluate supplier offers',
        'workspace.rbac.permission.procurement.manage':
            'Manage procurement policy and workflow',
        'workspace.rbac.permission.manufacturing.view':
            'View production and orders',
        'workspace.rbac.permission.manufacturing.manage':
            'Manage recipes and production',
        'workspace.rbac.permission.projects.view':
            'View projects and contracts',
        'workspace.rbac.permission.projects.manage':
            'Manage projects and contracts',
        'workspace.rbac.permission.restaurant.view':
            'View restaurant information',
        'workspace.rbac.permission.restaurant.manage':
            'Manage restaurant operations',
        'workspace.rbac.permission.gaming.view': 'View gaming center',
        'workspace.rbac.permission.gaming.manage':
            'Manage daily gaming operations',
        'workspace.rbac.permission.gaming.configuration.manage':
            'Manage rates, packages and gaming settings',
        'workspace.rbac.permission.gaming.payments.receive':
            'Receive and record session invoice payments',
        'workspace.rbac.permission.store.view': 'View store operations',
        'workspace.rbac.permission.store.manage': 'Manage store operations',
        'workspace.rbac.permission.hospitality.view':
            'View rooms and reception',
        'workspace.rbac.permission.hospitality.manage':
            'Manage rooms, reservations and check-in',
        'workspace.rbac.permission.industry_workflows.view':
            'View industry-specific workflows',
        'workspace.rbac.permission.industry_workflows.manage':
            'Create and manage industry workflows',
        'workspace.rbac.permission.rental.view':
            'View assets, reservations and rental contracts',
        'workspace.rbac.permission.rental.manage':
            'Manage assets, bookings, handover and returns',
        'workspace.rbac.permission.reports.view': 'View reports',
    },
    zh: {
        'pwa.offline.message':
            '当前设备似乎处于离线状态。显示的信息可能不是最新内容；需要服务器的操作将在重新连接后恢复。',
        'pwa.update.available': 'Lenya 新版本已就绪。',
        'pwa.update.action': '更新',
        'pwa.update.activated': '新版本已启用。',
        'pwa.update.reload': '重新加载',
        'pwa.install.description': '在此设备上安装 Lenya。',
        'pwa.install.action': '安装应用',
        'pwa.install.guideAction': '安装指南',
        'pwa.install.guide.label': '在 iPhone 和 iPad 上安装 Lenya',
        'pwa.install.guide.instruction':
            '在 Safari 中打开“分享”，然后选择“添加到主屏幕”。添加前请确认 Lenya 的名称和图标。',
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
        'appearance.densityTitle': '仪表盘密度',
        'appearance.densityDescription': '为此账户调整仪表盘卡片和区块的间距。',
        'appearance.densityLabel': '选择仪表盘密度',
        'appearance.densityComfortable': '舒适',
        'appearance.densityComfortableDescription':
            '更宽松的间距，让布局更清晰。',
        'appearance.densityCompact': '紧凑',
        'appearance.densityCompactDescription':
            '减少间距，不隐藏内容，也不缩小文字或控件。',
        'appearance.densitySaved': '仪表盘密度已保存到账户。',
        'appearance.densityFailed': '无法保存密度设置，请重试。',
        'workspace.settings.page.title': '设置 · {name}',
        'workspace.settings.backToDashboard': '返回仪表盘',
        'workspace.settings.heading': '工作区设置',
        'workspace.settings.description':
            '管理工作区的显示信息。重命名不会更改内部标识，也不会影响其与组织及财务记录的关联。',
        'workspace.settings.rename.title': '重命名工作区',
        'workspace.settings.rename.description': '编辑此工作区的显示名称。',
        'workspace.settings.name.label': '工作区名称',
        'workspace.settings.name.help': '工作区内部地址会自动更新并保持唯一。',
        'workspace.settings.slug.label': '可读标识',
        'workspace.settings.slug.help': '可读标识由系统管理，不能直接修改。',
        'workspace.settings.cancel': '取消',
        'workspace.settings.save': '保存更改',
        'workspace.settings.saving': '正在保存…',
        'workspace.settings.archive.title': '归档工作区',
        'workspace.settings.archive.description':
            '归档后将停止在此工作区中新建或修改记录。财务数据、组织信息、分支和历史记录会保留。配额允许时，所有者可以恢复工作区。',
        'workspace.settings.archive.action': '归档工作区',
        'workspace.settings.archive.loading': '正在归档…',
        'workspace.settings.archive.dialog.title': '归档此工作区？',
        'workspace.settings.archive.dialog.description':
            '“{name}”中的新记录和修改将停止，但财务数据、组织信息、分支和历史记录不会被删除。配额允许时，所有者可以恢复工作区。',
        'workspace.settings.archive.confirm': '确认归档',
        'workspace.settings.copyLink': '复制工作区链接',
        'workspace.settings.linkCopied': '工作区链接已复制。',
        'workspace.settings.linkCopyFailed':
            '无法复制链接，请检查浏览器剪贴板权限。',
        'workspace.financialReport.page.title': '财务报告 · {name}',
        'workspace.financialReport.backToLedger': '返回总账',
        'workspace.financialReport.heading': '财务报告',
        'workspace.financialReport.description':
            '{name} — 基于总账记录的收入与支出报告',
        'workspace.financialReport.manageBudgets': '管理预算',
        'workspace.financialReport.manageFixedAssets': '管理固定资产',
        'workspace.financialReport.filters.title': '报告筛选',
        'workspace.financialReport.filters.description':
            '选择报告日期范围和分支。',
        'workspace.financialReport.filters.apply': '应用筛选',
        'workspace.financialReport.filters.applying': '正在应用…',
        'workspace.financialReport.filters.clear': '清除',
        'workspace.financialReport.date.from': '开始日期',
        'workspace.financialReport.date.to': '结束日期',
        'workspace.financialReport.branch.label': '分支',
        'workspace.financialReport.branch.all': '所有分支',
        'workspace.financialReport.exportCsv': '下载当前报告 CSV',
        'workspace.financialReport.summary.title': '按币种汇总',
        'workspace.financialReport.summary.incomeNet': '净收入',
        'workspace.financialReport.summary.expenseNet': '净支出',
        'workspace.financialReport.summary.net': '净结果',
        'workspace.financialReport.summary.empty.title': '此期间没有找到交易。',
        'workspace.financialReport.summary.empty.description':
            '请检查所选日期范围或分支。',
        'workspace.financialReport.categories.title': '分类表现',
        'workspace.financialReport.categories.empty':
            '所选筛选条件下没有财务分类记录。',
        'workspace.financialReport.item.type': '类型',
        'workspace.financialReport.item.income': '收入',
        'workspace.financialReport.item.expense': '支出',
        'workspace.financialReport.item.currency': '币种',
        'workspace.financialReport.item.netAmount': '净额',
        'workspace.financialReport.table.category': '分类',
        'workspace.financialReport.note':
            '金额根据总账计算。冲销记录会从分类总额和收入/支出汇总中扣除；不同币种分别显示。',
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
        'workspace.directory.pageTitle': "工作空间",
        'workspace.directory.brand': "Lenya 工作空间",
        'workspace.directory.heading': "您的工作空间",
        'workspace.directory.description': "这里只显示您的账户拥有有效成员资格且已确认访问权限的工作空间。",
        'workspace.directory.available': "可用工作空间",
        'workspace.directory.listLabel': "您有权访问的工作空间",
        'workspace.directory.active': "当前工作空间",
        'workspace.directory.switching': "正在切换…",
        'workspace.directory.current': "当前空间",
        'workspace.directory.switch': "切换到此空间",
        'workspace.directory.emptyTitle': "暂时没有可用的有效工作空间",
        'workspace.directory.emptyDescription': "创建工作空间或接受邀请并激活成员资格后，工作空间将显示在此处。",
        'workspace.directory.backToDashboard': "返回仪表板",
        'navigation.workspace': '工作区导航',
        'navigation.quick': '快速导航',
        'navigation.openNavigation': '打开导航',
        'navigation.collapseNavigation': '收起导航',
        'navigation.activeWorkspace': '当前工作区',
        'navigation.primary': '主导航',
        'navigation.adminClubManagement': '管理 Lenya Club',
        'navigation.adminMissionManagement': '管理任务与奖励',
        'navigation.industryPackManagement': '行业包管理',
        'navigation.brandIdentity': '品牌形象',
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
        'navigation.adminOverview': '管理概览',
        'navigation.adminGrowth': '增长与营销',
        'navigation.adminMissions': '任务与奖励',
        'navigation.adminArticles': '文章发布',
        'navigation.adminContent': '网站内容',
        'navigation.adminMedia': '媒体库',
        'navigation.adminPlans': '套餐与订阅',
        'navigation.adminLeads': '销售线索',
        'navigation.adminCampaigns': '营销活动',
        'tenant.members.title': '管理账户成员',
        'tenant.members.description':
            '管理此 Tenant 中的成员。暂停成员不会删除其工作区或分支成员历史。',
        'tenant.members.active': '已启用',
        'tenant.members.inactive': '已停用',
        'tenant.members.suspend': '暂停 Tenant 访问',
        'tenant.members.restore': '恢复 Tenant 访问',
        'tenant.members.updating': '正在更新…',
        'tenant.members.statusUpdated': '成员访问状态已更新。',
        'tenant.members.statusUpdateFailed': '无法更新成员访问状态。请检查权限和网络连接。',
        'tenant.members.disabledAccount':
            '主账户已停用。请先通过账户安全设置启用账户，再恢复 Tenant 访问。',
        'tenant.members.workspaceSummary':
            '{active} 个工作区已启用 · {inactive} 个已停用',
        'tenant.members.empty': '没有可显示的成员。',
        'tenant.members.owner': '账户所有者',
        'tenant.members.member': '账户成员',
        'navigation.adminExperiments': '实验',
        'navigation.adminDemos': '演示场景',
        'navigation.adminMarketingAssistant': '营销助手',
        'navigation.adminIndustries': '行业与类别',
        'navigation.current': '当前',
        'navigation.currentLocation': '您在这里',
        'ai.formInteractive': '交互式表单',
        'ai.selectOption': '请选择',
        'ai.requiredField': '此字段为必填项。',
        'ai.requiredFieldsSummary': '还有 {count} 个必填字段尚未完成。',
        'ai.reviewRequiredFields': '请先填写标记的字段，再请求预览。',
        'ai.saveDraft': '保存草稿',
        'ai.preview': '检查并预览',
        'ai.savingDraft': '正在保存草稿…',
        'ai.autoSavingDraft': '正在自动保存草稿…',
        'ai.autoSavedDraft': '草稿更改已自动保存。',
        'ai.unsavedDraftChanges': '有未保存的更改',
        'ai.autoSaveFailed': '自动保存失败。请使用“保存草稿”重试。',
        'ai.preparingPreview': '正在准备预览…',
        'ai.previewReceived': '服务器已返回最新预览，请检查。',
        'ai.draftSaved': '草稿已保存，尚未执行任何操作。',
        'ai.previewFallbackTitle': '表单操作预览',
        'ai.previewResult': '服务器预览结果',
        'ai.previewFallbackDetails':
            '服务器已返回预览，但没有更多可显示的详细信息。',
        'ai.previewStatus': '状态',
        'ai.serverMissingFields': '服务器端未完成的字段：{fields}',
        'ai.previewNotExecution': '填写表单或查看预览并不会执行操作。',
        'ai.saveFailed': '无法保存草稿。',
        'workspace.item.001.title': '仪表板',
        'workspace.item.002.title': '智能助手',
        'workspace.item.003.title': '创建企业工作区',
        'workspace.item.004.title': '套餐与功能',
        'workspace.item.005.title': '比较套餐',
        'workspace.item.006.title': '通知',
        'workspace.item.007.title': '任务与奖励',
        'workspace.item.008.title': '我的资料',
        'workspace.item.009.title': '账户安全',
        'workspace.item.010.title': '外观设置',
        'workspace.item.011.title': '财务概览',
        'workspace.item.012.title': '个人账户',
        'workspace.item.013.title': '交易记录',
        'workspace.item.014.title': '预算管理',
        'workspace.item.015.title': '储蓄目标',
        'workspace.item.016.title': '定期交易',
        'workspace.item.017.title': '财务日历',
        'workspace.item.018.title': '个人报告',
        'workspace.item.019.title': '运营中心',
        'workspace.item.020.title': '商品与服务',
        'workspace.item.021.title': '库存',
        'workspace.item.022.title': '销售',
        'workspace.item.023.title': '采购',
        'workspace.item.024.title': '快速销售',
        'workspace.item.025.title': '往来单位',
        'workspace.item.026.title': '收银台',
        'workspace.item.027.title': 'API 令牌',
        'workspace.item.028.title': 'Webhook',
        'workspace.item.029.title': '数据交换',
        'workspace.item.030.title': '短信服务',
        'workspace.item.031.title': '店铺概览',
        'workspace.item.032.title': '商品',
        'workspace.item.033.title': '店铺库存',
        'workspace.item.034.title': '店铺采购',
        'workspace.item.035.title': '店铺销售',
        'workspace.item.036.title': '订单',
        'workspace.item.037.title': '客户',
        'workspace.item.038.title': '供应商',
        'workspace.item.039.title': '高级目录',
        'workspace.item.040.title': '采购付款',
        'workspace.item.041.title': '店铺报告',
        'workspace.item.042.title': '生产中心',
        'workspace.item.043.title': '项目',
        'workspace.item.044.title': '项目周期报告',
        'workspace.item.045.title': '财务账户',
        'workspace.item.046.title': '总账',
        'workspace.item.047.title': '组织预算',
        'workspace.item.048.title': '支票管理',
        'workspace.item.049.title': '支票到期日',
        'workspace.item.050.title': '财务提醒',
        'workspace.item.051.title': '税务发票',
        'workspace.item.052.title': '纳税人及税务档案',
        'workspace.item.053.title': '税务记录',
        'workspace.item.054.title': '应付账款',
        'workspace.item.055.title': '应收账款',
        'workspace.item.056.title': '银行对账',
        'workspace.item.057.title': '账户余额',
        'workspace.item.058.title': '财务分析',
        'workspace.item.059.title': '财务报告',
        'workspace.item.060.title': '客户俱乐部',
        'workspace.item.061.title': '薪酬中心',
        'workspace.item.062.title': '薪酬项目',
        'workspace.item.063.title': '员工考勤',
        'workspace.item.064.title': '薪酬报告',
        'workspace.item.065.title': '薪酬调整',
        'workspace.item.066.title': '合同审查',
        'workspace.item.067.title': '餐饮菜单',
        'workspace.item.068.title': '用餐区与餐桌',
        'workspace.item.069.title': '收银与账单',
        'workspace.item.070.title': '厨房队列',
        'workspace.item.071.title': '餐厅订单',
        'workspace.item.072.title': '餐桌预订',
        'workspace.item.073.title': '餐厅报告',
        'workspace.item.074.title': '游戏中心',
        'workspace.item.075.title': '游戏时段',
        'workspace.item.076.title': '游戏站点',
        'workspace.item.077.title': '费率方案',
        'workspace.item.078.title': '预订',
        'workspace.item.079.title': '等候名单',
        'workspace.item.080.title': '游戏中心报告',
        'workspace.item.081.title': '住宿中心',
        'workspace.item.082.title': '可用情况',
        'workspace.item.083.title': '房态日历',
        'workspace.item.084.title': '住宿预订',
        'workspace.item.085.title': '新建预订',
        'workspace.item.086.title': '客房',
        'workspace.item.087.title': '客房类型',
        'workspace.item.088.title': '房价',
        'workspace.item.089.title': '宾客入住',
        'workspace.item.090.title': '宾客账户与账单',
        'workspace.item.091.title': '客房清洁',
        'workspace.item.092.title': '住宿报告',
        'workspace.item.093.title': '工作区设置',
        'workspace.item.094.title': '组织资料',
        'workspace.item.095.title': '分支机构管理',
        'workspace.item.096.title': '成员与权限',
        'workspace.item.097.title': '分支成员',
        'workspace.item.098.title': '跨分支调拨',
        'workspace.item.099.title': '分支报告',
        'workspace.item.100.title': '租赁概览',
        'workspace.item.101.title': '可租赁资产',
        'workspace.item.102.title': '租赁预订',
        'workspace.item.103.title': '租赁合同',
        'featureDiscovery.navigation.title': '功能探索中心',
        'featureDiscovery.navigation.description':
            '根据角色、权限和套餐浏览此账户及当前工作空间可使用的功能。',
        'featureDiscovery.title': '功能探索中心',
        'featureDiscovery.description':
            '浏览当前工作空间可使用的工具，并直接打开所需功能。',
        'featureDiscovery.scopeLabel': '可用功能取决于账户、角色和当前套餐',
        'featureDiscovery.availableCount': '可使用 {count} 项功能',
        'featureDiscovery.visibleCount': '找到 {count} 项功能',
        'featureDiscovery.searchPlaceholder': '搜索功能、工具或模块…',
        'featureDiscovery.allGroups': '所有模块',
        'featureDiscovery.pinnedHeading': '已固定功能',
        'featureDiscovery.recentHeading': '最近打开',
        'featureDiscovery.frequentHeading': '通过导航频繁打开',
        'featureDiscovery.availableHeading': '可用功能',
        'featureDiscovery.openCount': '通过导航打开 {count} 次',
        'featureDiscovery.pin': '固定功能',
        'featureDiscovery.unpin': '取消固定',
        'featureDiscovery.pinSaved': '功能已固定。',
        'featureDiscovery.unpinSaved': '已取消固定。',
        'featureDiscovery.pinFailed': '无法保存固定设置，请重试。',
        'featureDiscovery.copyLink': '复制内部链接',
        'featureDiscovery.linkCopied': '内部链接已复制。',
        'featureDiscovery.copyFailed': '无法复制内部链接，请重试。',
        'featureDiscovery.emptyTitle': '未找到功能',
        'featureDiscovery.emptyDescription': '请更改搜索内容或所选模块。',
        'featureDiscovery.noWorkspace':
            '选择一个有权访问的活动工作空间后，将显示工作空间工具。',
        'featureDiscovery.branchSetupRequired':
            '请先设置一个活动分支，然后再打开此工具。',
        'workspace.group.01.title': '工作区',
        'workspace.group.02.title': '账户',
        'workspace.group.03.title': '个人财务',
        'workspace.group.04.title': '运营',
        'workspace.group.05.title': '集成',
        'workspace.group.06.title': '店铺',
        'workspace.group.07.title': '生产制造',
        'workspace.group.08.title': '项目',
        'workspace.group.09.title': '财务与会计',
        'workspace.group.10.title': '客户忠诚度',
        'workspace.group.11.title': '薪酬管理',
        'workspace.group.12.title': '游戏中心',
        'workspace.group.13.title': '住宿管理',
        'workspace.group.14.title': '组织管理',
        'navigation.skipToMain': '跳转到主要内容',
        'navigation.goDashboard': '前往 Lenya 仪表板',
        'navigation.commandCenter': '命令中心',
        'navigation.switchTenant': '切换账户空间；当前空间：{tenant}',
        'navigation.selectTenant': '选择账户空间',
        'navigation.commandCenterEyebrow': 'Lenya 命令中心',
        'navigation.commandCenterTitle': '所有工具，一处访问',
        'navigation.commandCenterDescription':
            '搜索工作区中已启用的功能并直接打开。仅显示当前工作区允许访问的路径。',
        'navigation.shortcutsActive': '{count} 个快捷入口',
        'navigation.searchPlaceholder': '搜索功能、栏目或操作…',
        'navigation.searchResultCount': '找到 {count} 个快捷入口',
        'navigation.globalSearchResults': '全局搜索结果',
        'navigation.globalSearchLoading': '正在搜索可访问的内容…',
        'navigation.globalSearchError': '全局搜索暂时不可用。',
        'navigation.globalSearchEmpty': '未找到匹配的可访问内容。',
        'navigation.globalSearchCount': '找到 {count} 条可访问结果',
        'navigation.globalSearchType.documentation': '指南',
        'navigation.globalSearchType.project': '项目',
        'navigation.globalSearchType.file': '项目文件',
        'navigation.globalSearchType.person': '工作区成员',
        'navigation.globalSearchType.conversation': '对话',
        'navigation.searchShortcuts': '搜索 Lenya 快捷入口',
        'navigation.emptySearchTitle': '没有找到结果',
        'navigation.emptySearchDescription': '请尝试其他关键词或缩短栏目名称。',
        'navigation.clearSearch': '清除搜索',
        'navigation.permissionScope': '访问权限由当前工作区决定。',
        'navigation.keyboardShortcut': '键盘快捷键：Ctrl / ⌘ + K',
        'navigation.pinnedShortcuts': '已固定的快捷入口',
        'navigation.recentShortcuts': '最近使用',
        'navigation.frequentShortcuts': '最常用的快捷入口',
        'navigation.pinShortcut': '固定 {title}',
        'navigation.unpinShortcut': '取消固定 {title}',
        'navigation.shortcutPinned': '已固定“{title}”。',
        'navigation.shortcutUnpinned': '已取消固定“{title}”。',
        'navigation.pinError': '无法保存快捷入口。最多可固定 12 个入口。',
        'workspace.group.cafe.title': '咖啡馆管理',
        'workspace.group.restaurant.title': '餐厅管理',
        'workspace.group.restaurant.description': '分店运营、餐桌、订单与厨房',
        'workspace.group.gaming.title': '游戏中心管理',
        'workspace.group.gaming.description': '站点、时段、费率和预订',
        'workspace.group.hospitality.title': '住宿管理',
        'workspace.group.hospitality.description': '客房、接待、预订和客房服务',
        'dashboard.title': 'Lenya 首页',
        'dashboard.breadcrumb': 'Lenya 首页',
        'dashboard.profile.kicker': '个人资料',
        'dashboard.profile.account': '我的账户',
        'dashboard.profile.subtitle': '您在 Lenya 生态系统中的个人视图',
        'dashboard.profile.email': '账户邮箱',
        'dashboard.profile.emailUnverified': '邮箱尚未验证',
        'dashboard.profile.joined': '加入时间',
        'dashboard.profile.localTime': '本地时间',
        'dashboard.profile.edit': '编辑资料',
        'dashboard.layout.title': '仪表板布局',
        'dashboard.layout.description':
            '重新排列或隐藏卡片。布局仅保存在您的账户中。',
        'dashboard.layout.done': '完成编辑',
        'dashboard.layout.customize': '自定义',
        'dashboard.layout.editorHint': '使用拖动手柄或上下按钮重新排列卡片。',
        'dashboard.layout.undo': '撤销',
        'forms.validation.required': '{field}不能为空。',
        'forms.validation.email': '请输入有效的电子邮箱地址。',
        'forms.validation.phone': '请输入有效的电话号码。',
        'forms.validation.number': '{field}必须是有效数字。',
        'forms.validation.decimal':
            '{field}最多可包含 {maxIntegerDigits} 位整数和 {decimalPlaces} 位小数。',
        'forms.validation.date': '请输入有效的{field}日期。',
        'forms.validation.minLength': '{field}至少需要 {min} 个字符。',
        'forms.validation.maxLength': '{field}不能超过 {max} 个字符。',
        'forms.validation.min': '{field}不能小于 {min}。',
        'forms.validation.max': '{field}不能大于 {max}。',
        'forms.validation.afterOrEqual': '{field}必须等于或晚于{other}。',
        'forms.validation.matches': '{field}与{other}不匹配。',
        'forms.validation.different': '{field} 必须与 {other} 不同。',
        'forms.validation.summary': '表单信息不完整或无效。请检查标记的字段。',
        'forms.field.projectTitle': '项目名称',
        'forms.field.categoryName': '类别名称',
        'forms.field.categoryType': '类别类型',
        'financialCategoryPicker.add': '添加类别',
        'financialCategoryPicker.close': '关闭',
        'financialCategoryPicker.saving': '正在保存…',
        'financialCategoryPicker.save': '保存类别',
        'financialCategoryPicker.search': '搜索类别',
        'financialCategoryPicker.searchPlaceholder': '搜索类别…',
        'financialCategoryPicker.empty': '未找到符合名称的类别。',
        'financialCategoryPicker.chooseIcon': '选择图标',
        'financialCategoryPicker.chooseColor': '选择颜色',
        'financialCategoryPicker.income': '收入类别',
        'financialCategoryPicker.expense': '支出类别',
        'financialCategoryPicker.icon.house': '家庭',
        'financialCategoryPicker.icon.utensils': '餐饮',
        'financialCategoryPicker.icon.car-front': '车辆与交通',
        'financialCategoryPicker.icon.heart-pulse': '健康与医疗',
        'financialCategoryPicker.icon.graduation-cap': '教育',
        'financialCategoryPicker.icon.gamepad-2': '娱乐与游戏',
        'financialCategoryPicker.icon.lightbulb': '公共服务与账单',
        'financialCategoryPicker.icon.shirt': '服装',
        'financialCategoryPicker.icon.smartphone': '手机',
        'financialCategoryPicker.icon.plane': '旅行',
        'financialCategoryPicker.icon.briefcase-business': '商务',
        'financialCategoryPicker.icon.gift': '礼物',
        'financialCategoryPicker.icon.wallet': '钱包',
        'financialCategoryPicker.icon.shapes': '其他',
        'financialCategoryPicker.color.teal': '蓝绿色',
        'financialCategoryPicker.color.amber': '琥珀色',
        'financialCategoryPicker.color.blue': '蓝色',
        'financialCategoryPicker.color.rose': '玫瑰红',
        'financialCategoryPicker.color.violet': '紫色',
        'financialCategoryPicker.color.cyan': '青色',
        'financialCategoryPicker.color.green': '绿色',
        'financialCategoryPicker.color.pink': '粉色',
        'financialCategoryPicker.color.slate': '石板灰',

        'branch.field.name': '分支名称',
        'branch.field.phone': '电话',
        'branch.field.email': '电子邮件',
        'branch.field.countryCode': '国家/地区代码（2 个字母）',
        'branch.field.province': '省/州',
        'branch.field.city': '城市',
        'branch.field.address': '地址',
        'branch.field.postalCode': '邮政编码',
        'branch.validation.fixErrors':
            '表单中存在错误。请检查标记的字段并重试。',
        'ledger.field.type': '交易类型',
        'ledger.field.amount': '金额',
        'ledger.field.currency': '货币',
        'ledger.field.account': '财务账户',
        'ledger.field.sourceAccount': '转出账户',
        'ledger.field.destinationAccount': '转入账户',
        'ledger.field.category': '类别',
        'ledger.field.branch': '分支',
        'ledger.field.costCenter': '成本中心',
        'ledger.field.occurredAt': '交易日期和时间',
        'ledger.field.description': '说明',
        'ledger.field.categoryName': '类别名称',
        'ledger.field.costCenterName': '成本中心名称',
        'ledger.type.income': '收入',
        'ledger.type.expense': '支出',
        'ledger.type.transfer': '转账',
        'ledger.validation.fixErrors':
            '表单信息不完整或无效。请检查标记的字段。',
        'forms.field.branch': '分支',
        'forms.field.client': '客户',
        'forms.field.contractor': '总承包商',
        'forms.field.costCenter': '成本中心',
        'forms.field.location': '项目地点',
        'forms.field.startsOn': '开始日期',
        'forms.field.endsOn': '结束日期',
        'forms.field.budget': '预算',
        'forms.field.inviteEmail': '受邀者邮箱',
        'forms.field.role': '角色',
        'forms.field.customRoleName': '角色名称',
        'forms.field.rolePermissions': '角色权限',
        'forms.field.workspaceUser': '工作区用户',
        'forms.field.branchRole': '分支角色',
        'forms.field.accountName': '账户名称',
        'forms.field.accountType': '账户类型',
        'forms.field.bankInstitution': '银行或机构名称',
        'forms.field.referenceHint': '显示标识',
        'forms.field.sharedAccount': '关联的个人账户',
        'forms.field.budgetName': '预算名称',
        'forms.field.budgetCeiling': '预算上限',
        'forms.field.periodStart': '周期开始',
        'forms.field.periodEnd': '周期结束',
        'forms.field.amount': '金额',
        'forms.field.financialAccount': '来源账户',
        'forms.field.destinationAccount': '目标账户',
        'forms.field.category': '类别',
        'forms.field.currency': '货币',
        'forms.field.occurredAt': '日期和时间',
        'forms.field.description': '说明',
        'forms.field.transactionType': '交易类型',
        'forms.validation.minItems': '{field}至少需要 {min} 项。',
        'forms.validation.maxItems': '{field}不能超过 {max} 项。',
        'forms.validation.maxItemLength':
            '{field} 中的每一项不得超过 {max} 个字符。',
        'forms.validation.uniqueItems': '{field} 中不能包含重复值。',
        'dashboard.layout.redo': '重做',
        'dashboard.layout.revert': '恢复到已保存的布局',
        'dashboard.layout.reset': '重置布局',
        'dashboard.layout.save': '保存布局',
        'dashboard.layout.saved': '仪表板布局已保存。',
        'dashboard.layout.saveError': '无法保存仪表板布局。',
        'dashboard.layout.widgetMoved': '{title} 已移动到第 {position} 位。',
        'dashboard.layout.widgetShown': '{title} 现已显示。',
        'dashboard.layout.widgetHidden': '{title} 现已隐藏。',
        'dashboard.layout.layoutReset': '布局已恢复为默认排列。',
        'dashboard.layout.moveUp': '将 {title} 上移',
        'dashboard.layout.moveDown': '将 {title} 下移',
        'dashboard.layout.widthHalf': '半宽',
        'dashboard.layout.widthFull': '全宽',
        'dashboard.layout.setHalfWidth': '半宽：{title}',
        'dashboard.layout.setFullWidth': '全宽：{title}',
        'dashboard.layout.widgetWidthChanged': '{title} 的宽度已调整为{size}。',
        'dashboard.layout.show': '显示',
        'dashboard.layout.hide': '隐藏',
        'dashboard.layout.hideWidget': '隐藏“{title}”卡片',
        'dashboard.layout.showWidget': '显示“{title}”卡片',
        'dashboard.layout.drag': '移动 {title}',
        'dashboard.layout.widget.profile': '个人资料',
        'dashboard.layout.widget.activity': '活动日历',
        'dashboard.layout.widget.onboarding': '开始使用',
        'dashboard.layout.widget.active': '最活跃的工作区',
        'dashboard.layout.widget.insights': '活动概览',
        'dashboard.layout.widget.quickAccess': '快速访问',
        'dashboard.layout.profile': '布局配置',
        'dashboard.layout.profileDefault': '默认',
        'dashboard.layout.profileName': '配置名称',
        'dashboard.layout.profileCreate': '创建配置',
        'dashboard.layout.profileDelete': '删除配置',
        'dashboard.layout.profileLimit': '最多可保存五个布局配置。',
        'dashboard.layout.profileNewName': '新布局',
        'dashboard.achievements.title': '已获得的成就',
        'dashboard.achievements.all': '所有任务',
        'dashboard.achievements.award': '查看成就：{title}',
        'dashboard.achievements.points': '{count} 积分',
        'dashboard.achievements.completed': '已完成',
        'dashboard.achievements.fallback': '此任务已成功完成。',
        'dashboard.achievements.completedAt': '完成日期：',
        'dashboard.achievements.empty':
            '您的账户尚无已验证的成就。完成 Lenya 任务后，获得的徽章会显示在这里。',
        'dashboard.active.kicker': '活动重点',
        'dashboard.active.title': '我最活跃的业务工作区',
        'dashboard.active.description':
            '根据您过去 30 天内成功完成的实际操作统计。',
        'dashboard.active.range': '最近 30 天',
        'dashboard.active.count': '有效活动',
        'dashboard.active.days': '活跃天数',
        'dashboard.active.lastActivity': '最近活动：',
        'dashboard.active.enter': '进入业务工作区',
        'dashboard.active.emptyTitle': '暂无可排名的活动',
        'dashboard.active.emptyDescription':
            '当您在可访问的业务工作区中完成有效操作后，最活跃的工作区将显示在这里。',
        'dashboard.insights.kicker': '表现概览',
        'dashboard.insights.title': '我的账户洞察',
        'dashboard.insights.period': '最近 30 天的活动',
        'dashboard.insights.workspaces.title': '可访问的工作区',
        'dashboard.insights.workspaces.caption': '您有权限访问的活跃工作区',
        'dashboard.insights.activities.title': '有效操作',
        'dashboard.insights.activities.caption': '您记录的操作',
        'dashboard.insights.days.title': '活跃天数',
        'dashboard.insights.days.caption': '包含有效活动的日期',
        'dashboard.insights.missions.title': '已完成任务',
        'dashboard.insights.missions.caption': '账户中记录的完成次数',
        'dashboard.quick.kicker': '可用工具',
        'dashboard.quick.title': '快速访问',
        'dashboard.quick.description': '快捷入口根据当前工作区的权限进行选择。',
        'dashboard.workspace.groupEmpty': '尚未创建{title}。',
        'dashboard.workspace.accountLabel': '已选账户',
        'dashboard.workspace.subscriptionLabel': '当前订阅',
        'dashboard.workspace.subscriptionSummary':
            '套餐 {plan} · 状态 {status}',
        'dashboard.workspace.subscriptionUnavailable': '订阅信息暂不可用',
        'dashboard.workspace.plans': '套餐',
        'dashboard.workspace.emptyTitle': '暂无活跃工作区',
        'dashboard.workspace.archivedDescription':
            '已归档的工作区可在单独的归档区域查看；拥有相应权限时可以恢复。',
        'dashboard.workspace.createDescription':
            '首先创建您的第一个业务工作区。组织和分支信息之后可在设置中管理。',
        'dashboard.workspace.plansDescription':
            '查看可用套餐，了解创建业务工作区的条件。',
        'dashboard.workspace.createFirst': '创建第一个业务',
        'workspace.create.field.name': '工作区名称',
        'workspace.create.field.profile': '业务类型',
        'workspace.create.field.organizationName': '组织名称',
        'workspace.create.field.legalName': '法定名称',
        'workspace.create.field.businessType': '企业类型',
        'workspace.create.field.industryType': '行业类型',
        'workspace.create.field.contractingType': '合同类型',
        'workspace.create.field.registrationNumber': '注册号',
        'workspace.create.field.taxId': '税务识别号',
        'workspace.create.field.email': '电子邮件',
        'workspace.create.field.phone': '电话',
        'workspace.create.field.website': '网站',
        'workspace.create.field.countryCode': '国家/地区代码',
        'workspace.create.field.province': '省/州',
        'workspace.create.field.city': '城市',
        'workspace.create.field.address': '地址',
        'workspace.create.field.postalCode': '邮政编码',
        'workspace.create.field.timezone': '时区',
        'workspace.create.field.currency': '货币',
        'workspace.create.field.optionalModules': '可选模块',
        'brand.field.displayName': '品牌展示名称',
        'brand.field.slogan': '品牌标语',
        'brand.field.description': '业务介绍',
        'brand.upload.required': '请选择一个徽标图片文件。',
        'brand.upload.invalidType': '仅支持 JPEG、PNG 或 WebP 图片。',
        'brand.upload.tooLarge': '徽标文件不得超过 5 MB。',
        'apiTokens.field.name': '连接名称',
        'apiTokens.field.scopes': '令牌权限',
        'apiTokens.field.expiresAt': '过期时间',
        'chequeReminders.field.cheque': '支票',
        'chequeReminders.field.remindOn': '提醒日期',
        'chequeReminders.field.note': '备注',
        'chequeReminders.status.pending': '待处理',
        'chequeReminders.status.completed': '已完成',
        'chequeReminders.status.cancelled': '已取消',
        'chequeReminders.confirm.complete':
            '确认将支票 {cheque} 的提醒标记为已完成吗？此状态为最终状态。',
        'chequeReminders.confirm.cancel':
            '确认取消支票 {cheque} 的提醒吗？其历史记录将保留。',
        'chequeReminders.action.completed':
            '支票 {cheque} 的提醒已标记为完成。',
        'chequeReminders.action.cancelled':
            '支票 {cheque} 的提醒已取消，历史记录已保留。',
        'chequeReminders.action.failed':
            '无法更改提醒状态。请检查当前状态和访问权限。',
        'chequeReminders.inbox.markRead': '标记为已读',
        'chequeReminders.inbox.readSuccess': '提醒通知已标记为已读。',
        'chequeReminders.inbox.readFailed': '无法将通知标记为已读，请重试。',
        'chequeReminders.create.submit': '创建提醒',
        'chequeReminders.create.saving': '正在保存…',
        'chequeReminders.create.success': '已创建到期提醒。',
        'chequeReminders.create.failed': '无法创建提醒。请检查表单和访问权限。',
        'chequeReminders.action.complete': '完成',
        'chequeReminders.action.cancel': '取消',
        'chequeReminders.action.saving': '正在保存…',
        'cheques.field.direction': '支票方向',
        'cheques.field.chequeBook': '支票簿',
        'cheques.field.account': '银行账户',
        'cheques.field.branch': '分支',
        'cheques.field.search': '搜索',
        'cheques.field.status': '支票状态',
        'cheques.field.perPage': '每页条数',
        'cheques.field.number': '支票号码',
        'cheques.field.bank': '银行',
        'cheques.field.party': '收款人 / 出票人',
        'cheques.field.amount': '金额',
        'cheques.field.currency': '货币',
        'cheques.field.exchangeRate': '汇率',
        'cheques.field.issueDate': '出票日期',
        'cheques.field.dueDate': '到期日',
        'cheques.field.payable': '应付款单据 ID',
        'cheques.field.receivable': '应收款单据 ID',
        'cheques.field.reference': '参考编号',
        'cheques.field.note': '备注',
        'cheques.field.firstNumber': '起始号码',
        'cheques.field.lastNumber': '结束号码',
        'cheques.field.accountReference': '非敏感标识 / 后四位',
        'cheques.field.series': '系列',
        'cheques.field.holderName': '新持有人姓名',
        'cheques.field.holderReference': '持有人标识',
        'cheques.field.transferType': '转移类型',
        'cheques.validation.numberOrder': '结束号码必须大于或等于起始号码。',
        'cheques.validation.numberFormat':
            '支票号码只能包含英文字母、数字和连字符。',
        'cheques.validation.currency': '货币代码必须恰好为三个大写英文字母。',
        'cheques.validation.accountReferenceDigits':
            '账户标识中的数字不得超过四位；请勿输入完整账号。',
        'cheques.validation.bookRange': '支票簿号段不得超过 10,000 张。',
        'cheques.validation.holderDifferent': '新持有人必须与当前持有人不同。',
        'cheques.validation.holderReferenceDigits':
            '持有人标识中的数字不得超过四位；请勿输入完整或敏感标识。',
        'cheques.validation.allocationSum': '分配总额必须与支票金额完全相等。',
        'cheques.validation.allocationUnique': '每个单据在分配中只能选择一次。',
        'cheques.direction.incoming': '收款',
        'cheques.direction.outgoing': '付款',
        'cheques.confirm.settle':
            '确认将{direction}支票 {cheque} 记入总账并完成结算吗？此操作会产生财务影响。',
        'cheques.confirm.settleAllocations':
            '确认将支票 {cheque} 分配到 {count} 份单据进行多单结算吗？分配总额必须精确为 {amount} {currency}。',
        'cheques.confirm.reverseSettlement':
            '确认通过记入冲销分录来撤销支票 {cheque} 的结算吗？此操作会产生财务影响。',
        'cheques.settlement.recorded': '支票 {cheque} 的结算已记入总账。',
        'cheques.settlement.failed': '结算失败。请检查支票状态和财务权限。',
        'cheques.settlement.allocated': '支票 {cheque} 的分配已记入总账。',
        'cheques.settlement.reversed': '支票 {cheque} 的结算冲销已记入总账。',
        'cheques.field.reversalReason': '冲销结算原因',
        'cheques.holder.transferType.endorsement': '背书',
        'cheques.holder.transferType.custody': '托管转移',
        'cheques.confirm.holderTransfer':
            '确认将支票 {cheque} 的持有人从 {from} 更改为 {to}，转移方式为 {type} 吗？此操作将记录在支票历史中。',
        'cheques.holder.transferred': '支票 {cheque} 的持有人转移已记录。',
        'cheques.holder.transferFailed':
            '未能记录持有人转移。请检查支票状态和财务权限。',
        'cheques.calendar.confirm.disableOverride':
            '确认停用 {date} 的日历例外“{label}”吗？该日期将恢复使用日历默认规则。',
        'cheques.status.registered': '已登记',
        'cheques.status.deposited': '已交银行',
        'cheques.status.issued': '已签发',
        'cheques.status.cleared': '已结清',
        'cheques.status.returned': '已退回',
        'cheques.status.voided': '已作废',
        'cheques.confirm.transition':
            '确认将支票 {cheque} 的状态从“{from}”更改为“{to}”吗？此更改将保留在历史记录中。',
        'cheques.status.updated': '支票 {cheque} 的状态已更改为“{status}”。',
        'cheques.status.updateFailed':
            '支票状态未更改。请检查当前状态和财务权限。',
        'cheques.field.printTemplate': '打印模板名称',
        'cheques.field.paperSize': '纸张大小',
        'cheques.field.headerText': '页眉文本',
        'cheques.field.footerText': '页脚文本',
        'cheques.field.workingDays': '工作日',
        'cheques.field.calendarDate': '例外日期',
        'cheques.field.calendarLabel': '例外名称',
        'cheques.field.calendarStatus': '日期状态',
        'cheques.calendar.title': '工作区工作日历',
        'cheques.calendar.description':
            '用于计算和顺延此工作区所有支票到期日的共享工作日设置。',
        'cheques.calendar.defaultPolicy':
            '配置日历之前，一周七天均视为工作日。',
        'cheques.calendar.adjustmentPolicy':
            '到期日落在非工作日时，将顺延至下一个工作日。',
        'cheques.calendar.saveWorkingDays': '保存工作日',
        'cheques.calendar.overrideTitle': '日历例外',
        'cheques.calendar.addOverride': '保存例外',
        'cheques.calendar.workingDay': '工作日',
        'cheques.calendar.holiday': '非工作日',
        'cheques.calendar.disableOverride': '停用例外',
        'cheques.calendar.noOverrides': '尚未添加日历例外。',
        'cheques.calendar.history': '日历变更记录',
        'cheques.calendar.noEvents': '尚无日历变更记录。',
        'cheques.calendar.updatedAt': '最后更新',
        'cheques.calendar.readOnly': '只有工作区财务管理员可以更改共享日历。',
        'cheques.calendar.requiresDays': '添加日期例外前，请先保存每周工作日。',
        'cheques.calendar.event.created': '已创建工作日历',
        'cheques.calendar.event.workingDaysUpdated': '已更新每周工作日',
        'cheques.calendar.event.overrideCreated': '已添加日历例外',
        'cheques.calendar.event.overrideUpdated': '已更新日历例外',
        'cheques.calendar.event.overrideReactivated': '已重新启用日历例外',
        'cheques.calendar.event.overrideDisabled': '已停用日历例外',
        'cheques.calendar.weekday.monday': '星期一',
        'cheques.calendar.weekday.tuesday': '星期二',
        'cheques.calendar.weekday.wednesday': '星期三',
        'cheques.calendar.weekday.thursday': '星期四',
        'cheques.calendar.weekday.friday': '星期五',
        'cheques.calendar.weekday.saturday': '星期六',
        'cheques.calendar.weekday.sunday': '星期日',
        'cheques.calendar.savedDays': '已保存工作日。',
        'cheques.calendar.savedOverride': '已保存日历例外。',
        'cheques.calendar.disabledOverride': '已停用日历例外。',
        'cheques.calendar.disableFailed': '无法停用该例外。请刷新日历后重试。',
        'branchTransfers.field.destinationBranch': '目标分支',
        'branchTransfers.field.reason': '转移原因',
        'branchTransfers.field.notes': '补充说明',
        'branchTransfers.field.items': '转移项目',
        'branchTransfers.field.product': '产品',
        'branchTransfers.field.sourceWarehouse': '源仓库',
        'branchTransfers.field.destinationWarehouse': '目标仓库',
        'branchTransfers.field.quantity': '数量',
        'branchTransfers.validation.duplicateItem':
            '同一商品和仓库组合在一次转移中只能添加一次。',
        'branchTransfers.validation.maxItems':
            '一次转移最多可包含 100 个项目。',
        'branchTransfers.validation.reasonMax':
            '拒绝或取消原因不得超过 2,000 个字符。',
        'financialPayment.field.amount': '付款 / 收款金额',
        'financialPayment.field.account': '财务账户',
        'financialPayment.field.exchangeRate': '兑换为本位币的汇率',
        'financialPayment.field.note': '付款 / 收款备注',
        'financialPayment.purchase.confirm':
            '确认将 {amount} {currency} 作为采购订单 {order} 的付款记入总账吗？',
        'financialPayment.purchase.result.saved': '付款已记入总账。',
        'financialPayment.purchase.result.failed':
            '付款未能记录。请检查订单余额、财务权限和服务器错误。',
        'operations.cash.confirm.openShift':
            '以 {amount} {currency} 的期初余额开启现金班次吗？',
        'operations.cash.confirm.movement.in':
            '确认在班次 #{shift} 记录 {amount} {currency} 的现金收入吗？',
        'operations.cash.confirm.movement.out':
            '确认从班次 #{shift} 支付 {amount} {currency} 吗？',
        'operations.cash.confirm.closeShift':
            '确认关闭现金班次 #{shift} 吗？最终盘点和余额差异将保留在历史记录中。',
        'operations.cash.result.opened': '现金班次已开启。',
        'operations.cash.result.movement.in': '班次现金收入已记录。',
        'operations.cash.result.movement.out': '班次现金支出已记录。',
        'operations.cash.result.closed':
            '现金班次已关闭；最终盘点已保留在历史记录中。',
        'operations.cash.result.alreadyRecorded':
            '此现金交易已记录。请刷新班次列表，不要再次提交。',
        'operations.result.processing': '正在提交操作…',
        'operations.result.saved': '操作已成功完成。',
        'operations.result.validationFailed': '验证失败。',
        'operations.result.receiptMissingAmount': '请输入要收货的数量或重量。',
        'operations.result.posInvalidAmount': 'POS 最终金额必须大于零。',
        'operations.result.purchaseReturnInvalidQuantity':
            '请输入有效的采购退货数量，且每项不得超过剩余可退数量。',
        'operations.result.purchaseReturnFinancialRequired':
            '如需记录采购退款，请填写正数金额、财务账户和收入类别。',
        'operations.result.purchaseReturnNoItems': '未选择采购退货项目。',
        'operations.result.saleReturnInvalidQuantity':
            '请输入有效的销售退货数量，且每项不得超过剩余可退数量。',
        'operations.result.saleReturnFinancialRequired':
            '如需记录销售退款，请填写正数金额、财务账户和费用类别。',
        'operations.result.saleReturnNoItems': '未选择销售退货项目。',
        'financialPayment.receivable.status.open': '未收款',
        'financialPayment.receivable.status.partiallyPaid': '部分收款',
        'financialPayment.receivable.status.paid': '已结清',
        'financialPayment.payable.status.draft': '草稿',
        'financialPayment.payable.status.open': '待付款',
        'financialPayment.payable.status.partiallyPaid': '部分付款',
        'financialPayment.payable.status.paid': '已结清',
        'financialPayment.payable.status.cancelled': '无待付款余额',
        'financialPayment.receivable.received':
            '应收单 {number} 的收款及结算分录已记录。',
        'financialPayment.receivable.receiveFailed':
            '收款未能记录。请检查金额、币种和账户。',
        'financialPayment.payable.posted': '应付单据 {number} 已记入总账。',
        'financialPayment.payable.postFailed':
            '无法登记应付单据。请检查汇率和财务权限。',
        'financialPayment.payable.paymentRecorded':
            '应付单 {number} 的付款已记录。',
        'financialPayment.payable.paymentFailed':
            '付款未能记录。请检查未付余额、账户币种和汇率。',
        'financialPayment.paymentStatus.recorded': '已记录付款',
        'financialPayment.paymentStatus.reversed': '付款已冲销',
        'financialPayment.action.receive': '记录收款',
        'financialPayment.action.receiving': '正在记录…',
        'financialPayment.action.postDocument': '登记应付单据',
        'financialPayment.action.pay': '记录付款',
        'financialPayment.action.processing': '正在记录…',
        'financialPayment.confirm.receiveReceivable':
            '确认从所选账户收取应收单据 {number} 的 {amount} {currency} 并记入总账吗？',
        'financialPayment.confirm.postPayable':
            '确认按当前显示的汇率将应付单据 {number} 记入总账并完成入账吗？',
        'financialPayment.confirm.payPayable':
            '确认从所选账户支付应付单据 {number} 的 {amount} {currency} 并记入总账吗？',
        'bankReconciliation.field.account': '银行账户',
        'bankReconciliation.field.file': 'CSV 文件',
        'bankReconciliation.field.ledgerEntry': '总账分录 ID',
        'bankReconciliation.field.ignoreReason': '忽略原因',
        'bankReconciliation.field.allocations': '分配',
        'bankReconciliation.field.allocationAmount': '分配金额',
        'bankReconciliation.upload.required': '请选择 CSV 文件。',
        'bankReconciliation.upload.format': '仅支持 CSV 或 TXT 文件。',
        'bankReconciliation.upload.size': '文件不得超过 5 MB。',
        'bankReconciliation.validation.ignoreReasonRange':
            '原因长度必须为 5 到 500 个字符。',
        'bankReconciliation.validation.positiveLedgerEntryId':
            '总账分录 ID 必须是正整数。',
        'bankReconciliation.confirm.match':
            '确认将银行交易 {transaction} 与总账分录 #{entry} 匹配吗？账户、金额、方向和日期必须完全一致。',
        'bankReconciliation.confirm.chequeMatch':
            '确认将银行交易 {transaction} 与相关的已结算支票匹配吗？',
        'bankReconciliation.confirm.ignore':
            '确认将银行交易 {transaction} 从对账队列中移除吗？原因将保留在历史记录中。',
        'bankReconciliation.confirm.restore':
            '确认将银行交易 {transaction} 重新放回对账队列吗？',
        'bankReconciliation.confirm.allocate':
            '确认将银行交易 {transaction} 分配到 {count} 条总账分录吗？分配总额必须与银行交易金额完全一致。',
        'dataExchange.field.duplicatePolicy': '重复数据策略',
        'dataExchange.field.resource': '数据类型',
        'dataExchange.field.file': '导入文件',
        'dataExchange.field.format': '导出格式',
        'dataExchange.field.branch': '分支',
        'dataExchange.field.from': '开始日期',
        'dataExchange.field.to': '结束日期',
        'dataExchange.field.status': '状态',
        'dataExchange.field.search': '搜索',
        'dataExchange.field.columns': '导出列',
        'dataExchange.upload.required': '请选择导入文件。',
        'dataExchange.upload.format': '仅支持 CSV、TXT 或 XLSX 文件。',
        'dataExchange.upload.size': '导入文件不得超过 10 MB。',
        'dashboard.workspace.viewPlans': '查看套餐',
        'dashboard.workspace.sectionLabel': '工作区概览',
        'dashboard.workspace.sectionTitle': '您的工作区',
        'dashboard.workspace.sectionDescription':
            '选择工作区以打开其中可用的工具和栏目。',
        'dashboard.workspace.resultPrefix': '显示',
        'dashboard.workspace.unit': '个工作区',
        'dashboard.workspace.searchPlaceholder': '搜索工作区、组织或所有者',
        'dashboard.workspace.searchAria': '搜索工作区',
        'dashboard.workspace.sortLabel': '排序',
        'dashboard.workspace.sortAria': '工作区排序',
        'dashboard.workspace.sortName': '工作区名称',
        'dashboard.workspace.sortBranches': '分支数量',
        'dashboard.workspace.resetFilters': '清除筛选',
        'dashboard.workspace.filterAria': '筛选工作区类别',
        'dashboard.workspace.filterAll': '所有业务工作区',
        'dashboard.workspace.filterCommercial': '商业',
        'dashboard.workspace.filterIndustrial': '工业',
        'dashboard.workspace.filterContracting': '承包项目',
        'dashboard.workspace.filterShared': '共享',
        'dashboard.workspace.noResultsTitle': '没有符合条件的工作区',
        'dashboard.workspace.noResultsDescription':
            '请更改搜索词或所选工作区类型，以查看更多结果。',
        'dashboard.workspace.showAll': '显示所有工作区',
        'dashboard.workspace.personal.title': '个人工作区',
        'dashboard.workspace.personal.description':
            '您的个人财务入口，永久免费，且独立于当前套餐或租户。',
        'dashboard.workspace.commercial.title': '商业工作区',
        'dashboard.workspace.commercial.description':
            '商店、餐厅、咖啡馆、游戏中心、酒店和住宿服务。',
        'dashboard.workspace.industrial.title': '工业工作区',
        'dashboard.workspace.industrial.description':
            '工厂、生产车间、制造和装配单位。',
        'dashboard.workspace.contracting.title': '承包项目工作区',
        'dashboard.workspace.contracting.description':
            '独立承包商、承包公司和项目型组织。',
        'dashboard.workspace.shared.title': '共享工作区',
        'dashboard.workspace.shared.description':
            '您是成员而非所有者的工作区。每张卡片都会显示您的角色和所有者。',
        'dashboard.workspace.archived.title': '已归档工作区',
        'dashboard.workspace.archived.description':
            '这些工作区已从活动列表中移除。只有工作区所有者可以恢复。',
        'dashboard.security.title': '每个工作区都有独立的范围和访问权限。',
        'dashboard.security.description':
            '财务、运营和管理入口根据服务器为相应工作区授予的权限显示。账户和工作区切换仍使用现有安全流程。',
        'dashboard.profile.activityAria': '个人资料与活动日历',
        'workspace.card.role.owner': '所有者',
        'workspace.card.role.admin': '管理员',
        'workspace.card.role.manager': '经理',
        'workspace.card.role.member': '成员',
        'workspace.card.branch.first': '创建第一个分支',
        'workspace.card.branch.activate': '启用分支',
        'workspace.card.branch.prepare': '设置分支',
        'workspace.card.open.manufacturing': '打开生产管理',
        'workspace.card.open.projects': '打开项目管理',
        'workspace.card.open.store': '打开店铺仪表板',
        'workspace.card.open.cafe': '打开咖啡馆仪表板',
        'workspace.card.open.restaurant': '打开餐厅仪表板',
        'workspace.card.open.gaming': '打开游戏中心仪表板',
        'workspace.card.open.hospitality': '打开住宿仪表板',
        'workspace.card.open.hotel': '打开酒店仪表板',
        'workspace.card.badge.personal': '个人 · 永久免费',
        'workspace.card.badge.business': '企业',
        'workspace.card.badge.archived': '已归档',
        'workspace.card.badge.readOnly': '只读',
        'workspace.card.description.personal': '个人财务工作区',
        'workspace.card.description.business': '企业管理工作区',
        'workspace.card.badge.collaborative': '共享工作区',
        'workspace.card.badge.owned': '归您所有',
        'workspace.card.role.label': '您的角色：{role}',
        'workspace.card.owner.label': '所有者：{owner}',
        'workspace.card.archived.note':
            '此工作区已归档。组织和财务数据未被删除；恢复之前，相关操作将保持停用状态。',
        'workspace.card.restoring': '正在恢复…',
        'workspace.card.restore': '恢复工作区',
        'workspace.card.restoreOwnerOnly':
            '只有工作区所有者可以恢复，并且当前套餐必须有足够的容量。',
        'workspace.card.readOnly.subscription':
            '由于订阅限制，此工作区处于只读状态。现有数据会保留；恢复写入权限后即可执行新操作。',
        'workspace.card.readOnly.access':
            '您对此工作区只有只读权限。如需新增或修改信息，请联系所有者或管理员。',
        'workspace.card.personal': '个人工作区',
        'workspace.card.branches': '分支',
        'workspace.card.open.personalFinance': '打开个人财务',
        'workspace.card.personalFinanceUnavailable':
            '当前套餐未启用个人财务功能。',
        'workspace.card.open.financialAccounts': '财务账户',
        'workspace.card.open.operations': '运营仪表板',
        'workspace.card.open.manufacturingModule': '生产与制造',
        'workspace.card.open.projectsModule': '项目与承包',
        'workspace.card.open.financialReports': '财务报告',
        'workspace.card.manage.workspaceSettings': '工作区设置',
        'workspace.card.manage.organizationSettings': '组织设置',
        'workspace.card.manage.branches': '管理分支',
        'workspace.card.manage.members': '管理成员',
        'workspace.card.restoreDialog.title': '恢复工作区？',
        'workspace.card.restoreDialog.description':
            '重新启用工作区“{name}”？现有数据将保留，不会被删除。',
        'workspace.card.restoreDialog.cancel': '取消',
        'workspace.switcher.label': '当前账户空间',
        'workspace.switcher.unselected': '未选择账户空间',
        'workspace.switcher.switching': '正在切换账户空间…',
        'workspace.switcher.secure': '账户空间通过现有安全流程切换。',
        'workspace.switcher.singleUnselected':
            '有一个可用账户空间，请选择它以启用。',
        'workspace.switcher.single': '目前只有一个可用账户空间。',
        'workspace.switcher.none': '没有可供选择的账户空间。',
        'workspace.quota.limitUnknown': '套餐信息未提供可显示的数值上限。',
        'workspace.quota.aria': '企业工作区额度状态',
        'workspace.quota.title': '企业工作区容量',
        'workspace.quota.unit': '个企业工作区',
        'workspace.quota.noCapacity': '当前套餐未启用创建企业工作区。',
        'workspace.quota.canCreate': '根据当前订阅，您可以创建企业工作区。',
        'workspace.quota.cannotCreate':
            '查看套餐详情以了解创建更多工作区的条件。',
        'workspace.quota.viewPlans': '查看套餐',
        'workspace.quota.planPrefix': '套餐 {name} · ',
        'workspace.branchDialog.actionCreate': '创建第一个分支',
        'workspace.branchDialog.actionManage': '启用或管理分支',
        'workspace.branchDialog.actionView': '查看分支状态',
        'workspace.branchDialog.title': '继续前请先准备分支',
        'workspace.branchDialog.description':
            '使用此业务工作区至少需要一个启用的分支。尚未提交进入仪表板的请求。',
        'workspace.branchDialog.noBranches': '此工作区尚未创建分支。',
        'workspace.branchDialog.featureContext':
            '请先启用一个分支，然后继续：{feature}',
        'workspace.branchDialog.noActiveBranches':
            '此工作区没有启用的分支；您可以启用现有分支。',
        'workspace.branchDialog.step.open': '打开分支管理。',
        'workspace.branchDialog.step.createOrActivate':
            '如果没有分支，请创建一个；否则启用一个未启用的分支。',
        'workspace.branchDialog.step.reopen':
            '启用分支后，重新进入业务仪表板。',
        'workspace.branchDialog.readOnly':
            '此工作区为只读状态。所有者必须先通过订阅恢复写入权限。',
        'workspace.branchDialog.noPermission':
            '您的账户没有查看或管理分支的权限。请联系工作区所有者或管理员创建或启用分支。',
        'workspace.branchDialog.viewOnly':
            '您可以查看分支状态；创建或启用分支需要所有者或管理员协助。',
        'workspace.branchDialog.dismiss': '暂时不',
        'onboarding.title': '开始使用 Lenya',
        'onboarding.description':
            '通过几个简短步骤了解您的个人工作区。您可以立即完成，也可以稍后再处理。',
        'onboarding.summary': '已完成 {completed}/{total} 项',
        'onboarding.progress': '设置进度',
        'onboarding.progressAria': '账户设置进度',
        'onboarding.state.completed': '已完成',
        'onboarding.state.later': '稍后',
        'onboarding.state.restore': '恢复',
        'onboarding.state.saving': '正在保存…',
        'onboarding.state.skipped': '已延后',
        'onboarding.message.missingToken': '无法保存进度，请重试。',
        'onboarding.message.saved': '此步骤已保存到您的账户。',
        'onboarding.message.failed': '保存失败，已恢复之前的状态。',
        'onboarding.step.profile.title': '完善个人资料',
        'onboarding.step.profile.description': '检查账户基本信息和联系方式。',
        'onboarding.step.profile.action': '查看资料',
        'onboarding.step.appearance.title': '个性化外观',
        'onboarding.step.appearance.description':
            '选择您偏好的显示模式和配色。',
        'onboarding.step.appearance.action': '外观设置',
        'onboarding.step.workspace.title': '了解工作区',
        'onboarding.step.workspace.description':
            '了解您可以访问的个人和业务工作区。',
        'onboarding.step.workspace.action': '查看工作区',
        'onboarding.step.learning.title': '探索学习中心',
        'onboarding.step.learning.description':
            '浏览指南并学习 Lenya 的核心功能。',
        'onboarding.step.learning.action': '打开学习中心',
        'contextualHelp.button': '帮助',
        'contextualHelp.openAria': '帮助：打开此页面的情境帮助',
        'contextualHelp.tipsHeading': '实用提示',
        'contextualHelp.tourHeading': '快速导览',
        'contextualHelp.progressAria': '页面指南进度',
        'contextualHelp.stepCount': '第 {current} 步，共 {total} 步',
        'contextualHelp.previous': '上一步',
        'contextualHelp.next': '下一步',
        'contextualHelp.finish': '完成指南',
        'contextualHelp.dismissAuto': '不再自动显示此指南',
        'contextualHelp.spotlightAction': '突出显示此区域',
        'contextualHelp.spotlightStarted': '此步骤对应的区域已短暂突出显示。',
        'contextualHelp.spotlightUnavailable': '当前页面没有此步骤对应的区域。',
        'contextualHelp.relatedGuide': '此部分的相关指南',
        'contextualHelp.learningCenter': '打开学习中心',
        'contextualHelp.saved': '指南显示偏好已保存到您的账户。',
        'contextualHelp.local': '账户同步不可用；本次会话中将隐藏此指南。',
        'contextualHelp.saving': '正在保存偏好…',
        'contextualHelp.dashboard.title': '个人仪表板',
        'contextualHelp.dashboard.description':
            '在此查看活动、工作空间和常用快捷入口。',
        'contextualHelp.dashboard.tips':
            '将常用卡片放在更容易访问的位置。\n使用导航或命令搜索快速查找工具。\n在布局设置中调整可自定义卡片。',
        'contextualHelp.dashboard.step.1.title': '查看概览',
        'contextualHelp.dashboard.step.1.description':
            '通过仪表板卡片查看活动、通知和摘要信息。',
        'contextualHelp.dashboard.step.2.title': '找到快捷入口',
        'contextualHelp.dashboard.step.2.description':
            '使用导航或命令搜索前往所需工具。',
        'contextualHelp.dashboard.step.3.title': '自定义布局',
        'contextualHelp.dashboard.step.3.description':
            '调整可自定义卡片的顺序或隐藏状态。',
        'contextualHelp.appearance.title': '外观设置',
        'contextualHelp.appearance.description':
            '根据偏好设置 Lenya 的显示模式和颜色方案。',
        'contextualHelp.appearance.tips':
            '显示模式可独立选择浅色、深色或跟随系统。\n颜色方案会调整交互强调色，同时保留 Lenya 的视觉识别。\n保存后，下次访问会恢复您的选择。',
        'contextualHelp.appearance.step.1.title': '选择显示模式',
        'contextualHelp.appearance.step.1.description':
            '选择浅色、深色或跟随系统。',
        'contextualHelp.appearance.step.2.title': '查看颜色方案',
        'contextualHelp.appearance.step.2.description':
            '选择方案并预览按钮和状态标记的变化。',
        'contextualHelp.appearance.step.3.title': '保存设置',
        'contextualHelp.appearance.step.3.description':
            '确认保存到账户，让设置在不同设备间同步。',
        'contextualHelp.assistant.title': '智能助手',
        'contextualHelp.assistant.description':
            '使用助手规划和完成工作，并在保存前检查结果。',
        'contextualHelp.assistant.tips':
            '清楚说明目标、限制和预期输出。\n执行前检查建议和操作预览。\n涉及敏感操作时不要跳过确认。',
        'contextualHelp.assistant.step.1.title': '定义目标',
        'contextualHelp.assistant.step.1.description':
            '使用自然语言描述需求，并提供必要背景。',
        'contextualHelp.assistant.step.2.title': '检查计划',
        'contextualHelp.assistant.step.2.description':
            '查看建议步骤以及需要批准的操作。',
        'contextualHelp.assistant.step.3.title': '检查结果',
        'contextualHelp.assistant.step.3.description':
            '编辑或确认结果；也可以使用手动流程。',
        'contextualHelp.finance.title': '个人财务',
        'contextualHelp.finance.description':
            '使用现有筛选器和分类查看财务信息。',
        'contextualHelp.finance.tips':
            '记录交易前检查金额、日期和分类。\n比较报表时保持日期范围和筛选条件一致。\n在交易详情页核对最终数据。',
        'contextualHelp.finance.step.1.title': '选择财务视图',
        'contextualHelp.finance.step.1.description':
            '打开所需的收入、支出或报表页面。',
        'contextualHelp.finance.step.2.title': '设置范围',
        'contextualHelp.finance.step.2.description': '应用日期和分类筛选条件。',
        'contextualHelp.finance.step.3.title': '检查结果',
        'contextualHelp.finance.step.3.description':
            '在做决定前核对合计和明细。',
        'contextualHelp.workspace.title': '工作空间',
        'contextualHelp.workspace.description':
            '根据角色和权限管理项目、成员及工作空间工具。',
        'contextualHelp.workspace.tips':
            '只向确实需要的人员和角色授予访问权限。\n更改所有权或删除信息前先查看影响。\n在每个项目的专属页面跟踪状态。',
        'contextualHelp.workspace.step.1.title': '查看当前工作空间',
        'contextualHelp.workspace.step.1.description':
            '在工作空间导航中确认当前环境和可访问的模块。',
        'contextualHelp.workspace.step.2.title': '查看成员和任务',
        'contextualHelp.workspace.step.2.description':
            '检查您可以访问的成员、角色和活动。',
        'contextualHelp.workspace.step.3.title': '检查更改',
        'contextualHelp.workspace.step.3.description':
            '保存重要更改前再次核对信息和权限。',
        'contextualHelp.workspace.step.4.title': '管理账户成员',
        'contextualHelp.workspace.step.4.description':
            '查看成员、角色和访问权限；仅在获得授权时更改账户状态。',
        'contextualHelp.admin.title': '管理中心',
        'contextualHelp.admin.description':
            '在授权范围内查看管理工具和平台报告。',
        'contextualHelp.admin.tips':
            '按明确的日期范围和数据范围筛选报告。\n仅在角色和工作目的允许时查看用户信息。\n敏感操作应要求确认并保留可审计记录。',
        'contextualHelp.admin.step.1.title': '选择范围',
        'contextualHelp.admin.step.1.description':
            '选择管理模块以及账户或工作空间范围。',
        'contextualHelp.admin.step.2.title': '筛选报告',
        'contextualHelp.admin.step.2.description': '分析前选择日期范围和指标。',
        'contextualHelp.admin.step.3.title': '检查操作',
        'contextualHelp.admin.step.3.description':
            '确认权限和影响后再提交允许的操作。',
        'contextualHelp.general.title': '页面指南',
        'contextualHelp.general.description':
            '使用这些提示了解页面结构并更安全地完成操作。',
        'contextualHelp.general.tips':
            '页面标题和面包屑会显示当前位置。\n使用上下文菜单和命令搜索查找更多选项。\n状态消息会说明操作结果和后续步骤。',
        'contextualHelp.general.step.1.title': '了解页面',
        'contextualHelp.general.step.1.description':
            '查看标题、说明和主要区域。',
        'contextualHelp.general.step.2.title': '选择操作',
        'contextualHelp.general.step.2.description':
            '使用当前账户有权访问的控件。',
        'contextualHelp.general.step.3.title': '检查结果',
        'contextualHelp.general.step.3.description':
            '阅读成功或错误消息，并按需调整。',
        'ownership.title': '所有权转移请求',
        'ownership.description':
            '只有在您确认并重新输入密码后，工作区所有权才会变更。请求将在 72 小时后过期。',
        'ownership.success.accepted': '工作区所有权已转移给您。',
        'ownership.success.declined': '已拒绝所有权转移请求。',
        'ownership.error.submit': '无法提交您的回复。请检查请求状态和密码。',
        'ownership.pending': '正在提交回复…',
        'ownership.error.tenantSwitch': '无法启用此请求关联的账户空间。',
        'ownership.confirm.decline':
            '确定拒绝 {sender} 发起的“{workspace}”所有权转移请求吗？当前所有权将保持不变。',
        'ownership.fallback.workspace': '工作区',
        'ownership.fallback.owner': '当前所有者',
        'ownership.request.from': '请求来自 {sender}',
        'ownership.request.accountSpace': '账户空间：{tenant}',
        'ownership.request.expiresIn': '回复截止时间：',
        'ownership.action.accept': '接受所有权',
        'ownership.action.decline': '拒绝请求',
        'ownership.dialog.title': '验证身份以接受所有权',
        'ownership.dialog.description':
            '接受后，您将成为“{workspace}”的所有者，原所有者仍保留管理员身份。账户空间及其订阅不会转移。',
        'ownership.password.label': '当前密码',
        'ownership.password.required': '请输入当前密码。',
        'ownership.dialog.cancel': '取消',
        'ownership.dialog.confirm': '验证并接受',
        'ownership.dialog.submitting': '正在提交…',
        'activity.title': '我的活动路径',
        'activity.heading': '您在 Lenya 的活动记录',
        'activity.description': '按天查看账户中记录的真实操作。',
        'activity.stats.aria': '所选时间范围的活动统计',
        'activity.stats.activeDays': '活跃天数',
        'activity.stats.totalActivities': '记录的活动',
        'activity.stats.currentStreak': '当前连续天数',
        'activity.stats.longestStreak': '最长连续天数',
        'activity.stats.currentMonth': '本月活动',
        'activity.stats.activePercentage': '范围内活跃天数',
        'activity.unit.days': '天',
        'activity.calendar.title': '贡献日历',
        'activity.calendar.totalCount': '过去 {range} 天共 {count} 项活动',
        'activity.calendar.range.30': '30 天',
        'activity.calendar.range.90': '90 天',
        'activity.calendar.range.365': '12 个月',
        'activity.calendar.range.aria': '图表时间范围',
        'activity.calendar.aria': '活动日历',
        'activity.calendar.loading': '正在加载活动日历…',
        'activity.calendar.error': '无法加载活动历史。',
        'activity.calendar.retry': '重试',
        'activity.calendar.setupRequired': '数据库更新后将启用活动历史记录。',
        'activity.calendar.outsideRange': '不在所选范围内',
        'activity.calendar.intensity': '活跃强度：{level}',
        'activity.calendar.noActivity': '无活动',
        'activity.calendar.dayDescription':
            '{date} · {count} 项活动 · 强度：{level} · {types}',
        'activity.legend.less': '较少',
        'activity.legend.more': '较多',
        'activity.empty':
            '此时间范围内尚无有意义的活动。您在 Lenya 中完成实际操作后，日历会更新。',
        'activity.details.title': '所选日期详情',
        'activity.details.close': '关闭日期详情',
        'activity.details.loading': '正在获取当天活动…',
        'activity.details.error': '无法加载当天详情。',
        'activity.details.none': '当天没有记录活动。',
        'activity.footnote.validActions': '仅统计真实且成功的操作',
        'activity.footnote.excludesViews': '不包括登录和页面浏览',
        'activity.intensity.none': '无活动',
        'activity.intensity.low': '低',
        'activity.intensity.medium': '中',
        'activity.intensity.high': '高',
        'activity.intensity.veryHigh': '非常高',
        'activity.category.finance': '财务与会计活动',
        'activity.category.workspace': '工作区管理',
        'activity.category.restaurant': '餐厅管理',
        'activity.category.gaming': '游戏中心管理',
        'activity.category.manufacturing': '生产管理',
        'activity.category.projects': '项目管理',
        'activity.category.general': 'Lenya 活动',
        'activity.event.workspace.updated': '更新工作区',
        'activity.event.workspace.archived': '归档工作区',
        'activity.event.workspace.restored': '恢复工作区',
        'activity.event.workspace.organization.updated': '更新组织信息',
        'activity.event.workspace.role.created': '创建角色',
        'activity.event.workspace.role.deleted': '删除角色',
        'activity.event.workspace.member.added': '添加成员',
        'activity.event.workspace.member.updated': '更新成员权限',
        'activity.event.workspace.member.reactivated': '重新激活成员',
        'activity.event.workspace.member.removed': '移除成员',
        'activity.event.workspace.invitation.created': '发送邀请',
        'activity.event.workspace.invitation.accepted': '接受邀请',
        'activity.event.workspace.invitation.revoked': '撤销邀请',
        'activity.event.workspace.branch.created': '创建分支',
        'activity.event.workspace.branch.updated': '更新分支',
        'activity.event.workspace.branch.deleted': '删除分支',
        'activity.event.financial.transaction.recorded': '记录财务交易',
        'activity.event.financial.transaction.reversed': '冲正财务交易',
        'activity.event.financial.account.created': '创建财务账户',
        'activity.event.financial.account.updated': '更新财务账户',
        'activity.event.financial.budget.created': '创建预算',
        'activity.event.financial.saving_goal.created': '创建储蓄目标',
        'activity.event.payroll.employee.created': '添加员工',
        'activity.event.payroll.contract.created': '创建合同',
        'activity.event.payroll.run.approved': '批准工资核算',
        'activity.event.tax_invoice.profile.saved': '保存税务发票设置',
        'activity.event.restaurant.order.created': '创建餐厅订单',
        'activity.event.restaurant.order.status_changed': '更新订单状态',
        'activity.event.restaurant.reservation.created': '创建预订',
        'activity.event.gaming.session.started': '开始游戏时段',
        'activity.event.gaming.session.ended': '结束游戏时段',
        'activity.event.manufacturing.production_order.created': '创建生产订单',
        'activity.event.manufacturing.production_order.status_changed':
            '更新生产订单状态',
        'activity.event.projects.project.created': '创建项目',
        'workspace.project.stageEdit.open': '编辑',
        'workspace.project.stageEdit.formLabel': '编辑项目阶段',
        'workspace.project.stageEdit.immutableCode': '已登记的阶段代码固定，无法更改。',
        'workspace.project.stageEdit.title': '阶段标题',
        'workspace.project.stageEdit.parent': '父阶段（可选）',
        'workspace.project.stageEdit.weight': '权重（%）',
        'workspace.project.stageEdit.budget': '预算（{currency}）',
        'workspace.project.stageEdit.plannedStart': '计划开始日期',
        'workspace.project.stageEdit.plannedFinish': '计划结束日期',
        'workspace.project.stageEdit.save': '保存更改',
        'workspace.project.stageEdit.cancel': '取消',
        'activity.event.projects.progress.submitted': '提交进度报告',
        'activity.event.projects.valuation.created': '创建项目估值',
        'branch.switcher.label': '当前分支',
        'branch.switcher.aria': '选择当前分支',
        'branch.switcher.main': '主分支',
        'workspace.onboardingStepper.aria': '业务工作区创建步骤',
        'workspace.onboardingStepper.position':
            '第 {current} 步，共 {total} 步',
        'workspace.onboardingStepper.announce':
            '第 {current} 步，共 {total} 步：{step}',
        'branch.card.main': '主分支',
        'branch.card.status.active': '启用',
        'branch.card.status.inactive': '停用',
        'branch.card.code': '分支代码：{code}',
        'branch.card.postalCode': '邮政编码：{code}',
        'branch.card.staff': '员工',
        'branch.card.transfers': '调拨',
        'branch.card.operations.restaurant': '餐厅运营',
        'branch.card.operations.gaming': '游戏中心运营',
        'branch.card.operations.hospitality': '酒店运营',
        'branch.card.edit': '编辑',
        'branch.card.delete': '删除',
        'branch.card.deleteMainTitle': '删除主分支前必须先指定替代分支',
        'branch.card.staffAria': '分支 {name} 的员工列表',
        'branch.card.transfersAria': '分支 {name} 的调拨',
        'branch.card.editAria': '编辑分支 {name}',
        'branch.card.deleteAria': '删除分支 {name}',
        'notifications.aria.unread': '{count} 条未读通知',
        'notifications.aria.default': '通知',
        'notifications.summary.unread': '{count} 条未读通知',
        'notifications.summary.allRead': '所有通知均已查看',
        'notifications.counter.overflow': '99+',
        'notifications.title': '通知',
        'notifications.action.markAllRead': '全部标记为已读',
        'notifications.markAllRead.success': '所有未读通知均已标记为已读。',
        'notifications.markAllRead.error':
            '无法将通知标记为已读。请检查网络连接后重试。',
        'notifications.markRead.success': '通知已标记为已读。',
        'notifications.markRead.error': '无法将通知标记为已读，请重试。',
        'notifications.empty.title': '暂无通知',
        'notifications.empty.description': '重要的账户通知会显示在这里。',
        'notifications.action.viewAll': '查看全部通知',
        'workspace.group.01.description': '快速访问账户和工作区的通用工具',
        'workspace.group.02.description': '管理个人资料、安全设置和应用外观',
        'workspace.item.001.description': '查看工作区、订阅和账户状态概览',
        'workspace.item.002.description':
            '与 Lenya AI 对话，分析信息并完成智能任务',
        'workspace.item.003.description': '为您的组织创建新的业务工作区',
        'workspace.item.004.description': '查看当前套餐和已启用的功能',
        'workspace.item.005.description': '比较订阅功能、容量和价格',
        'workspace.item.006.description': '阅读重要的账户公告和消息',
        'workspace.item.007.description': '跟踪进行中的任务和已获得的积分',
        'workspace.item.008.description': '更新个人资料和联系方式',
        'workspace.item.009.description': '管理密码、会话和登录方式',
        'workspace.item.010.description': '选择显示模式并自定义 Lenya 外观',
        'workspace.group.03.description': '管理日常财务、规划和报告',
        'workspace.group.04.description': '销售、采购、库存和收银工作流程',
        'workspace.item.011.description': '收入、支出和财务状况概览',
        'workspace.item.012.description': '账户及余额存放位置',
        'workspace.item.013.description': '记录并查看收入和支出',
        'workspace.item.014.description': '管理预算和支出上限',
        'workspace.item.015.description': '创建并跟踪财务目标',
        'workspace.item.016.description': '管理定期付款和收款',
        'workspace.item.017.description': '财务事件和到期日期',
        'workspace.item.018.description': '分析并导出财务报告',
        'workspace.item.019.description': '工作区活动实时视图',
        'workspace.item.020.description': '商品、服务和计量单位目录',
        'workspace.item.021.description': '库存、商品流转和调拨',
        'workspace.item.022.description': '销售订单和销售退货',
        'workspace.item.023.description': '采购订单和商品收货',
        'workspace.item.024.description': '销售收银和快速录入订单',
        'workspace.item.025.description': '客户和供应商',
        'workspace.item.026.description': '收银班次及收付款登记',
        'workspace.group.05.description': '安全的数据交换、外部集成和客户沟通',
        'workspace.group.06.description':
            '用于商品目录、订单、销售和零售运营的工具',
        'workspace.group.07.description': '生产计划、制造订单和成本跟踪',
        'workspace.group.08.description': '管理项目、合同和定期进度报告',
        'workspace.group.09.description': '账户、总账、预算和财务报告',
        'workspace.item.027.description': '管理应用权限和外部连接',
        'workspace.item.028.description': '配置事件、触发器和自动交付',
        'workspace.item.029.description': '安全地导入、导出和传输工作区数据',
        'workspace.item.030.description': '管理短信、模板和客户同意状态',
        'workspace.item.031.description': '查看门店概况并进入日常运营',
        'workspace.item.032.description': '管理商品目录和产品详情',
        'workspace.item.033.description': '控制库存并查看商品流转',
        'workspace.item.034.description': '管理供应商和采购订单',
        'workspace.item.035.description': '记录销售并跟踪销售业务',
        'workspace.item.036.description': '跟踪订单从创建到完成的状态',
        'workspace.item.037.description': '管理客户档案和联系信息',
        'workspace.item.038.description': '管理供应商记录及其详细信息',
        'workspace.item.039.description': '管理商品规格、定价和库存预留',
        'workspace.item.040.description': '记录并跟踪采购订单付款',
        'workspace.item.041.description': '分析销售表现和库存状况',
        'workspace.item.042.description': '进入生产和工厂管理工作区',
        'workspace.item.043.description': '查看项目概览和执行状态',
        'workspace.item.044.description': '按所选周期查看表现和进度',
        'workspace.item.045.description': '管理财务账户、收银台和余额',
        'workspace.item.046.description': '记录并查看总账事件和凭证',
        'workspace.item.047.description': '制定预算并监控支出',
        'workspace.item.048.description': '登记并跟踪应收和应付支票',
        'workspace.item.049.description': '查看支票到期日和账龄',
        'workspace.item.050.description': '获取到期提醒并跟踪财务义务',
        'workspace.item.051.description': '管理和跟踪电子税务发票',
        'workspace.item.052.description': '维护税务登记信息和记录',
        'workspace.item.053.description': '查看财税存储及发票提交状态',
        'workspace.item.054.description': '管理应付款项及对往来方的付款',
        'workspace.item.055.description': '管理应收款项和往来方收款',
        'workspace.item.056.description': '将银行流水与财务记录和交易进行核对',
        'workspace.item.057.description': '查看账户余额和流动性状况',
        'workspace.item.058.description': '分析趋势及现金流入和流出',
        'workspace.item.059.description': '查看汇总财务报告和分析报告',
        'workspace.group.10.description': '管理忠诚度计划、会员、等级和活动',
        'workspace.group.11.description': '管理员工、合同和工资核算周期',
        'workspace.item.060.description': '管理忠诚会员及客户等级',
        'workspace.item.061.description': '定义客户奖励、积分和忠诚度规则',
        'workspace.item.062.description': '管理员工基本工资、福利和扣款项目',
        'workspace.item.063.description': '记录并查看员工考勤、班次和工时',
        'workspace.item.064.description': '查看工资计算、扣款和应付金额',
        'workspace.item.065.description': '审核工资更正和调整',
        'workspace.item.066.description': '查看员工合同历史和修订记录',
        'workspace.item.067.description': '管理餐厅菜单类别和项目',
        'workspace.item.068.description': '查看餐厅区域、餐桌和服务状态',
        'workspace.item.069.description': '生成餐桌账单并结算订单',
        'workspace.item.070.description': '跟踪厨房待制作订单队列',
        'workspace.item.071.description': '管理并跟进已登记的订单',
        'workspace.item.072.description': '管理客户预订和请求',
        'workspace.item.073.description': '查看餐厅销售和运营表现',
        'workspace.item.074.description': '进入游戏中心管理工作区',
        'workspace.item.075.description': '管理进行中和已结束的游戏时段',
        'workspace.item.076.description': '查看并管理游戏设备',
        'workspace.item.077.description': '设置游戏费率和时长套餐',
        'workspace.item.078.description': '管理设备预订和时段',
        'workspace.item.079.description': '管理排队等候的客户',
        'workspace.item.080.description': '分析游戏时段和设备表现',
        'workspace.group.14.description': '配置组织、分支机构、成员和报告',
        'workspace.group.rental.description':
            '管理可出租资产、预订、合同、交接和归还',
        'workspace.item.081.description': '酒店和住宿运营、客房及宾客入住',
        'workspace.item.082.description': '查看可用客房和可预订容量',
        'workspace.item.083.description': '以日历形式查看预订和住宿容量',
        'workspace.item.084.description': '管理预订和宾客入住信息',
        'workspace.item.085.description': '为宾客创建新预订',
        'workspace.item.086.description': '管理客房列表和客房状态',
        'workspace.item.087.description': '定义和管理客房类别',
        'workspace.item.088.description': '配置住宿费率和价格',
        'workspace.item.089.description': '登记宾客到达并管理入住流程',
        'workspace.item.090.description': '管理宾客账单、服务和费用',
        'workspace.item.091.description': '跟踪客房准备和客房清洁任务',
        'workspace.item.092.description': '分析预订、入住率和住宿收入',
        'workspace.item.093.description': '工作区信息和配置',
        'workspace.item.094.description': '企业身份和组织信息',
        'workspace.item.095.description': '管理分支机构、地点和运营信息',
        'workspace.item.096.description': '工作区成员、邀请和角色',
        'workspace.item.097.description': '管理所选分支的员工和访问权限',
        'workspace.item.098.description': '跟踪分支机构之间的库存调拨',
        'projects.confirm.approveContractRevision':
            '确认批准合同修订版本 {revision} 吗？批准后，该版本将作为后续项目操作的依据。',
        'projects.confirm.approveProgress':
            '确认按加权计算批准进度报告 {report} 吗？此批准将记录在项目历史中。',
        'projects.confirm.rejectProgress':
            '确认将进度报告 {report} 退回修改吗？记录的原因：{reason}',
        'projects.prompt.progressRejectionReason':
            '请输入退回此进度报告以供修改的原因：',
        'projects.validation.progressRejectionReason':
            '原因至少需要 5 个字符。',
        'projects.confirm.approveValuation':
            '确认批准计量单 {valuation} 并将其会计凭证记入共享总账吗？此操作会产生财务影响。',
        'projects.confirm.approveStageWeights':
            '确认最终确定项目“{project}”的阶段权重吗？进度计算将使用这些权重。',
        'workspace.item.099.description': '查看分支机构表现和状态',
        'workspace.item.100.description': '进入租赁管理工作区',
        'workspace.item.101.description': '管理可出租资产列表',
        'workspace.item.102.description': '创建并跟踪租赁资产预订',
        'workspace.item.103.description': '管理租赁协议和交接条款',
        'profile.page.title': '个人资料设置',
        'profile.heading.title': '个人资料',
        'profile.heading.description': '管理您的账户姓名和电子邮件地址。',
        'profile.verification.title': '账户邮箱尚未验证',
        'profile.verification.description':
            '要访问工作区，请打开发送到您邮箱的验证链接。如有需要，您可以重新发送链接。',
        'profile.verification.sent': '新的验证链接已发送。',
        'profile.verification.aria': '重新发送验证邮件',
        'profile.verification.resend': '重新发送验证链接',
        'profile.field.name': '姓名',
        'profile.field.namePlaceholder': '姓名',
        'profile.field.email': '电子邮件',
        'profile.field.currentPassword': '当前密码',
        'profile.field.currentPasswordPlaceholder': '当前密码',
        'profile.field.currentPasswordHelp': '更改电子邮件需要输入当前密码。',
        'profile.action.save': '保存更改',
        'privacy.page.title': '隐私与使用数据',
        'privacy.heading.description':
            '选择并管理为改善产品体验而记录的结构化事件。',
        'privacy.analytics.title': '产品使用分析',
        'privacy.analytics.description':
            '此选项为自愿选择，默认关闭。结构化事件用于了解模块和功能的使用情况；不会将您的个人内容纳入分析。',
        'privacy.analytics.enabled': '使用分析已启用',
        'privacy.analytics.disabled': '使用分析已关闭',
        'privacy.action.saving': '正在保存…',
        'privacy.action.disable': '关闭并删除分析记录',
        'privacy.action.enable': '同意并启用使用分析',
        'privacy.action.savedEnabled': '已启用使用分析授权。',
        'privacy.action.savedDisabled':
            '已关闭使用分析授权，并删除此账户的分析记录。',
        'privacy.action.failed': '无法保存隐私设置，请重试。',
        'privacy.export.confirm':
            '确认准备一份可下载的账户私人数据副本吗？系统可能会要求再次确认密码。',
        'privacy.export.reauth': '下载文件前，系统可能会要求再次确认账户密码。',
        'privacy.consentDate': '同意启用时间：{date}',
        'privacy.recorded.title': '会记录哪些信息？',
        'privacy.recorded.event': '事件名称以及使用的结构化模块或功能。',
        'privacy.recorded.context':
            '事件时间，以及其与当前账户、租户和工作区的关联。',
        'privacy.recorded.session':
            '会话标识仅以 HMAC 形式存储，不保存原始会话 ID。',
        'privacy.recorded.examples':
            '事件示例：查看模块、创建工作区和创建分支。',
        'privacy.retention': '分析事件保留时间：{days} 天',
        'privacy.notRecorded.title': '这些分析不会存储哪些信息？',
        'privacy.notRecorded.conversations':
            'Flame 对话文本、消息、文件和您的私人内容。',
        'privacy.notRecorded.credentials': '密码、令牌、银行卡信息和付款金额。',
        'privacy.notRecorded.search':
            '搜索词、表单自由文本、完整页面地址和 IP 地址。',
        'privacy.notRecorded.ai': 'AI 工具的私人参数和结果。',
        'privacy.export.title': '下载账户数据副本',
        'privacy.export.description':
            '下载包含账户基本信息以及 Tenant、工作区和分支成员历史记录的 JSON 文件。不包含共享运营和财务记录。',
        'privacy.export.action': '下载账户数据',
        'privacy.export.scope':
            '为保护其他成员，此导出不包含 AI 对话内容、共享财务和运营记录、审计事件详情以及登录或安全恢复机密。',
        'privacy.sessions.title': '会话与账户恢复',
        'privacy.sessions.description':
            '在安全设置中查看已登录设备和活动会话、更改密码，并管理双重身份验证和通行密钥。',
        'privacy.sessions.action': '管理安全与会话',
        'privacy.account.title': '账户信息与数据删除',
        'privacy.account.description':
            '查看个人资料信息和账户删除资格。只有在所有权及成员关系历史得到妥善处理后，才可永久删除账户。',
        'privacy.account.action': '查看账户设置',
        'privacy.disableNotice':
            '关闭此选项后，将删除此账户已有的分析事件，并停止记录新事件。工作区运营数据、财务记录、订阅和 Flame 对话不属于此次删除范围。',
        'feedback.page.title': 'Lenya 产品反馈',
        'feedback.heading.title': '产品反馈',
        'feedback.heading.description':
            '通过几个结构化选项向 Lenya 团队分享您的意见。',
        'feedback.success': '您的反馈已提交。感谢您的参与。',
        'feedback.rating.label': '您对 Lenya 的整体满意度如何？',
        'feedback.rating.aria': '一至五分满意度评分',
        'feedback.category.label': '反馈类别',
        'feedback.category.placeholder': '选择类别',
        'feedback.module.label': '相关模块（可选）',
        'feedback.feature.label': '相关功能（可选）',
        'feedback.none': '不选择',
        'feedback.privacyNotice':
            '此表单仅收集评分和结构化分类，不收集自由文本、电话号码或付款信息。提交反馈不依赖于行为分析授权。',
        'feedback.action.submitting': '正在提交…',
        'feedback.action.submit': '提交反馈',
        'feedback.category.missing_feature': '缺少所需功能',
        'feedback.category.ease_of_use': '易用性',
        'feedback.category.performance': '性能',
        'feedback.category.reliability': '稳定性和错误',
        'feedback.category.support': '需要帮助或支持',
        'feedback.category.billing': '订阅和付款',
        'feedback.category.other': '其他',
        'feedback.module.dashboard': '仪表板',
        'feedback.module.subscriptions': '订阅',
        'feedback.module.growth': '增长',
        'feedback.module.personalFinance': '个人财务',
        'feedback.module.workspace': '工作区',
        'feedback.module.projects': '项目',
        'feedback.module.store': '商店',
        'feedback.module.operations': '运营',
        'feedback.module.manufacturing': '制造',
        'feedback.module.restaurant': '餐厅',
        'feedback.module.hospitality': '酒店',
        'feedback.module.gaming': '游戏',
        'feedback.module.payroll': '工资管理',
        'feedback.module.reports': '报告',
        'feedback.module.settings': '设置',
        'feedback.module.members': '成员',
        'feedback.module.integrations': '集成',
        'feedback.feature.workspacePersonal': '设置个人工作区',
        'feedback.feature.workspaceBusiness': '创建业务工作区',
        'feedback.feature.workspaceBranch': '创建分支',
        'settings.layout.title': '账户设置',
        'settings.layout.description': '管理个人信息、安全和账户外观',
        'settings.layout.navAria': '账户设置分区',
        'settings.nav.profile': '个人资料',
        'settings.nav.avatar': '选择头像',
        'settings.nav.security': '安全',
        'settings.nav.privacy': '隐私与数据',
        'settings.nav.feedback': '产品反馈',
        'settings.nav.appearance': '外观',
        'settings.nav.notifications': '通知',
        'notificationsSettings.page.title': '通知设置',
        'notificationsSettings.page.description':
            '选择要在收件箱中显示的公告类别。',
        'notificationsSettings.section.title': '接收偏好',
        'notificationsSettings.section.description':
            '这些选择仅对新公告生效，并且按账户独立保存。',
        'notificationsSettings.category.product.title': '产品更新',
        'notificationsSettings.category.product.description':
            '新功能、版本发布和产品消息。',
        'notificationsSettings.category.workspace.title': '工作区动态',
        'notificationsSettings.category.workspace.description':
            '邀请、成员变更和工作区公告。',
        'notificationsSettings.category.billing.title': '订阅与账单',
        'notificationsSettings.category.billing.description':
            '续订提醒、发票和付款状态。',
        'notificationsSettings.category.security.title': '账户安全',
        'notificationsSettings.category.security.description':
            '登录和安全事件；此类通知始终开启。',
        'notificationsSettings.action.save': '保存设置',
        'notificationsSettings.action.saving': '正在保存…',
        'notificationsSettings.action.saved': '通知偏好已保存。',
        'notificationsSettings.action.failed': '无法保存通知偏好，请重试。',
        'notificationsSettings.mandatory': '始终开启',
        'notifications.category.product': '产品',
        'notifications.category.workspace': '工作区',
        'notifications.category.billing': '账单',
        'notifications.category.security': '安全',
        'security.page.title': '安全设置',
        'security.password.title': '更改密码',
        'security.password.description':
            '请使用较长且难以猜测的密码来保护账户。',
        'security.password.current': '当前密码',
        'security.password.currentPlaceholder': '当前密码',
        'security.password.new': '新密码',
        'security.password.newPlaceholder': '新密码',
        'security.password.confirm': '确认密码',
        'security.password.confirmPlaceholder': '确认密码',
        'security.password.save': '保存密码',
        'security.password.show': '显示密码',
        'security.password.hide': '隐藏密码',
        'security.sessions.title': '活动会话',
        'security.sessions.description':
            '检查已登录到账户的设备，并结束不认识的会话。',
        'security.sessions.currentDevice': '此设备',
        'security.sessions.signedInDevice': '已登录设备',
        'security.sessions.current': '当前会话',
        'security.sessions.unknownDevice': '未知设备',
        'security.sessions.unknownIp': '未知 IP 地址',
        'security.sessions.lastActive': '最后活动：{date}',
        'security.sessions.end': '结束会话',
        'security.sessions.confirmEndPrompt':
            '确认结束此会话吗？该设备需要重新登录。',
        'security.sessions.confirmLogoutAllPrompt':
            '确认结束包括当前会话在内的所有会话吗？操作完成后您将退出登录。',
        'security.sessions.currentPassword': '当前密码',
        'security.sessions.confirmEnd': '确认结束会话',
        'security.sessions.empty': '未找到由数据库支持的活动会话。',
        'security.sessions.logoutAll': '退出所有设备',
        'security.sessions.confirmLogoutAll': '确认退出所有设备',
        'security.sessions.logoutWarning':
            '此操作也会使您退出当前设备。继续操作需要输入当前密码。',
        'security.sessions.unavailable':
            '当前环境未使用 Laravel 数据库会话驱动，因此无法管理会话。',
        'security.delete.title': '删除账户',
        'security.delete.descriptionAllowed': '确认密码后删除您的账户。',
        'security.delete.descriptionBlocked': '账户仍连接到工作区时无法删除。',
        'security.delete.warningTitle': '警告',
        'security.delete.warningDescription': '请谨慎操作；此操作无法撤销。',
        'security.delete.action.open': '删除账户',
        'security.delete.dialog.title': '确定要删除您的账户吗？',
        'security.delete.dialog.description':
            '账户删除后，相关信息和资源将被永久删除。请输入密码以确认此操作。',
        'security.delete.password': '密码',
        'security.delete.passwordPlaceholder': '密码',
        'security.delete.cancel': '取消',
        'security.delete.confirm': '删除账户',
        'security.delete.blocked.title': '目前无法删除账户',
        'security.delete.blocked.description':
            '您的账户仍连接到一个或多个工作区。为保护这些工作区的记录，请先转移所有权并处理工作区成员关系，然后再申请删除账户。',
        'security.twoFactor.title': '双重身份验证',
        'security.twoFactor.description': '管理账户的双重身份验证登录设置。',
        'security.twoFactor.enabledDescription':
            '登录时系统会要求您输入安全的一次性验证码。请在手机上兼容 TOTP 的身份验证应用中获取验证码。',
        'security.twoFactor.disable': '关闭双重身份验证',
        'security.twoFactor.enableDescription':
            '启用后，登录时需要输入安全验证码。请在手机上的 TOTP 身份验证应用中获取验证码。',
        'security.twoFactor.continueSetup': '继续设置',
        'security.twoFactor.enable': '启用双重身份验证',
        'security.twoFactor.recovery.title': '双重身份验证恢复码',
        'security.twoFactor.recovery.description':
            '当您无法访问双重验证设备时，可以使用恢复码。请将它们保存在安全的密码管理器中。',
        'security.twoFactor.recovery.hide': '隐藏',
        'security.twoFactor.recovery.show': '显示',
        'security.twoFactor.recovery.regenerate': '重新生成验证码',
        'security.twoFactor.recovery.aria': '恢复码',
        'security.twoFactor.recovery.loading': '正在加载恢复码',
        'security.twoFactor.recovery.warning':
            '每个恢复码只能用于登录一次，使用后会被删除。请使用上方的重新生成选项获取新代码。',
        'security.twoFactor.modal.manualEntry': '或手动输入代码',
        'security.twoFactor.modal.setupKey': '设置密钥',
        'security.twoFactor.modal.copyKey': '复制设置密钥',
        'security.twoFactor.modal.code': '双重身份验证码',
        'security.twoFactor.modal.back': '返回',
        'security.twoFactor.modal.confirm': '验证',
        'security.twoFactor.modal.successTitle': '已启用双重身份验证',
        'security.twoFactor.modal.successDescription':
            '双重身份验证已启用。请扫描二维码或在身份验证应用中输入设置密钥。',
        'security.twoFactor.modal.close': '关闭',
        'security.twoFactor.modal.verifyTitle': '验证身份验证代码',
        'security.twoFactor.modal.verifyDescription':
            '请输入身份验证应用中的六位数代码。',
        'security.twoFactor.modal.next': '继续',
        'security.twoFactor.modal.enableTitle': '启用双重身份验证',
        'security.twoFactor.modal.enableDescription':
            '要完成设置，请扫描二维码或在身份验证应用中输入设置密钥。',
        'security.passkeys.title': '通行密钥',
        'security.passkeys.description': '管理账户通行密钥，实现无密码登录。',
        'security.passkeys.empty.title': '尚未注册通行密钥',
        'security.passkeys.empty.description': '添加通行密钥即可无需密码登录。',
        'security.passkeys.action.add': '添加通行密钥',
        'security.passkeys.unsupported': '此浏览器不支持通行密钥。',
        'security.passkeys.name': '通行密钥名称',
        'security.passkeys.namePlaceholder': '例如：笔记本电脑或手机',
        'security.passkeys.nameHint': '为通行密钥命名，以便日后识别。',
        'security.passkeys.action.register': '注册通行密钥',
        'security.passkeys.action.registering': '正在注册…',
        'security.passkeys.cancel': '取消',
        'security.passkeys.action.delete': '删除通行密钥',
        'security.passkeys.deleteTitle': '删除通行密钥',
        'security.passkeys.deleteDescription':
            '确定删除通行密钥“{name}”吗？删除后将无法再使用它登录。',
        'security.passkeys.deleting': '正在删除…',
        'security.passkeys.added': '添加于 {date}',
        'security.passkeys.lastUsed': '上次使用 {date}',
        'common.error.title': '发生错误。',
        'avatar.page.title': '选择头像',
        'avatar.heading.description':
            '随着您在 Lenya Club 中取得进展，解锁更多 Visi 角色。',
        'avatar.preview.aria': '所选头像预览',
        'avatar.selected': '您选择的角色',
        'avatar.description': '所有已解锁角色均支持表情、自然动作和文本反应。',
        'avatar.xp': '您的经验值：{xp} XP',
        'avatar.livePreview': '助手头像实时预览',
        'avatar.gallery.title': 'Visi 角色',
        'avatar.gallery.description': '完成任务和学习活动以解锁更多角色。',
        'avatar.gallery.unlockedCount': '已解锁 {unlocked}/{total}',
        'avatar.requirement.locked': '需要 {xp} XP',
        'avatar.requirement.base': '初始角色',
        'avatar.requirement.unlocked': '达到 {xp} XP 后解锁',
        'avatar.save.pending': '正在保存…',
        'avatar.save.action': '保存头像',
        'avatar.save.error': '无法保存头像。',
        'avatar.save.unsaved': '新的选择尚未保存。',
        'avatar.save.saved': '当前头像已保存。',
        'avatar.figure.keeper.name': '守护者',
        'avatar.figure.keeper.description': '头部较小、身体较宽的平和造型。',
        'avatar.figure.visitor.name': '伙伴',
        'avatar.figure.visitor.description': '适合对话的柔和均衡面容。',
        'avatar.figure.sprout.name': '新芽',
        'avatar.figure.sprout.description': '面部更具表现力的友好角色。',
        'avatar.figure.sentinel.name': '哨兵',
        'avatar.figure.sentinel.description': '坚固的几何结构。',
        'avatar.figure.lantern.name': '灯笼',
        'avatar.figure.lantern.description': '柱状造型的紧凑面容。',
        'avatar.figure.flame.name': '火焰',
        'avatar.figure.flame.description': '熟悉且充满动感的火焰角色。',
        'avatar.figure.warden.name': '守卫',
        'avatar.figure.warden.description': '具有稳固气质的穹顶造型。',
        'announcements.page.title': '公告',
        'announcements.page.eyebrow': 'LENYA • UPDATES',
        'announcements.page.heading': '通知中心',
        'announcements.page.description':
            '在一个地方查看 Lenya 的官方新闻和公告。',
        'announcements.page.unreadCount': '{count} 条未读',
        'announcements.page.totalCount': '{count} 条公告',
        'announcements.page.action.markAllRead': '全部标记为已读',
        'announcements.page.setup.title': '通知中心尚未完成设置',
        'announcements.page.setup.description':
            '此环境尚未创建所需的数据表。请在项目根目录运行以下命令以启用此功能：',
        'announcements.page.status.new': '最新',
        'announcements.page.status.read': '已读',
        'announcements.page.action.markRead': '标记为已读',
        'announcements.page.bulk.selected': '已选择 {count} 项',
        'announcements.page.bulk.available':
            '本页有 {count} 条可批量处理的未读公告',
        'announcements.page.bulk.clear': '清除选择',
        'announcements.page.bulk.toolbar': '公告批量操作',
        'announcements.page.bulk.selectAll': '选择可批量处理的未读公告',
        'announcements.page.bulk.archiveSelected': '归档所选公告',
        'announcements.page.bulk.archiveConfirmTitle': '确认批量归档',
        'announcements.page.bulk.archiveConfirmDescription':
            '所选公告将移至归档。强制安全公告不能通过此操作选择或更改。',
        'announcements.page.bulk.archiveConfirmAction': '移至归档',
        'announcements.page.bulk.archiveWarning':
            '归档可以恢复；公告内容不会被删除，安全公告保持不变。',
        'announcements.page.bulk.archived': '已归档：{count}',
        'announcements.page.bulk.markSelectedRead': '将所选标记为已读',
        'announcements.page.bulk.selectItem': '选择公告：{title}',
        'announcements.page.bulk.confirmTitle': '确认批量标记为已读',
        'announcements.page.bulk.confirmDescription':
            '所选公告将被标记为已读。只能更改发送给您账户的公告。',
        'announcements.page.bulk.confirmAction': '标记为已读',
        'announcements.page.bulk.cancel': '返回',
        'announcements.page.bulk.warning':
            '此操作仅更改阅读状态，不会删除公告内容。',
        'announcements.page.bulk.resultTitle': '公告批量操作结果',
        'announcements.page.bulk.requested': '已检查 {count} 项',
        'announcements.page.bulk.updated': '已标记已读：{count}',
        'announcements.page.bulk.unchanged': '未更改：{count}',
        'announcements.page.bulk.failed': '失败：{count}',
        'announcements.page.empty.title': '收件箱为空',
        'announcements.page.empty.description': '收到公告后，它会显示在这里。',
        'announcements.page.search.label': '搜索公告',
        'announcements.page.search.placeholder': '搜索公告标题或内容',
        'announcements.page.search.submit': '搜索',
        'announcements.page.category.label': '公告类别',
        'announcements.page.category.all': '所有类别',
        'announcements.page.view.aria': '筛选公告',
        'announcements.page.view.all': '全部',
        'announcements.page.view.unread': '未读',
        'announcements.page.view.archived': '已归档',
        'announcements.page.action.archive': '归档',
        'announcements.page.action.restore': '恢复',
        'announcements.page.archive.success': '公告已移至归档。',
        'announcements.page.archive.error': '无法归档此公告，请重试。',
        'announcements.page.restore.success': '公告已恢复到收件箱。',
        'announcements.page.restore.error': '无法恢复此公告，请重试。',
        'announcements.page.empty.search.title': '没有找到匹配的公告',
        'announcements.page.empty.search.description': '请更改搜索词后重试。',
        'announcements.page.empty.archive.title': '归档为空',
        'announcements.page.empty.archive.description':
            '归档的公告会显示在这里。',
        'announcements.page.pagination.aria': '公告分页',
        'announcements.page.pagination.previous': '上一页',
        'announcements.page.pagination.next': '下一页',
        'personalFinance.navigation.overview': '概览',
        'personalFinance.navigation.accounts': '账户与资产',
        'personalFinance.navigation.transactions': '交易',
        'personalFinance.navigation.budgets': '预算',
        'personalFinance.navigation.goals': '储蓄目标',
        'personalFinance.navigation.recurring': '定期项目',
        'personalFinance.navigation.calendar': '财务日历',
        'personalFinance.navigation.reports': '报告',
        'personalFinance.transactions.title': '交易',
        'personalFinance.transactions.subtitle':
            '个人空间“{workspace}”中的收入、支出和转账账簿。',
        'personalFinance.transactions.actions.create': '记录交易',
        'personalFinance.transactions.actions.addCategory': '添加类别',
        'personalFinance.transactions.actions.cancel': '取消',
        'personalFinance.transactions.category.title': '添加类别',
        'personalFinance.transactions.category.description':
            '一次选择类别类型、名称、图标和颜色；保存后会立即添加并选中。',
        'personalFinance.transactions.category.type': '类别类型',
        'personalFinance.transactions.category.typePlaceholder': '选择类别类型',
        'personalFinance.transactions.category.typeMenu': '选择类别类型',
        'personalFinance.transactions.category.expenseDescription':
            '购物、账单及其他支出',
        'personalFinance.transactions.category.incomeDescription':
            '工资、销售及其他收入',
        'personalFinance.transactions.category.name': '类别名称',
        'personalFinance.transactions.category.namePlaceholder':
            '例如：食品或工资',
        'personalFinance.transactions.category.iconLabel': '类别图标',
        'personalFinance.transactions.category.iconSelect': '选择图标',
        'personalFinance.transactions.category.iconOption': '选择{name}图标',
        'personalFinance.transactions.category.colorLabel': '类别颜色',
        'personalFinance.transactions.category.colorSelect': '选择颜色',
        'personalFinance.transactions.category.colorOption': '选择颜色 {color}',
        'personalFinance.transactions.category.saving': '正在保存…',
        'personalFinance.transactions.category.create': '创建并添加类别',
        'personalFinance.transactions.category.toast.notFound':
            '类别已保存，但未在列表中找到。请刷新页面。',
        'personalFinance.transactions.category.toast.created':
            '已成功创建类别“{name}”。',
        'personalFinance.transactions.category.toast.createdDescription':
            '感谢您花时间整理财务。',
        'personalFinance.transactions.category.toast.refreshFailed':
            '类别已保存，但无法加载最新列表。请刷新页面。',
        'personalFinance.transactions.category.toast.saveFailed':
            '类别保存失败。',
        'personalFinance.transactions.form.title': '记录新交易',
        'personalFinance.transactions.form.description':
            '交易将记入复式账簿，提交后不可编辑或删除；如需更正，请创建冲销交易。',
        'personalFinance.transactions.form.type': '交易类型',
        'personalFinance.transactions.form.typePlaceholder': '选择交易类型',
        'personalFinance.transactions.form.typeMenu': '财务变动类型',
        'personalFinance.transactions.form.expenseDescription':
            '记录付款和支出',
        'personalFinance.transactions.form.incomeDescription':
            '记录收款和资金流入',
        'personalFinance.transactions.form.transferLabel': '账户间转账',
        'personalFinance.transactions.form.transferDescription':
            '转移资金，不记为收入或支出',
        'personalFinance.transactions.form.amount': '金额',
        'personalFinance.transactions.form.sourceAccount': 'Исходный счёт',
        'personalFinance.transactions.form.sourceAccountPlaceholder':
            '选择转出账户',
        'personalFinance.transactions.form.sourceAccountMenu': '您的账户',
        'personalFinance.transactions.form.sourceAccountEmpty':
            '请先创建一个有效账户。',
        'personalFinance.transactions.form.sourceAccountHint':
            '有效账户 · 货币 {currency}',
        'personalFinance.transactions.form.destinationAccount': '目标账户',
        'personalFinance.transactions.form.destinationAccountPlaceholder':
            '选择转入账户',
        'personalFinance.transactions.form.destinationAccountMenu':
            '相同币种的账户',
        'personalFinance.transactions.form.destinationAccountEmpty':
            '没有可用的相同币种账户。',
        'personalFinance.transactions.form.destinationAccountHint':
            '目标账户 · 货币 {currency}',
        'personalFinance.transactions.form.categoryAria': '类别',
        'personalFinance.transactions.form.categoryRequired':
            '记录收入或支出时，请选择一个类别。',
        'personalFinance.transactions.form.currency': '货币',
        'personalFinance.transactions.form.currencyPlaceholder':
            '根据所选账户自动确定',
        'personalFinance.transactions.form.dateTime': '日期和时间',
        'personalFinance.transactions.form.descriptionLabel': '说明（可选）',
        'personalFinance.transactions.form.descriptionPlaceholder':
            '交易简要说明',
        'personalFinance.transactions.form.saving': '正在提交…',
        'personalFinance.transactions.form.submit': '记入财务账簿',
        'personalFinance.transactions.form.accountRequired':
            '请先创建一个有效账户。',
        'personalFinance.transactions.ledger.title': '交易账簿',
        'personalFinance.transactions.ledger.description':
            '个人空间中的财务记录：{count} 条',
        'personalFinance.transactions.ledger.searchPlaceholder':
            '搜索说明、账户或类别…',
        'personalFinance.transactions.ledger.searchAria': '搜索交易',
        'personalFinance.transactions.ledger.typeFilterAria': '按交易类型筛选',
        'personalFinance.transactions.ledger.typeFilterPlaceholder': '所有类型',
        'personalFinance.transactions.ledger.typeFilterMenu': '显示交易',
        'personalFinance.transactions.ledger.all': '全部',
        'personalFinance.transactions.ledger.allDescription': '显示所有交易',
        'personalFinance.transactions.ledger.incomeDescription':
            '收款和资金流入',
        'personalFinance.transactions.ledger.expenseDescription': '付款和支出',
        'personalFinance.transactions.ledger.transferDescription': '账户间转账',
        'personalFinance.transactions.ledger.reversalDescription':
            '已冲销的交易',
        'personalFinance.transactions.ledger.apply': '应用筛选',
        'personalFinance.transactions.ledger.clear': '清除筛选',
        'personalFinance.transactions.entry.reversed': '已冲销',
        'personalFinance.transactions.entry.reversalOf': '冲销记录 #{id}',
        'personalFinance.transactions.entry.noDescription': '无说明',
        'personalFinance.transactions.reverse.reasonPlaceholder':
            '冲销原因（可选）',
        'personalFinance.transactions.reverse.confirm': '确认冲销',
        'personalFinance.transactions.reverse.action': '冲销交易',
        'personalFinance.transactions.empty.title': '没有可显示的交易。',
        'personalFinance.transactions.empty.description':
            '记录第一笔收入、支出或转账，开始使用个人财务账簿。',
        'personalFinance.transactions.pagination': '交易分页',
        'personalFinance.shell.titleSuffix': 'Lenya 个人财务',
        'personalFinance.shell.brandSubtitle': '个人财务',
        'personalFinance.shell.navigationLabel': '个人财务导航',
        'personalFinance.shell.connectedTitle': '已连接财务总账',
        'personalFinance.shell.demoTitle': '演示环境',
        'personalFinance.shell.connectedDescription':
            '此区域读取您的个人工作区总账数据。不同货币的金额会分别显示。',
        'personalFinance.shell.demoDescription':
            '此区域中的数字和事件均为示例，不代表真实财务状况。',
        'personalFinance.shell.statusConnected': '已连接总账',
        'personalFinance.shell.statusDemo': '演示',
        'personalFinance.shell.demoNotice':
            '此环境中的所有数据和金额均为虚构内容。不会保存任何交易、付款、转账或更改。',
        'personalFinance.shell.footerLive':
            '此页面读取您的个人工作区总账和账户数据。',
        'personalFinance.shell.footerDemo':
            '个人财务演示 · 货币金额仅作示例 · 尚未连接财务核心',
        'personalFinance.shell.tableEmpty': '没有可显示的项目。',
        'personalFinance.shell.progressDefault': '进度',
        'personalFinance.shell.cashflowIncome': '示例收入',
        'personalFinance.shell.cashflowExpense': '示例支出',
        'personalFinance.shell.cashflowAria':
            '十二个周期内收入和支出的示例图表',
        'personalFinance.shell.cashflowStart': '周期开始',
        'personalFinance.shell.cashflowMiddle': '周期中段',
        'personalFinance.shell.cashflowEnd': '周期结束',
        'personalFinance.shell.disabledAction': '连接财务核心后即可使用。',
        'personalFinance.overview.title': '财务概览',
        'personalFinance.overview.subtitle':
            '个人空间“{workspace}”的财务视图，包括您拥有的所有企业的收入和支出',
        'personalFinance.overview.income': '本月收入 · {currency}',
        'personalFinance.overview.expense': '本月支出 · {currency}',
        'personalFinance.overview.net': '净现金流 · {currency}',
        'personalFinance.overview.period': '{from} 至 {to}',
        'personalFinance.overview.refundHint': '已扣除已记录的冲正',
        'personalFinance.overview.netHint': '收入减支出',
        'personalFinance.overview.emptyMonth': '本月尚未记录任何财务交易。',
        'personalFinance.overview.workspacesAria': '财务概览中包含的工作区',
        'personalFinance.overview.workspacesHeading': '本报告包含的工作区：',
        'personalFinance.overview.workspacePersonal': '个人',
        'personalFinance.overview.workspaceBusiness': '企业',
        'personalFinance.overview.accountsTitle': '统一财务账户',
        'personalFinance.overview.accountsDescription':
            '每个共享银行账户仅显示一次。余额根据您拥有的所有企业计算，不会合并不同货币。',
        'personalFinance.overview.accountType.cash': '现金',
        'personalFinance.overview.accountType.bank': '银行',
        'personalFinance.overview.accountType.wallet': '钱包',
        'personalFinance.overview.accountType.other': '其他',
        'personalFinance.overview.accountShared': '工作区共享',
        'personalFinance.overview.accountInactive': '未启用',
        'personalFinance.overview.accountSourceWorkspaces':
            '关联的工作区：{workspaces}',
        'personalFinance.overview.accountsEmpty': '尚未创建财务账户。',
        'personalFinance.overview.budgetsTitle': '有效预算',
        'personalFinance.overview.budgetsDescription':
            '实际使用量根据总账交易并在每个预算周期内计算。',
        'personalFinance.overview.budgetPeriod': '{from} 至 {to}',
        'personalFinance.overview.budgetsEmpty': '没有可显示的有效预算。',
        'personalFinance.overview.transactionsTitle': '最近交易',
        'personalFinance.overview.transactionsDescription':
            '您个人空间和所拥有企业中最近记录的收入和支出',
        'personalFinance.overview.transactionsEmpty': '尚未记录任何交易。',
        'personalFinance.overview.transactionType.income': '收入',
        'personalFinance.overview.transactionType.expense': '支出',
        'personalFinance.overview.transactionType.transfer': '转账',
        'personalFinance.overview.transactionType.reversal': '冲正',
        'personalFinance.overview.transactionWorkspacePersonal': '个人空间',
        'personalFinance.overview.transactionCategoryUncategorized': '未分类',
        'personalFinance.accounts.title': '账户与资产',
        'personalFinance.accounts.subtitle':
            '您个人空间“{workspace}”中的主要账户；余额包含您所拥有企业的关联账户。',
        'personalFinance.accounts.action.create': '添加账户',
        'personalFinance.accounts.metric.total': '账户总数',
        'personalFinance.accounts.metric.totalHint': '已登记账户',
        'personalFinance.accounts.metric.active': '活跃账户',
        'personalFinance.accounts.metric.activeHint': '可用于记录交易',
        'personalFinance.accounts.metric.currencies': '货币种类',
        'personalFinance.accounts.metric.currenciesHint':
            '不同货币的余额不会合并',
        'personalFinance.accounts.status.confirmDeactivate':
            '停用账户“{name}”？',
        'personalFinance.accounts.status.confirmActivate':
            '重新启用账户“{name}”？',
        'personalFinance.accounts.status.pending': '正在更改账户状态…',
        'personalFinance.accounts.status.deactivated': '账户已停用。',
        'personalFinance.accounts.status.activated': '账户已重新启用。',
        'personalFinance.accounts.status.error':
            '无法更改账户状态。请检查当前状态和访问权限。',
        'personalFinance.accounts.form.editTitle': '编辑账户',
        'personalFinance.accounts.form.createTitle': '添加账户',
        'personalFinance.accounts.form.description':
            '货币必须是三位 ISO 4217 代码，例如 EUR 或 USD。',
        'personalFinance.accounts.field.name': '账户名称',
        'personalFinance.accounts.field.type': '账户类型',
        'personalFinance.accounts.field.currency': '货币',
        'personalFinance.accounts.field.institution': '机构名称（可选）',
        'personalFinance.accounts.field.reference': '显示标识（可选）',
        'personalFinance.accounts.field.typeAria': '账户类型',
        'personalFinance.accounts.field.typePlaceholder': '选择账户类型',
        'personalFinance.accounts.field.typeMenu': '请选择账户类型',
        'personalFinance.accounts.option.bankDescription': '关联银行的账户',
        'personalFinance.accounts.option.cashDescription': '可用现金',
        'personalFinance.accounts.option.walletDescription': '数字或内部钱包',
        'personalFinance.accounts.option.otherDescription': '其他财务账户',
        'personalFinance.accounts.form.saving': '正在保存…',
        'personalFinance.accounts.form.save': '保存账户',
        'personalFinance.accounts.form.cancel': '取消',
        'personalFinance.accounts.form.lockedHelp':
            '此账户已有总账记录。为保持账务完整，账户类型和货币已锁定，但仍可编辑名称和显示信息。',
        'personalFinance.accounts.list.title': '账户列表',
        'personalFinance.accounts.list.description':
            '搜索和筛选连接到总账的账户',
        'personalFinance.accounts.search.placeholder': '搜索名称、货币或标识…',
        'personalFinance.accounts.search.aria': '搜索账户',
        'personalFinance.accounts.filter.all': '全部',
        'personalFinance.accounts.status.active': '启用',
        'personalFinance.accounts.status.inactive': '停用',
        'personalFinance.accounts.institution.unknown': '未记录机构',
        'personalFinance.accounts.sharedWorkspaces': '所属企业：{workspaces}',
        'personalFinance.accounts.action.edit': '编辑',
        'personalFinance.accounts.action.deactivate': '停用',
        'personalFinance.accounts.action.activate': '启用',
        'personalFinance.accounts.state.saving': '正在保存…',
        'personalFinance.accounts.empty': '没有符合此筛选条件的账户。',
        'personalFinance.budgets.title': '预算',
        'personalFinance.budgets.subtitle':
            '个人空间“{workspace}”中的预算，使用情况根据总账计算。',
        'personalFinance.budgets.action.create': '新建预算',
        'personalFinance.budgets.metric.total': '预算总数',
        'personalFinance.budgets.metric.totalHint': '已登记预算',
        'personalFinance.budgets.metric.active': '有效预算',
        'personalFinance.budgets.metric.activeHint': '正在监控',
        'personalFinance.budgets.metric.exceeded': '超出预算',
        'personalFinance.budgets.metric.exceededHint': '需要检查',
        'personalFinance.budgets.status.confirmArchive':
            '归档预算“{name}”？使用数据和历史记录将被保留。',
        'personalFinance.budgets.status.confirmReactivate':
            '重新启用预算“{name}”？',
        'personalFinance.budgets.status.pending': '正在更改预算状态…',
        'personalFinance.budgets.status.archived': '预算已归档。',
        'personalFinance.budgets.status.reactivated': '预算已重新启用。',
        'personalFinance.budgets.status.error':
            '无法更改预算状态。请检查状态和访问权限。',
        'personalFinance.budgets.form.createTitle': '创建预算',
        'personalFinance.budgets.form.description':
            '预算使用量根据所选类别和日期范围内的支出交易计算。不同货币不会合并。',
        'personalFinance.budgets.form.noExpenseCategories':
            '您尚无有效的支出类别。请先前往',
        'personalFinance.budgets.form.noExpenseCategoriesLink': '交易页面',
        'personalFinance.budgets.form.noExpenseCategoriesHint':
            '并创建一个支出类别。',
        'personalFinance.budgets.field.name': '预算名称',
        'personalFinance.budgets.field.namePlaceholder': '例如：家庭开支',
        'personalFinance.budgets.field.target': '预算上限',
        'personalFinance.budgets.field.currency': '货币',
        'personalFinance.budgets.field.startDate': '开始日期',
        'personalFinance.budgets.field.endDate': '结束日期',
        'personalFinance.budgets.form.saving': '正在保存…',
        'personalFinance.budgets.form.save': '保存预算',
        'personalFinance.budgets.form.cancel': '取消',
        'personalFinance.budgets.list.title': '个人预算',
        'personalFinance.budgets.list.description':
            '已登记 {count} 项预算 · 金额按货币分别显示',
        'personalFinance.budgets.status.active': '有效',
        'personalFinance.budgets.status.inactive': '已归档',
        'personalFinance.budgets.period': '{from} 至 {to}',
        'personalFinance.budgets.usage.active': '预算使用量',
        'personalFinance.budgets.usage.archived': '最近记录的使用量',
        'personalFinance.budgets.usage.progress': '{name} 的预算使用量',
        'personalFinance.goals.progress': '目标 {name} 的进度',
        'personalFinance.reports.expenseShare': '{name} 的支出占比 {currency}',
        'personalFinance.budgets.amount.actual': '实际使用',
        'personalFinance.budgets.amount.target': '预算上限',
        'personalFinance.budgets.amount.exceeded': '超出上限',
        'personalFinance.budgets.amount.remaining': '剩余',
        'personalFinance.budgets.action.saving': '正在保存…',
        'personalFinance.budgets.action.archive': '归档预算',
        'personalFinance.budgets.action.reactivate': '重新启用',
        'personalFinance.budgets.empty.title': '尚未创建预算。',
        'personalFinance.budgets.empty.description':
            '开始使用时，请先选择支出类别并设置预算上限。',
        'personalFinance.budgets.empty.action': '创建第一个预算',
        'personalFinance.goals.title': '储蓄目标',
        'personalFinance.goals.subtitle':
            '目标进度根据“{workspace}”中所选账本账户的实际余额计算。',
        'personalFinance.goals.action.new': '新建目标',
        'personalFinance.goals.metric.active': '进行中的目标',
        'personalFinance.goals.metric.activeHint': '已分配的账户',
        'personalFinance.goals.metric.completed': '已完成的目标',
        'personalFinance.goals.metric.completedHint': '根据账户余额',
        'personalFinance.goals.metric.accounts': '可关联账户',
        'personalFinance.goals.metric.accountsHint': '尚未关联目标的活动账户',
        'personalFinance.goals.status.archiveConfirm':
            '要归档“{name}”吗？账户余额和交易不会改变。',
        'personalFinance.goals.status.activateConfirm': '重新启用“{name}”吗？',
        'personalFinance.goals.status.updating': '正在更新目标状态…',
        'personalFinance.goals.status.archived': '目标已归档。',
        'personalFinance.goals.status.reactivated': '目标已重新启用。',
        'personalFinance.goals.status.error':
            '无法更新目标。请检查目标状态和访问权限。',
        'personalFinance.goals.form.title': '创建储蓄目标',
        'personalFinance.goals.form.description':
            '每个目标关联一个专用账户。该账户记录的存入和支出会更新目标进度。',
        'personalFinance.goals.form.noAccounts':
            '没有可用的未分配活动账户。请先访问',
        'personalFinance.goals.form.accountsPage': '账户页面',
        'personalFinance.goals.form.noAccountsHint':
            '以创建储蓄账户或释放现有账户。',
        'personalFinance.goals.field.name': '目标名称',
        'personalFinance.goals.field.namePlaceholder': '例如：应急基金',
        'personalFinance.goals.field.account': '储蓄账户',
        'personalFinance.goals.field.accountPlaceholder': '选择储蓄账户',
        'personalFinance.goals.field.accountMenu': '选择储蓄目标账户',
        'personalFinance.goals.field.accountDescription':
            '储蓄账户 · {currency}',
        'personalFinance.goals.field.targetAmount': '目标金额',
        'personalFinance.goals.field.targetDate': '目标日期（可选）',
        'personalFinance.goals.form.saving': '正在保存…',
        'personalFinance.goals.form.save': '保存目标',
        'personalFinance.goals.form.cancel': '取消',
        'personalFinance.goals.list.title': '储蓄目标',
        'personalFinance.goals.list.description':
            '已记录 {count} 个目标 · 余额直接读取自账本',
        'personalFinance.goals.status.completed': '已完成',
        'personalFinance.goals.status.active': '进行中',
        'personalFinance.goals.status.archivedLabel': '已归档',
        'personalFinance.goals.card.dueDate': '截止日期',
        'personalFinance.goals.card.balance': '账户余额',
        'personalFinance.goals.card.target': '目标金额',
        'personalFinance.goals.card.percentComplete': '已完成 {value}%',
        'personalFinance.goals.card.achieved': '已达到目标',
        'personalFinance.goals.card.remaining': '剩余：{amount}',
        'personalFinance.goals.card.archive': '归档目标',
        'personalFinance.goals.card.activate': '重新启用',
        'personalFinance.goals.empty.title': '尚未创建储蓄目标。',
        'personalFinance.goals.empty.description':
            '将账户分配给目标。当前余额和后续交易将决定目标进度。',
        'personalFinance.goals.empty.action': '创建第一个目标',
        'personalFinance.reports.title': '报告与分析',
        'personalFinance.reports.subtitle':
            '通过真实账本查看收入、支出和支出构成。',
        'personalFinance.reports.error.invalidRange':
            '日期范围无效。请检查开始和结束日期。',
        'personalFinance.reports.error.load': '无法加载报告，请重试。',
        'personalFinance.reports.action.export': '导出 CSV',
        'personalFinance.reports.filter.from': '开始日期',
        'personalFinance.reports.filter.to': '结束日期',
        'personalFinance.reports.filter.apply': '应用日期范围',
        'personalFinance.reports.summary.currency': '以 {currency} 计价的报告',
        'personalFinance.reports.summary.income': '总收入',
        'personalFinance.reports.summary.expense': '总支出',
        'personalFinance.reports.summary.net': '净现金流',
        'personalFinance.reports.summary.afterReversals': '已计入调整和冲销',
        'personalFinance.reports.summary.netHint': '收入减支出',
        'personalFinance.reports.summary.empty':
            '此期间没有收入或支出交易记录。',
        'personalFinance.reports.trend.title': '月度趋势',
        'personalFinance.reports.trend.description':
            '按币种分别比较每月流入和流出。',
        'personalFinance.reports.trend.income': '收入',
        'personalFinance.reports.trend.expense': '支出',
        'personalFinance.reports.trend.empty': '此期间没有月度数据。',
        'personalFinance.reports.chart.incomeAria': '{month}收入：{amount}',
        'personalFinance.reports.chart.incomeTitle': '收入：{amount}',
        'personalFinance.reports.chart.expenseAria': '{month}支出：{amount}',
        'personalFinance.reports.chart.expenseTitle': '支出：{amount}',
        'personalFinance.reports.categories.title': '支出构成',
        'personalFinance.reports.categories.description':
            '每个类别的占比仅在相同币种的支出中计算。',
        'personalFinance.reports.categories.empty': '此期间没有支出类别。',
        'personalFinance.reports.categories.percentShare':
            '占该币种支出的 {value}%',
        'personalFinance.reports.month.01': '法尔瓦尔丁月',
        'personalFinance.reports.month.02': '奥尔迪贝赫什特月',
        'personalFinance.reports.month.03': '霍尔达德月',
        'personalFinance.reports.month.04': '提尔月',
        'personalFinance.reports.month.05': '莫尔达德月',
        'personalFinance.reports.month.06': '沙赫里瓦尔月',
        'personalFinance.reports.month.07': '迈赫尔月',
        'personalFinance.reports.month.08': '阿班月',
        'personalFinance.reports.month.09': '阿扎尔月',
        'personalFinance.reports.month.10': '代月',
        'personalFinance.reports.month.11': '巴赫曼月',
        'personalFinance.reports.month.12': '埃斯凡德月',
        'moneyInput.placeholder': '例如：1,000,000',
        'moneyInput.currency.rial': '伊朗里亚尔',
        'moneyInput.currency.amount': '金额',
        'moneyInput.helper': '自动添加千位分隔符',
        'moneyInput.suffix': '金额',
        'moneyInput.toman.title': '折合土曼',
        'moneyInput.toman.unit': '土曼',
        'moneyInput.toman.rialEmpty':
            '输入里亚尔金额后，这里会显示对应的土曼金额。',
        'moneyInput.toman.onlyRial': '土曼换算仅适用于里亚尔金额。',
        'moneyInput.toman.noCurrency': '选择货币后才能确定是否提供换算。',
        'moneyInput.error.invalid': '请输入有效金额。',
        'moneyInput.error.minimum': '金额不得低于 {amount}。',
        'moneyInput.error.maximum': '金额不得超过 {amount}。',
        'personalFinance.calendar.title': '财务日历',
        'personalFinance.calendar.subtitle':
            '个人工作区“{workspace}”中的真实财务事件',
        'personalFinance.calendar.month.title': '月度安排',
        'personalFinance.calendar.month.description':
            '查看交易、储蓄目标截止日期以及有效预算的开始和结束日期。',
        'personalFinance.calendar.previousMonth': '上个月',
        'personalFinance.calendar.nextMonth': '下个月',
        'personalFinance.calendar.dayEventCount': '{count} 个事件',
        'personalFinance.calendar.eventsFor': '{date}的事件',
        'personalFinance.calendar.eventsDescription':
            '事件来自账本、储蓄目标和有效预算。',
        'personalFinance.calendar.eventType.transaction': '已记录交易',
        'personalFinance.calendar.eventType.goal': '储蓄目标截止日期',
        'personalFinance.calendar.eventType.budget': '预算周期',
        'personalFinance.calendar.event.transaction.income': '收入入账',
        'personalFinance.calendar.event.transaction.expense': '支出已记录',
        'personalFinance.calendar.event.transaction.transfer': '资金转账',
        'personalFinance.calendar.event.transaction.reversal': '交易冲销',
        'personalFinance.calendar.event.transaction.default': '财务交易',
        'personalFinance.calendar.event.goalDeadline': '目标截止日期：{name}',
        'personalFinance.calendar.event.budgetStart': '预算开始：{name}',
        'personalFinance.calendar.event.budgetEnd': '预算结束：{name}',
        'personalFinance.calendar.empty.title': '这一天没有安排事件',
        'personalFinance.calendar.empty.description':
            '切换月份以浏览该月事件。',
        'bulkAction.preview.selectedCount': '已选项目',
        'bulkAction.selection.limitReached':
            '已达到 {count} 项选择上限。请清除当前选择后继续。',
        'bulkAction.preview.moreItems': '以及另外 {count} 项',
        'bulkAction.preview.processing': '正在执行…',
        'projects.bulk.selection': '已选择 {count} 个项目',
        'projects.bulk.total': '本页共 {count} 个项目',
        'projects.bulk.clear': '清除选择',
        'projects.bulk.aria': '项目批量操作',
        'projects.bulk.selectAll': '选择本页所有项目',
        'projects.bulk.selectItem': '选择项目',
        'projects.bulk.export': '导出',
        'projects.bulk.export.title': '导出所选项目',
        'projects.bulk.export.description':
            '仅导出你在此工作区有权查看的项目。只有拥有财务查看权限时才会包含财务数据。',
        'projects.bulk.export.confirm': '创建 CSV 文件',
        'projects.bulk.export.cancel': '返回',
        'projects.bulk.tableAria': '工作区项目',
        'adminIntelligence.customer.pageTitle': '客户 360',
        'adminIntelligence.customer.eyebrow': '客户 360 / 已验证账户',
        'adminIntelligence.customer.description':
            '汇总展示账户、成员关系、工作区、关联订阅以及 Lenya 中记录的结构化产品活动。',
        'adminIntelligence.customer.featureKicker': '功能采用情况',
        'adminIntelligence.customer.featureAdoption': '此账户的功能使用情况',
        'adminIntelligence.customer.analyticsDisabled': '分析已关闭',
        'adminIntelligence.customer.consentRequired':
            '此账户尚未启用体验分析授权，因此未收集功能使用数据。',
        'adminIntelligence.customer.featuresWithEvents': '有事件的功能',
        'adminIntelligence.customer.trackedFeatures': '已跟踪功能',
        'adminIntelligence.customer.unknownFeatureKeys': '目录外的键',
        'adminIntelligence.customer.partialCoverage':
            '本报告仅显示经用户授权记录的结构化事件。未观察到某项功能并不能证明用户没有使用；跟踪覆盖尚不完整。',
        'adminIntelligence.customer.tableCaption':
            '此账户功能使用次数和时间报告',
        'adminIntelligence.customer.feature': '功能',
        'adminIntelligence.customer.section': '模块',
        'adminIntelligence.customer.usageCount': '使用次数',
        'adminIntelligence.customer.firstUse': '首次使用',
        'adminIntelligence.customer.lastUse': '最近使用',
        'adminIntelligence.customer.dataStatus': '数据状态',
        'adminIntelligence.customer.usageRecorded': '已记录使用',
        'adminIntelligence.customer.noFeatureEvent': '未记录事件',
        'adminIntelligence.customer.unregisteredFeatures': '目录之外的已记录键',
        'adminIntelligence.customer.notAvailable': '—',
        'adminIntelligence.customer.recordedUses': '已记录 {count} 次使用',
        'adminIntelligence.customer.unknownFeatureSummary':
            '使用 {count} 次 · 首次：{first} · 最近：{last}',
        'adminIntelligence.customer.platformAdmin': '平台管理员',
        'adminIntelligence.customer.account': '用户账户',
        'adminIntelligence.customer.memberSince': '加入时间：{date}',
        'adminIntelligence.customer.reportDate': '报告日期：{date}',
        'adminIntelligence.customer.backToCustomers': '返回客户列表',
        'adminIntelligence.customer.emailNotSet': '未提供邮箱',
        'adminIntelligence.customer.metric.organizationMembership':
            '组织成员关系',
        'adminIntelligence.customer.metric.organizationMembershipNote':
            '具有有效成员身份的租户',
        'adminIntelligence.customer.metric.workspaces': '工作区',
        'adminIntelligence.customer.metric.workspacesNote':
            '可访问且未归档的工作区',
        'adminIntelligence.customer.metric.activeBranches': '活跃分支',
        'adminIntelligence.customer.metric.activeBranchesNote':
            '所有可访问工作区',
        'adminIntelligence.customer.metric.trackedInteractions': '已记录交互',
        'adminIntelligence.customer.metric.trackedInteractionsNote':
            '仅结构化事件',
        'adminIntelligence.customer.tenantKicker': '组织与订阅',
        'adminIntelligence.customer.connectedOrganizations': '关联组织与订阅',
        'adminIntelligence.customer.noActiveOrganization':
            '此账户没有记录有效的组织成员关系。',
        'adminIntelligence.customer.rolePrefix': '角色：',
        'adminIntelligence.customer.subscriptionNotRecorded': '未记录订阅',
        'adminIntelligence.customer.planPrefix': '方案：',
        'adminIntelligence.customer.notDefined': '未定义',
        'adminIntelligence.customer.startsAt': '开始：{date}',
        'adminIntelligence.customer.endsAt': '结束：{date}',
        'adminIntelligence.customer.renewalStopped': '下一次续订将停止',
        'adminIntelligence.customer.activityKicker': '账户活动',
        'adminIntelligence.customer.latestActivity': '最近记录的活动',
        'adminIntelligence.customer.noEvents': '暂无事件',
        'adminIntelligence.customer.noProductEvents':
            '此账户尚未记录产品事件。',
        'adminIntelligence.customer.noModule': '无模块',
        'adminIntelligence.customer.workspaceKicker': '工作区资料',
        'adminIntelligence.customer.workspaceProfile':
            '工作区、业务资料与模块授权',
        'adminIntelligence.customer.workspaceCount': '{count} 个工作区',
        'adminIntelligence.customer.noActiveWorkspaces':
            '未找到具有有效成员关系的活跃工作区。',
        'adminIntelligence.customer.personalWorkspace': '个人工作区',
        'adminIntelligence.customer.businessWorkspace': '业务工作区',
        'adminIntelligence.customer.profilePrefix': '资料：',
        'adminIntelligence.customer.organizationRolePrefix': '组织角色：',
        'adminIntelligence.customer.activeBranchesPrefix': '活跃分支：',
        'adminIntelligence.customer.baseProfileModules': '资料基础模块',
        'adminIntelligence.customer.noStandardProfile':
            '此工作区未记录标准资料。',
        'adminIntelligence.customer.licensedModules': '方案允许的模块',
        'adminIntelligence.customer.licensedModulesMissing':
            '未记录所关联方案的模块授权列表；不会推断模块已启用。',
        'adminIntelligence.customer.privacyNote':
            '此管理视图仅使用获准的成员关系和事件数据，不显示 Flame 对话文本、密码、付款详情或员工私人记录。',
        'adminIntelligence.customer.role.owner': '所有者',
        'adminIntelligence.customer.role.admin': '管理员',
        'adminIntelligence.customer.role.manager': '工作区管理员',
        'adminIntelligence.customer.role.member': '成员',
        'adminIntelligence.customer.role.employee': '员工',
        'adminIntelligence.customer.subscription.active': '有效',
        'adminIntelligence.customer.subscription.canceled': '已取消',
        'adminIntelligence.customer.subscription.expired': '已过期',
        'adminIntelligence.customer.subscription.past_due': '逾期',
        'adminIntelligence.customer.subscription.suspended': '已暂停',
        'adminIntelligence.customer.event.user.registered': '账户已注册',
        'adminIntelligence.customer.event.workspace.created': '已创建工作区',
        'adminIntelligence.customer.event.module.viewed': '查看模块',
        'adminIntelligence.customer.event.feature.used': '使用功能',
        'adminIntelligence.customer.module.auth': '身份验证',
        'adminIntelligence.customer.module.dashboard': '仪表板',
        'adminIntelligence.customer.module.subscriptions': '订阅',
        'adminIntelligence.customer.module.growth': '增长',
        'adminIntelligence.customer.module.personal-finance': '个人财务',
        'adminIntelligence.customer.module.workspace': '工作区',
        'adminIntelligence.customer.module.projects': '项目',
        'adminIntelligence.customer.module.store': '商店',
        'adminIntelligence.customer.module.operations': '运营',
        'adminIntelligence.customer.module.manufacturing': '制造',
        'adminIntelligence.customer.module.restaurant': '餐饮',
        'adminIntelligence.customer.module.hospitality': '酒店服务',
        'adminIntelligence.customer.module.gaming': '游戏',
        'adminIntelligence.customer.module.payroll': '薪资',
        'adminIntelligence.customer.module.reports': '报告',
        'adminIntelligence.customer.module.settings': '设置',
        'adminIntelligence.customer.module.members': '成员',
        'adminIntelligence.customer.module.integrations': '集成',
        'adminIntelligence.customer.module.finance': '财务',
        'adminIntelligence.customer.module.branches': '分支机构',
        'adminIntelligence.customer.module.inventory': '库存',
        'adminIntelligence.customer.module.rental': '租赁',
        'adminIntelligence.customer.module.industry_workflows': '行业工作流',
        'adminIntelligence.customer.feature.workspace.personal.provision':
            '设置个人工作区',
        'adminIntelligence.customer.feature.workspace.business.create':
            '创建业务工作区',
        'adminIntelligence.customer.feature.workspace.branch.create':
            '创建分支机构',
        'adminIntelligence.customer.feature.workspace.member.add':
            '邀请工作区成员',
        'adminIntelligence.customer.feature.workspace.member.update':
            '管理成员角色和状态',
        'adminIntelligence.customer.feature.workspace.member.remove':
            '移除成员访问权限',
        'adminIntelligence.customer.feature.workspace.role.create':
            '创建自定义角色',
        'adminIntelligence.customer.feature.financial.account.create':
            '创建财务账户',
        'adminIntelligence.customer.feature.financial.category.create':
            '创建个人财务类别',
        'adminIntelligence.customer.feature.workspace.financial-category.create':
            '创建工作区财务类别',
        'adminIntelligence.customer.feature.workspace.cost-center.create':
            '创建成本中心',
        'adminIntelligence.customer.feature.workspace.ledger.transaction.record':
            '记录工作区总账交易',
        'adminIntelligence.customer.feature.financial.budget.create':
            '创建预算',
        'adminIntelligence.customer.feature.financial.transaction.record':
            '记录个人财务交易',
        'adminIntelligence.customer.feature.personal-finance.saving-goal.create':
            '创建储蓄目标',
        'adminIntelligence.customer.feature.gaming.payment.receive':
            '记录游戏时段收款',
        'adminIntelligence.customer.feature.projects.project.create':
            '创建承包项目',
        'adminIntelligence.customer.feature.projects.contract_revision.approve':
            '批准合同修订',
        'adminIntelligence.customer.feature.projects.progress_report.approve':
            '批准进度报告',
        'adminIntelligence.customer.feature.projects.progress_report.reject':
            '退回进度报告以供修改',
        'adminIntelligence.customer.feature.projects.valuation.approve':
            '批准项目工程量结算',
        'adminIntelligence.customer.feature.projects.stage_weights.approve':
            '批准项目阶段权重',
        'adminIntelligence.customer.feature.experience.contextual_help.view':
            '查看情境帮助',
        'adminIntelligence.customer.feature.experience.contextual_help.dismiss':
            '关闭或完成情境帮助',
        'adminIntelligence.customer.feature.experience.onboarding.step.complete':
            '完成入门步骤',
        'adminIntelligence.customer.feature.experience.onboarding.step.skip':
            '跳过入门步骤',
        'adminIntelligence.customer.feature.experience.feature_discovery.view':
            '查看功能探索中心',
        'adminIntelligence.customer.feature.experience.feature_discovery.pin':
            '从探索中心固定功能',
        'adminIntelligence.customer.feature.experience.feature_discovery.unpin':
            '从探索中心取消固定功能',
        'adminIntelligence.customer.feature.dashboard.layout.save':
            '保存仪表板布局',
        'adminIntelligence.customer.feature.store.purchase.payment.record':
            '记录商店购买付款',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.record':
            '在总账中记录支票结算',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.allocate':
            '将支票结算分配到多个单据',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.reverse':
            '冲销支票结算凭证',
        'adminIntelligence.customer.feature.workspace.cheque.status.transition':
            '更改支票状态',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.create':
            '创建支票到期提醒',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.complete':
            '完成支票提醒',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.cancel':
            '取消支票提醒',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.read':
            '阅读支票提醒通知',
        'adminIntelligence.customer.feature.workspace.cheque.holder.transfer':
            '转让支票持有人并记录背书',
        'adminIntelligence.customer.feature.workspace.cheque.calendar.override.disable':
            '停用支票日历例外',
        'adminIntelligence.customer.feature.workspace.financial_receivable.payment.receive':
            '记录应收款收款',
        'adminIntelligence.customer.feature.workspace.financial_payable.post':
            '将应付款凭证过账到总账',
        'adminIntelligence.customer.feature.workspace.financial_payable.payment.record':
            '记录债务付款',
        'adminIntelligence.customer.feature.operations.inventory.adjustment':
            '记录库存调整',
        'adminIntelligence.customer.feature.operations.inventory.transfer':
            '在仓库之间调拨库存',
        'adminIntelligence.customer.feature.operations.inventory.stocktake':
            '记录库存盘点',
        'adminIntelligence.customer.feature.operations.purchase.receive':
            '接收采购货物',
        'adminIntelligence.customer.feature.operations.purchase.return':
            '记录采购退货',
        'adminIntelligence.customer.feature.operations.sale.return':
            '记录销售退货',
        'adminIntelligence.customer.feature.operations.sale.finalize':
            '完成销售',
        'adminIntelligence.customer.feature.operations.pos.finalize':
            '完成 POS 销售',
        'adminIntelligence.customer.feature.operations.cash.shift.open':
            '开始收银班次',
        'adminIntelligence.customer.feature.operations.cash.shift.movement':
            '记录现金收款或付款',
        'adminIntelligence.customer.feature.operations.cash.shift.close':
            '关闭收银班次',
        'adminIntelligence.customer.feature.workspace.member.bulk_status.update':
            '批量更新工作区成员状态',
        'adminIntelligence.customer.feature.workspace.invitation.bulk_revoke':
            '批量撤销邀请',
        'adminIntelligence.customer.feature.workspace.branch.member.bulk_status.update':
            '批量更新分支机构成员状态',
        'adminIntelligence.customer.feature.workspace.announcement.bulk_mark_read':
            '批量将公告标记为已读',
        'adminIntelligence.customer.feature.workspace.announcement.mark_read':
            '将公告标记为已读',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.import':
            '导入银行对账单',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.match':
            '将银行交易与总账匹配',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.cheque_match':
            '将银行交易与支票匹配',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.allocate':
            '将银行交易分配到多个单据',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.ignore':
            '将交易移出匹配队列',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.restore':
            '将交易恢复到匹配队列',
        'adminIntelligence.customer.profile.commercial.retail': '零售',
        'adminIntelligence.customer.profile.commercial.restaurant': '餐厅',
        'adminIntelligence.customer.profile.commercial.cafe': '咖啡馆',
        'adminIntelligence.customer.profile.commercial.gaming_center':
            '游戏中心',
        'adminIntelligence.customer.profile.commercial.hotel': '酒店',
        'adminIntelligence.customer.profile.commercial.guest_house': '宾馆',
        'adminIntelligence.customer.profile.commercial.rental_goods':
            '商品租赁',
        'adminIntelligence.customer.profile.commercial.auto_service':
            '汽车维修服务中心',
        'adminIntelligence.customer.profile.commercial.sports_facility':
            '体育场馆',
        'adminIntelligence.customer.profile.commercial.medical_practice':
            '医疗诊所管理',
        'adminIntelligence.customer.profile.commercial.beauty_clinic':
            '美容诊所',
        'adminIntelligence.customer.profile.commercial.insurance_agency':
            '保险代理机构',
        'adminIntelligence.customer.profile.commercial.distribution':
            '配送与分销',
        'adminIntelligence.customer.profile.commercial.property_agency':
            '房地产中介',
        'adminIntelligence.customer.profile.commercial.hair_salon': '美发沙龙',
        'adminIntelligence.customer.profile.commercial.car_wash': '洗车服务',
        'adminIntelligence.customer.profile.commercial.after_sales': '售后服务',
        'adminIntelligence.customer.profile.commercial.confectionery':
            '糖果与坚果零售',
        'adminIntelligence.customer.profile.commercial.supermarket': '超市',
        'adminIntelligence.customer.profile.commercial.iron': '钢铁材料商店',
        'adminIntelligence.customer.profile.commercial.tile_ceramic':
            '瓷砖与陶瓷',
        'adminIntelligence.customer.profile.commercial.glass': '玻璃商店',
        'adminIntelligence.customer.profile.commercial.paint_tools':
            '油漆与工具商店',
        'adminIntelligence.customer.profile.commercial.building_materials':
            '建筑材料',
        'adminIntelligence.customer.profile.commercial.clothing': '服装',
        'adminIntelligence.customer.profile.commercial.bags_shoes':
            '箱包与鞋类',
        'adminIntelligence.customer.profile.commercial.eyewear': '眼镜零售',
        'adminIntelligence.customer.profile.commercial.textile_trade':
            '纺织品贸易',
        'adminIntelligence.customer.profile.commercial.cosmetics':
            '化妆品与个人护理',
        'adminIntelligence.customer.profile.commercial.auto_parts':
            '汽车零配件',
        'adminIntelligence.customer.profile.commercial.tire': '轮胎销售',
        'adminIntelligence.customer.profile.commercial.battery': '电池商店',
        'adminIntelligence.customer.profile.commercial.computer_mobile':
            '电脑与手机',
        'adminIntelligence.customer.profile.commercial.home_appliances':
            '家用电器',
        'adminIntelligence.customer.profile.commercial.electronics': '电子产品',
        'adminIntelligence.customer.profile.commercial.watch': '手表零售',
        'adminIntelligence.customer.profile.commercial.gold_jewelry':
            '黄金与珠宝零售',
        'adminIntelligence.customer.profile.industrial.bakery_grains':
            '烘焙与谷物',
        'adminIntelligence.customer.profile.industrial.recycling': '回收与废料',
        'adminIntelligence.customer.profile.industrial.wood_mdf':
            '木材与中密度纤维板',
        'adminIntelligence.customer.profile.industrial.stone_processing':
            '石材加工',
        'adminIntelligence.customer.profile.commercial.currency_exchange':
            '外汇服务',
        'adminIntelligence.customer.profile.commercial.other_services':
            '其他服务行业',
        'adminIntelligence.customer.profile.industrial.other_manufacturing':
            '其他制造业',
        'adminIntelligence.customer.profile.commercial.stationery':
            '文具与教育用品',
        'adminIntelligence.customer.profile.commercial.bedding': '床上用品',
        'adminIntelligence.customer.profile.commercial.carpet': '地毯与地垫',
        'adminIntelligence.customer.profile.commercial.protein_foods':
            '蛋白类食品零售',
        'adminIntelligence.customer.profile.commercial.safety_equipment':
            '安全与消防设备',
        'adminIntelligence.customer.profile.commercial.haberdashery':
            '缝纫辅料',
        'adminIntelligence.customer.profile.commercial.medical_supplies':
            '医疗、实验室与牙科用品',
        'adminIntelligence.customer.profile.commercial.trading_company':
            '贸易公司',
        'adminIntelligence.customer.profile.commercial.china_crystal':
            '瓷器、玻璃器皿与餐具',
        'adminIntelligence.customer.profile.commercial.kitchenware':
            '厨房用品与设备',
        'adminIntelligence.customer.profile.commercial.baby_goods':
            '婴幼儿用品',
        'adminIntelligence.customer.profile.commercial.sporting_goods':
            '体育用品零售',
        'adminIntelligence.customer.profile.commercial.handicrafts':
            '手工艺与应用艺术',
        'adminIntelligence.customer.profile.commercial.disposable_goods':
            '一次性用品',
        'adminIntelligence.customer.profile.commercial.animal_feed':
            '动物饲料零售',
        'adminIntelligence.customer.profile.commercial.butcher':
            '肉店与肉类零售',
        'adminIntelligence.customer.profile.commercial.print_copy_center':
            '印刷与复印中心',
        'adminIntelligence.customer.profile.commercial.heating_cooling':
            '供暖、制冷与暖通空调',
        'adminIntelligence.customer.profile.industrial.tannery':
            '制革与皮革加工',
        'adminIntelligence.customer.profile.commercial.produce_market':
            '水果与蔬菜市场',
        'adminIntelligence.customer.profile.commercial.catering':
            '餐饮与宴会服务',
        'adminIntelligence.customer.profile.commercial.legacy': '其他商业活动',
        'adminIntelligence.customer.profile.industrial.factory': '工厂',
        'adminIntelligence.customer.profile.industrial.workshop': '生产车间',
        'adminIntelligence.customer.profile.industrial.production_unit':
            '生产单位',
        'adminIntelligence.customer.profile.industrial.assembly_unit':
            '装配单位',
        'adminIntelligence.customer.profile.contracting.independent':
            '独立承包商',
        'adminIntelligence.customer.profile.contracting.company':
            '工程承包公司',
        'adminIntelligence.customer.profile.contracting.project_team':
            '项目制组织',
        'adminIntelligence.customer.module.project_accounting': '项目会计',
        'adminIntelligence.index.title': 'Lenya 智能中心',
        'adminIntelligence.index.description':
            '以数据洞察客户、产品行为和增长机会，不依赖猜测或演示数据，也不访问用户私人内容。',
        'adminIntelligence.index.platformAccess': '平台管理权限',
        'adminIntelligence.index.updatedAt': '更新于 {date}',
        'adminIntelligence.index.navigationLabel': '智能中心版块',
        'adminIntelligence.index.analyticsNavigation': '分析导航',
        'adminIntelligence.index.privacyNotice':
            '仅存储必要的结构化数据。Flame 对话文本和用户自由输入的内容不会用于营销分析。',
        'adminIntelligence.index.customerSearch': '搜索客户姓名或邮箱',
        'adminIntelligence.index.customers.cohortLabel': '账户群组',
        'adminIntelligence.index.customers.cohort.all': '所有活跃账户',
        'adminIntelligence.index.customers.cohort.new':
            '所选时间范围内的新账户',
        'adminIntelligence.index.customers.cohort.active':
            '所选时间范围内有授权事件的用户',
        'adminIntelligence.index.customers.cohort.consented':
            '已同意分析的账户',
        'adminIntelligence.index.customers.cohortCounts.all': '活跃账户总数',
        'adminIntelligence.index.customers.cohortCounts.new': '新账户',
        'adminIntelligence.index.customers.cohortCounts.newNote':
            '在所选日期范围内创建',
        'adminIntelligence.index.customers.cohortCounts.active': '活跃用户',
        'adminIntelligence.index.customers.cohortCounts.activeNote':
            '所选范围内的授权事件',
        'adminIntelligence.index.customers.cohortCounts.consented':
            '已同意分析',
        'adminIntelligence.index.customers.cohortCounts.consentedNote':
            '账户当前的授权设置',
        'adminIntelligence.index.customers.cohortNote':
            '群组可能重叠。活跃情况仅依据所选日期范围内、经用户同意记录的事件；没有观察到事件并不代表用户未使用。',
        'adminIntelligence.index.customers.plan': '套餐',
        'adminIntelligence.index.customers.plan.personal': '个人',
        'adminIntelligence.index.customers.plan.business': '企业（旧版）',
        'adminIntelligence.index.customers.plan.growth': '成长（旧版）',
        'adminIntelligence.index.customers.plan.start': '起步',
        'adminIntelligence.index.customers.plan.growth_3':
            '成长（三个工作空间）',
        'adminIntelligence.index.customers.plan.professional': '专业版',
        'adminIntelligence.index.customers.plan.enterprise': '企业版',
        'adminIntelligence.index.customers.planBreakdownTitle':
            '按套餐统计的有效订阅',
        'adminIntelligence.index.customers.planCountLabel': '账户',
        'adminIntelligence.index.customers.workspaceProfileBreakdownTitle':
            '按行业类型统计的企业工作空间',
        'adminIntelligence.index.customers.workspaceCountLabel': '工作空间',
        'adminIntelligence.index.customers.consentingMemberLabel':
            '已同意分析的成员',
        'adminIntelligence.index.customers.noPlanData':
            '报告结束日期没有有效订阅。',
        'adminIntelligence.index.customers.noWorkspaceProfileData':
            '没有找到包含有效且同意分析成员的企业工作空间。',
        'adminIntelligence.index.customers.dimensionMeasurementNote':
            '套餐按报告结束日期仍有效的订阅统计。行业类型仅统计未归档、至少有一名有效且同意分析成员的企业工作空间；这是当前状态汇总，而非所选时间范围内的活动事件。',
        'adminIntelligence.index.customers.cohortTrendTitle':
            '每日注册与活跃情况',
        'adminIntelligence.index.customers.eventsInRange': '所选范围内的事件',
        'adminIntelligence.index.fromDate': '开始日期',
        'adminIntelligence.index.toDate': '结束日期',
        'adminIntelligence.index.applyFilters': '应用筛选',
        'adminIntelligence.index.downloadCsv': '下载 CSV',
        'adminIntelligence.index.csvPrivacy':
            '导出内容仅包含汇总且不可识别个人身份的指标。',
        'adminIntelligence.index.section.overview': '概览',
        'adminIntelligence.index.section.customers': '客户洞察',
        'adminIntelligence.index.section.behavior': '用户行为',
        'adminIntelligence.index.section.needs': '需求发现',
        'adminIntelligence.index.section.products': '产品表现',
        'adminIntelligence.index.section.growth': '销售与增长',
        'adminIntelligence.index.section.flame': 'Flame 智能分析',
        'adminIntelligence.index.section.health': '客户健康度',
        'adminIntelligence.index.section.opportunities': '增长机会',
        'adminIntelligence.index.section.personalization': '个性化',
        'adminIntelligence.index.section.feedback': '反馈',
        'adminIntelligence.index.section.trends': '趋势',
        'adminIntelligence.index.section.experiments': '实验',
        'adminIntelligence.index.section.privacy': '隐私',
        'adminIntelligence.index.section.reports': '报告',
        'adminIntelligence.index.status.available': '已记录数据',
        'adminIntelligence.index.status.insufficient': '数据不足',
        'adminIntelligence.index.empty.noSyntheticData':
            '不会以样例或估算值替代真实数据。',
        'adminIntelligence.index.overview.noEvents':
            '所选时间范围内尚无事件记录。',
        'adminIntelligence.index.overview.trendAria':
            '所选时间范围内每日记录的事件数量',
        'adminIntelligence.index.overview.noModuleData':
            '没有足够的数据来比较模块。',
        'adminIntelligence.index.overview.views': '次查看',
        'adminIntelligence.index.overview.users': '位用户',
        'adminIntelligence.index.overview.registeredUsers': '注册用户',
        'adminIntelligence.index.overview.registeredUsersNote':
            '系统中的活跃账户',
        'adminIntelligence.index.overview.activeWorkspaces': '活跃工作区',
        'adminIntelligence.index.overview.activeWorkspacesNote':
            '未归档的工作区',
        'adminIntelligence.index.overview.organizations': '组织',
        'adminIntelligence.index.overview.organizationsNote': '已注册的租户',
        'adminIntelligence.index.overview.behaviorEvents': '行为事件',
        'adminIntelligence.index.overview.selectedRange': '在所选时间范围内',
        'adminIntelligence.index.overview.subscriptions': '订阅',
        'adminIntelligence.index.overview.subscriptionsNote': '现有订阅记录',
        'adminIntelligence.index.overview.activityTrend': '已记录活动趋势',
        'adminIntelligence.index.overview.activeUsersCaption':
            '位活跃用户（已记录数据）',
        'adminIntelligence.index.overview.topModules': '访问量最高的模块',
        'adminIntelligence.index.overview.latestEvents': '最新记录的事件',
        'adminIntelligence.index.overview.noModule': '无模块',
        'adminIntelligence.index.overview.subscriptionHealth': '订阅状态',
        'adminIntelligence.index.overview.noSubscriptionData':
            '没有可用的订阅状态数据。',
        'adminIntelligence.index.customers.totalUsers': '用户总数',
        'adminIntelligence.index.customers.totalUsersNote': '来自用户主表',
        'adminIntelligence.index.customers.usersWithEvents': '有事件的用户',
        'adminIntelligence.index.customers.usersWithEventsNote':
            '仅依据已记录的事件',
        'adminIntelligence.index.customers.accountWorkspaceView':
            '账户与工作区',
        'adminIntelligence.index.customers.maxResults': '最多 50 条结果',
        'adminIntelligence.index.customers.noSearchResults':
            '没有找到符合搜索条件的客户。',
        'adminIntelligence.index.customers.customer': '客户',
        'adminIntelligence.index.customers.workspaces': '工作区',
        'adminIntelligence.index.customers.organizations': '组织',
        'adminIntelligence.index.customers.events': '事件',
        'adminIntelligence.index.customers.lastActivity': '最近活动',
        'adminIntelligence.index.customers.emailNotSet': '未提供邮箱',
        'adminIntelligence.index.customers.openCustomerProfile': '打开客户资料',
        'adminIntelligence.index.customers.insufficientActivity':
            '账户和成员关系数据可用，但记录的事件尚不足以分析每位客户的互动情况。',
        'adminIntelligence.index.event.page_view': '页面浏览',
        'adminIntelligence.index.event.cta_click': '点击行动按钮',
        'adminIntelligence.index.event.lead_submit': '提交潜在客户表单',
        'adminIntelligence.index.event.demo_request': '申请演示',
        'adminIntelligence.index.event.trial_activation': '试用已激活',
        'adminIntelligence.index.event.purchase': '购买',
        'adminIntelligence.index.event.module.viewed': '查看模块',
        'adminIntelligence.index.event.feature.used': '使用功能',
        'adminIntelligence.index.event.workflow.started': '工作流已启动',
        'adminIntelligence.index.event.workflow.completed': '工作流已完成',
        'adminIntelligence.index.event.workflow.failed': '工作流失败',
        'adminIntelligence.index.event.plan.comparison.viewed': '查看方案对比',
        'adminIntelligence.index.event.checkout.started': '开始结账',
        'adminIntelligence.index.event.subscription.activated': '订阅已激活',
        'adminIntelligence.index.event.subscription.upgraded': '订阅已升级',
        'adminIntelligence.index.event.subscription.cancelled': '订阅已取消',
        'adminIntelligence.index.event.flame.action.completed':
            'Flame 操作已完成',
        'adminIntelligence.index.event.search.no_results': '搜索无结果',
        'adminIntelligence.index.event.support.requested': '请求支持',

        'accountDeletion.review.title': '账户删除审核',
        'accountDeletion.review.status.label': '状态',
        'accountDeletion.review.description':
            '如果账户具有 Tenant、工作区或分支成员关系或所有权记录，在共享记录完成审核前不会执行物理删除。提交请求仅启动人工审核，不会删除账户。',
        'accountDeletion.review.status.pending': '待审核',
        'accountDeletion.review.status.in_review': '审核中',
        'accountDeletion.review.status.approved': '已批准进行人工处理',
        'accountDeletion.review.requestedAt': '申请时间',
        'accountDeletion.review.cancel': '取消审核申请',
        'accountDeletion.review.submit': '申请审核',
        'accountDeletion.review.submitting': '正在提交...',
        'workspace.rbac.title': '自定义角色',
        'workspace.rbac.description':
            '仅选择每个角色所需的访问权限。工作区所有权、成员管理和订阅控制不能委派给自定义角色。',
        'workspace.rbac.permissionsTitle': '工作区专属权限',
        'workspace.rbac.permissionsDescription':
            '这些权限仅可在当前工作区中选择，并可授予自定义角色。只有当实际操作的服务器端授权检查相同权限键时，该操作才会受到保护。',
        'workspace.rbac.definitionCodeLabel': '权限代码',
        'workspace.rbac.definitionNameLabel': '权限名称',
        'workspace.rbac.definitionDescriptionLabel': '说明',
        'workspace.rbac.definitionCreate': '创建自定义权限',
        'workspace.rbac.definitionCreating': '正在保存...',
        'workspace.rbac.definitionDelete': '删除定义',
        'workspace.rbac.definitionDeleteTitle': '删除自定义权限',
        'workspace.rbac.definitionDeleteDescription':
            '删除权限定义“{name}”？仅当没有自定义角色使用此权限时才能删除。',
        'workspace.rbac.definitionCreated': '已创建自定义权限定义。',
        'workspace.rbac.definitionDeleted': '已删除权限定义“{name}”。',
        'workspace.rbac.definitionDeleteFailed':
            '无法删除该定义。可能仍有自定义角色正在使用此权限。',
        'workspace.rbac.roleNameLabel': '角色名称',
        'workspace.rbac.roleCreate': '创建自定义角色',
        'workspace.rbac.roleCreating': '正在保存...',
        'workspace.rbac.roleUpdate': '保存角色更改',
        'workspace.rbac.roleCancel': '取消编辑',
        'workspace.rbac.roleEdit': '编辑',
        'workspace.rbac.roleCopy': '复制',
        'workspace.rbac.roleDelete': '删除角色',
        'workspace.rbac.rolePermissionsCount': '{count} 项有效权限',
        'workspace.rbac.roleEmpty': '尚未定义自定义角色。',
        'workspace.rbac.roleCopySuffix': '副本',
        'workspace.rbac.roleCopyTitle': '复制自定义角色',
        'workspace.rbac.roleCopyDescription':
            '为“{name}”的独立副本选择一个新名称。原角色的成员和邀请不会复制。',
        'workspace.rbac.roleCopyName': '新角色名称',
        'workspace.rbac.roleCopySubmit': '创建副本',
        'workspace.rbac.roleCopied': '已创建“{name}”的独立副本。',
        'workspace.rbac.roleCopyFailed': '无法复制该角色。请检查名称和权限。',
        'workspace.rbac.roleDeleteTitle': '删除自定义角色',
        'workspace.rbac.roleDeleteDescription':
            '删除角色“{name}”？仍被成员或邀请使用的角色无法删除。',
        'workspace.rbac.roleDeleted': '已删除角色“{name}”。',
        'workspace.rbac.roleDeleteFailed':
            '无法删除该角色。可能仍有成员或邀请正在使用。',
        'workspace.rbac.confirmCancel': '取消',
        'workspace.rbac.role.owner': '所有者',
        'workspace.rbac.role.admin': '管理员',
        'workspace.rbac.role.manager': '经理',
        'workspace.rbac.role.member': '成员',
        'workspace.rbac.role.custom': '自定义角色',
        'workspace.rbac.group.workspace': '工作区',
        'workspace.rbac.group.members': '成员',
        'workspace.rbac.group.branches': '分支',
        'workspace.rbac.group.finance': '财务',
        'workspace.rbac.group.payroll': '薪资',
        'workspace.rbac.group.tax_invoices': '电子税务发票',
        'workspace.rbac.group.cheques': '支票与银行业务',
        'workspace.rbac.group.operations': '运营与库存',
        'workspace.rbac.group.procurement': '采购',
        'workspace.rbac.group.manufacturing': '制造',
        'workspace.rbac.group.projects': '项目与承包',
        'workspace.rbac.group.restaurant': '餐厅',
        'workspace.rbac.group.gaming': '游戏中心',
        'workspace.rbac.group.store': '商店',
        'workspace.rbac.group.hospitality': '住宿服务',
        'workspace.rbac.group.industry_workflows': '行业工作流',
        'workspace.rbac.group.rental': '租赁',
        'workspace.rbac.group.reports': '报表',
        'workspace.rbac.group.workspace_custom': '工作区专属权限',

        // Built-in Workspace permission labels.
        'workspace.rbac.permission.workspace.view': '查看工作区',
        'workspace.rbac.permission.members.view': '查看成员和邀请',
        'workspace.rbac.permission.branches.view': '查看分支',
        'workspace.rbac.permission.branches.manage': '管理分支',
        'workspace.rbac.permission.finance.view': '查看财务信息',
        'workspace.rbac.permission.finance.manage': '记录并管理财务操作',
        'workspace.rbac.permission.payroll.view': '查看员工资料和合同',
        'workspace.rbac.permission.payroll.compensation.view':
            '查看薪资金额、扣款和工资单',
        'workspace.rbac.permission.payroll.manage': '管理员工、合同和薪资',
        'workspace.rbac.permission.tax_invoices.view': '查看税务发票',
        'workspace.rbac.permission.tax_invoices.manage': '管理并提交税务发票',
        'workspace.rbac.permission.cheques.view': '查看支票和支票簿',
        'workspace.rbac.permission.cheques.manage': '管理支票及其状态',
        'workspace.rbac.permission.operations.view': '查看运营和库存',
        'workspace.rbac.permission.operations.manage': '管理运营和库存',
        'workspace.rbac.permission.procurement.view': '查看采购申请',
        'workspace.rbac.permission.procurement.request': '创建并跟踪采购申请',
        'workspace.rbac.permission.procurement.approve': '批准或退回采购申请',
        'workspace.rbac.permission.procurement.evaluate':
            '记录并评估供应商报价',
        'workspace.rbac.permission.procurement.manage': '管理采购政策和流程',
        'workspace.rbac.permission.manufacturing.view': '查看生产和订单',
        'workspace.rbac.permission.manufacturing.manage': '管理配方和生产',
        'workspace.rbac.permission.projects.view': '查看项目和合同',
        'workspace.rbac.permission.projects.manage': '管理项目和合同',
        'workspace.rbac.permission.restaurant.view': '查看餐厅信息',
        'workspace.rbac.permission.restaurant.manage': '管理餐厅运营',
        'workspace.rbac.permission.gaming.view': '查看游戏中心',
        'workspace.rbac.permission.gaming.manage': '管理游戏中心日常运营',
        'workspace.rbac.permission.gaming.configuration.manage':
            '管理费率、套餐和游戏设置',
        'workspace.rbac.permission.gaming.payments.receive':
            '接收并记录场次账单付款',
        'workspace.rbac.permission.store.view': '查看商店运营',
        'workspace.rbac.permission.store.manage': '管理商店运营',
        'workspace.rbac.permission.hospitality.view': '查看客房和前台',
        'workspace.rbac.permission.hospitality.manage': '管理客房、预订和入住',
        'workspace.rbac.permission.industry_workflows.view':
            '查看行业专属工作流',
        'workspace.rbac.permission.industry_workflows.manage':
            '创建并管理行业工作流',
        'workspace.rbac.permission.rental.view': '查看资产、预订和租赁合同',
        'workspace.rbac.permission.rental.manage': '管理资产、预订、交付和归还',
        'workspace.rbac.permission.reports.view': '查看报表',
    },
    fr: {
        'pwa.offline.message':
            'Votre appareil semble hors ligne. Les informations affichées peuvent ne pas être à jour ; les actions nécessitant le serveur seront disponibles après la reconnexion.',
        'pwa.update.available': 'Une nouvelle version de Lenya est prête.',
        'pwa.update.action': 'Mettre à jour',
        'pwa.update.activated': 'La nouvelle version est activée.',
        'pwa.update.reload': 'Recharger',
        'pwa.install.description': 'Installer Lenya sur cet appareil.',
        'pwa.install.action': 'Installer l’application',
        'pwa.install.guideAction': 'Guide d’installation',
        'pwa.install.guide.label': 'Installer Lenya sur iPhone et iPad',
        'pwa.install.guide.instruction':
            'Dans Safari, ouvrez Partager puis choisissez « Sur l’écran d’accueil ». Vérifiez le nom et l’icône de Lenya avant l’ajout.',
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
        'appearance.densityTitle': 'Densité du tableau de bord',
        'appearance.densityDescription':
            'Réglez l’espacement des cartes et sections pour ce compte.',
        'appearance.densityLabel': 'Choisir la densité du tableau de bord',
        'appearance.densityComfortable': 'Aérée',
        'appearance.densityComfortableDescription':
            'Plus d’espace pour une présentation plus ouverte.',
        'appearance.densityCompact': 'Compacte',
        'appearance.densityCompactDescription':
            'Moins d’espace sans masquer le contenu ni réduire les textes et contrôles.',
        'appearance.densitySaved':
            'La densité du tableau de bord a été enregistrée.',
        'appearance.densityFailed':
            'Impossible d’enregistrer la densité. Réessayez.',
        'workspace.settings.page.title': 'Paramètres · {name}',
        'workspace.settings.backToDashboard': 'Retour au tableau de bord',
        'workspace.settings.heading': 'Paramètres de l’espace de travail',
        'workspace.settings.description':
            'Gérez les informations d’affichage de l’espace. Le renommage ne modifie ni son identifiant interne ni ses liens avec l’organisation et les données financières.',
        'workspace.settings.rename.title': 'Renommer l’espace de travail',
        'workspace.settings.rename.description':
            'Modifiez le nom affiché de cet espace de travail.',
        'workspace.settings.name.label': 'Nom de l’espace de travail',
        'workspace.settings.name.help':
            'L’adresse interne de l’espace est mise à jour automatiquement et reste unique.',
        'workspace.settings.slug.label': 'Identifiant lisible',
        'workspace.settings.slug.help':
            'L’identifiant lisible est géré par le système et ne peut pas être modifié directement.',
        'workspace.settings.cancel': 'Annuler',
        'workspace.settings.save': 'Enregistrer les modifications',
        'workspace.settings.saving': 'Enregistrement…',
        'workspace.settings.archive.title': 'Archiver l’espace de travail',
        'workspace.settings.archive.description':
            'L’archivage arrête les nouvelles saisies et modifications dans cet espace. Les données financières, l’organisation, les branches et l’historique sont conservés. Le propriétaire peut restaurer l’espace si le quota le permet.',
        'workspace.settings.archive.action': 'Archiver l’espace',
        'workspace.settings.archive.loading': 'Archivage…',
        'workspace.settings.archive.dialog.title':
            'Archiver cet espace de travail ?',
        'workspace.settings.archive.dialog.description':
            'Les nouvelles saisies et modifications dans « {name} » seront arrêtées, mais les données financières, l’organisation, les branches et l’historique ne seront pas supprimés. Le propriétaire peut restaurer l’espace si le quota le permet.',
        'workspace.settings.archive.confirm': 'Confirmer l’archivage',
        'workspace.settings.copyLink': 'Copier le lien de l’espace',
        'workspace.settings.linkCopied': 'Lien de l’espace de travail copié.',
        'workspace.settings.linkCopyFailed':
            'Impossible de copier le lien. Vérifiez l’autorisation du presse-papiers.',
        'workspace.financialReport.page.title': 'Rapport financier · {name}',
        'workspace.financialReport.backToLedger': 'Retour au grand livre',
        'workspace.financialReport.heading': 'Rapport financier',
        'workspace.financialReport.description':
            '{name} — rapport des revenus et dépenses basé sur les écritures du grand livre',
        'workspace.financialReport.manageBudgets': 'Gérer les budgets',
        'workspace.financialReport.manageFixedAssets':
            'Gérer les immobilisations',
        'workspace.financialReport.filters.title': 'Filtres du rapport',
        'workspace.financialReport.filters.description':
            'Choisissez une période et une succursale pour le rapport.',
        'workspace.financialReport.filters.apply': 'Appliquer les filtres',
        'workspace.financialReport.filters.applying': 'Application…',
        'workspace.financialReport.filters.clear': 'Effacer',
        'workspace.financialReport.date.from': 'Date de début',
        'workspace.financialReport.date.to': 'Date de fin',
        'workspace.financialReport.branch.label': 'Succursale',
        'workspace.financialReport.branch.all': 'Toutes les succursales',
        'workspace.financialReport.exportCsv': 'Télécharger le CSV du rapport',
        'workspace.financialReport.summary.title': 'Synthèse par devise',
        'workspace.financialReport.summary.incomeNet': 'Revenus nets',
        'workspace.financialReport.summary.expenseNet': 'Dépenses nettes',
        'workspace.financialReport.summary.net': 'Résultat net',
        'workspace.financialReport.summary.empty.title':
            'Aucune transaction trouvée pour cette période.',
        'workspace.financialReport.summary.empty.description':
            'Vérifiez la période ou la succursale sélectionnée.',
        'workspace.financialReport.categories.title':
            'Performance par catégorie',
        'workspace.financialReport.categories.empty':
            'Aucune catégorie financière n’a été enregistrée pour ces filtres.',
        'workspace.financialReport.item.type': 'Type',
        'workspace.financialReport.item.income': 'Revenu',
        'workspace.financialReport.item.expense': 'Dépense',
        'workspace.financialReport.item.currency': 'Devise',
        'workspace.financialReport.item.netAmount': 'Montant net',
        'workspace.financialReport.table.category': 'Catégorie',
        'workspace.financialReport.note':
            'Les montants sont calculés à partir du grand livre. Les écritures d’extourne sont déduites des totaux par catégorie et de la synthèse revenus/dépenses ; les devises sont affichées séparément.',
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
        'workspace.directory.pageTitle': "Espaces de travail",
        'workspace.directory.brand': "Espaces de travail Lenya",
        'workspace.directory.heading': "Vos espaces de travail",
        'workspace.directory.description': "Seuls les espaces de travail pour lesquels votre compte dispose d’une adhésion active et d’un accès vérifié sont affichés.",
        'workspace.directory.available': "Espaces disponibles",
        'workspace.directory.listLabel': "Espaces de travail auxquels vous avez accès",
        'workspace.directory.active': "Espace actif",
        'workspace.directory.switching': "Changement en cours…",
        'workspace.directory.current': "Espace actuel",
        'workspace.directory.switch': "Accéder à cet espace",
        'workspace.directory.emptyTitle': "Aucun espace de travail actif pour le moment",
        'workspace.directory.emptyDescription': "Après la création d’un espace ou l’acceptation d’une invitation et l’activation de l’adhésion, il apparaîtra ici.",
        'workspace.directory.backToDashboard': "Retour au tableau de bord",
        'navigation.workspace': 'Navigation de l’espace de travail',
        'navigation.quick': 'Navigation rapide',
        'navigation.openNavigation': 'Ouvrir la navigation',
        'navigation.collapseNavigation': 'Réduire la navigation',
        'navigation.activeWorkspace': 'Espace actif',
        'navigation.primary': 'Navigation principale',
        'navigation.adminClubManagement': 'Gérer Lenya Club',
        'navigation.adminMissionManagement':
            'Gérer les missions et récompenses',
        'navigation.industryPackManagement': 'Gestion du pack métier',
        'navigation.brandIdentity': 'Identité de marque',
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
        'navigation.adminOverview': 'Vue d’ensemble de l’administration',
        'navigation.adminGrowth': 'Croissance et marketing',
        'navigation.adminMissions': 'Missions et récompenses',
        'navigation.adminArticles': 'Publication d’articles',
        'navigation.adminContent': 'Contenu du site',
        'navigation.adminMedia': 'Médiathèque',
        'navigation.adminPlans': 'Offres et abonnements',
        'navigation.adminLeads': 'Prospects commerciaux',
        'navigation.adminCampaigns': 'Campagnes',
        'navigation.adminExperiments': 'Expériences',
        'navigation.adminDemos': 'Scénarios de démonstration',
        'navigation.adminMarketingAssistant': 'Assistant marketing',
        'navigation.adminIndustries': 'Secteurs et catégories',
        'navigation.current': 'Actif',
        'navigation.currentLocation': 'Vous êtes ici',
        'ai.formInteractive': 'Formulaire interactif',
        'ai.selectOption': 'Choisir une option',
        'ai.requiredField': 'Ce champ est obligatoire.',
        'ai.requiredFieldsSummary':
            '{count} champs obligatoires restent à compléter.',
        'tenant.members.title': 'Gérer les membres du compte',
        'tenant.members.description':
            'Gérez les membres de ce Tenant. La suspension ne supprime pas l’historique des adhésions aux espaces de travail ou aux succursales.',
        'tenant.members.active': 'Actif',
        'tenant.members.inactive': 'Inactif',
        'tenant.members.suspend': 'Suspendre l’accès au Tenant',
        'tenant.members.restore': 'Rétablir l’accès au Tenant',
        'tenant.members.updating': 'Mise à jour…',
        'tenant.members.statusUpdated': 'Le statut d’accès du membre a été mis à jour.',
        'tenant.members.statusUpdateFailed': 'Impossible de mettre à jour l’accès du membre. Vérifiez les autorisations et la connexion.',
        'tenant.members.disabledAccount':
            'Le compte principal est désactivé. Réactivez-le dans les paramètres de sécurité avant de rétablir l’accès au Tenant.',
        'tenant.members.workspaceSummary':
            '{active} espaces actifs · {inactive} inactifs',
        'tenant.members.empty': 'Aucun membre à afficher.',
        'tenant.members.owner': 'Propriétaire du compte',
        'tenant.members.member': 'Membre du compte',
        'ai.reviewRequiredFields':
            'Complétez les champs signalés avant de demander un aperçu.',
        'ai.saveDraft': 'Enregistrer le brouillon',
        'ai.preview': 'Vérifier et prévisualiser',
        'ai.savingDraft': 'Enregistrement du brouillon…',
        'ai.autoSavingDraft': 'Enregistrement automatique du brouillon…',
        'ai.autoSavedDraft':
            'Modifications du brouillon enregistrées automatiquement.',
        'ai.unsavedDraftChanges': 'Modifications non enregistrées',
        'ai.autoSaveFailed':
            'L’enregistrement automatique a échoué. Utilisez Enregistrer le brouillon pour réessayer.',
        'ai.preparingPreview': 'Préparation de l’aperçu…',
        'ai.previewReceived':
            'Le serveur a renvoyé un nouvel aperçu. Veuillez le vérifier.',
        'ai.draftSaved':
            'Brouillon enregistré. Aucune opération n’a été exécutée.',
        'ai.previewFallbackTitle': 'Aperçu de l’action du formulaire',
        'ai.previewResult': 'Résultat de l’aperçu serveur',
        'ai.previewFallbackDetails':
            'Le serveur a renvoyé un aperçu, mais aucun détail supplémentaire n’est disponible.',
        'ai.previewStatus': 'Statut',
        'ai.serverMissingFields': 'Champs incomplets côté serveur : {fields}',
        'ai.previewNotExecution':
            'Remplir le formulaire ou consulter son aperçu n’exécute pas l’opération.',
        'ai.saveFailed': 'Impossible d’enregistrer le brouillon.',
        'workspace.item.001.title': 'Tableau de bord',
        'workspace.item.002.title': 'Assistant IA',
        'workspace.item.003.title': 'Créer un espace professionnel',
        'workspace.item.004.title': 'Offres et fonctionnalités',
        'workspace.item.005.title': 'Comparer les offres',
        'workspace.item.006.title': 'Notifications',
        'workspace.item.007.title': 'Missions et récompenses',
        'workspace.item.008.title': 'Mon profil',
        'workspace.item.009.title': 'Sécurité du compte',
        'workspace.item.010.title': 'Apparence',
        'workspace.item.011.title': 'Vue financière',
        'workspace.item.012.title': 'Comptes personnels',
        'workspace.item.013.title': 'Transactions',
        'workspace.item.014.title': 'Budgets',
        'workspace.item.015.title': 'Objectifs d’épargne',
        'workspace.item.016.title': 'Transactions récurrentes',
        'workspace.item.017.title': 'Calendrier financier',
        'workspace.item.018.title': 'Rapports personnels',
        'workspace.item.019.title': 'Centre des opérations',
        'workspace.item.020.title': 'Produits et services',
        'workspace.item.021.title': 'Stocks',
        'workspace.item.022.title': 'Ventes',
        'workspace.item.023.title': 'Achats',
        'workspace.item.024.title': 'Vente rapide',
        'workspace.item.025.title': 'Tiers',
        'workspace.item.026.title': 'Caisse',
        'workspace.item.027.title': 'Jetons API',
        'workspace.item.028.title': 'Webhooks',
        'workspace.item.029.title': 'Échange de données',
        'workspace.item.030.title': 'Service SMS',
        'workspace.item.031.title': 'Vue de la boutique',
        'workspace.item.032.title': 'Produits',
        'workspace.item.033.title': 'Stock de la boutique',
        'workspace.item.034.title': 'Achats de la boutique',
        'workspace.item.035.title': 'Ventes de la boutique',
        'workspace.item.036.title': 'Commandes',
        'workspace.item.037.title': 'Clients',
        'workspace.item.038.title': 'Fournisseurs',
        'workspace.item.039.title': 'Catalogue avancé',
        'workspace.item.040.title': 'Paiements des achats',
        'workspace.item.041.title': 'Rapports de la boutique',
        'workspace.item.042.title': 'Centre de production',
        'workspace.item.043.title': 'Projets',
        'workspace.item.044.title': 'Rapports périodiques de projet',
        'workspace.item.045.title': 'Comptes financiers',
        'workspace.item.046.title': 'Grand livre',
        'workspace.item.047.title': 'Budgets de l’organisation',
        'workspace.item.048.title': 'Gestion des chèques',
        'workspace.item.049.title': 'Échéances des chèques',
        'workspace.item.050.title': 'Rappels financiers',
        'workspace.item.051.title': 'Factures fiscales',
        'workspace.item.052.title': 'Contribuables et dossiers fiscaux',
        'workspace.item.053.title': 'Mémoire fiscale',
        'workspace.item.054.title': 'Dettes fournisseurs',
        'workspace.item.055.title': 'Créances clients',
        'workspace.item.056.title': 'Rapprochement bancaire',
        'workspace.item.057.title': 'Soldes financiers',
        'workspace.item.058.title': 'Analyse financière',
        'workspace.item.059.title': 'Rapports financiers',
        'workspace.item.060.title': 'Club clients',
        'workspace.item.061.title': 'Centre de paie',
        'workspace.item.062.title': 'Éléments de paie',
        'workspace.item.063.title': 'Présence du personnel',
        'workspace.item.064.title': 'Rapports de paie',
        'workspace.item.065.title': 'Ajustements de paie',
        'workspace.item.066.title': 'Révision des contrats',
        'workspace.item.067.title': 'Menu des plats et boissons',
        'workspace.item.068.title': 'Salle et tables',
        'workspace.item.069.title': 'Caisse et facturation',
        'workspace.item.070.title': 'File de cuisine',
        'workspace.item.071.title': 'Commandes du restaurant',
        'workspace.item.072.title': 'Réservation de table',
        'workspace.item.073.title': 'Rapports du restaurant',
        'workspace.item.074.title': 'Centre de jeux',
        'workspace.item.075.title': 'Sessions de jeu',
        'workspace.item.076.title': 'Stations',
        'workspace.item.077.title': 'Tarifs',
        'workspace.item.078.title': 'Réservations',
        'workspace.item.079.title': 'Liste d’attente',
        'workspace.item.080.title': 'Rapports du centre de jeux',
        'workspace.item.081.title': 'Centre d’hébergement',
        'workspace.item.082.title': 'Disponibilités',
        'workspace.item.083.title': 'Calendrier des disponibilités',
        'workspace.item.084.title': 'Réservations d’hébergement',
        'workspace.item.085.title': 'Nouvelle réservation',
        'workspace.item.086.title': 'Chambres',
        'workspace.item.087.title': 'Types de chambres',
        'workspace.item.088.title': 'Tarifs',
        'workspace.item.089.title': 'Arrivée des clients',
        'workspace.item.090.title': 'Compte et factures du client',
        'workspace.item.091.title': 'Entretien des chambres',
        'workspace.item.092.title': 'Rapports d’hébergement',
        'workspace.item.093.title': 'Paramètres de l’espace',
        'workspace.item.094.title': 'Profil de l’organisation',
        'workspace.item.095.title': 'Gestion des succursales',
        'workspace.item.096.title': 'Membres et accès',
        'workspace.item.097.title': 'Membres de la succursale',
        'workspace.item.098.title': 'Transferts inter-succursales',
        'workspace.item.099.title': 'Rapports des succursales',
        'workspace.item.100.title': 'Vue d’ensemble de la location',
        'workspace.item.101.title': 'Actifs locatifs',
        'workspace.item.102.title': 'Réservations de location',
        'workspace.item.103.title': 'Contrats de location',
        'featureDiscovery.navigation.title': 'Découvrir les fonctionnalités',
        'featureDiscovery.navigation.description':
            'Parcourez les fonctionnalités accessibles à ce compte et à cet espace selon le rôle, les autorisations et l’offre.',
        'featureDiscovery.title': 'Découvrir les fonctionnalités',
        'featureDiscovery.description':
            'Parcourez les outils accessibles dans votre espace actif et ouvrez directement la fonctionnalité souhaitée.',
        'featureDiscovery.scopeLabel':
            'La disponibilité dépend du compte, du rôle et de l’offre actuelle',
        'featureDiscovery.availableCount':
            '{count} fonctionnalités disponibles',
        'featureDiscovery.visibleCount': '{count} fonctionnalités trouvées',
        'featureDiscovery.searchPlaceholder':
            'Rechercher une fonctionnalité, un outil ou une section…',
        'featureDiscovery.allGroups': 'Toutes les sections',
        'featureDiscovery.pinnedHeading': 'Fonctionnalités épinglées',
        'featureDiscovery.recentHeading': 'Consultées récemment',
        'featureDiscovery.frequentHeading':
            'Souvent ouvertes depuis la navigation',
        'featureDiscovery.availableHeading': 'Fonctionnalités disponibles',
        'featureDiscovery.openCount':
            'Ouverte {count} fois depuis la navigation',
        'featureDiscovery.pin': 'Épingler',
        'featureDiscovery.unpin': 'Désépingler',
        'featureDiscovery.pinSaved': 'Fonctionnalité épinglée.',
        'featureDiscovery.unpinSaved': 'Épingle retirée.',
        'featureDiscovery.pinFailed':
            'Impossible d’enregistrer cette épingle. Réessayez.',
        'featureDiscovery.copyLink': 'Copier le lien interne',
        'featureDiscovery.linkCopied': 'Lien interne copié.',
        'featureDiscovery.copyFailed':
            'Impossible de copier le lien interne. Réessayez.',
        'featureDiscovery.emptyTitle': 'Aucune fonctionnalité trouvée',
        'featureDiscovery.emptyDescription':
            'Modifiez la recherche ou la section sélectionnée.',
        'featureDiscovery.noWorkspace':
            'Les outils d’espace apparaissent après la sélection d’un espace actif auquel vous avez accès.',
        'featureDiscovery.branchSetupRequired':
            'Configurez une succursale active avant d’ouvrir cet outil.',
        'workspace.group.01.title': 'Espace de travail',
        'workspace.group.02.title': 'Compte',
        'workspace.group.03.title': 'Finances personnelles',
        'workspace.group.04.title': 'Opérations',
        'workspace.group.05.title': 'Intégrations',
        'workspace.group.06.title': 'Boutique',
        'workspace.group.07.title': 'Fabrication',
        'workspace.group.08.title': 'Projets',
        'workspace.group.09.title': 'Finance et comptabilité',
        'workspace.group.10.title': 'Fidélité client',
        'workspace.group.11.title': 'Paie',
        'workspace.group.12.title': 'Centre de jeux',
        'workspace.group.13.title': 'Hébergement',
        'workspace.group.14.title': 'Organisation',
        'navigation.skipToMain': 'Aller au contenu principal',
        'navigation.goDashboard': 'Accéder au tableau de bord Lenya',
        'navigation.commandCenter': 'Centre de commandes',
        'navigation.switchTenant':
            'Changer d’espace de compte ; espace actuel : {tenant}',
        'navigation.selectTenant': 'Choisir un espace de compte',
        'navigation.commandCenterEyebrow': 'Centre de commandes Lenya',
        'navigation.commandCenterTitle': 'Tous les outils, un seul accès',
        'navigation.commandCenterDescription':
            'Recherchez les fonctions actives de l’espace et ouvrez directement une destination autorisée. Seuls les parcours accessibles sont affichés.',
        'navigation.shortcutsActive': '{count} raccourcis actifs',
        'navigation.searchPlaceholder':
            'Rechercher une fonction, une section ou une action…',
        'navigation.searchResultCount': '{count} raccourcis trouvés',
        'navigation.globalSearchResults': 'Résultats de recherche globale',
        'navigation.globalSearchLoading':
            'Recherche dans les contenus accessibles…',
        'navigation.globalSearchError':
            'La recherche globale est temporairement indisponible.',
        'navigation.globalSearchEmpty':
            'Aucun contenu accessible correspondant.',
        'navigation.globalSearchCount': '{count} résultats accessibles',
        'navigation.globalSearchType.documentation': 'Guide',
        'navigation.globalSearchType.project': 'Projet',
        'navigation.globalSearchType.file': 'Fichier du projet',
        'navigation.globalSearchType.person': 'Membre de l’espace',
        'navigation.globalSearchType.conversation': 'Conversation',
        'navigation.searchShortcuts': 'Rechercher dans les raccourcis Lenya',
        'navigation.emptySearchTitle': 'Aucun résultat',
        'navigation.emptySearchDescription':
            'Essayez une autre expression ou un nom de section plus court.',
        'navigation.clearSearch': 'Effacer la recherche',
        'navigation.permissionScope':
            'Les accès dépendent de l’espace de travail actif.',
        'navigation.keyboardShortcut': 'Raccourci clavier : Ctrl / ⌘ + K',
        'navigation.pinnedShortcuts': 'Raccourcis épinglés',
        'navigation.recentShortcuts': 'Utilisés récemment',
        'navigation.frequentShortcuts': 'Raccourcis les plus utilisés',
        'navigation.pinShortcut': 'Épingler {title}',
        'navigation.unpinShortcut': 'Désépingler {title}',
        'navigation.shortcutPinned': '« {title} » a été épinglé.',
        'navigation.shortcutUnpinned': '« {title} » a été désépinglé.',
        'navigation.pinError':
            'Impossible d’enregistrer ce raccourci. Vous pouvez en épingler 12 au maximum.',
        'workspace.group.cafe.title': 'Gestion du café',
        'workspace.group.restaurant.title': 'Gestion du restaurant',
        'workspace.group.restaurant.description':
            'Opérations, tables, commandes et cuisine',
        'workspace.group.gaming.title': 'Gestion du centre de jeux',
        'workspace.group.gaming.description':
            'Stations, sessions, tarifs et réservations',
        'workspace.group.hospitality.title': 'Gestion de l’hébergement',
        'workspace.group.hospitality.description':
            'Chambres, accueil, réservations et entretien',
        'dashboard.title': 'Accueil Lenya',
        'dashboard.breadcrumb': 'Accueil Lenya',
        'dashboard.profile.kicker': 'Profil personnel',
        'dashboard.profile.account': 'Mon compte',
        'dashboard.profile.subtitle':
            'Votre espace personnel dans l’écosystème Lenya',
        'dashboard.profile.email': 'E-mail du compte',
        'dashboard.profile.emailUnverified':
            'L’adresse e-mail n’est pas encore vérifiée',
        'dashboard.profile.joined': 'Membre depuis',
        'dashboard.profile.localTime': 'Heure locale',
        'dashboard.profile.edit': 'Modifier le profil',
        'dashboard.layout.title': 'Disposition du tableau de bord',
        'dashboard.layout.description':
            'Réorganisez ou masquez les cartes. Votre disposition est enregistrée uniquement pour votre compte.',
        'dashboard.layout.done': 'Terminer la modification',
        'dashboard.layout.customize': 'Personnaliser',
        'dashboard.layout.editorHint':
            'Utilisez la poignée de déplacement ou les boutons haut et bas pour réorganiser les cartes.',
        'dashboard.layout.undo': 'Annuler',
        'forms.validation.required': 'Le champ {field} est obligatoire.',
        'forms.validation.email': 'Saisissez une adresse e-mail valide.',
        'forms.validation.phone': 'Saisissez un numéro de téléphone valide.',
        'forms.validation.number': '{field} doit être un nombre valide.',
        'forms.validation.decimal':
            '{field} doit comporter au maximum {maxIntegerDigits} chiffres entiers et {decimalPlaces} décimales.',
        'forms.validation.date': 'Saisissez une date valide pour {field}.',
        'forms.validation.minLength':
            '{field} doit contenir au moins {min} caractères.',
        'forms.validation.maxLength':
            '{field} ne doit pas dépasser {max} caractères.',
        'forms.validation.min': '{field} doit être supérieur ou égal à {min}.',
        'forms.validation.max': '{field} doit être inférieur ou égal à {max}.',
        'forms.validation.afterOrEqual':
            '{field} doit être égal ou postérieur à {other}.',
        'forms.validation.matches': '{field} ne correspond pas à {other}.',
        'forms.validation.different': '{field} doit être différent de {other}.',
        'forms.validation.summary':
            'Le formulaire est incomplet ou contient des valeurs invalides. Vérifiez les champs signalés.',
        'forms.field.projectTitle': 'Titre du projet',
        'forms.field.categoryName': 'Nom de la catégorie',
        'forms.field.categoryType': 'Type de catégorie',
        'financialCategoryPicker.add': 'Ajouter une catégorie',
        'financialCategoryPicker.close': 'Fermer',
        'financialCategoryPicker.saving': 'Enregistrement…',
        'financialCategoryPicker.save': 'Enregistrer la catégorie',
        'financialCategoryPicker.search': 'Rechercher des catégories',
        'financialCategoryPicker.searchPlaceholder':
            'Rechercher des catégories…',
        'financialCategoryPicker.empty':
            'Aucune catégorie portant ce nom n’a été trouvée.',
        'financialCategoryPicker.chooseIcon': 'Choisir une icône',
        'financialCategoryPicker.chooseColor': 'Choisir une couleur',
        'financialCategoryPicker.income': 'Catégorie de revenus',
        'financialCategoryPicker.expense': 'Catégorie de dépenses',
        'financialCategoryPicker.icon.house': 'Maison',
        'financialCategoryPicker.icon.utensils': 'Repas et restauration',
        'financialCategoryPicker.icon.car-front': 'Véhicule et transport',
        'financialCategoryPicker.icon.heart-pulse': 'Santé et soins',
        'financialCategoryPicker.icon.graduation-cap': 'Éducation',
        'financialCategoryPicker.icon.gamepad-2': 'Divertissement et jeux',
        'financialCategoryPicker.icon.lightbulb': 'Services et factures',
        'financialCategoryPicker.icon.shirt': 'Vêtements',
        'financialCategoryPicker.icon.smartphone': 'Téléphone mobile',
        'financialCategoryPicker.icon.plane': 'Voyage',
        'financialCategoryPicker.icon.briefcase-business': 'Entreprise',
        'financialCategoryPicker.icon.gift': 'Cadeaux',
        'financialCategoryPicker.icon.wallet': 'Portefeuille',
        'financialCategoryPicker.icon.shapes': 'Autre',
        'financialCategoryPicker.color.teal': 'Sarcelle',
        'financialCategoryPicker.color.amber': 'Ambre',
        'financialCategoryPicker.color.blue': 'Bleu',
        'financialCategoryPicker.color.rose': 'Rose',
        'financialCategoryPicker.color.violet': 'Violet',
        'financialCategoryPicker.color.cyan': 'Cyan',
        'financialCategoryPicker.color.green': 'Vert',
        'financialCategoryPicker.color.pink': 'Rose vif',
        'financialCategoryPicker.color.slate': 'Ardoise',

        'branch.field.name': 'Nom de l’agence',
        'branch.field.phone': 'Téléphone',
        'branch.field.email': 'E-mail',
        'branch.field.countryCode': 'Code pays (2 lettres)',
        'branch.field.province': 'Province / région',
        'branch.field.city': 'Ville',
        'branch.field.address': 'Adresse',
        'branch.field.postalCode': 'Code postal',
        'branch.validation.fixErrors':
            'Le formulaire contient des erreurs. Vérifiez les champs signalés puis réessayez.',
        'ledger.field.type': 'Type de transaction',
        'ledger.field.amount': 'Montant',
        'ledger.field.currency': 'Devise',
        'ledger.field.account': 'Compte financier',
        'ledger.field.sourceAccount': 'Compte source',
        'ledger.field.destinationAccount': 'Compte destinataire',
        'ledger.field.category': 'Catégorie',
        'ledger.field.branch': 'Agence',
        'ledger.field.costCenter': 'Centre de coûts',
        'ledger.field.occurredAt': 'Date et heure de la transaction',
        'ledger.field.description': 'Description',
        'ledger.field.categoryName': 'Nom de la catégorie',
        'ledger.field.costCenterName': 'Nom du centre de coûts',
        'ledger.type.income': 'Revenu',
        'ledger.type.expense': 'Dépense',
        'ledger.type.transfer': 'Virement',
        'ledger.validation.fixErrors':
            'Le formulaire est incomplet ou contient des valeurs invalides. Vérifiez les champs signalés.',
        'forms.field.branch': 'Agence',
        'forms.field.client': 'Client',
        'forms.field.contractor': 'Entrepreneur principal',
        'forms.field.costCenter': 'Centre de coûts',
        'forms.field.location': 'Lieu du projet',
        'forms.field.startsOn': 'Date de début',
        'forms.field.endsOn': 'Date de fin',
        'forms.field.budget': 'Budget',
        'forms.field.inviteEmail': 'E-mail de l’invité',
        'forms.field.role': 'Rôle',
        'forms.field.customRoleName': 'Nom du rôle',
        'forms.field.rolePermissions': 'Autorisations du rôle',
        'forms.field.workspaceUser': 'Utilisateur de l’espace de travail',
        'forms.field.branchRole': 'Rôle dans l’agence',
        'forms.field.accountName': 'Nom du compte',
        'forms.field.accountType': 'Type de compte',
        'forms.field.bankInstitution': 'Banque ou établissement',
        'forms.field.referenceHint': 'Référence affichée',
        'forms.field.sharedAccount': 'Compte personnel associé',
        'forms.field.budgetName': 'Nom du budget',
        'forms.field.budgetCeiling': 'Plafond budgétaire',
        'forms.field.periodStart': 'Début de période',
        'forms.field.periodEnd': 'Fin de période',
        'forms.field.amount': 'Montant',
        'forms.field.financialAccount': 'Compte source',
        'forms.field.destinationAccount': 'Compte destinataire',
        'forms.field.category': 'Catégorie',
        'forms.field.currency': 'Devise',
        'forms.field.occurredAt': 'Date et heure',
        'forms.field.description': 'Description',
        'forms.field.transactionType': 'Type de transaction',
        'forms.validation.minItems':
            '{field} doit contenir au moins {min} élément(s).',
        'forms.validation.maxItems':
            '{field} ne doit pas contenir plus de {max} élément(s).',
        'forms.validation.maxItemLength':
            'Chaque élément de {field} ne doit pas dépasser {max} caractères.',
        'forms.validation.uniqueItems':
            '{field} ne doit pas contenir de valeurs en double.',
        'dashboard.layout.redo': 'Rétablir',
        'dashboard.layout.revert': 'Revenir à la disposition enregistrée',
        'dashboard.layout.reset': 'Réinitialiser la disposition',
        'dashboard.layout.save': 'Enregistrer la disposition',
        'dashboard.layout.saved':
            'La disposition du tableau de bord a été enregistrée.',
        'dashboard.layout.saveError':
            'Impossible d’enregistrer la disposition du tableau de bord.',
        'dashboard.layout.widgetMoved':
            '{title} a été déplacé à la position {position}.',
        'dashboard.layout.widgetShown': '{title} est maintenant visible.',
        'dashboard.layout.widgetHidden': '{title} est maintenant masqué.',
        'dashboard.layout.layoutReset':
            'La disposition a été réinitialisée à sa configuration par défaut.',
        'dashboard.layout.moveUp': 'Déplacer {title} vers le haut',
        'dashboard.layout.moveDown': 'Déplacer {title} vers le bas',
        'dashboard.layout.widthHalf': 'Demi-largeur',
        'dashboard.layout.widthFull': 'Pleine largeur',
        'dashboard.layout.setHalfWidth': 'Demi-largeur pour {title}',
        'dashboard.layout.setFullWidth': 'Pleine largeur pour {title}',
        'dashboard.layout.widgetWidthChanged':
            'La largeur de {title} est passée à {size}.',
        'dashboard.layout.show': 'Afficher',
        'dashboard.layout.hide': 'Masquer',
        'dashboard.layout.hideWidget': 'Masquer la carte {title}',
        'dashboard.layout.showWidget': 'Afficher la carte {title}',
        'dashboard.layout.drag': 'Déplacer {title}',
        'dashboard.layout.widget.profile': 'Profil personnel',
        'dashboard.layout.widget.activity': 'Calendrier d’activité',
        'dashboard.layout.widget.onboarding': 'Premiers pas',
        'dashboard.layout.widget.active': 'Espaces de travail actifs',
        'dashboard.layout.widget.insights': 'Aperçu de l’activité',
        'dashboard.layout.widget.quickAccess': 'Accès rapide',
        'dashboard.layout.profile': 'Profil de disposition',
        'dashboard.layout.profileDefault': 'Par défaut',
        'dashboard.layout.profileName': 'Nom du profil',
        'dashboard.layout.profileCreate': 'Créer un profil',
        'dashboard.layout.profileDelete': 'Supprimer le profil',
        'dashboard.layout.profileLimit':
            'Vous pouvez enregistrer jusqu’à cinq profils de disposition.',
        'dashboard.layout.profileNewName': 'Nouvelle disposition',
        'dashboard.achievements.title': 'Succès obtenus',
        'dashboard.achievements.all': 'Toutes les missions',
        'dashboard.achievements.award': 'Afficher le succès : {title}',
        'dashboard.achievements.points': '{count} points',
        'dashboard.achievements.completed': 'Terminé',
        'dashboard.achievements.fallback':
            'Cette mission a été accomplie avec succès.',
        'dashboard.achievements.completedAt': 'Date de réalisation :',
        'dashboard.achievements.empty':
            'Aucun succès vérifié n’a encore été enregistré sur votre compte. Terminez des missions Lenya pour voir vos badges ici.',
        'dashboard.active.kicker': 'Activité principale',
        'dashboard.active.title': 'Mes espaces professionnels les plus actifs',
        'dashboard.active.description':
            'D’après vos actions réussies au cours des 30 derniers jours.',
        'dashboard.active.range': '30 derniers jours',
        'dashboard.active.count': 'Activité vérifiée',
        'dashboard.active.days': 'Jours actifs',
        'dashboard.active.lastActivity': 'Dernière activité :',
        'dashboard.active.enter': 'Ouvrir l’espace professionnel',
        'dashboard.active.emptyTitle':
            'Aucune activité à classer pour le moment',
        'dashboard.active.emptyDescription':
            'Après des actions vérifiées dans les espaces professionnels auxquels vous avez accès, les plus actifs apparaîtront ici.',
        'dashboard.insights.kicker': 'Vue des performances',
        'dashboard.insights.title': 'Indicateurs de mon compte',
        'dashboard.insights.period': 'Activité des 30 derniers jours',
        'dashboard.insights.workspaces.title': 'Espaces autorisés',
        'dashboard.insights.workspaces.caption':
            'Espaces actifs auxquels vous avez accès',
        'dashboard.insights.activities.title': 'Actions vérifiées',
        'dashboard.insights.activities.caption':
            'Actions enregistrées par vous',
        'dashboard.insights.days.title': 'Jours actifs',
        'dashboard.insights.days.caption': 'Jours avec une activité vérifiée',
        'dashboard.insights.missions.title': 'Missions terminées',
        'dashboard.insights.missions.caption':
            'Réussites enregistrées sur ce compte',
        'dashboard.quick.kicker': 'Outils disponibles',
        'dashboard.quick.title': 'Accès rapide',
        'dashboard.quick.description':
            'Les raccourcis sont sélectionnés selon les autorisations de l’espace actif.',
        'dashboard.workspace.groupEmpty':
            'Aucun espace {title} pour le moment.',
        'dashboard.workspace.accountLabel': 'Compte sélectionné',
        'dashboard.workspace.subscriptionLabel': 'Abonnement actif',
        'dashboard.workspace.subscriptionSummary':
            'Offre {plan} · Statut {status}',
        'dashboard.workspace.subscriptionUnavailable':
            'Informations d’abonnement indisponibles',
        'dashboard.workspace.plans': 'Offres',
        'dashboard.workspace.emptyTitle': 'Aucun espace de travail actif',
        'dashboard.workspace.archivedDescription':
            'Les espaces archivés sont accessibles dans la section d’archives. Vous pouvez les restaurer si vous disposez de l’autorisation requise.',
        'dashboard.workspace.createDescription':
            'Pour commencer, créez votre premier espace professionnel. Les informations de l’organisation et des succursales pourront être gérées plus tard dans les paramètres.',
        'dashboard.workspace.plansDescription':
            'Consultez les offres disponibles pour connaître les possibilités de création d’un espace professionnel.',
        'dashboard.workspace.createFirst': 'Créer ma première entreprise',
        'workspace.create.field.name': 'Nom de l’espace de travail',
        'workspace.create.field.profile': 'Activité',
        'workspace.create.field.organizationName': 'Nom de l’organisation',
        'workspace.create.field.legalName': 'Raison sociale',
        'workspace.create.field.businessType': 'Type d’entreprise',
        'workspace.create.field.industryType': 'Type d’industrie',
        'workspace.create.field.contractingType': 'Type de contrat',
        'workspace.create.field.registrationNumber': 'Numéro d’enregistrement',
        'workspace.create.field.taxId': 'Identifiant fiscal',
        'workspace.create.field.email': 'E-mail',
        'workspace.create.field.phone': 'Téléphone',
        'workspace.create.field.website': 'Site web',
        'workspace.create.field.countryCode': 'Code pays',
        'workspace.create.field.province': 'Province / région',
        'workspace.create.field.city': 'Ville',
        'workspace.create.field.address': 'Adresse',
        'workspace.create.field.postalCode': 'Code postal',
        'workspace.create.field.timezone': 'Fuseau horaire',
        'workspace.create.field.currency': 'Devise',
        'workspace.create.field.optionalModules': 'Modules facultatifs',
        'brand.field.displayName': 'Nom de marque affiché',
        'brand.field.slogan': 'Slogan de la marque',
        'brand.field.description': 'Présentation de l’activité',
        'brand.upload.required': 'Choisissez un fichier image pour le logo.',
        'brand.upload.invalidType':
            'Seules les images JPEG, PNG ou WebP sont acceptées.',
        'brand.upload.tooLarge':
            'Le fichier du logo ne doit pas dépasser 5 Mo.',
        'apiTokens.field.name': 'Nom de connexion',
        'apiTokens.field.scopes': 'Autorisations du jeton',
        'apiTokens.field.expiresAt': 'Date d’expiration',
        'chequeReminders.field.cheque': 'Chèque',
        'chequeReminders.field.remindOn': 'Date du rappel',
        'chequeReminders.field.note': 'Note',
        'chequeReminders.status.pending': 'En attente',
        'chequeReminders.status.completed': 'Terminé',
        'chequeReminders.status.cancelled': 'Annulé',
        'chequeReminders.confirm.complete':
            'Marquer le rappel du chèque {cheque} comme terminé ? Ce statut est définitif.',
        'chequeReminders.confirm.cancel':
            'Annuler le rappel du chèque {cheque} ? Son historique sera conservé.',
        'chequeReminders.action.completed':
            'Le rappel du chèque {cheque} est marqué comme terminé.',
        'chequeReminders.action.cancelled':
            'Le rappel du chèque {cheque} a été annulé ; son historique est conservé.',
        'chequeReminders.action.failed':
            'Impossible de modifier le statut du rappel. Vérifiez son état et vos autorisations.',
        'chequeReminders.inbox.markRead': 'Marquer comme lu',
        'chequeReminders.inbox.readSuccess':
            'La notification de rappel a été marquée comme lue.',
        'chequeReminders.inbox.readFailed':
            'Impossible de marquer la notification comme lue. Réessayez.',
        'chequeReminders.create.submit': 'Créer un rappel',
        'chequeReminders.create.saving': 'Enregistrement…',
        'chequeReminders.create.success': 'Le rappel d’échéance a été créé.',
        'chequeReminders.create.failed':
            'Impossible de créer le rappel. Vérifiez le formulaire et vos autorisations.',
        'chequeReminders.action.complete': 'Terminer',
        'chequeReminders.action.cancel': 'Annuler',
        'chequeReminders.action.saving': 'Enregistrement…',
        'cheques.field.direction': 'Sens du chèque',
        'cheques.field.chequeBook': 'Carnet de chèques',
        'cheques.field.account': 'Compte bancaire',
        'cheques.field.branch': 'Agence',
        'cheques.field.search': 'Rechercher',
        'cheques.field.status': 'Statut du chèque',
        'cheques.field.perPage': 'Éléments par page',
        'cheques.field.number': 'Numéro du chèque',
        'cheques.field.bank': 'Banque',
        'cheques.field.party': 'Bénéficiaire / émetteur',
        'cheques.field.amount': 'Montant',
        'cheques.field.currency': 'Devise',
        'cheques.field.exchangeRate': 'Taux de change',
        'cheques.field.issueDate': 'Date d’émission',
        'cheques.field.dueDate': 'Date d’échéance',
        'cheques.field.payable': 'ID du document à payer',
        'cheques.field.receivable': 'ID du document à recevoir',
        'cheques.field.reference': 'Référence',
        'cheques.field.note': 'Notes',
        'cheques.field.firstNumber': 'Premier numéro',
        'cheques.field.lastNumber': 'Dernier numéro',
        'cheques.field.accountReference':
            'Référence non sensible / quatre derniers chiffres',
        'cheques.field.series': 'Série',
        'cheques.field.holderName': 'Nom du nouveau titulaire',
        'cheques.field.holderReference': 'Référence du titulaire',
        'cheques.field.transferType': 'Type de transfert',
        'cheques.validation.numberOrder':
            'Le dernier numéro doit être supérieur ou égal au premier.',
        'cheques.validation.numberFormat':
            'Le numéro du chèque ne peut contenir que des lettres anglaises, des chiffres et des tirets.',
        'cheques.validation.currency':
            'Le code devise doit comporter exactement trois lettres anglaises majuscules.',
        'cheques.validation.accountReferenceDigits':
            'La référence du compte ne doit pas contenir plus de quatre chiffres. Ne saisissez pas le numéro complet du compte.',
        'cheques.validation.bookRange':
            'Une plage de chéquier ne peut pas dépasser 10 000 feuillets.',
        'cheques.validation.holderDifferent':
            'Le nouveau détenteur doit être différent du détenteur actuel.',
        'cheques.validation.holderReferenceDigits':
            'La référence du détenteur ne doit pas contenir plus de quatre chiffres. Ne saisissez pas d’identifiant complet ou sensible.',
        'cheques.validation.allocationSum':
            'Le total des répartitions doit être exactement égal au montant du chèque.',
        'cheques.validation.allocationUnique':
            'Chaque document ne peut être sélectionné qu’une seule fois.',
        'cheques.direction.incoming': 'reçu',
        'cheques.direction.outgoing': 'émis',
        'cheques.confirm.settle':
            'Finaliser le règlement du chèque {direction} {cheque} en enregistrant l’écriture dans le grand livre ? Cette opération a un impact financier.',
        'cheques.confirm.settleAllocations':
            'Finaliser le règlement multi-documents du chèque {cheque} sur {count} documents pour un total exact de {amount} {currency} ?',
        'cheques.confirm.reverseSettlement':
            'Annuler le règlement du chèque {cheque} en enregistrant une écriture d’extourne dans le grand livre ? Cette opération a un impact financier.',
        'cheques.settlement.recorded':
            'Le règlement du chèque {cheque} a été enregistré dans le grand livre.',
        'cheques.settlement.failed':
            'Le règlement a échoué. Vérifiez le statut du chèque et les autorisations financières.',
        'cheques.settlement.allocated':
            'Les répartitions du chèque {cheque} ont été enregistrées dans le grand livre.',
        'cheques.settlement.reversed':
            'L’extourne du règlement du chèque {cheque} a été enregistrée dans le grand livre.',
        'cheques.field.reversalReason': 'Motif d’annulation du règlement',
        'cheques.holder.transferType.endorsement': 'Endossement',
        'cheques.holder.transferType.custody': 'Transfert en garde',
        'cheques.confirm.holderTransfer':
            'Transférer le chèque {cheque} du porteur {from} au porteur {to} par {type} ? Cette opération sera inscrite dans l’historique du chèque.',
        'cheques.holder.transferred':
            'Le transfert du porteur du chèque {cheque} a été enregistré.',
        'cheques.holder.transferFailed':
            'Le transfert du porteur n’a pas été enregistré. Vérifiez le statut du chèque et les autorisations financières.',
        'cheques.calendar.confirm.disableOverride':
            'Désactiver l’exception de calendrier « {label} » du {date} ? La date reviendra à la règle par défaut du calendrier.',
        'cheques.status.registered': 'Enregistré',
        'cheques.status.deposited': 'Remis à la banque',
        'cheques.status.issued': 'Émis',
        'cheques.status.cleared': 'Compensé',
        'cheques.status.returned': 'Retourné',
        'cheques.status.voided': 'Annulé',
        'cheques.confirm.transition':
            'Modifier le statut du chèque {cheque}, de « {from} » à « {to} » ? Cette modification sera conservée dans son historique.',
        'cheques.status.updated':
            'Le statut du chèque {cheque} est passé à « {status} ».',
        'cheques.status.updateFailed':
            'Le statut du chèque n’a pas changé. Vérifiez son état actuel et vos autorisations financières.',
        'cheques.field.printTemplate': 'Nom du modèle d’impression',
        'cheques.field.paperSize': 'Format du papier',
        'cheques.field.headerText': 'Texte d’en-tête',
        'cheques.field.footerText': 'Texte de pied de page',
        'cheques.field.workingDays': 'Jours ouvrés',
        'cheques.field.calendarDate': 'Date d’exception',
        'cheques.field.calendarLabel': 'Libellé de l’exception',
        'cheques.field.calendarStatus': 'Statut du jour',
        'cheques.calendar.title': 'Calendrier ouvré de l’espace de travail',
        'cheques.calendar.description':
            'Jours ouvrés partagés utilisés pour calculer et décaler les échéances des chèques dans cet espace.',
        'cheques.calendar.defaultPolicy':
            'Tant que le calendrier n’est pas configuré, les sept jours sont considérés comme ouvrés.',
        'cheques.calendar.adjustmentPolicy':
            'Une échéance tombant un jour non ouvré est reportée au prochain jour ouvré.',
        'cheques.calendar.saveWorkingDays': 'Enregistrer les jours ouvrés',
        'cheques.calendar.overrideTitle': 'Exceptions du calendrier',
        'cheques.calendar.addOverride': 'Enregistrer l’exception',
        'cheques.calendar.workingDay': 'Jour ouvré',
        'cheques.calendar.holiday': 'Jour non ouvré',
        'cheques.calendar.disableOverride': 'Désactiver l’exception',
        'cheques.calendar.noOverrides':
            'Aucune exception n’a été ajoutée au calendrier.',
        'cheques.calendar.history':
            'Historique des modifications du calendrier',
        'cheques.calendar.noEvents':
            'Aucune modification du calendrier n’a encore été enregistrée.',
        'cheques.calendar.updatedAt': 'Dernière mise à jour',
        'cheques.calendar.readOnly':
            'Seul un responsable financier de l’espace peut modifier le calendrier partagé.',
        'cheques.calendar.requiresDays':
            'Enregistrez d’abord les jours ouvrés hebdomadaires avant d’ajouter des exceptions.',
        'cheques.calendar.event.created': 'Calendrier ouvré créé',
        'cheques.calendar.event.workingDaysUpdated':
            'Jours ouvrés hebdomadaires mis à jour',
        'cheques.calendar.event.overrideCreated':
            'Exception du calendrier ajoutée',
        'cheques.calendar.event.overrideUpdated':
            'Exception du calendrier mise à jour',
        'cheques.calendar.event.overrideReactivated':
            'Exception du calendrier réactivée',
        'cheques.calendar.event.overrideDisabled':
            'Exception du calendrier désactivée',
        'cheques.calendar.weekday.monday': 'Lundi',
        'cheques.calendar.weekday.tuesday': 'Mardi',
        'cheques.calendar.weekday.wednesday': 'Mercredi',
        'cheques.calendar.weekday.thursday': 'Jeudi',
        'cheques.calendar.weekday.friday': 'Vendredi',
        'cheques.calendar.weekday.saturday': 'Samedi',
        'cheques.calendar.weekday.sunday': 'Dimanche',
        'cheques.calendar.savedDays': 'Jours ouvrés enregistrés.',
        'cheques.calendar.savedOverride':
            'Exception du calendrier enregistrée.',
        'cheques.calendar.disabledOverride':
            'Exception du calendrier désactivée.',
        'cheques.calendar.disableFailed':
            'Impossible de désactiver l’exception. Actualisez le calendrier puis réessayez.',
        'branchTransfers.field.destinationBranch': 'Agence de destination',
        'branchTransfers.field.reason': 'Motif du transfert',
        'branchTransfers.field.notes': 'Notes complémentaires',
        'branchTransfers.field.items': 'Articles à transférer',
        'branchTransfers.field.product': 'Produit',
        'branchTransfers.field.sourceWarehouse': 'Entrepôt source',
        'branchTransfers.field.destinationWarehouse': 'Entrepôt de destination',
        'branchTransfers.field.quantity': 'Quantité',
        'branchTransfers.validation.duplicateItem':
            'La même combinaison de produit et d’entrepôt ne peut être ajoutée qu’une fois par transfert.',
        'branchTransfers.validation.maxItems':
            'Un transfert peut contenir au maximum 100 articles.',
        'branchTransfers.validation.reasonMax':
            'Le motif de rejet ou d’annulation ne doit pas dépasser 2 000 caractères.',
        'financialPayment.field.amount': 'Montant du paiement / encaissement',
        'financialPayment.field.account': 'Compte financier',
        'financialPayment.field.exchangeRate':
            'Taux de change vers la devise de base',
        'financialPayment.field.note': 'Note de paiement / encaissement',
        'financialPayment.purchase.confirm':
            'Enregistrer dans le grand livre un paiement de {amount} {currency} pour la commande d’achat {order} ?',
        'financialPayment.purchase.result.saved':
            'Le paiement a été enregistré dans le grand livre.',
        'financialPayment.purchase.result.failed':
            'Le paiement n’a pas été enregistré. Vérifiez le solde de la commande, les autorisations financières et les erreurs du serveur.',
        'operations.cash.confirm.openShift':
            'Ouvrir une session de caisse avec un solde initial de {amount} {currency} ?',
        'operations.cash.confirm.movement.in':
            'Enregistrer un encaissement de {amount} {currency} pour la session #{shift} ?',
        'operations.cash.confirm.movement.out':
            'Enregistrer un décaissement de {amount} {currency} depuis la session #{shift} ?',
        'operations.cash.confirm.closeShift':
            'Clore la session de caisse #{shift} ? Le comptage final et tout écart seront conservés dans l’historique.',
        'operations.cash.result.opened': 'La session de caisse est ouverte.',
        'operations.cash.result.movement.in':
            'L’encaissement de caisse a été enregistré.',
        'operations.cash.result.movement.out':
            'Le décaissement de caisse a été enregistré.',
        'operations.cash.result.closed':
            'La session de caisse est close ; le comptage final est conservé dans l’historique.',
        'operations.cash.result.alreadyRecorded':
            'Ce mouvement de caisse a déjà été enregistré. Actualisez la liste des sessions et ne le soumettez pas à nouveau.',
        'operations.result.processing': 'Enregistrement de l’opération…',
        'operations.result.saved': 'L’opération a été effectuée avec succès.',
        'operations.result.validationFailed': 'La validation a échoué.',
        'operations.result.receiptMissingAmount':
            'Saisissez une quantité ou un poids à réceptionner.',
        'operations.result.posInvalidAmount':
            'Le montant final du point de vente doit être supérieur à zéro.',
        'operations.result.purchaseReturnInvalidQuantity':
            'Saisissez une quantité de retour d’achat valide, dans la limite de la quantité encore retournable pour chaque article.',
        'operations.result.purchaseReturnFinancialRequired':
            'Pour enregistrer le remboursement d’achat, indiquez un montant positif, un compte financier et une catégorie de revenus.',
        'operations.result.purchaseReturnNoItems':
            'Aucun article n’a été sélectionné pour le retour d’achat.',
        'operations.result.saleReturnInvalidQuantity':
            'Saisissez une quantité de retour de vente valide, dans la limite de la quantité encore retournable pour chaque article.',
        'operations.result.saleReturnFinancialRequired':
            'Pour enregistrer le remboursement client, indiquez un montant positif, un compte financier et une catégorie de dépenses.',
        'operations.result.saleReturnNoItems':
            'Aucun article n’a été sélectionné pour le retour de vente.',
        'financialPayment.receivable.status.open': 'Ouvert',
        'financialPayment.receivable.status.partiallyPaid':
            'Partiellement encaissé',
        'financialPayment.receivable.status.paid': 'Soldé',
        'financialPayment.payable.status.draft': 'Brouillon',
        'financialPayment.payable.status.open': 'À payer',
        'financialPayment.payable.status.partiallyPaid': 'Partiellement payé',
        'financialPayment.payable.status.paid': 'Payé',
        'financialPayment.payable.status.cancelled': 'Aucun solde à payer',
        'financialPayment.receivable.received':
            'L’encaissement et l’écriture de règlement de la créance {number} ont été enregistrés.',
        'financialPayment.receivable.receiveFailed':
            'L’encaissement n’a pas été enregistré. Vérifiez le montant, la devise et le compte.',
        'financialPayment.payable.posted':
            'La dette fournisseur {number} a été enregistrée dans le grand livre.',
        'financialPayment.payable.postFailed':
            'Impossible d’enregistrer la dette. Vérifiez le taux de change et les autorisations financières.',
        'financialPayment.payable.paymentRecorded':
            'Le paiement de la dette {number} a été enregistré.',
        'financialPayment.payable.paymentFailed':
            'Le paiement n’a pas été enregistré. Vérifiez le solde restant, la devise du compte et le taux de change.',
        'financialPayment.paymentStatus.recorded': 'Paiement enregistré',
        'financialPayment.paymentStatus.reversed': 'Paiement extourné',
        'financialPayment.action.receive': 'Enregistrer l’encaissement',
        'financialPayment.action.receiving': 'Enregistrement…',
        'financialPayment.action.postDocument': 'Enregistrer la dette',
        'financialPayment.action.pay': 'Enregistrer le paiement',
        'financialPayment.action.processing': 'Enregistrement…',
        'financialPayment.confirm.receiveReceivable':
            'Enregistrer dans le grand livre l’encaissement de {amount} {currency} pour la créance {number} depuis le compte sélectionné ?',
        'financialPayment.confirm.postPayable':
            'Valider la dette fournisseur {number} dans le grand livre avec le taux de change affiché ?',
        'financialPayment.confirm.payPayable':
            'Enregistrer dans le grand livre le paiement de {amount} {currency} pour la dette {number} depuis le compte sélectionné ?',
        'bankReconciliation.field.account': 'Compte bancaire',
        'bankReconciliation.field.file': 'Fichier CSV',
        'bankReconciliation.field.ledgerEntry':
            'Identifiant de l’écriture comptable',
        'bankReconciliation.field.ignoreReason': 'Motif d’ignorance',
        'bankReconciliation.field.allocations': 'Répartitions',
        'bankReconciliation.field.allocationAmount': 'Montant réparti',
        'bankReconciliation.upload.required': 'Choisissez un fichier CSV.',
        'bankReconciliation.upload.format':
            'Seuls les fichiers CSV ou TXT sont acceptés.',
        'bankReconciliation.upload.size':
            'Le fichier ne doit pas dépasser 5 Mo.',
        'bankReconciliation.validation.ignoreReasonRange':
            'Le motif doit comporter entre 5 et 500 caractères.',
        'bankReconciliation.validation.positiveLedgerEntryId':
            'L’identifiant de l’écriture doit être un entier positif.',
        'bankReconciliation.confirm.match':
            'Associer la transaction bancaire {transaction} à l’écriture comptable #{entry} ? Le compte, le montant, le sens et la date doivent correspondre exactement.',
        'bankReconciliation.confirm.chequeMatch':
            'Associer la transaction bancaire {transaction} au chèque réglé correspondant ?',
        'bankReconciliation.confirm.ignore':
            'Retirer la transaction bancaire {transaction} de la file de rapprochement avec ce motif ? Le motif sera conservé dans l’historique.',
        'bankReconciliation.confirm.restore':
            'Renvoyer la transaction bancaire {transaction} dans la file de rapprochement ?',
        'bankReconciliation.confirm.allocate':
            'Répartir la transaction bancaire {transaction} entre {count} écritures comptables ? Le total réparti doit être exactement égal au montant bancaire.',
        'dataExchange.field.duplicatePolicy':
            'Politique de gestion des doublons',
        'dataExchange.field.resource': 'Type de données',
        'dataExchange.field.file': 'Fichier à importer',
        'dataExchange.field.format': 'Format d’export',
        'dataExchange.field.branch': 'Agence',
        'dataExchange.field.from': 'Date de début',
        'dataExchange.field.to': 'Date de fin',
        'dataExchange.field.status': 'Statut',
        'dataExchange.field.search': 'Rechercher',
        'dataExchange.field.columns': 'Colonnes à exporter',
        'dataExchange.upload.required': 'Choisissez un fichier à importer.',
        'dataExchange.upload.format':
            'Seuls les fichiers CSV, TXT ou XLSX sont acceptés.',
        'dataExchange.upload.size':
            'Le fichier d’import ne doit pas dépasser 10 Mo.',
        'dashboard.workspace.viewPlans': 'Voir les offres',
        'dashboard.workspace.sectionLabel': 'VUE DES ESPACES DE TRAVAIL',
        'dashboard.workspace.sectionTitle': 'Vos espaces de travail',
        'dashboard.workspace.sectionDescription':
            'Choisissez un espace pour accéder aux outils et sections qui y sont autorisés.',
        'dashboard.workspace.resultPrefix': 'Affichage',
        'dashboard.workspace.unit': 'espaces',
        'dashboard.workspace.searchPlaceholder':
            'Rechercher un espace, une organisation ou un propriétaire',
        'dashboard.workspace.searchAria': 'Rechercher des espaces',
        'dashboard.workspace.sortLabel': 'Trier',
        'dashboard.workspace.sortAria': 'Trier les espaces',
        'dashboard.workspace.sortName': 'Nom de l’espace',
        'dashboard.workspace.sortBranches': 'Nombre de succursales',
        'dashboard.workspace.resetFilters': 'Effacer les filtres',
        'dashboard.workspace.filterAria': 'Filtrer les familles d’espaces',
        'dashboard.workspace.filterAll': 'Tous les espaces professionnels',
        'dashboard.workspace.filterCommercial': 'Commercial',
        'dashboard.workspace.filterIndustrial': 'Industriel',
        'dashboard.workspace.filterContracting': 'Sous-traitance',
        'dashboard.workspace.filterShared': 'Partagé',
        'dashboard.workspace.noResultsTitle':
            'Aucun espace ne correspond à ces filtres',
        'dashboard.workspace.noResultsDescription':
            'Modifiez votre recherche ou le type d’espace sélectionné pour afficher davantage de résultats.',
        'dashboard.workspace.showAll': 'Afficher tous les espaces',
        'dashboard.workspace.personal.title': 'Espace personnel',
        'dashboard.workspace.personal.description':
            'Votre accès permanent et gratuit aux finances personnelles, indépendant de l’offre ou du tenant sélectionné.',
        'dashboard.workspace.commercial.title': 'Espaces commerciaux',
        'dashboard.workspace.commercial.description':
            'Magasins, restaurants, cafés, centres de jeux, hôtels et hébergements.',
        'dashboard.workspace.industrial.title': 'Espaces industriels',
        'dashboard.workspace.industrial.description':
            'Usines, ateliers de production, fabrication et assemblage.',
        'dashboard.workspace.contracting.title': 'Espaces de sous-traitance',
        'dashboard.workspace.contracting.description':
            'Entrepreneurs indépendants, entreprises de sous-traitance et organisations orientées projets.',
        'dashboard.workspace.shared.title': 'Espaces partagés',
        'dashboard.workspace.shared.description':
            'Espaces dont vous êtes membre sans en être propriétaire. Votre rôle et le propriétaire sont indiqués sur chaque carte.',
        'dashboard.workspace.archived.title': 'Espaces archivés',
        'dashboard.workspace.archived.description':
            'Ces espaces ne sont plus actifs. Seul leur propriétaire peut les restaurer.',
        'dashboard.security.title':
            'Chaque espace possède son propre périmètre et ses propres accès.',
        'dashboard.security.description':
            'Les parcours financiers, opérationnels et de gestion sont affichés selon les autorisations accordées par le serveur pour chaque espace. Le changement de compte et d’espace utilise les flux sécurisés existants.',
        'dashboard.profile.activityAria':
            'Profil personnel et calendrier d’activité',
        'workspace.card.role.owner': 'Propriétaire',
        'workspace.card.role.admin': 'Administrateur',
        'workspace.card.role.manager': 'Responsable',
        'workspace.card.role.member': 'Membre',
        'workspace.card.branch.first': 'Créer la première succursale',
        'workspace.card.branch.activate': 'Activer les succursales',
        'workspace.card.branch.prepare': 'Configurer les succursales',
        'workspace.card.open.manufacturing': 'Ouvrir la gestion de production',
        'workspace.card.open.projects': 'Ouvrir la gestion des projets',
        'workspace.card.open.store': 'Ouvrir le tableau de bord de la boutique',
        'workspace.card.open.cafe': 'Ouvrir le tableau de bord du café',
        'workspace.card.open.restaurant':
            'Ouvrir le tableau de bord du restaurant',
        'workspace.card.open.gaming':
            'Ouvrir le tableau de bord du centre de jeux',
        'workspace.card.open.hospitality':
            'Ouvrir le tableau de bord de l’hébergement',
        'workspace.card.open.hotel': 'Ouvrir le tableau de bord de l’hôtel',
        'workspace.card.badge.personal': 'Personnel · Gratuit à vie',
        'workspace.card.badge.business': 'Entreprise',
        'workspace.card.badge.archived': 'Archivé',
        'workspace.card.badge.readOnly': 'Lecture seule',
        'workspace.card.description.personal':
            'Espace de finances personnelles',
        'workspace.card.description.business':
            'Espace de gestion professionnelle',
        'workspace.card.badge.collaborative': 'Espace partagé',
        'workspace.card.badge.owned': 'Vous êtes propriétaire',
        'workspace.card.role.label': 'Votre rôle : {role}',
        'workspace.card.owner.label': 'Propriétaire : {owner}',
        'workspace.card.archived.note':
            'Cet espace est archivé. Les données organisationnelles et financières ne sont pas supprimées ; les opérations restent désactivées jusqu’à sa restauration.',
        'workspace.card.restoring': 'Restauration…',
        'workspace.card.restore': 'Restaurer l’espace',
        'workspace.card.restoreOwnerOnly':
            'Le propriétaire doit restaurer cet espace et l’offre actuelle doit disposer d’une capacité suffisante.',
        'workspace.card.readOnly.subscription':
            'Cet espace est en lecture seule en raison d’une limite d’abonnement. Les données existantes sont conservées ; les nouvelles opérations seront possibles lorsque l’accès en écriture sera rétabli.',
        'workspace.card.readOnly.access':
            'Vous disposez d’un accès en lecture seule à cet espace. Contactez son propriétaire ou son responsable pour créer ou modifier des informations.',
        'workspace.card.personal': 'Espace personnel',
        'workspace.card.branches': 'Succursales',
        'workspace.card.open.personalFinance':
            'Ouvrir les finances personnelles',
        'workspace.card.personalFinanceUnavailable':
            'Les finances personnelles ne sont pas activées avec l’offre actuelle.',
        'workspace.card.open.financialAccounts': 'Comptes financiers',
        'workspace.card.open.operations': 'Tableau de bord des opérations',
        'workspace.card.open.manufacturingModule': 'Production et fabrication',
        'workspace.card.open.projectsModule': 'Projets et sous-traitance',
        'workspace.card.open.financialReports': 'Rapports financiers',
        'workspace.card.manage.workspaceSettings': 'Paramètres de l’espace',
        'workspace.card.manage.organizationSettings':
            'Paramètres de l’organisation',
        'workspace.card.manage.branches': 'Gérer les succursales',
        'workspace.card.manage.members': 'Gérer les membres',
        'workspace.card.restoreDialog.title': 'Restaurer l’espace ?',
        'workspace.card.restoreDialog.description':
            'Réactiver l’espace « {name} » ? Les données existantes seront conservées et ne seront pas supprimées.',
        'workspace.card.restoreDialog.cancel': 'Annuler',
        'workspace.switcher.label': 'Espace de compte actif',
        'workspace.switcher.unselected': 'Aucun espace de compte sélectionné',
        'workspace.switcher.switching': 'Changement d’espace de compte…',
        'workspace.switcher.secure':
            'Le changement d’espace utilise le parcours sécurisé existant.',
        'workspace.switcher.singleUnselected':
            'Un espace de compte est disponible. Sélectionnez-le pour l’activer.',
        'workspace.switcher.single':
            'Un seul espace de compte est disponible actuellement.',
        'workspace.switcher.none': 'Aucun espace de compte à sélectionner.',
        'workspace.quota.limitUnknown':
            'L’offre ne fournit pas de limite numérique à afficher.',
        'workspace.quota.aria': 'État du quota des espaces professionnels',
        'workspace.quota.title': 'Capacité des espaces professionnels',
        'workspace.quota.unit': 'espaces professionnels',
        'workspace.quota.noCapacity':
            'La création d’espaces professionnels n’est pas activée avec l’offre actuelle.',
        'workspace.quota.canCreate':
            'L’abonnement actuel autorise la création d’espaces professionnels.',
        'workspace.quota.cannotCreate':
            'Consultez les offres pour connaître les conditions de création d’espaces supplémentaires.',
        'workspace.quota.viewPlans': 'Voir les offres',
        'workspace.quota.planPrefix': 'Offre {name} · ',
        'workspace.branchDialog.actionCreate': 'Créer la première succursale',
        'workspace.branchDialog.actionManage':
            'Activer ou gérer les succursales',
        'workspace.branchDialog.actionView': 'Voir l’état des succursales',
        'workspace.branchDialog.title':
            'Préparez une succursale avant de continuer',
        'workspace.branchDialog.description':
            'Au moins une succursale active est nécessaire pour utiliser cet espace professionnel. La demande d’accès au tableau de bord n’a pas encore été envoyée.',
        'workspace.branchDialog.noBranches':
            'Aucune succursale n’a encore été créée pour cet espace.',
        'workspace.branchDialog.featureContext':
            'Activez une succursale avant de continuer vers : {feature}',
        'workspace.branchDialog.noActiveBranches':
            'Aucune succursale n’est active dans cet espace. Vous pouvez en activer une existante.',
        'workspace.branchDialog.step.open':
            'Ouvrez la gestion des succursales.',
        'workspace.branchDialog.step.createOrActivate':
            'S’il n’existe aucune succursale, créez-en une ; sinon activez une succursale inactive.',
        'workspace.branchDialog.step.reopen':
            'Après l’activation d’une succursale, revenez au tableau de bord professionnel.',
        'workspace.branchDialog.readOnly':
            'Cet espace est en lecture seule. Le propriétaire doit d’abord rétablir les droits d’écriture via l’abonnement.',
        'workspace.branchDialog.noPermission':
            'Votre compte ne peut pas consulter ou gérer les succursales. Demandez au propriétaire ou au responsable d’en créer ou d’en activer une.',
        'workspace.branchDialog.viewOnly':
            'Vous pouvez consulter l’état des succursales. Demandez au propriétaire ou au responsable de créer ou d’activer une succursale.',
        'workspace.branchDialog.dismiss': 'Pas maintenant',
        'onboarding.title': 'Bien démarrer avec Lenya',
        'onboarding.description':
            'Quelques étapes rapides pour découvrir votre espace personnel. Terminez-les maintenant ou revenez-y plus tard.',
        'onboarding.summary': '{completed} sur {total} terminées',
        'onboarding.progress': 'Progression de configuration',
        'onboarding.progressAria': 'Progression de configuration du compte',
        'onboarding.state.completed': 'Terminé',
        'onboarding.state.later': 'Plus tard',
        'onboarding.state.restore': 'Restaurer',
        'onboarding.state.saving': 'Enregistrement…',
        'onboarding.state.skipped': 'Reporté',
        'onboarding.message.missingToken':
            'Impossible d’enregistrer la progression. Réessayez.',
        'onboarding.message.saved':
            'Cette étape a été enregistrée sur votre compte.',
        'onboarding.message.failed':
            'Échec de l’enregistrement. L’état précédent a été restauré.',
        'onboarding.step.profile.title': 'Compléter le profil',
        'onboarding.step.profile.description':
            'Vérifiez les informations de base et les moyens de contact du compte.',
        'onboarding.step.profile.action': 'Voir le profil',
        'onboarding.step.appearance.title': 'Personnaliser l’apparence',
        'onboarding.step.appearance.description':
            'Choisissez le mode d’affichage et la palette de couleurs souhaités.',
        'onboarding.step.appearance.action': 'Paramètres d’apparence',
        'onboarding.step.workspace.title': 'Découvrir l’espace de travail',
        'onboarding.step.workspace.description':
            'Découvrez les espaces personnels et professionnels auxquels vous avez accès.',
        'onboarding.step.workspace.action': 'Voir les espaces',
        'onboarding.step.learning.title': 'Découvrir le centre d’apprentissage',
        'onboarding.step.learning.description':
            'Consultez les guides et découvrez les fonctions principales de Lenya.',
        'onboarding.step.learning.action': 'Ouvrir le centre d’apprentissage',
        'contextualHelp.button': 'Aide',
        'contextualHelp.openAria':
            'Aide — Ouvrir l’aide contextuelle de cette page',
        'contextualHelp.tipsHeading': 'Conseils utiles',
        'contextualHelp.tourHeading': 'Visite guidée rapide',
        'contextualHelp.progressAria': 'Progression du guide de la page',
        'contextualHelp.stepCount': 'Étape {current} sur {total}',
        'contextualHelp.previous': 'Précédent',
        'contextualHelp.next': 'Suivant',
        'contextualHelp.finish': 'Terminer le guide',
        'contextualHelp.dismissAuto':
            'Ne plus afficher automatiquement ce guide',
        'contextualHelp.spotlightAction': 'Mettre cette section en évidence',
        'contextualHelp.spotlightStarted':
            'La section correspondant à cette étape est brièvement mise en évidence.',
        'contextualHelp.spotlightUnavailable':
            'La section de cette étape n’est pas disponible sur cette page.',
        'contextualHelp.relatedGuide': 'Guide pour cette section',
        'contextualHelp.learningCenter': 'Ouvrir le centre d’apprentissage',
        'contextualHelp.saved':
            'Votre préférence d’affichage du guide a été enregistrée.',
        'contextualHelp.local':
            'La synchronisation du compte est indisponible ; ce guide restera masqué pour cette session.',
        'contextualHelp.saving': 'Enregistrement de la préférence…',
        'contextualHelp.dashboard.title': 'Tableau de bord personnel',
        'contextualHelp.dashboard.description':
            'Consultez votre activité, vos espaces et vos raccourcis fréquents au même endroit.',
        'contextualHelp.dashboard.tips':
            'Placez les cartes les plus utiles en tête.\nUtilisez la navigation ou la recherche de commandes pour trouver les outils.\nAdaptez la disposition dans les paramètres prévus à cet effet.',
        'contextualHelp.dashboard.step.1.title': 'Consulter la vue d’ensemble',
        'contextualHelp.dashboard.step.1.description':
            'Vérifiez l’activité, les notifications et les résumés des cartes du tableau de bord.',
        'contextualHelp.dashboard.step.2.title': 'Trouver un accès rapide',
        'contextualHelp.dashboard.step.2.description':
            'Utilisez la navigation ou la recherche de commandes pour ouvrir un outil.',
        'contextualHelp.dashboard.step.3.title': 'Personnaliser la disposition',
        'contextualHelp.dashboard.step.3.description':
            'Réorganisez ou masquez les cartes qui peuvent être personnalisées.',
        'contextualHelp.appearance.title': 'Paramètres d’apparence',
        'contextualHelp.appearance.description':
            'Adaptez le mode d’affichage et la palette de Lenya à vos préférences.',
        'contextualHelp.appearance.tips':
            'Choisissez séparément le mode clair, sombre ou système.\nLa palette modifie les accents interactifs tout en préservant l’identité visuelle de Lenya.\nVotre choix est rétabli lors de vos prochaines visites.',
        'contextualHelp.appearance.step.1.title': 'Choisir le mode d’affichage',
        'contextualHelp.appearance.step.1.description':
            'Sélectionnez le mode clair, sombre ou système.',
        'contextualHelp.appearance.step.2.title': 'Examiner la palette',
        'contextualHelp.appearance.step.2.description':
            'Choisissez une palette et observez son effet sur les boutons et indicateurs.',
        'contextualHelp.appearance.step.3.title': 'Enregistrer les paramètres',
        'contextualHelp.appearance.step.3.description':
            'Confirmez l’enregistrement du compte pour synchroniser votre choix.',
        'contextualHelp.assistant.title': 'Assistant intelligent',
        'contextualHelp.assistant.description':
            'Utilisez l’assistant pour planifier et réaliser des tâches, puis vérifiez le résultat avant l’enregistrement.',
        'contextualHelp.assistant.tips':
            'Précisez votre objectif, vos contraintes et le résultat attendu.\nVérifiez les suggestions et les aperçus avant toute exécution.\nNe sautez pas la confirmation pour les opérations sensibles.',
        'contextualHelp.assistant.step.1.title': 'Définir l’objectif',
        'contextualHelp.assistant.step.1.description':
            'Décrivez votre demande en langage naturel avec le contexte nécessaire.',
        'contextualHelp.assistant.step.2.title': 'Examiner le plan',
        'contextualHelp.assistant.step.2.description':
            'Vérifiez les actions proposées et les étapes nécessitant une approbation.',
        'contextualHelp.assistant.step.3.title': 'Vérifier le résultat',
        'contextualHelp.assistant.step.3.description':
            'Modifiez ou approuvez le résultat ; une procédure manuelle reste disponible.',
        'contextualHelp.finance.title': 'Finances personnelles',
        'contextualHelp.finance.description':
            'Consultez vos informations financières à l’aide des filtres et catégories disponibles.',
        'contextualHelp.finance.tips':
            'Vérifiez le montant, la date et la catégorie avant d’enregistrer une transaction.\nConservez les mêmes périodes et filtres pour comparer les rapports.\nVérifiez les valeurs finales sur la page de détail de la transaction.',
        'contextualHelp.finance.step.1.title': 'Choisir une vue financière',
        'contextualHelp.finance.step.1.description':
            'Ouvrez la section des revenus, dépenses ou rapports souhaitée.',
        'contextualHelp.finance.step.2.title': 'Définir la période',
        'contextualHelp.finance.step.2.description':
            'Appliquez les filtres de date et de catégorie adaptés.',
        'contextualHelp.finance.step.3.title': 'Vérifier le résultat',
        'contextualHelp.finance.step.3.description':
            'Contrôlez les totaux et les détails avant de décider.',
        'contextualHelp.workspace.title': 'Espace de travail',
        'contextualHelp.workspace.description':
            'Gérez les projets, les membres et les outils selon votre rôle et vos autorisations.',
        'contextualHelp.workspace.tips':
            'Accordez l’accès uniquement aux personnes et rôles qui en ont besoin.\nExaminez les conséquences avant de transférer une propriété ou de supprimer des données.\nSuivez chaque projet depuis sa page dédiée.',
        'contextualHelp.workspace.step.1.title': 'Vérifier l’espace actif',
        'contextualHelp.workspace.step.1.description':
            'Repérez l’environnement actif et les sections autorisées dans la navigation.',
        'contextualHelp.workspace.step.2.title':
            'Consulter les membres et tâches',
        'contextualHelp.workspace.step.2.description':
            'Vérifiez les membres, rôles et activités auxquels vous avez accès.',
        'contextualHelp.workspace.step.3.title': 'Examiner les modifications',
        'contextualHelp.workspace.step.3.description':
            'Revérifiez les informations et autorisations avant d’enregistrer un changement important.',
        'contextualHelp.workspace.step.4.title': 'Gérer les membres du compte',
        'contextualHelp.workspace.step.4.description':
            'Examinez les membres, les rôles et les accès ; ne modifiez le statut d’un compte qu’avec l’autorisation requise.',
        'contextualHelp.admin.title': 'Centre d’administration',
        'contextualHelp.admin.description':
            'Consultez les outils et rapports administratifs dans le périmètre autorisé.',
        'contextualHelp.admin.tips':
            'Filtrez les rapports selon une période et un périmètre précis.\nConsultez les informations des utilisateurs uniquement lorsque vos autorisations et votre mission le permettent.\nLes actions sensibles doivent être confirmées et traçables.',
        'contextualHelp.admin.step.1.title': 'Choisir le périmètre',
        'contextualHelp.admin.step.1.description':
            'Sélectionnez la section administrative et le compte ou espace concerné.',
        'contextualHelp.admin.step.2.title': 'Filtrer le rapport',
        'contextualHelp.admin.step.2.description':
            'Choisissez la période et les indicateurs avant l’analyse.',
        'contextualHelp.admin.step.3.title': 'Vérifier l’action',
        'contextualHelp.admin.step.3.description':
            'Contrôlez les autorisations et les conséquences avant de valider.',
        'contextualHelp.general.title': 'Guide de cette page',
        'contextualHelp.general.description':
            'Utilisez ces conseils pour comprendre la page et effectuer les actions plus sûrement.',
        'contextualHelp.general.tips':
            'Le titre et le fil d’Ariane indiquent votre emplacement.\nUtilisez les menus contextuels et la recherche de commandes pour trouver d’autres options.\nLes messages d’état indiquent le résultat et l’étape suivante.',
        'contextualHelp.general.step.1.title': 'Comprendre la page',
        'contextualHelp.general.step.1.description':
            'Consultez le titre, la description et les sections principales.',
        'contextualHelp.general.step.2.title': 'Choisir une action',
        'contextualHelp.general.step.2.description':
            'Utilisez les commandes accessibles à votre compte.',
        'contextualHelp.general.step.3.title': 'Vérifier le résultat',
        'contextualHelp.general.step.3.description':
            'Lisez le message de réussite ou d’erreur et ajustez si nécessaire.',
        'ownership.title': 'Demandes de transfert de propriété',
        'ownership.description':
            'La propriété d’un espace ne change qu’après votre confirmation et une nouvelle saisie du mot de passe. Les demandes expirent après 72 heures.',
        'ownership.success.accepted':
            'La propriété de l’espace vous a été transférée.',
        'ownership.success.declined':
            'La demande de transfert de propriété a été refusée.',
        'ownership.error.submit':
            'Impossible d’envoyer votre réponse. Vérifiez l’état de la demande et le mot de passe.',
        'ownership.pending': 'Envoi de la réponse…',
        'ownership.error.tenantSwitch':
            'Impossible d’activer l’espace de compte associé à cette demande.',
        'ownership.confirm.decline':
            'Refuser le transfert de propriété de « {workspace} » demandé par {sender} ? La propriété actuelle restera inchangée.',
        'ownership.fallback.workspace': 'Espace de travail',
        'ownership.fallback.owner': 'Propriétaire actuel',
        'ownership.request.from': 'Demande de {sender}',
        'ownership.request.accountSpace': 'Espace de compte : {tenant}',
        'ownership.request.expiresIn': 'Répondre avant le :',
        'ownership.action.accept': 'Accepter la propriété',
        'ownership.action.decline': 'Refuser la demande',
        'ownership.dialog.title':
            'Vérifier votre identité pour accepter la propriété',
        'ownership.dialog.description':
            'En acceptant, vous devenez propriétaire de « {workspace} » et l’ancien propriétaire reste administrateur. L’espace de compte et son abonnement ne sont pas transférés.',
        'ownership.password.label': 'Votre mot de passe actuel',
        'ownership.password.required': 'Saisissez votre mot de passe actuel.',
        'ownership.dialog.cancel': 'Annuler',
        'ownership.dialog.confirm': 'Vérifier et accepter',
        'ownership.dialog.submitting': 'Envoi…',
        'activity.title': 'Mon activité',
        'activity.heading': 'Votre historique d’activité dans Lenya',
        'activity.description':
            'Les actions réelles enregistrées sur votre compte, jour après jour.',
        'activity.stats.aria':
            'Statistiques d’activité pour la période choisie',
        'activity.stats.activeDays': 'Jours actifs',
        'activity.stats.totalActivities': 'Activités enregistrées',
        'activity.stats.currentStreak': 'Série actuelle',
        'activity.stats.longestStreak': 'Plus longue série',
        'activity.stats.currentMonth': 'Activité du mois',
        'activity.stats.activePercentage': 'Jours actifs sur la période',
        'activity.unit.days': 'jours',
        'activity.calendar.title': 'Calendrier de contribution',
        'activity.calendar.totalCount':
            '{count} activités au cours des {range} derniers jours',
        'activity.calendar.range.30': '30 jours',
        'activity.calendar.range.90': '90 jours',
        'activity.calendar.range.365': '12 mois',
        'activity.calendar.range.aria': 'Période du graphique',
        'activity.calendar.aria': 'Calendrier d’activité',
        'activity.calendar.loading': 'Chargement du calendrier…',
        'activity.calendar.error':
            'Impossible de charger l’historique d’activité.',
        'activity.calendar.retry': 'Réessayer',
        'activity.calendar.setupRequired':
            'L’historique d’activité sera disponible après la mise à jour de la base de données.',
        'activity.calendar.outsideRange': 'Hors de la période sélectionnée',
        'activity.calendar.intensity': 'Intensité : {level}',
        'activity.calendar.noActivity': 'Aucune activité',
        'activity.calendar.dayDescription':
            '{date} · {count} activités · Intensité : {level} · {types}',
        'activity.legend.less': 'Moins',
        'activity.legend.more': 'Plus',
        'activity.empty':
            'Aucune activité significative n’a encore été enregistrée sur cette période. Le calendrier se mettra à jour lorsque vous effectuerez des actions réelles dans Lenya.',
        'activity.details.title': 'Détails du jour sélectionné',
        'activity.details.close': 'Fermer les détails du jour',
        'activity.details.loading': 'Chargement de l’activité de ce jour…',
        'activity.details.error':
            'Impossible de charger les détails de ce jour.',
        'activity.details.none':
            'Aucune activité n’a été enregistrée ce jour-là.',
        'activity.footnote.validActions':
            'Uniquement les actions réelles et réussies',
        'activity.footnote.excludesViews':
            'Les connexions et vues de page sont exclues',
        'activity.intensity.none': 'Aucune',
        'activity.intensity.low': 'Faible',
        'activity.intensity.medium': 'Moyenne',
        'activity.intensity.high': 'Élevée',
        'activity.intensity.veryHigh': 'Très élevée',
        'activity.category.finance': 'Activité financière et comptable',
        'activity.category.workspace': 'Gestion de l’espace de travail',
        'activity.category.restaurant': 'Gestion du restaurant',
        'activity.category.gaming': 'Gestion du centre de jeux',
        'activity.category.manufacturing': 'Gestion de la production',
        'activity.category.projects': 'Gestion de projet',
        'activity.category.general': 'Activité dans Lenya',
        'activity.event.workspace.updated': 'Espace de travail modifié',
        'activity.event.workspace.archived': 'Espace de travail archivé',
        'activity.event.workspace.restored': 'Espace de travail restauré',
        'activity.event.workspace.organization.updated':
            'Informations de l’organisation modifiées',
        'activity.event.workspace.role.created': 'Rôle créé',
        'activity.event.workspace.role.deleted': 'Rôle supprimé',
        'activity.event.workspace.member.added': 'Membre ajouté',
        'activity.event.workspace.member.updated': 'Accès du membre modifié',
        'activity.event.workspace.member.reactivated': 'Membre réactivé',
        'activity.event.workspace.member.removed': 'Membre supprimé',
        'activity.event.workspace.invitation.created': 'Invitation envoyée',
        'activity.event.workspace.invitation.accepted': 'Invitation acceptée',
        'activity.event.workspace.invitation.revoked': 'Invitation révoquée',
        'activity.event.workspace.branch.created': 'Succursale créée',
        'activity.event.workspace.branch.updated': 'Succursale modifiée',
        'activity.event.workspace.branch.deleted': 'Succursale supprimée',
        'activity.event.financial.transaction.recorded':
            'Transaction financière enregistrée',
        'activity.event.financial.transaction.reversed':
            'Transaction financière annulée',
        'activity.event.financial.account.created': 'Compte financier créé',
        'activity.event.financial.account.updated': 'Compte financier modifié',
        'activity.event.financial.budget.created': 'Budget créé',
        'activity.event.financial.saving_goal.created':
            'Objectif d’épargne créé',
        'activity.event.payroll.employee.created': 'Employé ajouté',
        'activity.event.payroll.contract.created': 'Contrat créé',
        'activity.event.payroll.run.approved': 'Paie approuvée',
        'activity.event.tax_invoice.profile.saved':
            'Paramètres de facture fiscale enregistrés',
        'activity.event.restaurant.order.created':
            'Commande du restaurant créée',
        'activity.event.restaurant.order.status_changed':
            'Statut de commande modifié',
        'activity.event.restaurant.reservation.created': 'Réservation créée',
        'activity.event.gaming.session.started': 'Session de jeu démarrée',
        'activity.event.gaming.session.ended': 'Session de jeu terminée',
        'activity.event.manufacturing.production_order.created':
            'Ordre de production créé',
        'activity.event.manufacturing.production_order.status_changed':
            'Statut de production modifié',
        'activity.event.projects.project.created': 'Projet créé',
        'workspace.project.stageEdit.open': 'Modifier',
        'workspace.project.stageEdit.formLabel': 'Modifier l’étape du projet',
        'workspace.project.stageEdit.immutableCode': 'Le code de l’étape enregistrée est fixe et ne peut pas être modifié.',
        'workspace.project.stageEdit.title': 'Titre de l’étape',
        'workspace.project.stageEdit.parent': 'Étape parente (facultatif)',
        'workspace.project.stageEdit.weight': 'Poids (%)',
        'workspace.project.stageEdit.budget': 'Budget ({currency})',
        'workspace.project.stageEdit.plannedStart': 'Début planifié',
        'workspace.project.stageEdit.plannedFinish': 'Fin planifiée',
        'workspace.project.stageEdit.save': 'Enregistrer les modifications',
        'workspace.project.stageEdit.cancel': 'Annuler',
        'activity.event.projects.progress.submitted':
            'Rapport d’avancement envoyé',
        'activity.event.projects.valuation.created':
            'Évaluation de projet créée',
        'branch.switcher.label': 'Succursale active',
        'branch.switcher.aria': 'Sélectionner la succursale active',
        'branch.switcher.main': 'Succursale principale',
        'workspace.onboardingStepper.aria':
            'Étapes de création de l’espace professionnel',
        'workspace.onboardingStepper.position': 'Étape {current} sur {total}',
        'workspace.onboardingStepper.announce':
            'Étape {current} sur {total} : {step}',
        'branch.card.main': 'Succursale principale',
        'branch.card.status.active': 'Active',
        'branch.card.status.inactive': 'Inactive',
        'branch.card.code': 'Code de la succursale : {code}',
        'branch.card.postalCode': 'Code postal : {code}',
        'branch.card.staff': 'Personnel',
        'branch.card.transfers': 'Transferts',
        'branch.card.operations.restaurant': 'Opérations du restaurant',
        'branch.card.operations.gaming': 'Opérations du centre de jeux',
        'branch.card.operations.hospitality': 'Opérations de l’hôtel',
        'branch.card.edit': 'Modifier',
        'branch.card.delete': 'Supprimer',
        'branch.card.deleteMainTitle':
            'La suppression de la succursale principale nécessite de choisir d’abord une succursale de remplacement',
        'branch.card.staffAria': 'Liste du personnel de la succursale {name}',
        'branch.card.transfersAria': 'Transferts de la succursale {name}',
        'branch.card.editAria': 'Modifier la succursale {name}',
        'branch.card.deleteAria': 'Supprimer la succursale {name}',
        'notifications.aria.unread': '{count} notifications non lues',
        'notifications.aria.default': 'Notifications',
        'notifications.summary.unread': '{count} notifications non lues',
        'notifications.summary.allRead': 'Vous êtes à jour',
        'notifications.counter.overflow': '99+',
        'notifications.title': 'Notifications',
        'notifications.action.markAllRead': 'Tout marquer comme lu',
        'notifications.markAllRead.success':
            'Toutes les notifications non lues ont été marquées comme lues.',
        'notifications.markAllRead.error':
            'Impossible de marquer les notifications comme lues. Vérifiez votre connexion et réessayez.',
        'notifications.markRead.success': 'Notification marquée comme lue.',
        'notifications.markRead.error':
            'Impossible de marquer la notification comme lue. Veuillez réessayer.',
        'notifications.empty.title': 'Aucune notification pour le moment',
        'notifications.empty.description':
            'Les informations importantes du compte apparaîtront ici.',
        'notifications.action.viewAll': 'Voir toutes les notifications',
        'workspace.group.01.description':
            'Accès rapide aux outils communs du compte et de l’espace de travail',
        'workspace.group.02.description':
            'Gérer le profil, la sécurité et l’apparence de l’application',
        'workspace.item.001.description':
            'Vue d’ensemble des espaces, de l’abonnement et du compte',
        'workspace.item.002.description':
            'Discuter avec l’IA Lenya pour analyser et réaliser des tâches intelligentes',
        'workspace.item.003.description':
            'Créer un nouvel espace professionnel pour votre organisation',
        'workspace.item.004.description':
            'Consulter l’offre actuelle et les fonctionnalités activées',
        'workspace.item.005.description':
            'Comparer les fonctionnalités, capacités et tarifs des offres',
        'workspace.item.006.description':
            'Lire les annonces et messages importants du compte',
        'workspace.item.007.description':
            'Suivre les missions actives et les points obtenus',
        'workspace.item.008.description':
            'Modifier vos informations personnelles et coordonnées',
        'workspace.item.009.description':
            'Gérer le mot de passe, les sessions et les méthodes de connexion',
        'workspace.item.010.description':
            'Choisir le mode d’affichage et personnaliser Lenya',
        'workspace.group.03.description':
            'Gérer les finances courantes, la planification et les rapports',
        'workspace.group.04.description':
            'Flux de vente, d’achat, de stock et de caisse',
        'workspace.item.011.description':
            'Vue d’ensemble des revenus, dépenses et de la situation financière',
        'workspace.item.012.description':
            'Comptes et lieux de conservation des soldes',
        'workspace.item.013.description':
            'Enregistrer et consulter revenus et dépenses',
        'workspace.item.014.description':
            'Gérer les budgets et plafonds de dépenses',
        'workspace.item.015.description':
            'Définir et suivre des objectifs financiers',
        'workspace.item.016.description':
            'Gérer les paiements et encaissements récurrents',
        'workspace.item.017.description': 'Événements financiers et échéances',
        'workspace.item.018.description':
            'Analyser et exporter les rapports financiers',
        'workspace.item.019.description':
            'Vue en temps réel de l’activité de l’espace',
        'workspace.item.020.description':
            'Catalogue des produits, services et unités',
        'workspace.item.021.description':
            'Stocks, mouvements et transferts d’articles',
        'workspace.item.022.description': 'Commandes de vente et retours',
        'workspace.item.023.description':
            'Commandes d’achat et réception des marchandises',
        'workspace.item.024.description':
            'Point de vente et saisie rapide des commandes',
        'workspace.item.025.description': 'Clients et fournisseurs',
        'workspace.item.026.description':
            'Services de caisse et enregistrement des paiements',
        'workspace.group.05.description':
            'Échange sécurisé de données, intégrations externes et communication avec les contacts',
        'workspace.group.06.description':
            'Outils de vente au détail pour le catalogue, les commandes et les opérations du magasin',
        'workspace.group.07.description':
            'Planification de la production, ordres de fabrication et suivi des coûts',
        'workspace.group.08.description':
            'Gérer les projets, contrats et rapports d’avancement périodiques',
        'workspace.group.09.description':
            'Comptes, grand livre, budgets et rapports financiers',
        'workspace.item.027.description':
            'Gérer les autorisations des applications et les connexions externes',
        'workspace.item.028.description':
            'Configurer les événements et les transmissions automatisées',
        'workspace.item.029.description':
            'Importer, exporter et transférer les données de l’espace en toute sécurité',
        'workspace.item.030.description':
            'Gérer les SMS, modèles et consentements des destinataires',
        'workspace.item.031.description':
            'Vue d’ensemble du magasin et accès aux opérations quotidiennes',
        'workspace.item.032.description':
            'Gérer le catalogue des produits et les détails des articles',
        'workspace.item.033.description':
            'Contrôler les stocks et consulter les mouvements de marchandises',
        'workspace.item.034.description':
            'Gérer les fournisseurs et les commandes d’achat',
        'workspace.item.035.description':
            'Enregistrer les ventes et suivre les opérations commerciales',
        'workspace.item.036.description':
            'Suivre les commandes de leur création à leur clôture',
        'workspace.item.037.description':
            'Gérer les fiches clients et les coordonnées',
        'workspace.item.038.description':
            'Gérer les dossiers et informations des fournisseurs',
        'workspace.item.039.description':
            'Gérer les variantes, les prix et les réservations de stock',
        'workspace.item.040.description':
            'Enregistrer et suivre les paiements des commandes d’achat',
        'workspace.item.041.description':
            'Analyser les ventes et l’état des stocks',
        'workspace.item.042.description':
            'Accéder à l’espace de gestion de la fabrication et de l’usine',
        'workspace.item.043.description':
            'Vue d’ensemble des projets et de leur état d’exécution',
        'workspace.item.044.description':
            'Consulter les performances et l’avancement par période',
        'workspace.item.045.description':
            'Gérer les comptes financiers, caisses et soldes',
        'workspace.item.046.description':
            'Enregistrer et consulter les écritures et pièces du grand livre',
        'workspace.item.047.description':
            'Planifier les budgets et contrôler les dépenses',
        'workspace.item.048.description':
            'Enregistrer et suivre les chèques reçus et émis',
        'workspace.item.049.description':
            'Consulter les échéances et l’ancienneté des chèques',
        'workspace.item.050.description':
            'Recevoir des rappels d’échéance et suivre les obligations financières',
        'workspace.item.051.description':
            'Gérer et suivre les factures fiscales électroniques',
        'workspace.item.052.description':
            'Conserver les informations et dossiers d’immatriculation fiscale',
        'workspace.item.053.description':
            'Consulter les mémoires fiscales et l’état de transmission des factures',
        'workspace.item.054.description':
            'Gérer les dettes et les paiements aux contreparties',
        'workspace.item.055.description':
            'Gérer les créances et les encaissements auprès des contreparties',
        'workspace.item.056.description':
            'Rapprocher les mouvements bancaires des pièces et opérations financières',
        'workspace.item.057.description':
            'Consulter les soldes des comptes et la liquidité',
        'workspace.item.058.description':
            'Analyser les tendances et les flux de trésorerie entrants et sortants',
        'workspace.item.059.description':
            'Consulter les rapports financiers consolidés et analytiques',
        'workspace.group.10.description':
            'Gérer les programmes de fidélité, les membres, les niveaux et les campagnes',
        'workspace.group.11.description':
            'Gérer les employés, les contrats et le cycle de paie',
        'workspace.item.060.description':
            'Gérer les membres du programme et les niveaux de fidélité',
        'workspace.item.061.description':
            'Définir les avantages, points et règles de fidélité',
        'workspace.item.062.description':
            'Gérer les éléments de rémunération, avantages et retenues',
        'workspace.item.063.description':
            'Enregistrer et consulter les présences, horaires et temps de travail',
        'workspace.item.064.description':
            'Consulter les calculs de paie, retenues et montants à verser',
        'workspace.item.065.description':
            'Examiner les corrections et ajustements de paie',
        'workspace.item.066.description':
            'Consulter l’historique et les révisions des contrats du personnel',
        'workspace.item.067.description':
            'Gérer les catégories et articles du menu du restaurant',
        'workspace.item.068.description':
            'Voir la salle, les tables et l’état du service',
        'workspace.item.069.description':
            'Préparer les notes de table et régler les commandes',
        'workspace.item.070.description':
            'Suivre la file des commandes en préparation en cuisine',
        'workspace.item.071.description':
            'Gérer et suivre les commandes enregistrées',
        'workspace.item.072.description':
            'Gérer les réservations et demandes des clients',
        'workspace.item.073.description':
            'Consulter les ventes et les performances du restaurant',
        'workspace.item.074.description':
            'Accéder à l’espace de gestion du centre de jeux',
        'workspace.item.075.description':
            'Gérer les sessions de jeu actives et terminées',
        'workspace.item.076.description':
            'Consulter et gérer les postes de jeu',
        'workspace.item.077.description':
            'Configurer les tarifs et forfaits horaires de jeu',
        'workspace.item.078.description':
            'Gérer les réservations des postes et créneaux',
        'workspace.item.079.description':
            'Gérer les clients en liste d’attente',
        'workspace.item.080.description':
            'Analyser les sessions et les performances des postes',
        'workspace.group.14.description':
            'Configurer l’organisation, les succursales, les membres et les rapports',
        'workspace.group.rental.description':
            'Gérer les actifs à louer, réservations, contrats, remises et retours',
        'workspace.item.081.description':
            'Opérations hôtelières, chambres et arrivée des clients',
        'workspace.item.082.description':
            'Vérifier les chambres disponibles et la capacité réservable',
        'workspace.item.083.description':
            'Vue calendrier des réservations et de la capacité d’hébergement',
        'workspace.item.084.description':
            'Gérer les réservations et les séjours des clients',
        'workspace.item.085.description':
            'Créer une nouvelle réservation pour un client',
        'workspace.item.086.description':
            'Gérer la liste et l’état des chambres',
        'workspace.item.087.description':
            'Définir et gérer les catégories de chambres',
        'workspace.item.088.description':
            'Configurer les tarifs et prix des séjours',
        'workspace.item.089.description':
            'Enregistrer l’arrivée des clients et gérer l’enregistrement',
        'workspace.item.090.description':
            'Gérer les factures, services et frais des clients',
        'workspace.item.091.description':
            'Suivre la préparation des chambres et les tâches d’entretien',
        'workspace.item.092.description':
            'Analyser les réservations, le taux d’occupation et les revenus',
        'workspace.item.093.description':
            'Informations et configuration de l’espace de travail',
        'workspace.item.094.description':
            'Identité et informations de l’entreprise',
        'workspace.item.095.description':
            'Gérer les succursales, emplacements et données opérationnelles',
        'workspace.item.096.description':
            'Membres de l’espace, invitations et rôles',
        'workspace.item.097.description':
            'Gérer le personnel et les accès de la succursale sélectionnée',
        'workspace.item.098.description':
            'Suivre les transferts de stock entre succursales',
        'projects.confirm.approveContractRevision':
            'Approuver la révision du contrat {revision} ? Cette version servira de base aux opérations ultérieures du projet.',
        'projects.confirm.approveProgress':
            'Approuver le rapport d’avancement {report} avec le calcul pondéré ? Cette approbation sera enregistrée dans l’historique du projet.',
        'projects.confirm.rejectProgress':
            'Renvoyer le rapport d’avancement {report} pour correction ? Motif enregistré : {reason}',
        'projects.prompt.progressRejectionReason':
            'Indiquez le motif du renvoi du rapport d’avancement pour correction :',
        'projects.validation.progressRejectionReason':
            'Le motif doit contenir au moins 5 caractères.',
        'projects.confirm.approveValuation':
            'Approuver le décompte {valuation} et enregistrer sa pièce comptable dans le grand livre partagé ? Cette opération a un impact financier.',
        'projects.confirm.approveStageWeights':
            'Finaliser les pondérations des étapes du projet « {project} » ? Les calculs d’avancement utiliseront ces pondérations.',
        'workspace.item.099.description':
            'Consulter les performances et l’état des succursales',
        'workspace.item.100.description':
            'Accéder à l’espace de gestion des locations',
        'workspace.item.101.description': 'Gérer la liste des actifs à louer',
        'workspace.item.102.description':
            'Créer et suivre les réservations d’actifs à louer',
        'workspace.item.103.description':
            'Gérer les contrats de location et les conditions de remise',
        'profile.page.title': 'Paramètres du profil',
        'profile.heading.title': 'Informations du profil',
        'profile.heading.description':
            'Gérer le nom et l’adresse e-mail de votre compte.',
        'profile.verification.title':
            'L’adresse e-mail du compte n’est pas vérifiée',
        'profile.verification.description':
            'Pour accéder à votre espace de travail, ouvrez le lien de vérification envoyé par e-mail. Vous pouvez demander un nouveau lien si nécessaire.',
        'profile.verification.sent':
            'Un nouveau lien de vérification a été envoyé.',
        'profile.verification.aria': 'Renvoyer l’e-mail de vérification',
        'profile.verification.resend': 'Renvoyer le lien de vérification',
        'profile.field.name': 'Nom',
        'profile.field.namePlaceholder': 'Nom complet',
        'profile.field.email': 'E-mail',
        'profile.field.currentPassword': 'Mot de passe actuel',
        'profile.field.currentPasswordPlaceholder': 'Mot de passe actuel',
        'profile.field.currentPasswordHelp':
            'Votre mot de passe actuel est nécessaire pour modifier votre e-mail.',
        'profile.action.save': 'Enregistrer les modifications',
        'privacy.page.title': 'Confidentialité et données d’utilisation',
        'privacy.heading.description':
            'Choisir et gérer les événements structurés enregistrés pour améliorer l’expérience produit.',
        'privacy.analytics.title': 'Analyse de l’utilisation du produit',
        'privacy.analytics.description':
            'Ce choix est facultatif et désactivé par défaut. Les événements structurés nous aident à comprendre l’utilisation des modules et fonctionnalités ; votre contenu personnel n’est pas inclus dans l’analyse.',
        'privacy.analytics.enabled': 'L’analyse d’utilisation est activée',
        'privacy.analytics.disabled': 'L’analyse d’utilisation est désactivée',
        'privacy.action.saving': 'Enregistrement…',
        'privacy.action.disable':
            'Désactiver et supprimer l’historique analytique',
        'privacy.action.enable': 'Accepter et activer l’analyse d’utilisation',
        'privacy.action.savedEnabled':
            'Le consentement à l’analyse d’utilisation a été activé.',
        'privacy.action.savedDisabled':
            'Le consentement a été retiré et l’historique analytique de ce compte a été supprimé.',
        'privacy.action.failed':
            'Le paramètre de confidentialité n’a pas pu être enregistré. Réessayez.',
        'privacy.export.confirm':
            'Préparer une copie téléchargeable de vos données privées ? Il peut vous être demandé de confirmer à nouveau votre mot de passe.',
        'privacy.export.reauth':
            'Il peut vous être demandé de confirmer à nouveau le mot de passe du compte avant le téléchargement.',
        'privacy.consentDate': 'Consentement activé le : {date}',
        'privacy.recorded.title': 'Quelles informations sont enregistrées ?',
        'privacy.recorded.event':
            'Le nom de l’événement et le module ou la fonctionnalité structurée utilisée.',
        'privacy.recorded.context':
            'L’heure de l’événement et son association au compte, au tenant et à l’espace de travail actifs.',
        'privacy.recorded.session':
            'Les identifiants de session sont stockés uniquement sous forme HMAC, jamais comme identifiants bruts.',
        'privacy.recorded.examples':
            'Exemples : consultation d’un module, création d’un espace de travail et création d’une succursale.',
        'privacy.retention':
            'Durée de conservation des événements analytiques : {days} jours',
        'privacy.notRecorded.title':
            'Quelles informations ne sont pas stockées dans cette analyse ?',
        'privacy.notRecorded.conversations':
            'Le texte des conversations Flame, les messages, fichiers et votre contenu privé.',
        'privacy.notRecorded.credentials':
            'Les mots de passe, jetons, données de carte et montants des paiements.',
        'privacy.notRecorded.search':
            'Les termes recherchés, le texte libre des formulaires, les URL complètes et les adresses IP.',
        'privacy.notRecorded.ai':
            'Les arguments et résultats privés des outils d’intelligence artificielle.',
        'privacy.export.title': 'Télécharger une copie des données du compte',
        'privacy.export.description':
            'Téléchargez un fichier JSON contenant les informations du compte et l’historique des adhésions au Tenant, aux espaces de travail et aux succursales. Les données opérationnelles et financières partagées sont exclues.',
        'privacy.export.action': 'Télécharger les données du compte',
        'privacy.export.scope':
            'Pour protéger les autres membres, cet export exclut le contenu des conversations IA, les données financières et opérationnelles partagées, les détails des événements d’audit et les secrets de connexion ou de récupération.',
        'privacy.sessions.title': 'Sessions et récupération du compte',
        'privacy.sessions.description':
            'Consultez les appareils connectés et les sessions actives, modifiez votre mot de passe et gérez l’authentification à deux facteurs et les clés d’accès dans les paramètres de sécurité.',
        'privacy.sessions.action': 'Gérer la sécurité et les sessions',
        'privacy.account.title':
            'Informations du compte et suppression des données',
        'privacy.account.description':
            'Consultez les informations de votre profil et l’éligibilité à la suppression du compte. La suppression définitive n’est possible que si l’historique de propriété et d’adhésion peut être traité en toute sécurité.',
        'privacy.account.action': 'Afficher les paramètres du compte',
        'privacy.disableNotice':
            'La désactivation de cette option supprime les événements analytiques existants de ce compte et arrête tout nouvel enregistrement. Les données opérationnelles de l’espace, les données financières, les abonnements et les conversations Flame ne sont pas concernés.',
        'feedback.page.title': 'Retour sur le produit Lenya',
        'feedback.heading.title': 'Retour sur le produit',
        'feedback.heading.description':
            'Partagez votre avis avec l’équipe Lenya à l’aide de quelques choix structurés.',
        'feedback.success':
            'Votre retour a été envoyé. Merci de votre participation.',
        'feedback.rating.label':
            'Quel est votre niveau de satisfaction général concernant Lenya ?',
        'feedback.rating.aria': 'Note de satisfaction de un à cinq',
        'feedback.category.label': 'Catégorie du retour',
        'feedback.category.placeholder': 'Choisir une catégorie',
        'feedback.module.label': 'Module associé (facultatif)',
        'feedback.feature.label': 'Fonctionnalité associée (facultatif)',
        'feedback.none': 'Aucun',
        'feedback.privacyNotice':
            'Ce formulaire recueille uniquement une note et des catégories structurées. Il ne recueille ni texte libre, ni numéro de téléphone, ni information de paiement. L’envoi d’un retour ne dépend pas du consentement à l’analyse comportementale.',
        'feedback.action.submitting': 'Envoi…',
        'feedback.action.submit': 'Envoyer le retour',
        'feedback.category.missing_feature': 'Fonctionnalité manquante',
        'feedback.category.ease_of_use': 'Facilité d’utilisation',
        'feedback.category.performance': 'Performance',
        'feedback.category.reliability': 'Fiabilité et erreurs',
        'feedback.category.support': 'Aide ou assistance nécessaire',
        'feedback.category.billing': 'Abonnement et facturation',
        'feedback.category.other': 'Autre',
        'feedback.module.dashboard': 'Tableau de bord',
        'feedback.module.subscriptions': 'Abonnements',
        'feedback.module.growth': 'Croissance',
        'feedback.module.personalFinance': 'Finances personnelles',
        'feedback.module.workspace': 'Espace de travail',
        'feedback.module.projects': 'Projets',
        'feedback.module.store': 'Boutique',
        'feedback.module.operations': 'Opérations',
        'feedback.module.manufacturing': 'Fabrication',
        'feedback.module.restaurant': 'Restaurant',
        'feedback.module.hospitality': 'Hôtellerie',
        'feedback.module.gaming': 'Jeux',
        'feedback.module.payroll': 'Paie',
        'feedback.module.reports': 'Rapports',
        'feedback.module.settings': 'Paramètres',
        'feedback.module.members': 'Membres',
        'feedback.module.integrations': 'Intégrations',
        'feedback.feature.workspacePersonal': 'Configurer un espace personnel',
        'feedback.feature.workspaceBusiness': 'Créer un espace professionnel',
        'feedback.feature.workspaceBranch': 'Créer une succursale',
        'settings.layout.title': 'Paramètres du compte',
        'settings.layout.description':
            'Gérer les informations personnelles, la sécurité et l’apparence du compte',
        'settings.layout.navAria': 'Sections des paramètres du compte',
        'settings.nav.profile': 'Profil',
        'settings.nav.avatar': 'Choisir un avatar',
        'settings.nav.security': 'Sécurité',
        'settings.nav.privacy': 'Confidentialité et données',
        'settings.nav.feedback': 'Retour sur le produit',
        'settings.nav.appearance': 'Apparence',
        'settings.nav.notifications': 'Notifications',
        'notificationsSettings.page.title': 'Paramètres des notifications',
        'notificationsSettings.page.description':
            'Choisissez les catégories d’annonces affichées dans votre boîte de réception.',
        'notificationsSettings.section.title': 'Préférences de réception',
        'notificationsSettings.section.description':
            'Ces choix s’appliquent aux nouvelles annonces et restent propres à votre compte.',
        'notificationsSettings.category.product.title': 'Actualités du produit',
        'notificationsSettings.category.product.description':
            'Nouvelles fonctionnalités, versions et actualités du produit.',
        'notificationsSettings.category.workspace.title':
            'Activité de l’espace de travail',
        'notificationsSettings.category.workspace.description':
            'Invitations, changements de membres et annonces générales.',
        'notificationsSettings.category.billing.title':
            'Abonnement et facturation',
        'notificationsSettings.category.billing.description':
            'Rappels de renouvellement, factures et état des paiements.',
        'notificationsSettings.category.security.title': 'Sécurité du compte',
        'notificationsSettings.category.security.description':
            'Connexions et événements de sécurité ; ces avis restent toujours activés.',
        'notificationsSettings.action.save': 'Enregistrer les préférences',
        'notificationsSettings.action.saving': 'Enregistrement…',
        'notificationsSettings.action.saved':
            'Préférences de notification enregistrées.',
        'notificationsSettings.action.failed':
            'Impossible d’enregistrer les préférences. Réessayez.',
        'notificationsSettings.mandatory': 'Toujours activé',
        'notifications.category.product': 'Produit',
        'notifications.category.workspace': 'Espace de travail',
        'notifications.category.billing': 'Facturation',
        'notifications.category.security': 'Sécurité',
        'security.page.title': 'Paramètres de sécurité',
        'security.password.title': 'Changer le mot de passe',
        'security.password.description':
            'Utilisez un mot de passe long et difficile à deviner pour protéger votre compte.',
        'security.password.current': 'Mot de passe actuel',
        'security.password.currentPlaceholder': 'Mot de passe actuel',
        'security.password.new': 'Nouveau mot de passe',
        'security.password.newPlaceholder': 'Nouveau mot de passe',
        'security.password.confirm': 'Confirmer le mot de passe',
        'security.password.confirmPlaceholder': 'Confirmer le mot de passe',
        'security.password.save': 'Enregistrer le mot de passe',
        'security.password.show': 'Afficher le mot de passe',
        'security.password.hide': 'Masquer le mot de passe',
        'security.sessions.title': 'Sessions actives',
        'security.sessions.description':
            'Vérifiez les appareils connectés à votre compte et terminez les sessions inconnues.',
        'security.sessions.currentDevice': 'Cet appareil',
        'security.sessions.signedInDevice': 'Appareil connecté',
        'security.sessions.current': 'Session actuelle',
        'security.sessions.unknownDevice': 'Appareil inconnu',
        'security.sessions.unknownIp': 'Adresse IP inconnue',
        'security.sessions.lastActive': 'Dernière activité : {date}',
        'security.sessions.end': 'Terminer la session',
        'security.sessions.confirmEndPrompt':
            'Terminer cette session ? L’appareil devra se reconnecter.',
        'security.sessions.confirmLogoutAllPrompt':
            'Terminer toutes les sessions, y compris celle-ci ? Vous serez déconnecté après cette opération.',
        'security.sessions.currentPassword': 'Mot de passe actuel',
        'security.sessions.confirmEnd': 'Confirmer la fin de session',
        'security.sessions.empty':
            'Aucune session active gérée par la base de données n’a été trouvée.',
        'security.sessions.logoutAll': 'Déconnecter tous les appareils',
        'security.sessions.confirmLogoutAll':
            'Confirmer la déconnexion de tous les appareils',
        'security.sessions.logoutWarning':
            'Cette opération vous déconnectera également de l’appareil actuel. Votre mot de passe actuel est nécessaire pour continuer.',
        'security.sessions.unavailable':
            'La gestion des sessions est indisponible dans cet environnement, car le pilote de session de base de données Laravel n’est pas utilisé.',
        'security.delete.title': 'Supprimer le compte',
        'security.delete.descriptionAllowed':
            'Supprimez votre compte après avoir confirmé votre mot de passe.',
        'security.delete.descriptionBlocked':
            'Votre compte ne peut pas être supprimé tant qu’il est associé à un espace de travail.',
        'security.delete.warningTitle': 'Avertissement',
        'security.delete.warningDescription':
            'Procédez avec prudence ; cette action est irréversible.',
        'security.delete.action.open': 'Supprimer le compte',
        'security.delete.dialog.title':
            'Voulez-vous vraiment supprimer votre compte ?',
        'security.delete.dialog.description':
            'Après la suppression, les informations et ressources associées à votre compte seront définitivement supprimées. Saisissez votre mot de passe pour confirmer.',
        'security.delete.password': 'Mot de passe',
        'security.delete.passwordPlaceholder': 'Mot de passe',
        'security.delete.cancel': 'Annuler',
        'security.delete.confirm': 'Supprimer le compte',
        'security.delete.blocked.title':
            'La suppression du compte est actuellement indisponible',
        'security.delete.blocked.description':
            'Votre compte est associé à un ou plusieurs espaces de travail. Pour protéger leurs données, transférez la propriété et réglez les adhésions aux espaces avant de demander la suppression du compte.',
        'security.twoFactor.title': 'Authentification à deux facteurs',
        'security.twoFactor.description':
            'Gérer les paramètres de connexion à deux facteurs de votre compte.',
        'security.twoFactor.enabledDescription':
            'Un code sécurisé à usage unique sera demandé lors de la connexion. Obtenez-le dans une application d’authentification compatible TOTP sur votre téléphone.',
        'security.twoFactor.disable':
            'Désactiver l’authentification à deux facteurs',
        'security.twoFactor.enableDescription':
            'Une fois activée, l’authentification à deux facteurs demande un code sécurisé à la connexion. Obtenez-le dans une application compatible TOTP sur votre téléphone.',
        'security.twoFactor.continueSetup': 'Continuer la configuration',
        'security.twoFactor.enable':
            'Activer l’authentification à deux facteurs',
        'security.twoFactor.recovery.title':
            'Codes de récupération à deux facteurs',
        'security.twoFactor.recovery.description':
            'Les codes de récupération vous aident lorsque vous n’avez pas accès à votre appareil de vérification. Conservez-les dans un gestionnaire de mots de passe sécurisé.',
        'security.twoFactor.recovery.hide': 'Masquer',
        'security.twoFactor.recovery.show': 'Afficher',
        'security.twoFactor.recovery.regenerate': 'Régénérer les codes',
        'security.twoFactor.recovery.aria': 'Codes de récupération',
        'security.twoFactor.recovery.loading':
            'Chargement des codes de récupération',
        'security.twoFactor.recovery.warning':
            'Chaque code de récupération ne peut être utilisé qu’une seule fois pour se connecter et est supprimé après utilisation. Utilisez l’option ci-dessus pour en générer de nouveaux.',
        'security.twoFactor.modal.manualEntry':
            'Ou saisir le code manuellement',
        'security.twoFactor.modal.setupKey': 'Clé de configuration',
        'security.twoFactor.modal.copyKey': 'Copier la clé de configuration',
        'security.twoFactor.modal.code': 'Code de vérification à deux facteurs',
        'security.twoFactor.modal.back': 'Retour',
        'security.twoFactor.modal.confirm': 'Vérifier',
        'security.twoFactor.modal.successTitle':
            'Authentification à deux facteurs activée',
        'security.twoFactor.modal.successDescription':
            'L’authentification à deux facteurs est activée. Scannez le code QR ou saisissez la clé de configuration dans votre application d’authentification.',
        'security.twoFactor.modal.close': 'Fermer',
        'security.twoFactor.modal.verifyTitle':
            'Vérifier le code d’authentification',
        'security.twoFactor.modal.verifyDescription':
            'Saisissez le code à six chiffres de votre application d’authentification.',
        'security.twoFactor.modal.next': 'Continuer',
        'security.twoFactor.modal.enableTitle':
            'Activer l’authentification à deux facteurs',
        'security.twoFactor.modal.enableDescription':
            'Pour terminer la configuration, scannez le code QR ou saisissez la clé dans votre application d’authentification.',
        'security.passkeys.title': 'Clés d’accès',
        'security.passkeys.description':
            'Gérer les clés d’accès du compte pour vous connecter sans mot de passe.',
        'security.passkeys.empty.title': 'Aucune clé d’accès enregistrée',
        'security.passkeys.empty.description':
            'Ajoutez une clé d’accès pour vous connecter sans mot de passe.',
        'security.passkeys.action.add': 'Ajouter une clé d’accès',
        'security.passkeys.unsupported':
            'Ce navigateur ne prend pas en charge les clés d’accès.',
        'security.passkeys.name': 'Nom de la clé d’accès',
        'security.passkeys.namePlaceholder':
            'Par exemple : ordinateur portable ou téléphone',
        'security.passkeys.nameHint':
            'Choisissez un nom pour reconnaître cette clé d’accès plus tard.',
        'security.passkeys.action.register': 'Enregistrer la clé d’accès',
        'security.passkeys.action.registering': 'Enregistrement…',
        'security.passkeys.cancel': 'Annuler',
        'security.passkeys.action.delete': 'Supprimer la clé d’accès',
        'security.passkeys.deleteTitle': 'Supprimer la clé d’accès',
        'security.passkeys.deleteDescription':
            'Supprimer la clé d’accès « {name} » ? Vous ne pourrez plus l’utiliser pour vous connecter.',
        'security.passkeys.deleting': 'Suppression…',
        'security.passkeys.added': 'Ajoutée le {date}',
        'security.passkeys.lastUsed': 'Dernière utilisation : {date}',
        'common.error.title': 'Une erreur s’est produite.',
        'avatar.page.title': 'Choisir un avatar',
        'avatar.heading.description':
            'Débloquez les personnages Visi en progressant dans Lenya Club.',
        'avatar.preview.aria': 'Aperçu de l’avatar sélectionné',
        'avatar.selected': 'Votre personnage sélectionné',
        'avatar.description':
            'Les expressions, mouvements naturels et réactions textuelles sont actifs pour chaque personnage débloqué.',
        'avatar.xp': 'Votre expérience : {xp} XP',
        'avatar.livePreview': 'Aperçu animé de l’avatar assistant',
        'avatar.gallery.title': 'Personnages Visi',
        'avatar.gallery.description':
            'Terminez des missions et des activités pédagogiques pour débloquer d’autres personnages.',
        'avatar.gallery.unlockedCount': '{unlocked} sur {total} débloqués',
        'avatar.requirement.locked': 'Nécessite {xp} XP',
        'avatar.requirement.base': 'Personnage de départ',
        'avatar.requirement.unlocked': 'Débloqué à {xp} XP',
        'avatar.save.pending': 'Enregistrement…',
        'avatar.save.action': 'Enregistrer l’avatar',
        'avatar.save.error': 'Impossible d’enregistrer votre avatar.',
        'avatar.save.unsaved':
            'Votre nouveau choix n’est pas encore enregistré.',
        'avatar.save.saved': 'Votre avatar actuel est enregistré.',
        'avatar.figure.keeper.name': 'Gardien',
        'avatar.figure.keeper.description':
            'Une forme calme avec une petite tête et un corps large.',
        'avatar.figure.visitor.name': 'Compagnon',
        'avatar.figure.visitor.description':
            'Un visage doux et équilibré pour la conversation.',
        'avatar.figure.sprout.name': 'Pousse',
        'avatar.figure.sprout.description':
            'Un personnage amical au visage plus expressif.',
        'avatar.figure.sentinel.name': 'Sentinelle',
        'avatar.figure.sentinel.description':
            'Une structure géométrique et solide.',
        'avatar.figure.lantern.name': 'Lanterne',
        'avatar.figure.lantern.description':
            'Un visage compact à la forme colonnaire.',
        'avatar.figure.flame.name': 'Flamme',
        'avatar.figure.flame.description':
            'Le personnage Flamme familier à la forme dynamique.',
        'avatar.figure.warden.name': 'Protecteur',
        'avatar.figure.warden.description':
            'Une forme en dôme à la présence affirmée.',
        'announcements.page.title': 'Annonces',
        'announcements.page.eyebrow': 'LENYA • UPDATES',
        'announcements.page.heading': 'Centre de notifications',
        'announcements.page.description':
            'Les actualités et annonces officielles de Lenya au même endroit.',
        'announcements.page.unreadCount': '{count} non lues',
        'announcements.page.totalCount': '{count} annonces',
        'announcements.page.action.markAllRead': 'Tout marquer comme lu',
        'announcements.page.setup.title':
            'Le centre de notifications n’est pas encore configuré',
        'announcements.page.setup.description':
            'Les tables nécessaires n’ont pas encore été créées dans cet environnement. Exécutez la commande suivante depuis la racine du projet pour activer cette section :',
        'announcements.page.status.new': 'Nouveau',
        'announcements.page.status.read': 'Lu',
        'announcements.page.action.markRead': 'Marquer comme lu',
        'announcements.page.bulk.selected': '{count} sélectionné(s)',
        'announcements.page.bulk.available':
            '{count} annonce(s) non lue(s) éligible(s) sur cette page',
        'announcements.page.bulk.clear': 'Effacer la sélection',
        'announcements.page.bulk.toolbar': 'Actions groupées des annonces',
        'announcements.page.bulk.selectAll':
            'Sélectionner les annonces non lues éligibles',
        'announcements.page.bulk.archiveSelected': 'Archiver la sélection',
        'announcements.page.bulk.archiveConfirmTitle':
            'Confirmer l’archivage groupé',
        'announcements.page.bulk.archiveConfirmDescription':
            'Les annonces sélectionnées seront déplacées dans vos archives. Les annonces de sécurité obligatoires ne peuvent pas être sélectionnées ou modifiées par cette action.',
        'announcements.page.bulk.archiveConfirmAction':
            'Déplacer vers les archives',
        'announcements.page.bulk.archiveWarning':
            'L’archivage est réversible ; le contenu n’est pas supprimé et les annonces de sécurité restent intactes.',
        'announcements.page.bulk.archived': 'Archivées : {count}',
        'announcements.page.bulk.markSelectedRead':
            'Marquer la sélection comme lue',
        'announcements.page.bulk.selectItem':
            'Sélectionner l’annonce : {title}',
        'announcements.page.bulk.confirmTitle':
            'Confirmer le marquage groupé comme lu',
        'announcements.page.bulk.confirmDescription':
            'Les annonces sélectionnées seront marquées comme lues. Seules celles attribuées à votre compte peuvent être modifiées.',
        'announcements.page.bulk.confirmAction': 'Marquer comme lu',
        'announcements.page.bulk.cancel': 'Retour',
        'announcements.page.bulk.warning':
            'Cette action modifie uniquement le statut de lecture ; le contenu des annonces ne sera pas supprimé.',
        'announcements.page.bulk.resultTitle': 'Résultat des actions groupées',
        'announcements.page.bulk.requested': '{count} élément(s) vérifié(s)',
        'announcements.page.bulk.updated': 'Marquées comme lues : {count}',
        'announcements.page.bulk.unchanged': 'Inchangées : {count}',
        'announcements.page.bulk.failed': 'Échecs : {count}',
        'announcements.page.empty.title': 'Votre boîte de réception est vide',
        'announcements.page.empty.description':
            'Les annonces qui vous seront envoyées apparaîtront ici.',
        'announcements.page.search.label': 'Rechercher des annonces',
        'announcements.page.search.placeholder':
            'Rechercher dans le titre ou le message',
        'announcements.page.search.submit': 'Rechercher',
        'announcements.page.category.label': 'Catégorie d’annonce',
        'announcements.page.category.all': 'Toutes les catégories',
        'announcements.page.view.aria': 'Filtrer les annonces',
        'announcements.page.view.all': 'Toutes',
        'announcements.page.view.unread': 'Non lues',
        'announcements.page.view.archived': 'Archivées',
        'announcements.page.action.archive': 'Archiver',
        'announcements.page.action.restore': 'Restaurer',
        'announcements.page.archive.success':
            'L’annonce a été déplacée dans vos archives.',
        'announcements.page.archive.error':
            'Impossible d’archiver cette annonce. Réessayez.',
        'announcements.page.restore.success':
            'L’annonce a été restaurée dans votre boîte de réception.',
        'announcements.page.restore.error':
            'Impossible de restaurer cette annonce. Réessayez.',
        'announcements.page.empty.search.title':
            'Aucune annonce correspondante',
        'announcements.page.empty.search.description':
            'Modifiez votre recherche et réessayez.',
        'announcements.page.empty.archive.title': 'Vos archives sont vides',
        'announcements.page.empty.archive.description':
            'Les annonces archivées apparaîtront ici.',
        'announcements.page.pagination.aria': 'Pagination des annonces',
        'announcements.page.pagination.previous': 'Précédent',
        'announcements.page.pagination.next': 'Suivant',
        'personalFinance.navigation.overview': 'Vue d’ensemble',
        'personalFinance.navigation.accounts': 'Comptes et actifs',
        'personalFinance.navigation.transactions': 'Transactions',
        'personalFinance.navigation.budgets': 'Budgets',
        'personalFinance.navigation.goals': 'Objectifs d’épargne',
        'personalFinance.navigation.recurring': 'Récurrences',
        'personalFinance.navigation.calendar': 'Calendrier financier',
        'personalFinance.navigation.reports': 'Rapports',
        'personalFinance.transactions.title': 'Transactions',
        'personalFinance.transactions.subtitle':
            'Registre des revenus, dépenses et transferts de l’espace personnel « {workspace} ».',
        'personalFinance.transactions.actions.create':
            'Enregistrer une transaction',
        'personalFinance.transactions.actions.addCategory':
            'Ajouter une catégorie',
        'personalFinance.transactions.actions.cancel': 'Annuler',
        'personalFinance.transactions.category.title': 'Ajouter une catégorie',
        'personalFinance.transactions.category.description':
            'Choisissez le type, le nom, l’icône et la couleur. La catégorie sera ajoutée et sélectionnée après l’enregistrement.',
        'personalFinance.transactions.category.type': 'Type de catégorie',
        'personalFinance.transactions.category.typePlaceholder':
            'Choisir un type de catégorie',
        'personalFinance.transactions.category.typeMenu':
            'Choisir le type de catégorie',
        'personalFinance.transactions.category.expenseDescription':
            'Achats, factures et autres dépenses',
        'personalFinance.transactions.category.incomeDescription':
            'Salaires, ventes et autres revenus',
        'personalFinance.transactions.category.name': 'Nom de la catégorie',
        'personalFinance.transactions.category.namePlaceholder':
            'Par exemple, alimentation ou salaire',
        'personalFinance.transactions.category.iconLabel': 'Icône de catégorie',
        'personalFinance.transactions.category.iconSelect': 'Choisir une icône',
        'personalFinance.transactions.category.iconOption':
            'Choisir l’icône {name}',
        'personalFinance.transactions.category.colorLabel':
            'Couleur de catégorie',
        'personalFinance.transactions.category.colorSelect':
            'Choisir une couleur',
        'personalFinance.transactions.category.colorOption':
            'Choisir la couleur {color}',
        'personalFinance.transactions.category.saving': 'Enregistrement…',
        'personalFinance.transactions.category.create':
            'Créer et ajouter la catégorie',
        'personalFinance.transactions.category.toast.notFound':
            'La catégorie a été enregistrée, mais reste introuvable dans la liste. Actualisez la page.',
        'personalFinance.transactions.category.toast.created':
            'La catégorie « {name} » a été créée.',
        'personalFinance.transactions.category.toast.createdDescription':
            'Merci de prendre soin de votre organisation financière.',
        'personalFinance.transactions.category.toast.refreshFailed':
            'La catégorie a été enregistrée, mais la liste n’a pas pu être actualisée. Rechargez la page.',
        'personalFinance.transactions.category.toast.saveFailed':
            'La catégorie n’a pas pu être enregistrée.',
        'personalFinance.transactions.form.title':
            'Enregistrer une nouvelle transaction',
        'personalFinance.transactions.form.description':
            'La transaction est inscrite dans le grand livre en partie double. Elle ne peut ensuite être ni modifiée ni supprimée ; les corrections se font par contrepassation.',
        'personalFinance.transactions.form.type': 'Type de transaction',
        'personalFinance.transactions.form.typePlaceholder':
            'Choisir un type de transaction',
        'personalFinance.transactions.form.typeMenu':
            'Type de mouvement financier',
        'personalFinance.transactions.form.expenseDescription':
            'Enregistrer les paiements et dépenses',
        'personalFinance.transactions.form.incomeDescription':
            'Enregistrer les recettes et entrées de fonds',
        'personalFinance.transactions.form.transferLabel':
            'Transfert entre comptes',
        'personalFinance.transactions.form.transferDescription':
            'Déplacer des fonds sans enregistrer de revenu ni de dépense',
        'personalFinance.transactions.form.amount': 'Montant',
        'personalFinance.transactions.form.sourceAccount': 'Compte source',
        'personalFinance.transactions.form.sourceAccountPlaceholder':
            'Choisir un compte source',
        'personalFinance.transactions.form.sourceAccountMenu': 'Vos comptes',
        'personalFinance.transactions.form.sourceAccountEmpty':
            'Créez d’abord un compte actif.',
        'personalFinance.transactions.form.sourceAccountHint':
            'Compte actif · devise {currency}',
        'personalFinance.transactions.form.destinationAccount':
            'Compte destinataire',
        'personalFinance.transactions.form.destinationAccountPlaceholder':
            'Choisir un compte destinataire',
        'personalFinance.transactions.form.destinationAccountMenu':
            'Comptes dans la même devise',
        'personalFinance.transactions.form.destinationAccountEmpty':
            'Aucun compte dans la même devise n’est disponible.',
        'personalFinance.transactions.form.destinationAccountHint':
            'Compte destinataire · devise {currency}',
        'personalFinance.transactions.form.categoryAria': 'Catégorie',
        'personalFinance.transactions.form.categoryRequired':
            'Choisissez une catégorie pour enregistrer un revenu ou une dépense.',
        'personalFinance.transactions.form.currency': 'Devise',
        'personalFinance.transactions.form.currencyPlaceholder':
            'Définie automatiquement selon le compte choisi',
        'personalFinance.transactions.form.dateTime': 'Date et heure',
        'personalFinance.transactions.form.descriptionLabel':
            'Description (facultative)',
        'personalFinance.transactions.form.descriptionPlaceholder':
            'Brève description de la transaction',
        'personalFinance.transactions.form.saving': 'Enregistrement…',
        'personalFinance.transactions.form.submit':
            'Inscrire dans le registre financier',
        'personalFinance.transactions.form.accountRequired':
            'Créez d’abord un compte actif.',
        'personalFinance.transactions.ledger.title':
            'Registre des transactions',
        'personalFinance.transactions.ledger.description':
            '{count} écritures financières dans l’espace personnel',
        'personalFinance.transactions.ledger.searchPlaceholder':
            'Rechercher des descriptions, comptes ou catégories…',
        'personalFinance.transactions.ledger.searchAria':
            'Rechercher des transactions',
        'personalFinance.transactions.ledger.typeFilterAria':
            'Filtrer par type de transaction',
        'personalFinance.transactions.ledger.typeFilterPlaceholder':
            'Tous les types',
        'personalFinance.transactions.ledger.typeFilterMenu':
            'Afficher les transactions',
        'personalFinance.transactions.ledger.all': 'Tous',
        'personalFinance.transactions.ledger.allDescription':
            'Afficher toutes les transactions',
        'personalFinance.transactions.ledger.incomeDescription':
            'Recettes et entrées de fonds',
        'personalFinance.transactions.ledger.expenseDescription':
            'Paiements et dépenses',
        'personalFinance.transactions.ledger.transferDescription':
            'Transferts entre comptes',
        'personalFinance.transactions.ledger.reversalDescription':
            'Transactions contrepassées',
        'personalFinance.transactions.ledger.apply': 'Appliquer les filtres',
        'personalFinance.transactions.ledger.clear': 'Effacer les filtres',
        'personalFinance.transactions.entry.reversed': 'Contrepassée',
        'personalFinance.transactions.entry.reversalOf':
            'Contrepassation de l’écriture #{id}',
        'personalFinance.transactions.entry.noDescription': 'Sans description',
        'personalFinance.transactions.reverse.reasonPlaceholder':
            'Motif de contrepassation (facultatif)',
        'personalFinance.transactions.reverse.confirm':
            'Confirmer la contrepassation',
        'personalFinance.transactions.reverse.action':
            'Contrepasser la transaction',
        'personalFinance.transactions.empty.title':
            'Aucune transaction à afficher.',
        'personalFinance.transactions.empty.description':
            'Enregistrez votre premier revenu, dépense ou transfert pour commencer votre registre personnel.',
        'personalFinance.transactions.pagination':
            'Pagination des transactions',
        'personalFinance.shell.titleSuffix': 'Finances personnelles Lenya',
        'personalFinance.shell.brandSubtitle': 'Finances personnelles',
        'personalFinance.shell.navigationLabel':
            'Navigation des finances personnelles',
        'personalFinance.shell.connectedTitle': 'Connecté au grand livre',
        'personalFinance.shell.demoTitle': 'Environnement de démonstration',
        'personalFinance.shell.connectedDescription':
            'Cette section lit les données du grand livre de votre espace personnel. Les montants sont affichés séparément pour chaque devise.',
        'personalFinance.shell.demoDescription':
            'Les nombres et événements de cette section sont des exemples et ne représentent pas une situation financière réelle.',
        'personalFinance.shell.statusConnected': 'Connecté au grand livre',
        'personalFinance.shell.statusDemo': 'Démonstration',
        'personalFinance.shell.demoNotice':
            'Toutes les données et tous les montants de cet environnement sont fictifs. Aucune transaction, aucun paiement, transfert ou changement n’est enregistré.',
        'personalFinance.shell.footerLive':
            'Cette page lit les données du grand livre et des comptes de votre espace personnel.',
        'personalFinance.shell.footerDemo':
            'Démo Personal Finance · Devise illustrative · Connexion au noyau financier non activée',
        'personalFinance.shell.tableEmpty': 'Aucun élément à afficher.',
        'personalFinance.shell.progressDefault': 'Progression',
        'personalFinance.shell.cashflowIncome': 'Revenus d’exemple',
        'personalFinance.shell.cashflowExpense': 'Dépenses d’exemple',
        'personalFinance.shell.cashflowAria':
            'Graphique d’exemple des revenus et dépenses sur douze périodes',
        'personalFinance.shell.cashflowStart': 'Début de période',
        'personalFinance.shell.cashflowMiddle': 'Milieu de période',
        'personalFinance.shell.cashflowEnd': 'Fin de période',
        'personalFinance.shell.disabledAction':
            'Disponible après connexion du noyau financier.',
        'personalFinance.overview.title': 'Vue financière',
        'personalFinance.overview.subtitle':
            'Vue financière de l’espace personnel « {workspace} », incluant les revenus et dépenses de toutes les entreprises que vous possédez',
        'personalFinance.overview.income':
            'Revenus du mois en cours · {currency}',
        'personalFinance.overview.expense':
            'Dépenses du mois en cours · {currency}',
        'personalFinance.overview.net': 'Flux net · {currency}',
        'personalFinance.overview.period': '{from} au {to}',
        'personalFinance.overview.refundHint':
            'Après déduction des annulations enregistrées',
        'personalFinance.overview.netHint': 'Revenus moins dépenses',
        'personalFinance.overview.emptyMonth':
            'Aucune transaction financière n’a encore été enregistrée ce mois-ci.',
        'personalFinance.overview.workspacesAria':
            'Espaces inclus dans la vue financière',
        'personalFinance.overview.workspacesHeading':
            'Espaces inclus dans ce rapport :',
        'personalFinance.overview.workspacePersonal': 'Personnel',
        'personalFinance.overview.workspaceBusiness': 'Entreprise',
        'personalFinance.overview.accountsTitle': 'Comptes financiers unifiés',
        'personalFinance.overview.accountsDescription':
            'Chaque compte bancaire partagé est affiché une seule fois. Les soldes sont calculés sur l’ensemble de vos entreprises et les devises ne sont pas additionnées.',
        'personalFinance.overview.accountType.cash': 'Espèces',
        'personalFinance.overview.accountType.bank': 'Banque',
        'personalFinance.overview.accountType.wallet': 'Portefeuille',
        'personalFinance.overview.accountType.other': 'Autre',
        'personalFinance.overview.accountShared': 'Partagé entre les espaces',
        'personalFinance.overview.accountInactive': 'Inactif',
        'personalFinance.overview.accountSourceWorkspaces':
            'Espaces connectés : {workspaces}',
        'personalFinance.overview.accountsEmpty':
            'Aucun compte financier n’a encore été créé.',
        'personalFinance.overview.budgetsTitle': 'Budgets actifs',
        'personalFinance.overview.budgetsDescription':
            'L’utilisation réelle est calculée à partir des transactions du grand livre dans la période de chaque budget.',
        'personalFinance.overview.budgetPeriod': '{from} au {to}',
        'personalFinance.overview.budgetsEmpty':
            'Aucun budget actif à afficher.',
        'personalFinance.overview.transactionsTitle': 'Transactions récentes',
        'personalFinance.overview.transactionsDescription':
            'Derniers revenus et dépenses enregistrés dans votre espace personnel et les entreprises que vous possédez',
        'personalFinance.overview.transactionsEmpty':
            'Aucune transaction n’a encore été enregistrée.',
        'personalFinance.overview.transactionType.income': 'Revenu',
        'personalFinance.overview.transactionType.expense': 'Dépense',
        'personalFinance.overview.transactionType.transfer': 'Transfert',
        'personalFinance.overview.transactionType.reversal': 'Annulation',
        'personalFinance.overview.transactionWorkspacePersonal':
            'Espace personnel',
        'personalFinance.overview.transactionCategoryUncategorized':
            'Non catégorisé',
        'personalFinance.accounts.title': 'Comptes et actifs',
        'personalFinance.accounts.subtitle':
            'Vos comptes principaux dans l’espace personnel « {workspace} » ; les soldes incluent les comptes liés aux entreprises que vous possédez.',
        'personalFinance.accounts.action.create': 'Ajouter un compte',
        'personalFinance.accounts.metric.total': 'Nombre total de comptes',
        'personalFinance.accounts.metric.totalHint': 'Comptes enregistrés',
        'personalFinance.accounts.metric.active': 'Comptes actifs',
        'personalFinance.accounts.metric.activeHint':
            'Disponibles pour les transactions',
        'personalFinance.accounts.metric.currencies': 'Devises',
        'personalFinance.accounts.metric.currenciesHint':
            'Les soldes ne sont pas additionnés',
        'personalFinance.accounts.status.confirmDeactivate':
            'Désactiver le compte « {name} » ?',
        'personalFinance.accounts.status.confirmActivate':
            'Réactiver le compte « {name} » ?',
        'personalFinance.accounts.status.pending':
            'Modification du statut du compte…',
        'personalFinance.accounts.status.deactivated': 'Compte désactivé.',
        'personalFinance.accounts.status.activated': 'Compte réactivé.',
        'personalFinance.accounts.status.error':
            'Impossible de modifier le statut du compte. Vérifiez son statut et vos droits.',
        'personalFinance.accounts.form.editTitle': 'Modifier le compte',
        'personalFinance.accounts.form.createTitle': 'Ajouter un compte',
        'personalFinance.accounts.form.description':
            'La devise doit être un code ISO 4217 à trois lettres, par exemple EUR ou USD.',
        'personalFinance.accounts.field.name': 'Nom du compte',
        'personalFinance.accounts.field.type': 'Type de compte',
        'personalFinance.accounts.field.currency': 'Devise',
        'personalFinance.accounts.field.institution':
            'Nom de l’établissement (facultatif)',
        'personalFinance.accounts.field.reference':
            'Référence affichée (facultatif)',
        'personalFinance.accounts.field.typeAria': 'Type de compte',
        'personalFinance.accounts.field.typePlaceholder':
            'Choisir un type de compte',
        'personalFinance.accounts.field.typeMenu':
            'Sélectionnez un type de compte',
        'personalFinance.accounts.option.bankDescription': 'Compte bancaire',
        'personalFinance.accounts.option.cashDescription':
            'Espèces disponibles',
        'personalFinance.accounts.option.walletDescription':
            'Portefeuille numérique ou interne',
        'personalFinance.accounts.option.otherDescription':
            'Autres types de comptes financiers',
        'personalFinance.accounts.form.saving': 'Enregistrement…',
        'personalFinance.accounts.form.save': 'Enregistrer le compte',
        'personalFinance.accounts.form.cancel': 'Annuler',
        'personalFinance.accounts.form.lockedHelp':
            'Ce compte possède un historique comptable. Son type et sa devise sont verrouillés pour préserver l’intégrité des écritures. Le nom et les informations d’affichage restent modifiables.',
        'personalFinance.accounts.list.title': 'Liste des comptes',
        'personalFinance.accounts.list.description':
            'Rechercher et filtrer les comptes reliés au grand livre',
        'personalFinance.accounts.search.placeholder':
            'Rechercher un nom, une devise ou une référence…',
        'personalFinance.accounts.search.aria': 'Rechercher des comptes',
        'personalFinance.accounts.filter.all': 'Tous',
        'personalFinance.accounts.status.active': 'Actif',
        'personalFinance.accounts.status.inactive': 'Inactif',
        'personalFinance.accounts.institution.unknown':
            'Aucun établissement renseigné',
        'personalFinance.accounts.sharedWorkspaces':
            'Dans vos entreprises : {workspaces}',
        'personalFinance.accounts.action.edit': 'Modifier',
        'personalFinance.accounts.action.deactivate': 'Désactiver',
        'personalFinance.accounts.action.activate': 'Activer',
        'personalFinance.accounts.state.saving': 'Enregistrement…',
        'personalFinance.accounts.empty':
            'Aucun compte ne correspond à ce filtre.',
        'personalFinance.budgets.title': 'Budgets',
        'personalFinance.budgets.subtitle':
            'Budgets de l’espace personnel « {workspace} », avec une consommation calculée depuis le grand livre.',
        'personalFinance.budgets.action.create': 'Nouveau budget',
        'personalFinance.budgets.metric.total': 'Nombre total de budgets',
        'personalFinance.budgets.metric.totalHint': 'Budgets enregistrés',
        'personalFinance.budgets.metric.active': 'Budgets actifs',
        'personalFinance.budgets.metric.activeHint': 'En cours de suivi',
        'personalFinance.budgets.metric.exceeded': 'Budget dépassé',
        'personalFinance.budgets.metric.exceededHint': 'À vérifier',
        'personalFinance.budgets.status.confirmArchive':
            'Archiver le budget « {name} » ? Les données d’utilisation et l’historique seront conservés.',
        'personalFinance.budgets.status.confirmReactivate':
            'Réactiver le budget « {name} » ?',
        'personalFinance.budgets.status.pending':
            'Modification du statut du budget…',
        'personalFinance.budgets.status.archived': 'Budget archivé.',
        'personalFinance.budgets.status.reactivated': 'Budget réactivé.',
        'personalFinance.budgets.status.error':
            'Impossible de modifier le statut du budget. Vérifiez son état et vos droits.',
        'personalFinance.budgets.form.createTitle': 'Créer un budget',
        'personalFinance.budgets.form.description':
            'La consommation est calculée à partir des dépenses de la catégorie et de la période sélectionnées. Les devises différentes ne sont pas additionnées.',
        'personalFinance.budgets.form.noExpenseCategories':
            'Vous n’avez pas encore de catégorie de dépense active. Accédez d’abord à',
        'personalFinance.budgets.form.noExpenseCategoriesLink':
            'la page des transactions',
        'personalFinance.budgets.form.noExpenseCategoriesHint':
            'et créez une catégorie de dépense.',
        'personalFinance.budgets.field.name': 'Nom du budget',
        'personalFinance.budgets.field.namePlaceholder':
            'Par exemple, dépenses du foyer',
        'personalFinance.budgets.field.target': 'Plafond du budget',
        'personalFinance.budgets.field.currency': 'Devise',
        'personalFinance.budgets.field.startDate': 'Début de période',
        'personalFinance.budgets.field.endDate': 'Fin de période',
        'personalFinance.budgets.form.saving': 'Enregistrement…',
        'personalFinance.budgets.form.save': 'Enregistrer le budget',
        'personalFinance.budgets.form.cancel': 'Annuler',
        'personalFinance.budgets.list.title': 'Budgets personnels',
        'personalFinance.budgets.list.description':
            '{count} budgets enregistrés · montants séparés par devise',
        'personalFinance.budgets.status.active': 'Actif',
        'personalFinance.budgets.status.inactive': 'Archivé',
        'personalFinance.budgets.period': 'Du {from} au {to}',
        'personalFinance.budgets.usage.active': 'Utilisation du budget',
        'personalFinance.budgets.usage.archived':
            'Dernière utilisation enregistrée',
        'personalFinance.budgets.usage.progress':
            'Utilisation du budget {name}',
        'personalFinance.goals.progress': 'Progression de l’objectif {name}',
        'personalFinance.reports.expenseShare':
            'Part des dépenses de {name} {currency}',
        'personalFinance.budgets.amount.actual': 'Consommation réelle',
        'personalFinance.budgets.amount.target': 'Plafond défini',
        'personalFinance.budgets.amount.exceeded': 'Dépassement',
        'personalFinance.budgets.amount.remaining': 'Restant',
        'personalFinance.budgets.action.saving': 'Enregistrement…',
        'personalFinance.budgets.action.archive': 'Archiver le budget',
        'personalFinance.budgets.action.reactivate': 'Réactiver',
        'personalFinance.budgets.empty.title':
            'Aucun budget n’a encore été créé.',
        'personalFinance.budgets.empty.description':
            'Pour commencer, choisissez une catégorie de dépense et définissez son plafond.',
        'personalFinance.budgets.empty.action': 'Créer mon premier budget',
        'personalFinance.goals.title': 'Objectifs d’épargne',
        'personalFinance.goals.subtitle':
            'La progression est calculée à partir des soldes réels des comptes sélectionnés dans le registre « {workspace} ».',
        'personalFinance.goals.action.new': 'Nouvel objectif',
        'personalFinance.goals.metric.active': 'Objectifs actifs',
        'personalFinance.goals.metric.activeHint': 'Comptes associés',
        'personalFinance.goals.metric.completed': 'Objectifs atteints',
        'personalFinance.goals.metric.completedHint':
            'Selon le solde du compte',
        'personalFinance.goals.metric.accounts': 'Comptes disponibles',
        'personalFinance.goals.metric.accountsHint':
            'Comptes actifs sans objectif',
        'personalFinance.goals.status.archiveConfirm':
            'Archiver « {name} » ? Le solde du compte et ses transactions ne seront pas modifiés.',
        'personalFinance.goals.status.activateConfirm':
            'Réactiver « {name} » ?',
        'personalFinance.goals.status.updating': 'Mise à jour de l’objectif…',
        'personalFinance.goals.status.archived': 'Objectif archivé.',
        'personalFinance.goals.status.reactivated': 'Objectif réactivé.',
        'personalFinance.goals.status.error':
            'Impossible de modifier l’objectif. Vérifiez son statut et vos autorisations.',
        'personalFinance.goals.form.title': 'Créer un objectif d’épargne',
        'personalFinance.goals.form.description':
            'Chaque objectif est lié à un compte dédié. Les dépôts et retraits enregistrés sur ce compte actualisent sa progression.',
        'personalFinance.goals.form.noAccounts':
            'Aucun compte actif non associé n’est disponible. Consultez d’abord',
        'personalFinance.goals.form.accountsPage': 'la page des comptes',
        'personalFinance.goals.form.noAccountsHint':
            'pour créer un compte d’épargne ou en libérer un.',
        'personalFinance.goals.field.name': 'Nom de l’objectif',
        'personalFinance.goals.field.namePlaceholder': 'Ex. : fonds d’urgence',
        'personalFinance.goals.field.account': 'Compte d’épargne',
        'personalFinance.goals.field.accountPlaceholder':
            'Sélectionner un compte d’épargne',
        'personalFinance.goals.field.accountMenu':
            'Choisissez le compte destiné à l’épargne',
        'personalFinance.goals.field.accountDescription':
            'Compte d’épargne · {currency}',
        'personalFinance.goals.field.targetAmount': 'Montant cible',
        'personalFinance.goals.field.targetDate': 'Date cible (facultatif)',
        'personalFinance.goals.form.saving': 'Enregistrement…',
        'personalFinance.goals.form.save': 'Enregistrer l’objectif',
        'personalFinance.goals.form.cancel': 'Annuler',
        'personalFinance.goals.list.title': 'Objectifs d’épargne',
        'personalFinance.goals.list.description':
            '{count} objectifs enregistrés · les soldes proviennent directement du registre',
        'personalFinance.goals.status.completed': 'Terminé',
        'personalFinance.goals.status.active': 'Actif',
        'personalFinance.goals.status.archivedLabel': 'Archivé',
        'personalFinance.goals.card.dueDate': 'Échéance',
        'personalFinance.goals.card.balance': 'Solde du compte',
        'personalFinance.goals.card.target': 'Montant cible',
        'personalFinance.goals.card.percentComplete': '{value} % terminé',
        'personalFinance.goals.card.achieved': 'Objectif atteint',
        'personalFinance.goals.card.remaining': 'Restant : {amount}',
        'personalFinance.goals.card.archive': 'Archiver l’objectif',
        'personalFinance.goals.card.activate': 'Réactiver',
        'personalFinance.goals.empty.title':
            'Aucun objectif d’épargne pour le moment.',
        'personalFinance.goals.empty.description':
            'Associez un compte à un objectif. Son solde actuel et ses prochaines opérations détermineront la progression.',
        'personalFinance.goals.empty.action': 'Créer votre premier objectif',
        'personalFinance.reports.title': 'Rapports et analyses',
        'personalFinance.reports.subtitle':
            'Consultez les revenus, dépenses et leur répartition à partir du registre réel.',
        'personalFinance.reports.error.invalidRange':
            'La période n’est pas valide. Vérifiez les dates de début et de fin.',
        'personalFinance.reports.error.load':
            'Impossible de charger le rapport. Réessayez.',
        'personalFinance.reports.action.export': 'Exporter en CSV',
        'personalFinance.reports.filter.from': 'Du',
        'personalFinance.reports.filter.to': 'Au',
        'personalFinance.reports.filter.apply': 'Appliquer la période',
        'personalFinance.reports.summary.currency': 'Rapport en {currency}',
        'personalFinance.reports.summary.income': 'Revenus totaux',
        'personalFinance.reports.summary.expense': 'Dépenses totales',
        'personalFinance.reports.summary.net': 'Flux net de trésorerie',
        'personalFinance.reports.summary.afterReversals':
            'Après ajustements et contrepassations',
        'personalFinance.reports.summary.netHint': 'Revenus moins dépenses',
        'personalFinance.reports.summary.empty':
            'Aucune opération de revenu ou de dépense sur cette période.',
        'personalFinance.reports.trend.title': 'Tendance mensuelle',
        'personalFinance.reports.trend.description':
            'Comparez les entrées et sorties mensuelles pour chaque devise.',
        'personalFinance.reports.trend.income': 'Revenus',
        'personalFinance.reports.trend.expense': 'Dépenses',
        'personalFinance.reports.trend.empty':
            'Aucune donnée mensuelle pour cette période.',
        'personalFinance.reports.chart.incomeAria':
            'Revenus {month} : {amount}',
        'personalFinance.reports.chart.incomeTitle': 'Revenus : {amount}',
        'personalFinance.reports.chart.expenseAria':
            'Dépenses {month} : {amount}',
        'personalFinance.reports.chart.expenseTitle': 'Dépenses : {amount}',
        'personalFinance.reports.categories.title': 'Répartition des dépenses',
        'personalFinance.reports.categories.description':
            'La part de chaque catégorie est calculée uniquement parmi les dépenses de la même devise.',
        'personalFinance.reports.categories.empty':
            'Aucune catégorie de dépense sur cette période.',
        'personalFinance.reports.categories.percentShare':
            '{value} % des dépenses de cette devise',
        'personalFinance.reports.month.01': 'Farvardin',
        'personalFinance.reports.month.02': 'Ordibehesht',
        'personalFinance.reports.month.03': 'Khordad',
        'personalFinance.reports.month.04': 'Tir',
        'personalFinance.reports.month.05': 'Mordad',
        'personalFinance.reports.month.06': 'Shahrivar',
        'personalFinance.reports.month.07': 'Mehr',
        'personalFinance.reports.month.08': 'Aban',
        'personalFinance.reports.month.09': 'Azar',
        'personalFinance.reports.month.10': 'Dey',
        'personalFinance.reports.month.11': 'Bahman',
        'personalFinance.reports.month.12': 'Esfand',
        'moneyInput.placeholder': 'Exemple : 1 000 000',
        'moneyInput.currency.rial': 'Rial iranien',
        'moneyInput.currency.amount': 'Montant',
        'moneyInput.helper':
            'Les séparateurs de milliers sont ajoutés automatiquement',
        'moneyInput.suffix': 'Montant',
        'moneyInput.toman.title': 'Équivalent en tomans',
        'moneyInput.toman.unit': 'tomans',
        'moneyInput.toman.rialEmpty':
            'Saisissez un montant en rials pour voir son équivalent en tomans.',
        'moneyInput.toman.onlyRial':
            'L’équivalent en tomans est disponible uniquement pour les montants en rials.',
        'moneyInput.toman.noCurrency':
            'Choisissez une devise pour déterminer si un équivalent est disponible.',
        'moneyInput.error.invalid': 'Saisissez un montant valide.',
        'moneyInput.error.minimum':
            'Le montant doit être au moins égal à {amount}.',
        'moneyInput.error.maximum': 'Le montant ne peut pas dépasser {amount}.',
        'personalFinance.calendar.title': 'Calendrier financier',
        'personalFinance.calendar.subtitle':
            'Événements financiers réels de l’espace personnel « {workspace} »',
        'personalFinance.calendar.month.title': 'Calendrier mensuel',
        'personalFinance.calendar.month.description':
            'Calendrier des transactions, échéances des objectifs d’épargne et dates de début ou de fin des budgets actifs.',
        'personalFinance.calendar.previousMonth': 'Mois précédent',
        'personalFinance.calendar.nextMonth': 'Mois suivant',
        'personalFinance.calendar.dayEventCount': '{count} événements',
        'personalFinance.calendar.eventsFor': 'Événements du {date}',
        'personalFinance.calendar.eventsDescription':
            'Les événements proviennent du registre, des objectifs d’épargne et des budgets actifs.',
        'personalFinance.calendar.eventType.transaction':
            'Transaction enregistrée',
        'personalFinance.calendar.eventType.goal':
            'Échéance d’objectif d’épargne',
        'personalFinance.calendar.eventType.budget': 'Période budgétaire',
        'personalFinance.calendar.event.transaction.income': 'Revenu reçu',
        'personalFinance.calendar.event.transaction.expense':
            'Dépense enregistrée',
        'personalFinance.calendar.event.transaction.transfer':
            'Transfert de fonds',
        'personalFinance.calendar.event.transaction.reversal':
            'Contrepassation',
        'personalFinance.calendar.event.transaction.default':
            'Opération financière',
        'personalFinance.calendar.event.goalDeadline':
            'Échéance de l’objectif : {name}',
        'personalFinance.calendar.event.budgetStart':
            'Début du budget : {name}',
        'personalFinance.calendar.event.budgetEnd': 'Fin du budget : {name}',
        'personalFinance.calendar.empty.title':
            'Aucun événement prévu ce jour-là',
        'personalFinance.calendar.empty.description':
            'Parcourez le mois en naviguant entre les mois du calendrier.',
        'bulkAction.preview.selectedCount': 'Éléments sélectionnés',
        'bulkAction.selection.limitReached':
            'La limite de sélection de {count} éléments est atteinte. Effacez la sélection pour continuer.',
        'bulkAction.preview.moreItems': 'et {count} autres',
        'bulkAction.preview.processing': 'Traitement en cours…',
        'projects.bulk.selection': '{count} projets sélectionnés',
        'projects.bulk.total': '{count} projets sur cette page',
        'projects.bulk.clear': 'Effacer la sélection',
        'projects.bulk.aria': 'Actions groupées sur les projets',
        'projects.bulk.selectAll':
            'Sélectionner tous les projets de cette page',
        'projects.bulk.selectItem': 'Sélectionner le projet',
        'projects.bulk.export': 'Exporter',
        'projects.bulk.export.title': 'Exporter les projets sélectionnés',
        'projects.bulk.export.description':
            'Seuls les projets accessibles dans cet espace sont exportés. Les données financières sont incluses uniquement avec l’autorisation de consultation financière.',
        'projects.bulk.export.confirm': 'Créer le fichier CSV',
        'projects.bulk.export.cancel': 'Retour',
        'projects.bulk.tableAria': 'Projets de l’espace de travail',
        'adminIntelligence.customer.pageTitle': 'Customer 360',
        'adminIntelligence.customer.eyebrow': 'CUSTOMER 360 / COMPTE VÉRIFIÉ',
        'adminIntelligence.customer.description':
            'Vue consolidée du compte, des adhésions, des espaces de travail, des abonnements et des activités produit structurées de Lenya.',
        'adminIntelligence.customer.featureKicker':
            'ADOPTION DES FONCTIONNALITÉS',
        'adminIntelligence.customer.featureAdoption':
            'Utilisation des fonctionnalités pour ce compte',
        'adminIntelligence.customer.analyticsDisabled': 'Analytique désactivée',
        'adminIntelligence.customer.consentRequired':
            'Le consentement à l’analyse de l’expérience n’est pas activé pour ce compte ; aucune donnée d’utilisation n’a été collectée.',
        'adminIntelligence.customer.featuresWithEvents':
            'Fonctionnalités avec événements',
        'adminIntelligence.customer.trackedFeatures': 'Fonctionnalités suivies',
        'adminIntelligence.customer.unknownFeatureKeys': 'Clés hors catalogue',
        'adminIntelligence.customer.partialCoverage':
            'Ce rapport présente uniquement les événements structurés enregistrés avec le consentement de l’utilisateur. Une fonctionnalité non observée ne prouve pas sa non-utilisation ; le suivi reste incomplet.',
        'adminIntelligence.customer.tableCaption':
            'Nombre et dates d’utilisation des fonctionnalités pour ce compte',
        'adminIntelligence.customer.feature': 'Fonctionnalité',
        'adminIntelligence.customer.section': 'Module',
        'adminIntelligence.customer.usageCount': 'Utilisations',
        'adminIntelligence.customer.firstUse': 'Première utilisation',
        'adminIntelligence.customer.lastUse': 'Dernière utilisation',
        'adminIntelligence.customer.dataStatus': 'État des données',
        'adminIntelligence.customer.usageRecorded': 'Utilisation enregistrée',
        'adminIntelligence.customer.noFeatureEvent':
            'Aucun événement enregistré',
        'adminIntelligence.customer.unregisteredFeatures':
            'Clés enregistrées hors catalogue',
        'adminIntelligence.customer.notAvailable': '—',
        'adminIntelligence.customer.recordedUses':
            '{count} utilisations enregistrées',
        'adminIntelligence.customer.unknownFeatureSummary':
            '{count} utilisations · Première : {first} · Dernière : {last}',
        'adminIntelligence.customer.platformAdmin':
            'Administrateur de la plateforme',
        'adminIntelligence.customer.account': 'Compte utilisateur',
        'adminIntelligence.customer.memberSince': 'Membre depuis le {date}',
        'adminIntelligence.customer.reportDate': 'Rapport du {date}',
        'adminIntelligence.customer.backToCustomers':
            'Retour à la liste des clients',
        'adminIntelligence.customer.emailNotSet':
            'Adresse e-mail non renseignée',
        'adminIntelligence.customer.metric.organizationMembership':
            'Adhésions aux organisations',
        'adminIntelligence.customer.metric.organizationMembershipNote':
            'Locataires avec une adhésion active',
        'adminIntelligence.customer.metric.workspaces': 'Espaces de travail',
        'adminIntelligence.customer.metric.workspacesNote':
            'Espaces accessibles et non archivés',
        'adminIntelligence.customer.metric.activeBranches': 'Branches actives',
        'adminIntelligence.customer.metric.activeBranchesNote':
            'Dans les espaces accessibles',
        'adminIntelligence.customer.metric.trackedInteractions':
            'Interactions enregistrées',
        'adminIntelligence.customer.metric.trackedInteractionsNote':
            'Événements structurés uniquement',
        'adminIntelligence.customer.tenantKicker': 'ORGANISATION ET ABONNEMENT',
        'adminIntelligence.customer.connectedOrganizations':
            'Organisations et abonnements associés',
        'adminIntelligence.customer.noActiveOrganization':
            'Aucune adhésion active à une organisation n’est enregistrée pour ce compte.',
        'adminIntelligence.customer.rolePrefix': 'Rôle :',
        'adminIntelligence.customer.subscriptionNotRecorded':
            'Aucun abonnement enregistré',
        'adminIntelligence.customer.planPrefix': 'Offre :',
        'adminIntelligence.customer.notDefined': 'Non défini',
        'adminIntelligence.customer.startsAt': 'Début : {date}',
        'adminIntelligence.customer.endsAt': 'Fin : {date}',
        'adminIntelligence.customer.renewalStopped':
            'Le prochain renouvellement sera arrêté',
        'adminIntelligence.customer.activityKicker': 'ACTIVITÉ DU COMPTE',
        'adminIntelligence.customer.latestActivity':
            'Dernières activités enregistrées',
        'adminIntelligence.customer.noEvents': 'Aucun événement',
        'adminIntelligence.customer.noProductEvents':
            'Aucun événement produit n’a encore été enregistré pour ce compte.',
        'adminIntelligence.customer.noModule': 'Aucun module',
        'adminIntelligence.customer.workspaceKicker': 'PROFIL DE L’ESPACE',
        'adminIntelligence.customer.workspaceProfile':
            'Espaces, profils métier et droits des modules',
        'adminIntelligence.customer.workspaceCount':
            '{count} espaces de travail',
        'adminIntelligence.customer.noActiveWorkspaces':
            'Aucun espace actif avec une adhésion valide n’a été trouvé pour ce compte.',
        'adminIntelligence.customer.personalWorkspace': 'Espace personnel',
        'adminIntelligence.customer.businessWorkspace': 'Espace professionnel',
        'adminIntelligence.customer.profilePrefix': 'Profil :',
        'adminIntelligence.customer.organizationRolePrefix':
            'Rôle dans l’organisation :',
        'adminIntelligence.customer.activeBranchesPrefix': 'Branches actives :',
        'adminIntelligence.customer.baseProfileModules':
            'Modules du profil de base',
        'adminIntelligence.customer.noStandardProfile':
            'Aucun profil standard n’est enregistré pour cet espace.',
        'adminIntelligence.customer.licensedModules':
            'Modules autorisés par l’offre',
        'adminIntelligence.customer.licensedModulesMissing':
            'Aucune liste de droits des modules n’est enregistrée pour l’offre associée ; leur activation n’est pas supposée.',
        'adminIntelligence.customer.privacyNote':
            'Cette vue administrative utilise uniquement les adhésions et événements autorisés. Le texte des conversations Flame, les mots de passe, les données de paiement et les dossiers privés des employés ne sont pas affichés.',
        'adminIntelligence.customer.role.owner': 'Propriétaire',
        'adminIntelligence.customer.role.admin': 'Administrateur',
        'adminIntelligence.customer.role.manager': 'Gestionnaire de l’espace',
        'adminIntelligence.customer.role.member': 'Membre',
        'adminIntelligence.customer.role.employee': 'Employé',
        'adminIntelligence.customer.subscription.active': 'Actif',
        'adminIntelligence.customer.subscription.canceled': 'Annulé',
        'adminIntelligence.customer.subscription.expired': 'Expiré',
        'adminIntelligence.customer.subscription.past_due': 'En retard',
        'adminIntelligence.customer.subscription.suspended': 'Suspendu',
        'adminIntelligence.customer.event.user.registered': 'Compte créé',
        'adminIntelligence.customer.event.workspace.created': 'Espace créé',
        'adminIntelligence.customer.event.module.viewed': 'Module consulté',
        'adminIntelligence.customer.event.feature.used':
            'Fonctionnalité utilisée',
        'adminIntelligence.customer.module.auth': 'Authentification',
        'adminIntelligence.customer.module.dashboard': 'Tableau de bord',
        'adminIntelligence.customer.module.subscriptions': 'Abonnements',
        'adminIntelligence.customer.module.growth': 'Croissance',
        'adminIntelligence.customer.module.personal-finance':
            'Finances personnelles',
        'adminIntelligence.customer.module.workspace': 'Espace de travail',
        'adminIntelligence.customer.module.projects': 'Projets',
        'adminIntelligence.customer.module.store': 'Boutique',
        'adminIntelligence.customer.module.operations': 'Opérations',
        'adminIntelligence.customer.module.manufacturing': 'Production',
        'adminIntelligence.customer.module.restaurant': 'Restaurant',
        'adminIntelligence.customer.module.hospitality': 'Hôtellerie',
        'adminIntelligence.customer.module.gaming': 'Jeux',
        'adminIntelligence.customer.module.payroll': 'Paie',
        'adminIntelligence.customer.module.reports': 'Rapports',
        'adminIntelligence.customer.module.settings': 'Paramètres',
        'adminIntelligence.customer.module.members': 'Membres',
        'adminIntelligence.customer.module.integrations': 'Intégrations',
        'adminIntelligence.customer.module.finance': 'Finance',
        'adminIntelligence.customer.module.branches': 'Agences',
        'adminIntelligence.customer.module.inventory': 'Stocks',
        'adminIntelligence.customer.module.rental': 'Location',
        'adminIntelligence.customer.module.industry_workflows':
            'Flux sectoriels',
        'adminIntelligence.customer.feature.workspace.personal.provision':
            'Configurer l’espace personnel',
        'adminIntelligence.customer.feature.workspace.business.create':
            'Créer un espace professionnel',
        'adminIntelligence.customer.feature.workspace.branch.create':
            'Créer une agence',
        'adminIntelligence.customer.feature.workspace.member.add':
            'Inviter un membre de l’espace',
        'adminIntelligence.customer.feature.workspace.member.update':
            'Gérer le rôle et le statut du membre',
        'adminIntelligence.customer.feature.workspace.member.remove':
            'Supprimer l’accès du membre',
        'adminIntelligence.customer.feature.workspace.role.create':
            'Créer un rôle personnalisé',
        'adminIntelligence.customer.feature.financial.account.create':
            'Créer un compte financier',
        'adminIntelligence.customer.feature.financial.category.create':
            'Créer une catégorie de finances personnelles',
        'adminIntelligence.customer.feature.workspace.financial-category.create':
            'Créer une catégorie financière de l’espace',
        'adminIntelligence.customer.feature.workspace.cost-center.create':
            'Créer un centre de coûts',
        'adminIntelligence.customer.feature.workspace.ledger.transaction.record':
            'Enregistrer une transaction du grand livre de l’espace',
        'adminIntelligence.customer.feature.financial.budget.create':
            'Créer un budget',
        'adminIntelligence.customer.feature.financial.transaction.record':
            'Enregistrer une transaction personnelle',
        'adminIntelligence.customer.feature.personal-finance.saving-goal.create':
            'Créer un objectif d’épargne',
        'adminIntelligence.customer.feature.gaming.payment.receive':
            'Enregistrer le paiement d’une session de jeu',
        'adminIntelligence.customer.feature.projects.project.create':
            'Créer un projet de sous-traitance',
        'adminIntelligence.customer.feature.projects.contract_revision.approve':
            'Approuver la révision du contrat',
        'adminIntelligence.customer.feature.projects.progress_report.approve':
            'Approuver le rapport d’avancement',
        'adminIntelligence.customer.feature.projects.progress_report.reject':
            'Renvoyer le rapport d’avancement pour correction',
        'adminIntelligence.customer.feature.projects.valuation.approve':
            'Approuver le décompte du projet',
        'adminIntelligence.customer.feature.projects.stage_weights.approve':
            'Approuver les pondérations des étapes du projet',
        'adminIntelligence.customer.feature.experience.contextual_help.view':
            'Consulter l’aide contextuelle',
        'adminIntelligence.customer.feature.experience.contextual_help.dismiss':
            'Fermer ou terminer l’aide contextuelle',
        'adminIntelligence.customer.feature.experience.onboarding.step.complete':
            'Terminer une étape de prise en main',
        'adminIntelligence.customer.feature.experience.onboarding.step.skip':
            'Ignorer une étape de prise en main',
        'adminIntelligence.customer.feature.experience.feature_discovery.view':
            'Consulter le centre de découverte des fonctionnalités',
        'adminIntelligence.customer.feature.experience.feature_discovery.pin':
            'Épingler une fonctionnalité depuis le centre',
        'adminIntelligence.customer.feature.experience.feature_discovery.unpin':
            'Désépingler une fonctionnalité du centre',
        'adminIntelligence.customer.feature.dashboard.layout.save':
            'Enregistrer la disposition du tableau de bord',
        'adminIntelligence.customer.feature.store.purchase.payment.record':
            'Enregistrer le paiement d’un achat en boutique',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.record':
            'Enregistrer le règlement du chèque dans le grand livre',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.allocate':
            'Ventiler le règlement du chèque entre plusieurs pièces',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.reverse':
            'Contrepasser l’écriture de règlement du chèque',
        'adminIntelligence.customer.feature.workspace.cheque.status.transition':
            'Modifier le statut du chèque',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.create':
            'Créer un rappel d’échéance de chèque',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.complete':
            'Terminer le rappel de chèque',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.cancel':
            'Annuler le rappel de chèque',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.read':
            'Lire la notification de rappel de chèque',
        'adminIntelligence.customer.feature.workspace.cheque.holder.transfer':
            'Transférer le bénéficiaire du chèque et enregistrer l’endossement',
        'adminIntelligence.customer.feature.workspace.cheque.calendar.override.disable':
            'Désactiver l’exception du calendrier des chèques',
        'adminIntelligence.customer.feature.workspace.financial_receivable.payment.receive':
            'Enregistrer le paiement d’une créance',
        'adminIntelligence.customer.feature.workspace.financial_payable.post':
            'Comptabiliser une écriture fournisseur dans le grand livre',
        'adminIntelligence.customer.feature.workspace.financial_payable.payment.record':
            'Enregistrer le paiement d’une dette',
        'adminIntelligence.customer.feature.operations.inventory.adjustment':
            'Enregistrer un ajustement de stock',
        'adminIntelligence.customer.feature.operations.inventory.transfer':
            'Transférer le stock entre entrepôts',
        'adminIntelligence.customer.feature.operations.inventory.stocktake':
            'Enregistrer un inventaire physique',
        'adminIntelligence.customer.feature.operations.purchase.receive':
            'Réceptionner une livraison d’achat',
        'adminIntelligence.customer.feature.operations.purchase.return':
            'Enregistrer un retour fournisseur',
        'adminIntelligence.customer.feature.operations.sale.return':
            'Enregistrer un retour client',
        'adminIntelligence.customer.feature.operations.sale.finalize':
            'Finaliser la vente',
        'adminIntelligence.customer.feature.operations.pos.finalize':
            'Finaliser la vente au point de vente',
        'adminIntelligence.customer.feature.operations.cash.shift.open':
            'Ouvrir une session de caisse',
        'adminIntelligence.customer.feature.operations.cash.shift.movement':
            'Enregistrer une entrée ou sortie de caisse',
        'adminIntelligence.customer.feature.operations.cash.shift.close':
            'Clôturer une session de caisse',
        'adminIntelligence.customer.feature.workspace.member.bulk_status.update':
            'Modifier en masse le statut des membres de l’espace',
        'adminIntelligence.customer.feature.workspace.invitation.bulk_revoke':
            'Révoquer plusieurs invitations',
        'adminIntelligence.customer.feature.workspace.branch.member.bulk_status.update':
            'Modifier en masse le statut des membres de l’agence',
        'adminIntelligence.customer.feature.workspace.announcement.bulk_mark_read':
            'Marquer plusieurs annonces comme lues',
        'adminIntelligence.customer.feature.workspace.announcement.mark_read':
            'Marquer une annonce comme lue',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.import':
            'Importer un relevé bancaire',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.match':
            'Rapprocher une transaction bancaire avec le grand livre',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.cheque_match':
            'Rapprocher une transaction bancaire avec un chèque',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.allocate':
            'Ventiler une transaction bancaire entre plusieurs pièces',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.ignore':
            'Retirer une transaction de la file de rapprochement',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.restore':
            'Rétablir une transaction dans la file de rapprochement',
        'adminIntelligence.customer.profile.commercial.retail':
            'Commerce de détail',
        'adminIntelligence.customer.profile.commercial.restaurant':
            'Restaurant',
        'adminIntelligence.customer.profile.commercial.cafe': 'Café',
        'adminIntelligence.customer.profile.commercial.gaming_center':
            'Centre de jeux',
        'adminIntelligence.customer.profile.commercial.hotel': 'Hôtel',
        'adminIntelligence.customer.profile.commercial.guest_house':
            'Maison d’hôtes',
        'adminIntelligence.customer.profile.commercial.rental_goods':
            'Location de biens',
        'adminIntelligence.customer.profile.commercial.auto_service':
            'Centre de services automobiles',
        'adminIntelligence.customer.profile.commercial.sports_facility':
            'Installation sportive',
        'adminIntelligence.customer.profile.commercial.medical_practice':
            'Gestion de cabinet médical',
        'adminIntelligence.customer.profile.commercial.beauty_clinic':
            'Clinique esthétique',
        'adminIntelligence.customer.profile.commercial.insurance_agency':
            'Agence d’assurance',
        'adminIntelligence.customer.profile.commercial.distribution':
            'Distribution',
        'adminIntelligence.customer.profile.commercial.property_agency':
            'Agence immobilière',
        'adminIntelligence.customer.profile.commercial.hair_salon':
            'Salon de coiffure',
        'adminIntelligence.customer.profile.commercial.car_wash':
            'Lavage automobile',
        'adminIntelligence.customer.profile.commercial.after_sales':
            'Service après-vente',
        'adminIntelligence.customer.profile.commercial.confectionery':
            'Confiserie et fruits à coque',
        'adminIntelligence.customer.profile.commercial.supermarket':
            'Supermarché',
        'adminIntelligence.customer.profile.commercial.iron':
            'Commerce de produits sidérurgiques',
        'adminIntelligence.customer.profile.commercial.tile_ceramic':
            'Carrelage et céramique',
        'adminIntelligence.customer.profile.commercial.glass':
            'Commerce de verre',
        'adminIntelligence.customer.profile.commercial.paint_tools':
            'Peinture et outillage',
        'adminIntelligence.customer.profile.commercial.building_materials':
            'Matériaux de construction',
        'adminIntelligence.customer.profile.commercial.clothing': 'Habillement',
        'adminIntelligence.customer.profile.commercial.bags_shoes':
            'Sacs et chaussures',
        'adminIntelligence.customer.profile.commercial.eyewear': 'Optique',
        'adminIntelligence.customer.profile.commercial.textile_trade':
            'Commerce de textiles',
        'adminIntelligence.customer.profile.commercial.cosmetics':
            'Cosmétiques et soins personnels',
        'adminIntelligence.customer.profile.commercial.auto_parts':
            'Pièces automobiles',
        'adminIntelligence.customer.profile.commercial.tire': 'Vente de pneus',
        'adminIntelligence.customer.profile.commercial.battery':
            'Commerce de batteries',
        'adminIntelligence.customer.profile.commercial.computer_mobile':
            'Informatique et téléphonie mobile',
        'adminIntelligence.customer.profile.commercial.home_appliances':
            'Électroménager',
        'adminIntelligence.customer.profile.commercial.electronics':
            'Électronique',
        'adminIntelligence.customer.profile.commercial.watch': 'Horlogerie',
        'adminIntelligence.customer.profile.commercial.gold_jewelry':
            'Bijouterie et joaillerie',
        'adminIntelligence.customer.profile.industrial.bakery_grains':
            'Boulangerie et céréales',
        'adminIntelligence.customer.profile.industrial.recycling':
            'Recyclage et déchets',
        'adminIntelligence.customer.profile.industrial.wood_mdf': 'Bois et MDF',
        'adminIntelligence.customer.profile.industrial.stone_processing':
            'Transformation de la pierre',
        'adminIntelligence.customer.profile.commercial.currency_exchange':
            'Services de change',
        'adminIntelligence.customer.profile.commercial.other_services':
            'Autres services',
        'adminIntelligence.customer.profile.industrial.other_manufacturing':
            'Autres activités manufacturières',
        'adminIntelligence.customer.profile.commercial.stationery':
            'Papeterie et fournitures éducatives',
        'adminIntelligence.customer.profile.commercial.bedding': 'Literie',
        'adminIntelligence.customer.profile.commercial.carpet':
            'Tapis et moquettes',
        'adminIntelligence.customer.profile.commercial.protein_foods':
            'Commerce de produits protéinés',
        'adminIntelligence.customer.profile.commercial.safety_equipment':
            'Équipements de sécurité et d’incendie',
        'adminIntelligence.customer.profile.commercial.haberdashery':
            'Mercerie',
        'adminIntelligence.customer.profile.commercial.medical_supplies':
            'Fournitures médicales, de laboratoire et dentaires',
        'adminIntelligence.customer.profile.commercial.trading_company':
            'Société commerciale',
        'adminIntelligence.customer.profile.commercial.china_crystal':
            'Porcelaine, cristal et arts de la table',
        'adminIntelligence.customer.profile.commercial.kitchenware':
            'Articles et équipements de cuisine',
        'adminIntelligence.customer.profile.commercial.baby_goods':
            'Articles pour bébés',
        'adminIntelligence.customer.profile.commercial.sporting_goods':
            'Articles de sport',
        'adminIntelligence.customer.profile.commercial.handicrafts':
            'Artisanat et arts appliqués',
        'adminIntelligence.customer.profile.commercial.disposable_goods':
            'Articles jetables',
        'adminIntelligence.customer.profile.commercial.animal_feed':
            'Vente d’aliments pour animaux',
        'adminIntelligence.customer.profile.commercial.butcher':
            'Boucherie et vente de viande',
        'adminIntelligence.customer.profile.commercial.print_copy_center':
            'Centre d’impression et de photocopie',
        'adminIntelligence.customer.profile.commercial.heating_cooling':
            'Chauffage, refroidissement et CVC',
        'adminIntelligence.customer.profile.industrial.tannery':
            'Tannerie et traitement du cuir',
        'adminIntelligence.customer.profile.commercial.produce_market':
            'Marché de fruits et légumes',
        'adminIntelligence.customer.profile.commercial.catering':
            'Restauration et services traiteur',
        'adminIntelligence.customer.profile.commercial.legacy':
            'Autres activités commerciales',
        'adminIntelligence.customer.profile.industrial.factory': 'Usine',
        'adminIntelligence.customer.profile.industrial.workshop':
            'Atelier de production',
        'adminIntelligence.customer.profile.industrial.production_unit':
            'Unité de production',
        'adminIntelligence.customer.profile.industrial.assembly_unit':
            'Unité d’assemblage',
        'adminIntelligence.customer.profile.contracting.independent':
            'Entrepreneur indépendant',
        'adminIntelligence.customer.profile.contracting.company':
            'Entreprise de construction',
        'adminIntelligence.customer.profile.contracting.project_team':
            'Organisation axée sur les projets',
        'adminIntelligence.customer.module.project_accounting':
            'Comptabilité de projet',
        'adminIntelligence.index.title': 'Centre d’intelligence Lenya',
        'adminIntelligence.index.description':
            'Des informations fondées sur les données concernant les clients, l’usage du produit et les opportunités de croissance, sans suppositions ni accès aux contenus privés.',
        'adminIntelligence.index.platformAccess':
            'Accès administrateur de la plateforme',
        'adminIntelligence.index.updatedAt': 'Mis à jour le {date}',
        'adminIntelligence.index.navigationLabel':
            'Sections du centre d’intelligence',
        'adminIntelligence.index.analyticsNavigation': 'Navigation analytique',
        'adminIntelligence.index.privacyNotice':
            'Seules les données structurées nécessaires sont conservées. Le texte des conversations Flame et le contenu libre des utilisateurs ne sont pas inclus dans les analyses marketing.',
        'adminIntelligence.index.customerSearch':
            'Rechercher le nom ou l’adresse e-mail du client',
        'adminIntelligence.index.customers.cohortLabel': 'Groupe de comptes',
        'adminIntelligence.index.customers.cohort.all':
            'Tous les comptes actifs',
        'adminIntelligence.index.customers.cohort.new':
            'Nouveaux comptes sur la période',
        'adminIntelligence.index.customers.cohort.active':
            'Utilisateurs avec événements consentis sur la période',
        'adminIntelligence.index.customers.cohort.consented':
            'Comptes ayant consenti aux analyses',
        'adminIntelligence.index.customers.cohortCounts.all': 'Comptes actifs',
        'adminIntelligence.index.customers.cohortCounts.new':
            'Nouveaux comptes',
        'adminIntelligence.index.customers.cohortCounts.newNote':
            'Créés pendant la période sélectionnée',
        'adminIntelligence.index.customers.cohortCounts.active':
            'Utilisateurs actifs',
        'adminIntelligence.index.customers.cohortCounts.activeNote':
            'Événements consentis sur la période',
        'adminIntelligence.index.customers.cohortCounts.consented':
            'Consentement aux analyses',
        'adminIntelligence.index.customers.cohortCounts.consentedNote':
            'Consentement actuel du compte',
        'adminIntelligence.index.customers.cohortNote':
            'Les groupes peuvent se chevaucher. L’activité repose uniquement sur les événements consentis pendant la période sélectionnée ; l’absence d’événement observé ne prouve pas une absence d’utilisation.',
        'adminIntelligence.index.customers.plan': 'Offre',
        'adminIntelligence.index.customers.plan.personal': 'Personnel',
        'adminIntelligence.index.customers.plan.business':
            'Entreprise (ancienne offre)',
        'adminIntelligence.index.customers.plan.growth':
            'Croissance (ancienne offre)',
        'adminIntelligence.index.customers.plan.start': 'Départ',
        'adminIntelligence.index.customers.plan.growth_3':
            'Croissance (3 espaces)',
        'adminIntelligence.index.customers.plan.professional': 'Professionnel',
        'adminIntelligence.index.customers.plan.enterprise': 'Entreprise',
        'adminIntelligence.index.customers.planBreakdownTitle':
            'Abonnements actifs par offre',
        'adminIntelligence.index.customers.planCountLabel': 'comptes',
        'adminIntelligence.index.customers.workspaceProfileBreakdownTitle':
            'Espaces professionnels par profil',
        'adminIntelligence.index.customers.workspaceCountLabel': 'espaces',
        'adminIntelligence.index.customers.consentingMemberLabel':
            'membres ayant consenti',
        'adminIntelligence.index.customers.noPlanData':
            'Aucun abonnement actif à la date de fin du rapport.',
        'adminIntelligence.index.customers.noWorkspaceProfileData':
            'Aucun espace professionnel avec membre actif ayant consenti.',
        'adminIntelligence.index.customers.dimensionMeasurementNote':
            'Les offres sont comptées si leur abonnement est actif à la fin de la période. Les profils incluent uniquement les espaces professionnels non archivés avec au moins un membre actif ayant consenti; il s’agit d’un état actuel, pas des événements de la période sélectionnée.',
        'adminIntelligence.index.customers.cohortTrendTitle':
            'Inscriptions et activité quotidiennes',
        'adminIntelligence.index.customers.eventsInRange':
            'Événements sur la période',
        'adminIntelligence.index.fromDate': 'Du',
        'adminIntelligence.index.toDate': 'Au',
        'adminIntelligence.index.applyFilters': 'Appliquer les filtres',
        'adminIntelligence.index.downloadCsv': 'Télécharger le CSV',
        'adminIntelligence.index.csvPrivacy':
            'L’export ne contient que des indicateurs agrégés et non identifiants.',
        'adminIntelligence.index.section.overview': 'Vue d’ensemble',
        'adminIntelligence.index.section.customers': 'Connaissance client',
        'adminIntelligence.index.section.behavior':
            'Comportement des utilisateurs',
        'adminIntelligence.index.section.needs': 'Découverte des besoins',
        'adminIntelligence.index.section.products': 'Performance des produits',
        'adminIntelligence.index.section.growth': 'Ventes et croissance',
        'adminIntelligence.index.section.flame': 'Intelligence Flame',
        'adminIntelligence.index.section.health': 'Santé client',
        'adminIntelligence.index.section.opportunities':
            'Opportunités de croissance',
        'adminIntelligence.index.section.personalization': 'Personnalisation',
        'adminIntelligence.index.section.feedback': 'Retours',
        'adminIntelligence.index.section.trends': 'Tendances',
        'adminIntelligence.index.section.experiments': 'Expériences',
        'adminIntelligence.index.section.privacy': 'Confidentialité',
        'adminIntelligence.index.section.reports': 'Rapports',
        'adminIntelligence.index.status.available': 'Données enregistrées',
        'adminIntelligence.index.status.insufficient': 'Données insuffisantes',
        'adminIntelligence.index.empty.noSyntheticData':
            'Aucune valeur d’exemple ou estimée n’est présentée comme une donnée réelle.',
        'adminIntelligence.index.overview.noEvents':
            'Aucun événement n’a encore été enregistré sur la période sélectionnée.',
        'adminIntelligence.index.overview.trendAria':
            'Nombre d’événements enregistrés chaque jour sur la période sélectionnée',
        'adminIntelligence.index.overview.noModuleData':
            'Les données sont insuffisantes pour comparer les modules.',
        'adminIntelligence.index.overview.views': 'vues',
        'adminIntelligence.index.overview.users': 'utilisateurs',
        'adminIntelligence.index.overview.registeredUsers':
            'Utilisateurs inscrits',
        'adminIntelligence.index.overview.registeredUsersNote':
            'Comptes actifs dans le système',
        'adminIntelligence.index.overview.activeWorkspaces':
            'Espaces de travail actifs',
        'adminIntelligence.index.overview.activeWorkspacesNote':
            'Espaces non archivés',
        'adminIntelligence.index.overview.organizations': 'Organisations',
        'adminIntelligence.index.overview.organizationsNote':
            'Locataires enregistrés',
        'adminIntelligence.index.overview.behaviorEvents':
            'Événements comportementaux',
        'adminIntelligence.index.overview.selectedRange':
            'Sur la période sélectionnée',
        'adminIntelligence.index.overview.subscriptions': 'Abonnements',
        'adminIntelligence.index.overview.subscriptionsNote':
            'Enregistrements d’abonnement existants',
        'adminIntelligence.index.overview.activityTrend':
            'Tendance de l’activité enregistrée',
        'adminIntelligence.index.overview.activeUsersCaption':
            'utilisateurs actifs dans les données enregistrées',
        'adminIntelligence.index.overview.topModules':
            'Modules les plus consultés',
        'adminIntelligence.index.overview.latestEvents':
            'Derniers événements enregistrés',
        'adminIntelligence.index.overview.noModule': 'Aucun module',
        'adminIntelligence.index.overview.subscriptionHealth':
            'État des abonnements',
        'adminIntelligence.index.overview.noSubscriptionData':
            'Aucune donnée de statut d’abonnement n’est disponible.',
        'adminIntelligence.index.customers.totalUsers':
            'Nombre total d’utilisateurs',
        'adminIntelligence.index.customers.totalUsersNote':
            'Depuis la table principale des utilisateurs',
        'adminIntelligence.index.customers.usersWithEvents':
            'Utilisateurs avec événements',
        'adminIntelligence.index.customers.usersWithEventsNote':
            'Basé uniquement sur les événements enregistrés',
        'adminIntelligence.index.customers.accountWorkspaceView':
            'Comptes et espaces de travail',
        'adminIntelligence.index.customers.maxResults': 'Jusqu’à 50 résultats',
        'adminIntelligence.index.customers.noSearchResults':
            'Aucun client ne correspond à la recherche.',
        'adminIntelligence.index.customers.customer': 'Client',
        'adminIntelligence.index.customers.workspaces': 'Espaces',
        'adminIntelligence.index.customers.organizations': 'Organisations',
        'adminIntelligence.index.customers.events': 'Événements',
        'adminIntelligence.index.customers.lastActivity': 'Dernière activité',
        'adminIntelligence.index.customers.emailNotSet':
            'Adresse e-mail non renseignée',
        'adminIntelligence.index.customers.openCustomerProfile':
            'Ouvrir le profil du client',
        'adminIntelligence.index.customers.insufficientActivity':
            'Les données du compte et des adhésions sont disponibles, mais les événements sont insuffisants pour analyser l’engagement de chaque client.',
        'adminIntelligence.index.event.page_view': 'Page consultée',
        'adminIntelligence.index.event.cta_click':
            'Clic sur l’appel à l’action',
        'adminIntelligence.index.event.lead_submit': 'Demande envoyée',
        'adminIntelligence.index.event.demo_request': 'Démo demandée',
        'adminIntelligence.index.event.trial_activation': 'Essai activé',
        'adminIntelligence.index.event.purchase': 'Achat',
        'adminIntelligence.index.event.module.viewed': 'Module consulté',
        'adminIntelligence.index.event.feature.used': 'Fonctionnalité utilisée',
        'adminIntelligence.index.event.workflow.started':
            'Flux de travail démarré',
        'adminIntelligence.index.event.workflow.completed':
            'Flux de travail terminé',
        'adminIntelligence.index.event.workflow.failed':
            'Échec du flux de travail',
        'adminIntelligence.index.event.plan.comparison.viewed':
            'Comparaison des offres consultée',
        'adminIntelligence.index.event.checkout.started': 'Paiement commencé',
        'adminIntelligence.index.event.subscription.activated':
            'Abonnement activé',
        'adminIntelligence.index.event.subscription.upgraded':
            'Abonnement mis à niveau',
        'adminIntelligence.index.event.subscription.cancelled':
            'Abonnement annulé',
        'adminIntelligence.index.event.flame.action.completed':
            'Action Flame terminée',
        'adminIntelligence.index.event.search.no_results':
            'Recherche sans résultat',
        'adminIntelligence.index.event.support.requested':
            'Assistance demandée',

        'accountDeletion.review.title': 'Examen de la demande de suppression',
        'accountDeletion.review.status.label': 'Statut',
        'accountDeletion.review.description':
            'Si le compte possède un historique d’appartenance ou de propriété dans un Tenant, un espace de travail ou une branche, sa suppression physique reste bloquée jusqu’à l’examen des données partagées. La demande ouvre un examen manuel sans supprimer le compte.',
        'accountDeletion.review.status.pending': 'En attente d’examen',
        'accountDeletion.review.status.in_review': 'En cours d’examen',
        'accountDeletion.review.status.approved':
            'Approuvée pour traitement manuel',
        'accountDeletion.review.requestedAt': 'Demandée le',
        'accountDeletion.review.cancel': 'Annuler la demande',
        'accountDeletion.review.submit': 'Demander un examen',
        'accountDeletion.review.submitting': 'Envoi de la demande...',
        'workspace.rbac.title': 'Rôles personnalisés',
        'workspace.rbac.description':
            'Choisissez uniquement les accès nécessaires à chaque rôle. La propriété de l’espace, l’administration des membres et le contrôle de l’abonnement ne peuvent pas être délégués à un rôle personnalisé.',
        'workspace.rbac.permissionsTitle': 'Autorisations propres à l’espace',
        'workspace.rbac.permissionsDescription':
            'Ces autorisations ne sont sélectionnables que dans cet espace et peuvent être accordées aux rôles personnalisés. Une opération réelle n’est protégée que si son contrôle côté serveur vérifie la même clé d’autorisation.',
        'workspace.rbac.definitionCodeLabel': 'Code d’autorisation',
        'workspace.rbac.definitionNameLabel': 'Nom de l’autorisation',
        'workspace.rbac.definitionDescriptionLabel': 'Description',
        'workspace.rbac.definitionCreate':
            'Créer une autorisation personnalisée',
        'workspace.rbac.definitionCreating': 'Enregistrement...',
        'workspace.rbac.definitionDelete': 'Supprimer la définition',
        'workspace.rbac.definitionDeleteTitle':
            'Supprimer l’autorisation personnalisée',
        'workspace.rbac.definitionDeleteDescription':
            'Supprimer la définition « {name} » ? Elle ne peut être supprimée que si aucun rôle personnalisé ne l’utilise.',
        'workspace.rbac.definitionCreated': 'Définition d’autorisation créée.',
        'workspace.rbac.definitionDeleted': 'Définition « {name} » supprimée.',
        'workspace.rbac.definitionDeleteFailed':
            'Impossible de supprimer cette définition. Un rôle personnalisé peut encore l’utiliser.',
        'workspace.rbac.roleNameLabel': 'Nom du rôle',
        'workspace.rbac.roleCreate': 'Créer un rôle personnalisé',
        'workspace.rbac.roleCreating': 'Enregistrement...',
        'workspace.rbac.roleUpdate': 'Enregistrer les modifications',
        'workspace.rbac.roleCancel': 'Annuler la modification',
        'workspace.rbac.roleEdit': 'Modifier',
        'workspace.rbac.roleCopy': 'Copier',
        'workspace.rbac.roleDelete': 'Supprimer le rôle',
        'workspace.rbac.rolePermissionsCount': '{count} autorisations actives',
        'workspace.rbac.roleEmpty':
            'Aucun rôle personnalisé n’a encore été défini.',
        'workspace.rbac.roleCopySuffix': 'copie',
        'workspace.rbac.roleCopyTitle': 'Copier le rôle personnalisé',
        'workspace.rbac.roleCopyDescription':
            'Choisissez un nouveau nom pour une copie indépendante de « {name} ». Les membres et invitations du rôle d’origine ne sont pas copiés.',
        'workspace.rbac.roleCopyName': 'Nouveau nom du rôle',
        'workspace.rbac.roleCopySubmit': 'Créer la copie',
        'workspace.rbac.roleCopied':
            'Une copie indépendante de « {name} » a été créée.',
        'workspace.rbac.roleCopyFailed':
            'Impossible de copier le rôle. Vérifiez son nom et ses autorisations.',
        'workspace.rbac.roleDeleteTitle': 'Supprimer le rôle personnalisé',
        'workspace.rbac.roleDeleteDescription':
            'Supprimer le rôle « {name} » ? Un rôle encore utilisé par des membres ou des invitations ne peut pas être supprimé.',
        'workspace.rbac.roleDeleted': 'Rôle « {name} » supprimé.',
        'workspace.rbac.roleDeleteFailed':
            'Impossible de supprimer le rôle. Un membre ou une invitation peut encore l’utiliser.',
        'workspace.rbac.confirmCancel': 'Annuler',
        'workspace.rbac.role.owner': 'Propriétaire',
        'workspace.rbac.role.admin': 'Administrateur',
        'workspace.rbac.role.manager': 'Responsable',
        'workspace.rbac.role.member': 'Membre',
        'workspace.rbac.role.custom': 'Rôle personnalisé',
        'workspace.rbac.group.workspace': 'Espace de travail',
        'workspace.rbac.group.members': 'Membres',
        'workspace.rbac.group.branches': 'Succursales',
        'workspace.rbac.group.finance': 'Finance',
        'workspace.rbac.group.payroll': 'Paie',
        'workspace.rbac.group.tax_invoices': 'Factures fiscales électroniques',
        'workspace.rbac.group.cheques': 'Chèques et opérations bancaires',
        'workspace.rbac.group.operations': 'Opérations et stock',
        'workspace.rbac.group.procurement': 'Approvisionnement',
        'workspace.rbac.group.manufacturing': 'Fabrication',
        'workspace.rbac.group.projects': 'Projets et contrats',
        'workspace.rbac.group.restaurant': 'Restaurant',
        'workspace.rbac.group.gaming': 'Jeux',
        'workspace.rbac.group.store': 'Magasin',
        'workspace.rbac.group.hospitality': 'Hébergement',
        'workspace.rbac.group.industry_workflows': 'Flux de travail sectoriels',
        'workspace.rbac.group.rental': 'Location',
        'workspace.rbac.group.reports': 'Rapports',
        'workspace.rbac.group.workspace_custom':
            'Autorisations propres à l’espace',

        // Built-in Workspace permission labels.
        'workspace.rbac.permission.workspace.view':
            'Afficher l’espace de travail',
        'workspace.rbac.permission.members.view':
            'Afficher les membres et invitations',
        'workspace.rbac.permission.branches.view': 'Afficher les succursales',
        'workspace.rbac.permission.branches.manage': 'Gérer les succursales',
        'workspace.rbac.permission.finance.view':
            'Afficher les informations financières',
        'workspace.rbac.permission.finance.manage':
            'Enregistrer et gérer les opérations financières',
        'workspace.rbac.permission.payroll.view':
            'Afficher les profils et contrats des employés',
        'workspace.rbac.permission.payroll.compensation.view':
            'Afficher les salaires, retenues et bulletins',
        'workspace.rbac.permission.payroll.manage':
            'Gérer les employés, contrats et la paie',
        'workspace.rbac.permission.tax_invoices.view':
            'Afficher les factures fiscales',
        'workspace.rbac.permission.tax_invoices.manage':
            'Gérer et envoyer les factures fiscales',
        'workspace.rbac.permission.cheques.view':
            'Afficher les chèques et chéquiers',
        'workspace.rbac.permission.cheques.manage':
            'Gérer les chèques et leur statut',
        'workspace.rbac.permission.operations.view':
            'Afficher les opérations et le stock',
        'workspace.rbac.permission.operations.manage':
            'Gérer les opérations et le stock',
        'workspace.rbac.permission.procurement.view':
            'Afficher les demandes d’achat',
        'workspace.rbac.permission.procurement.request':
            'Créer et suivre les demandes d’achat',
        'workspace.rbac.permission.procurement.approve':
            'Approuver ou renvoyer les demandes d’achat',
        'workspace.rbac.permission.procurement.evaluate':
            'Enregistrer et évaluer les offres fournisseurs',
        'workspace.rbac.permission.procurement.manage':
            'Gérer la politique et le processus d’approvisionnement',
        'workspace.rbac.permission.manufacturing.view':
            'Afficher la production et les commandes',
        'workspace.rbac.permission.manufacturing.manage':
            'Gérer les recettes et la production',
        'workspace.rbac.permission.projects.view':
            'Afficher les projets et contrats',
        'workspace.rbac.permission.projects.manage':
            'Gérer les projets et contrats',
        'workspace.rbac.permission.restaurant.view':
            'Afficher les informations du restaurant',
        'workspace.rbac.permission.restaurant.manage':
            'Gérer les opérations du restaurant',
        'workspace.rbac.permission.gaming.view': 'Afficher le centre de jeux',
        'workspace.rbac.permission.gaming.manage':
            'Gérer les opérations quotidiennes du centre de jeux',
        'workspace.rbac.permission.gaming.configuration.manage':
            'Gérer les tarifs, forfaits et paramètres du centre de jeux',
        'workspace.rbac.permission.gaming.payments.receive':
            'Recevoir et enregistrer les paiements des sessions',
        'workspace.rbac.permission.store.view':
            'Afficher les opérations du magasin',
        'workspace.rbac.permission.store.manage':
            'Gérer les opérations du magasin',
        'workspace.rbac.permission.hospitality.view':
            'Afficher les chambres et la réception',
        'workspace.rbac.permission.hospitality.manage':
            'Gérer les chambres, réservations et arrivées',
        'workspace.rbac.permission.industry_workflows.view':
            'Afficher les flux de travail sectoriels',
        'workspace.rbac.permission.industry_workflows.manage':
            'Créer et gérer les flux de travail sectoriels',
        'workspace.rbac.permission.rental.view':
            'Afficher les actifs, réservations et contrats de location',
        'workspace.rbac.permission.rental.manage':
            'Gérer les actifs, réservations, remises et retours',
        'workspace.rbac.permission.reports.view': 'Afficher les rapports',
    },
    ru: {
        'pwa.offline.message':
            'Устройство, похоже, не подключено к интернету. Отображаемые данные могут быть неактуальными; действия, требующие сервера, станут доступны после восстановления соединения.',
        'pwa.update.available': 'Доступна новая версия Lenya.',
        'pwa.update.action': 'Обновить',
        'pwa.update.activated': 'Новая версия активирована.',
        'pwa.update.reload': 'Перезагрузить',
        'pwa.install.description': 'Установите Lenya на это устройство.',
        'pwa.install.action': 'Установить приложение',
        'pwa.install.guideAction': 'Инструкция по установке',
        'pwa.install.guide.label': 'Как установить Lenya на iPhone и iPad',
        'pwa.install.guide.instruction':
            'В Safari откройте меню «Поделиться» и выберите «На экран Домой». Перед добавлением проверьте название и значок Lenya.',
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
        'appearance.densityTitle': 'Плотность панели',
        'appearance.densityDescription':
            'Настройте расстояния между карточками и разделами для этой учётной записи.',
        'appearance.densityLabel': 'Выберите плотность панели',
        'appearance.densityComfortable': 'Свободная',
        'appearance.densityComfortableDescription':
            'Больше пространства и более открытая компоновка.',
        'appearance.densityCompact': 'Компактная',
        'appearance.densityCompactDescription':
            'Меньше отступов без скрытия содержимого и уменьшения текста или элементов управления.',
        'appearance.densitySaved': 'Плотность панели сохранена в аккаунте.',
        'appearance.densityFailed':
            'Не удалось сохранить настройку плотности. Повторите попытку.',
        'workspace.settings.page.title': 'Настройки · {name}',
        'workspace.settings.backToDashboard': 'Вернуться на панель',
        'workspace.settings.heading': 'Настройки рабочего пространства',
        'workspace.settings.description':
            'Управляйте отображаемыми данными рабочего пространства. Переименование не меняет внутренний идентификатор и связи с организацией и финансовыми записями.',
        'workspace.settings.rename.title': 'Переименовать рабочее пространство',
        'workspace.settings.rename.description':
            'Измените отображаемое название рабочего пространства.',
        'workspace.settings.name.label': 'Название рабочего пространства',
        'workspace.settings.name.help':
            'Внутренний адрес рабочего пространства обновляется автоматически и остаётся уникальным.',
        'workspace.settings.slug.label': 'Понятный идентификатор',
        'workspace.settings.slug.help':
            'Понятный идентификатор управляется системой и не может быть изменён напрямую.',
        'workspace.settings.cancel': 'Отмена',
        'workspace.settings.save': 'Сохранить изменения',
        'workspace.settings.saving': 'Сохранение…',
        'workspace.settings.archive.title': 'Архивировать рабочее пространство',
        'workspace.settings.archive.description':
            'Архивация остановит создание и изменение записей в этом рабочем пространстве. Финансовые данные, сведения об организации, филиалы и история сохраняются. Владелец сможет восстановить пространство при наличии квоты.',
        'workspace.settings.archive.action': 'Архивировать пространство',
        'workspace.settings.archive.loading': 'Архивация…',
        'workspace.settings.archive.dialog.title':
            'Архивировать это рабочее пространство?',
        'workspace.settings.archive.dialog.description':
            'Создание и изменение записей в «{name}» будет остановлено, но финансовые данные, сведения об организации, филиалы и история не будут удалены. Владелец сможет восстановить пространство при наличии квоты.',
        'workspace.settings.archive.confirm': 'Подтвердить архивацию',
        'workspace.settings.copyLink': 'Скопировать ссылку на пространство',
        'workspace.settings.linkCopied':
            'Ссылка на рабочее пространство скопирована.',
        'workspace.settings.linkCopyFailed':
            'Не удалось скопировать ссылку. Проверьте разрешение буфера обмена.',
        'workspace.financialReport.page.title': 'Финансовый отчёт · {name}',
        'workspace.financialReport.backToLedger': 'Назад к главной книге',
        'workspace.financialReport.heading': 'Финансовый отчёт',
        'workspace.financialReport.description':
            '{name} — отчёт о доходах и расходах по записям главной книги',
        'workspace.financialReport.manageBudgets': 'Управление бюджетами',
        'workspace.financialReport.manageFixedAssets':
            'Управление основными средствами',
        'workspace.financialReport.filters.title': 'Фильтры отчёта',
        'workspace.financialReport.filters.description':
            'Выберите период отчёта и филиал.',
        'workspace.financialReport.filters.apply': 'Применить фильтры',
        'workspace.financialReport.filters.applying': 'Применение…',
        'workspace.financialReport.filters.clear': 'Очистить',
        'workspace.financialReport.date.from': 'Дата начала',
        'workspace.financialReport.date.to': 'Дата окончания',
        'workspace.financialReport.branch.label': 'Филиал',
        'workspace.financialReport.branch.all': 'Все филиалы',
        'workspace.financialReport.exportCsv': 'Скачать CSV текущего отчёта',
        'workspace.financialReport.summary.title': 'Сводка по валютам',
        'workspace.financialReport.summary.incomeNet': 'Чистый доход',
        'workspace.financialReport.summary.expenseNet': 'Чистые расходы',
        'workspace.financialReport.summary.net': 'Итоговый результат',
        'workspace.financialReport.summary.empty.title':
            'За этот период транзакции не найдены.',
        'workspace.financialReport.summary.empty.description':
            'Проверьте выбранный период или филиал.',
        'workspace.financialReport.categories.title':
            'Результаты по категориям',
        'workspace.financialReport.categories.empty':
            'По выбранным фильтрам финансовые категории не найдены.',
        'workspace.financialReport.item.type': 'Тип',
        'workspace.financialReport.item.income': 'Доход',
        'workspace.financialReport.item.expense': 'Расход',
        'workspace.financialReport.item.currency': 'Валюта',
        'workspace.financialReport.item.netAmount': 'Чистая сумма',
        'workspace.financialReport.table.category': 'Категория',
        'workspace.financialReport.note':
            'Суммы рассчитываются по главной книге. Сторнирующие записи вычитаются из итогов категорий и сводки доходов/расходов; разные валюты отображаются отдельно.',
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
        'workspace.directory.pageTitle': "Рабочие пространства",
        'workspace.directory.brand': "Рабочие пространства Lenya",
        'workspace.directory.heading': "Ваши рабочие пространства",
        'workspace.directory.description': "Здесь отображаются только пространства, в которых у вашей учётной записи есть активное членство и подтверждённый доступ.",
        'workspace.directory.available': "Доступные пространства",
        'workspace.directory.listLabel': "Рабочие пространства, к которым у вас есть доступ",
        'workspace.directory.active': "Активное пространство",
        'workspace.directory.switching': "Переключение…",
        'workspace.directory.current': "Текущее пространство",
        'workspace.directory.switch': "Перейти в это пространство",
        'workspace.directory.emptyTitle': "Пока нет активных рабочих пространств",
        'workspace.directory.emptyDescription': "После создания пространства или принятия приглашения и активации членства оно появится здесь.",
        'workspace.directory.backToDashboard': "Вернуться на панель управления",
        'navigation.workspace': 'Навигация по рабочему пространству',
        'navigation.quick': 'Быстрая навигация',
        'navigation.openNavigation': 'Открыть навигацию',
        'navigation.collapseNavigation': 'Свернуть навигацию',
        'navigation.activeWorkspace': 'Активное пространство',
        'navigation.primary': 'Основная навигация',
        'navigation.adminClubManagement': 'Управление Lenya Club',
        'navigation.adminMissionManagement': 'Управление заданиями и наградами',
        'navigation.industryPackManagement': 'Управление отраслевым пакетом',
        'navigation.brandIdentity': 'Фирменный стиль',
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
        'navigation.adminOverview': 'Обзор панели администратора',
        'navigation.adminGrowth': 'Рост и маркетинг',
        'navigation.adminMissions': 'Задания и награды',
        'navigation.adminArticles': 'Публикация статей',
        'navigation.adminContent': 'Содержимое сайта',
        'navigation.adminMedia': 'Медиатека',
        'navigation.adminPlans': 'Тарифы и подписки',
        'navigation.adminLeads': 'Потенциальные клиенты',
        'navigation.adminCampaigns': 'Кампании',
        'navigation.adminExperiments': 'Эксперименты',
        'navigation.adminDemos': 'Демонстрационные сценарии',
        'navigation.adminMarketingAssistant': 'Маркетинговый помощник',
        'navigation.adminIndustries': 'Отрасли и категории',
        'navigation.current': 'Активно',
        'navigation.currentLocation': 'Вы здесь',
        'ai.formInteractive': 'Интерактивная форма',
        'ai.selectOption': 'Выберите вариант',
        'ai.requiredField': 'Это обязательное поле.',
        'ai.requiredFieldsSummary': 'Не заполнено обязательных полей: {count}.',
        'ai.reviewRequiredFields':
            'Заполните отмеченные поля перед запросом предварительного просмотра.',
        'ai.saveDraft': 'Сохранить черновик',
        'ai.preview': 'Проверить и просмотреть',
        'ai.savingDraft': 'Сохранение черновика…',
        'ai.autoSavingDraft': 'Черновик автоматически сохраняется…',
        'ai.autoSavedDraft': 'Изменения черновика сохранены автоматически.',
        'ai.unsavedDraftChanges': 'Есть несохранённые изменения',
        'ai.autoSaveFailed':
            'Не удалось автоматически сохранить. Нажмите «Сохранить черновик», чтобы повторить попытку.',
        'ai.preparingPreview': 'Подготовка предварительного просмотра…',
        'ai.previewReceived':
            'Сервер вернул обновлённый предварительный просмотр. Проверьте его.',
        'ai.draftSaved': 'Черновик сохранён. Операция не выполнялась.',
        'ai.previewFallbackTitle': 'Предварительный просмотр действия формы',
        'ai.previewResult': 'Результат предварительного просмотра',
        'ai.previewFallbackDetails':
            'Сервер вернул предварительный просмотр, но дополнительных сведений нет.',
        'tenant.members.title': 'Управление участниками аккаунта',
        'tenant.members.description':
            'Управляйте участниками этого Tenant. Приостановка не удаляет историю членства в рабочих пространствах и филиалах.',
        'tenant.members.active': 'Активен',
        'tenant.members.inactive': 'Неактивен',
        'tenant.members.suspend': 'Приостановить доступ к Tenant',
        'tenant.members.restore': 'Восстановить доступ к Tenant',
        'tenant.members.updating': 'Обновление…',
        'tenant.members.statusUpdated': 'Статус доступа участника обновлён.',
        'tenant.members.statusUpdateFailed': 'Не удалось обновить доступ участника. Проверьте права и подключение.',
        'tenant.members.disabledAccount':
            'Основной аккаунт отключён. Включите его в настройках безопасности перед восстановлением доступа к Tenant.',
        'tenant.members.workspaceSummary':
            '{active} активных пространств · {inactive} неактивных',
        'tenant.members.empty': 'Нет участников для отображения.',
        'tenant.members.owner': 'Владелец аккаунта',
        'tenant.members.member': 'Участник аккаунта',
        'ai.previewStatus': 'Статус',
        'ai.serverMissingFields': 'Незаполненные поля на сервере: {fields}',
        'ai.previewNotExecution':
            'Заполнение формы или просмотр результата не запускает операцию.',
        'ai.saveFailed': 'Не удалось сохранить черновик.',
        'workspace.item.001.title': 'Панель управления',
        'workspace.item.002.title': 'ИИ-помощник',
        'workspace.item.003.title': 'Создать бизнес-пространство',
        'workspace.item.004.title': 'Тарифы и функции',
        'workspace.item.005.title': 'Сравнить тарифы',
        'workspace.item.006.title': 'Уведомления',
        'workspace.item.007.title': 'Задания и награды',
        'workspace.item.008.title': 'Мой профиль',
        'workspace.item.009.title': 'Безопасность аккаунта',
        'workspace.item.010.title': 'Внешний вид',
        'workspace.item.011.title': 'Финансовый обзор',
        'workspace.item.012.title': 'Личные счета',
        'workspace.item.013.title': 'Операции',
        'workspace.item.014.title': 'Бюджетирование',
        'workspace.item.015.title': 'Цели накоплений',
        'workspace.item.016.title': 'Регулярные операции',
        'workspace.item.017.title': 'Финансовый календарь',
        'workspace.item.018.title': 'Личные отчёты',
        'workspace.item.019.title': 'Операционный центр',
        'workspace.item.020.title': 'Товары и услуги',
        'workspace.item.021.title': 'Складские запасы',
        'workspace.item.022.title': 'Продажи',
        'workspace.item.023.title': 'Закупки',
        'workspace.item.024.title': 'Быстрая продажа',
        'workspace.item.025.title': 'Контрагенты',
        'workspace.item.026.title': 'Касса',
        'workspace.item.027.title': 'API-токены',
        'workspace.item.028.title': 'Вебхуки',
        'workspace.item.029.title': 'Обмен данными',
        'workspace.item.030.title': 'СМС-сервис',
        'workspace.item.031.title': 'Обзор магазина',
        'workspace.item.032.title': 'Товары',
        'workspace.item.033.title': 'Запасы магазина',
        'workspace.item.034.title': 'Закупки магазина',
        'workspace.item.035.title': 'Продажи магазина',
        'workspace.item.036.title': 'Заказы',
        'workspace.item.037.title': 'Клиенты',
        'workspace.item.038.title': 'Поставщики',
        'workspace.item.039.title': 'Расширенный каталог',
        'workspace.item.040.title': 'Оплата закупок',
        'workspace.item.041.title': 'Отчёты магазина',
        'workspace.item.042.title': 'Производственный центр',
        'workspace.item.043.title': 'Проекты',
        'workspace.item.044.title': 'Периодические отчёты по проектам',
        'workspace.item.045.title': 'Финансовые счета',
        'workspace.item.046.title': 'Главная книга',
        'workspace.item.047.title': 'Бюджеты организации',
        'workspace.item.048.title': 'Управление чеками',
        'workspace.item.049.title': 'Сроки оплаты чеков',
        'workspace.item.050.title': 'Финансовые напоминания',
        'workspace.item.051.title': 'Налоговые счета',
        'workspace.item.052.title': 'Налогоплательщики и налоговые дела',
        'workspace.item.053.title': 'Налоговая память',
        'workspace.item.054.title': 'Кредиторская задолженность',
        'workspace.item.055.title': 'Дебиторская задолженность',
        'workspace.item.056.title': 'Банковская сверка',
        'workspace.item.057.title': 'Финансовые остатки',
        'workspace.item.058.title': 'Финансовый анализ',
        'workspace.item.059.title': 'Финансовые отчёты',
        'workspace.item.060.title': 'Клуб клиентов',
        'workspace.item.061.title': 'Центр расчёта зарплаты',
        'workspace.item.062.title': 'Составляющие зарплаты',
        'workspace.item.063.title': 'Учёт рабочего времени',
        'workspace.item.064.title': 'Отчёты по зарплате',
        'workspace.item.065.title': 'Корректировки зарплаты',
        'workspace.item.066.title': 'Пересмотр договоров',
        'workspace.item.067.title': 'Меню еды и напитков',
        'workspace.item.068.title': 'Зал и столы',
        'workspace.item.069.title': 'Касса и счета',
        'workspace.item.070.title': 'Очередь кухни',
        'workspace.item.071.title': 'Заказы ресторана',
        'workspace.item.072.title': 'Бронирование столов',
        'workspace.item.073.title': 'Отчёты ресторана',
        'workspace.item.074.title': 'Игровой центр',
        'workspace.item.075.title': 'Игровые сеансы',
        'workspace.item.076.title': 'Станции',
        'workspace.item.077.title': 'Тарифы',
        'workspace.item.078.title': 'Бронирования',
        'workspace.item.079.title': 'Лист ожидания',
        'workspace.item.080.title': 'Отчёты игрового центра',
        'workspace.item.081.title': 'Центр размещения',
        'workspace.item.082.title': 'Доступность',
        'workspace.item.083.title': 'Календарь доступности',
        'workspace.item.084.title': 'Бронирования проживания',
        'workspace.item.085.title': 'Новое бронирование',
        'workspace.item.086.title': 'Номера',
        'workspace.item.087.title': 'Типы номеров',
        'workspace.item.088.title': 'Тарифы',
        'workspace.item.089.title': 'Регистрация гостя',
        'workspace.item.090.title': 'Счёт и профиль гостя',
        'workspace.item.091.title': 'Обслуживание номеров',
        'workspace.item.092.title': 'Отчёты объекта размещения',
        'workspace.item.093.title': 'Настройки рабочего пространства',
        'workspace.item.094.title': 'Профиль организации',
        'workspace.item.095.title': 'Управление филиалами',
        'workspace.item.096.title': 'Участники и доступ',
        'workspace.item.097.title': 'Участники филиала',
        'workspace.item.098.title': 'Перемещения между филиалами',
        'workspace.item.099.title': 'Отчёты филиалов',
        'workspace.item.100.title': 'Обзор аренды',
        'workspace.item.101.title': 'Арендуемые активы',
        'workspace.item.102.title': 'Бронирования аренды',
        'workspace.item.103.title': 'Договоры аренды',
        'featureDiscovery.navigation.title': 'Центр возможностей',
        'featureDiscovery.navigation.description':
            'Просматривайте функции, доступные этой учётной записи и активному пространству с учётом роли, прав и тарифа.',
        'featureDiscovery.title': 'Центр возможностей',
        'featureDiscovery.description':
            'Просматривайте инструменты, доступные в активном рабочем пространстве, и переходите к нужной функции.',
        'featureDiscovery.scopeLabel':
            'Доступность зависит от аккаунта, роли и текущего тарифа',
        'featureDiscovery.availableCount': 'Доступно функций: {count}',
        'featureDiscovery.visibleCount': 'Найдено функций: {count}',
        'featureDiscovery.searchPlaceholder':
            'Поиск функций, инструментов или разделов…',
        'featureDiscovery.allGroups': 'Все разделы',
        'featureDiscovery.pinnedHeading': 'Закреплённые функции',
        'featureDiscovery.recentHeading': 'Недавно открытые',
        'featureDiscovery.frequentHeading': 'Часто открываемые через навигацию',
        'featureDiscovery.availableHeading': 'Доступные функции',
        'featureDiscovery.openCount': 'Открыто через навигацию: {count}',
        'featureDiscovery.pin': 'Закрепить',
        'featureDiscovery.unpin': 'Открепить',
        'featureDiscovery.pinSaved': 'Функция закреплена.',
        'featureDiscovery.unpinSaved': 'Закрепление снято.',
        'featureDiscovery.pinFailed':
            'Не удалось сохранить закрепление. Повторите попытку.',
        'featureDiscovery.copyLink': 'Скопировать внутреннюю ссылку',
        'featureDiscovery.linkCopied': 'Внутренняя ссылка скопирована.',
        'featureDiscovery.copyFailed':
            'Не удалось скопировать внутреннюю ссылку. Повторите попытку.',
        'featureDiscovery.emptyTitle': 'Функции не найдены',
        'featureDiscovery.emptyDescription':
            'Измените поисковый запрос или выбранный раздел.',
        'featureDiscovery.noWorkspace':
            'Инструменты рабочего пространства появятся после выбора активного пространства с доступом.',
        'featureDiscovery.branchSetupRequired':
            'Перед открытием инструмента настройте активный филиал.',
        'workspace.group.01.title': 'Рабочее пространство',
        'workspace.group.02.title': 'Аккаунт',
        'workspace.group.03.title': 'Личные финансы',
        'workspace.group.04.title': 'Операции',
        'workspace.group.05.title': 'Интеграции',
        'workspace.group.06.title': 'Магазин',
        'workspace.group.07.title': 'Производство',
        'workspace.group.08.title': 'Проекты',
        'workspace.group.09.title': 'Финансы и учёт',
        'workspace.group.10.title': 'Лояльность клиентов',
        'workspace.group.11.title': 'Зарплата',
        'workspace.group.12.title': 'Игровой центр',
        'workspace.group.13.title': 'Размещение',
        'workspace.group.14.title': 'Организация',
        'navigation.skipToMain': 'Перейти к основному содержимому',
        'navigation.goDashboard': 'Перейти на панель Lenya',
        'navigation.commandCenter': 'Центр команд',
        'navigation.switchTenant':
            'Сменить пространство аккаунта; текущее: {tenant}',
        'navigation.selectTenant': 'Выбрать пространство аккаунта',
        'navigation.commandCenterEyebrow': 'Центр команд Lenya',
        'navigation.commandCenterTitle': 'Все инструменты в одном месте',
        'navigation.commandCenterDescription':
            'Ищите доступные функции рабочего пространства и открывайте разрешённые разделы напрямую. Показаны только доступные маршруты.',
        'navigation.shortcutsActive': 'Активных ярлыков: {count}',
        'navigation.searchPlaceholder': 'Поиск функций, разделов или действий…',
        'navigation.searchResultCount': 'Найдено ярлыков: {count}',
        'navigation.globalSearchResults': 'Результаты глобального поиска',
        'navigation.globalSearchLoading': 'Поиск по доступному содержимому…',
        'navigation.globalSearchError': 'Глобальный поиск временно недоступен.',
        'navigation.globalSearchEmpty':
            'Совпадений в доступном содержимом не найдено.',
        'navigation.globalSearchCount': 'Доступных результатов: {count}',
        'navigation.globalSearchType.documentation': 'Руководство',
        'navigation.globalSearchType.project': 'Проект',
        'navigation.globalSearchType.file': 'Файл проекта',
        'navigation.globalSearchType.person': 'Участник пространства',
        'navigation.globalSearchType.conversation': 'Беседа',
        'navigation.searchShortcuts': 'Поиск ярлыков Lenya',
        'navigation.emptySearchTitle': 'Ничего не найдено',
        'navigation.emptySearchDescription':
            'Попробуйте другую фразу или сократите название раздела.',
        'navigation.clearSearch': 'Очистить поиск',
        'navigation.permissionScope':
            'Доступ определяется активным рабочим пространством.',
        'navigation.keyboardShortcut': 'Сочетание клавиш: Ctrl / ⌘ + K',
        'navigation.pinnedShortcuts': 'Закреплённые ярлыки',
        'navigation.recentShortcuts': 'Недавно использованные',
        'navigation.frequentShortcuts': 'Часто используемые ярлыки',
        'navigation.pinShortcut': 'Закрепить «{title}»',
        'navigation.unpinShortcut': 'Открепить «{title}»',
        'navigation.shortcutPinned': 'Ярлык «{title}» закреплён.',
        'navigation.shortcutUnpinned': 'Ярлык «{title}» откреплён.',
        'navigation.pinError':
            'Не удалось сохранить ярлык. Можно закрепить не более 12 ярлыков.',
        'workspace.group.cafe.title': 'Управление кафе',
        'workspace.group.restaurant.title': 'Управление рестораном',
        'workspace.group.restaurant.description':
            'Работа филиала, столы, заказы и кухня',
        'workspace.group.gaming.title': 'Управление игровым центром',
        'workspace.group.gaming.description':
            'Станции, сеансы, тарифы и бронирования',
        'workspace.group.hospitality.title': 'Управление размещением',
        'workspace.group.hospitality.description':
            'Номера, приём, бронирования и уборка',
        'dashboard.title': 'Главная Lenya',
        'dashboard.breadcrumb': 'Главная Lenya',
        'dashboard.profile.kicker': 'Личный профиль',
        'dashboard.profile.account': 'Мой аккаунт',
        'dashboard.profile.subtitle': 'Ваш личный раздел в экосистеме Lenya',
        'dashboard.profile.email': 'Электронная почта аккаунта',
        'dashboard.profile.emailUnverified':
            'Адрес электронной почты ещё не подтверждён',
        'dashboard.profile.joined': 'Участник с',
        'dashboard.profile.localTime': 'Местное время',
        'dashboard.profile.edit': 'Изменить профиль',
        'dashboard.layout.title': 'Макет панели',
        'dashboard.layout.description':
            'Меняйте порядок карточек или скрывайте их. Макет сохраняется только для вашей учётной записи.',
        'dashboard.layout.done': 'Завершить редактирование',
        'dashboard.layout.customize': 'Настроить',
        'dashboard.layout.editorHint':
            'Перетаскивайте карточки за маркер или используйте кнопки вверх и вниз.',
        'dashboard.layout.undo': 'Отменить',
        'forms.validation.required': 'Поле «{field}» обязательно.',
        'forms.validation.email': 'Введите корректный адрес электронной почты.',
        'forms.validation.phone': 'Введите корректный номер телефона.',
        'forms.validation.number':
            'Поле «{field}» должно содержать корректное число.',
        'forms.validation.decimal':
            'Поле «{field}» должно содержать не более {maxIntegerDigits} цифр до запятой и {decimalPlaces} знаков после запятой.',
        'forms.validation.date': 'Введите корректную дату для поля «{field}».',
        'forms.validation.minLength':
            'Поле «{field}» должно содержать не менее {min} символов.',
        'forms.validation.maxLength':
            'Поле «{field}» должно содержать не более {max} символов.',
        'forms.validation.min':
            'Значение поля «{field}» должно быть не меньше {min}.',
        'forms.validation.max':
            'Значение поля «{field}» должно быть не больше {max}.',
        'forms.validation.afterOrEqual':
            'Поле «{field}» должно быть не раньше поля «{other}».',
        'forms.validation.matches':
            'Поле «{field}» не совпадает с полем «{other}».',
        'forms.validation.different':
            'Поле «{field}» должно отличаться от «{other}».',
        'forms.validation.summary':
            'Форма заполнена не полностью или содержит недопустимые значения. Проверьте отмеченные поля.',
        'forms.field.projectTitle': 'Название проекта',
        'forms.field.categoryName': 'Название категории',
        'forms.field.categoryType': 'Тип категории',
        'financialCategoryPicker.add': 'Добавить категорию',
        'financialCategoryPicker.close': 'Закрыть',
        'financialCategoryPicker.saving': 'Сохранение…',
        'financialCategoryPicker.save': 'Сохранить категорию',
        'financialCategoryPicker.search': 'Поиск категорий',
        'financialCategoryPicker.searchPlaceholder': 'Поиск категорий…',
        'financialCategoryPicker.empty':
            'Категория с таким названием не найдена.',
        'financialCategoryPicker.chooseIcon': 'Выбрать значок',
        'financialCategoryPicker.chooseColor': 'Выбрать цвет',
        'financialCategoryPicker.income': 'Категория доходов',
        'financialCategoryPicker.expense': 'Категория расходов',
        'financialCategoryPicker.icon.house': 'Дом',
        'financialCategoryPicker.icon.utensils': 'Еда и рестораны',
        'financialCategoryPicker.icon.car-front': 'Автомобиль и транспорт',
        'financialCategoryPicker.icon.heart-pulse': 'Здоровье и лечение',
        'financialCategoryPicker.icon.graduation-cap': 'Образование',
        'financialCategoryPicker.icon.gamepad-2': 'Развлечения и игры',
        'financialCategoryPicker.icon.lightbulb': 'Коммунальные услуги и счета',
        'financialCategoryPicker.icon.shirt': 'Одежда',
        'financialCategoryPicker.icon.smartphone': 'Мобильный телефон',
        'financialCategoryPicker.icon.plane': 'Путешествия',
        'financialCategoryPicker.icon.briefcase-business': 'Бизнес',
        'financialCategoryPicker.icon.gift': 'Подарки',
        'financialCategoryPicker.icon.wallet': 'Кошелёк',
        'financialCategoryPicker.icon.shapes': 'Другое',
        'financialCategoryPicker.color.teal': 'Бирюзовый',
        'financialCategoryPicker.color.amber': 'Янтарный',
        'financialCategoryPicker.color.blue': 'Синий',
        'financialCategoryPicker.color.rose': 'Розовый',
        'financialCategoryPicker.color.violet': 'Фиолетовый',
        'financialCategoryPicker.color.cyan': 'Голубой',
        'financialCategoryPicker.color.green': 'Зелёный',
        'financialCategoryPicker.color.pink': 'Розовый',
        'financialCategoryPicker.color.slate': 'Сланцевый',

        'branch.field.name': 'Название филиала',
        'branch.field.phone': 'Телефон',
        'branch.field.email': 'Электронная почта',
        'branch.field.countryCode': 'Код страны (2 буквы)',
        'branch.field.province': 'Область / регион',
        'branch.field.city': 'Город',
        'branch.field.address': 'Адрес',
        'branch.field.postalCode': 'Почтовый индекс',
        'branch.validation.fixErrors':
            'В форме есть ошибки. Проверьте отмеченные поля и повторите попытку.',
        'ledger.field.type': 'Тип операции',
        'ledger.field.amount': 'Сумма',
        'ledger.field.currency': 'Валюта',
        'ledger.field.account': 'Финансовый счёт',
        'ledger.field.sourceAccount': 'Счёт списания',
        'ledger.field.destinationAccount': 'Счёт зачисления',
        'ledger.field.category': 'Категория',
        'ledger.field.branch': 'Филиал',
        'ledger.field.costCenter': 'Центр затрат',
        'ledger.field.occurredAt': 'Дата и время операции',
        'ledger.field.description': 'Описание',
        'ledger.field.categoryName': 'Название категории',
        'ledger.field.costCenterName': 'Название центра затрат',
        'ledger.type.income': 'Доход',
        'ledger.type.expense': 'Расход',
        'ledger.type.transfer': 'Перевод',
        'ledger.validation.fixErrors':
            'Форма заполнена не полностью или содержит недопустимые значения. Проверьте отмеченные поля.',
        'forms.field.branch': 'Филиал',
        'forms.field.client': 'Заказчик',
        'forms.field.contractor': 'Генеральный подрядчик',
        'forms.field.costCenter': 'Центр затрат',
        'forms.field.location': 'Место проекта',
        'forms.field.startsOn': 'Дата начала',
        'forms.field.endsOn': 'Дата окончания',
        'forms.field.budget': 'Бюджет',
        'forms.field.inviteEmail': 'Электронная почта приглашённого',
        'forms.field.role': 'Роль',
        'forms.field.customRoleName': 'Название роли',
        'forms.field.rolePermissions': 'Разрешения роли',
        'forms.field.workspaceUser': 'Пользователь рабочего пространства',
        'forms.field.branchRole': 'Роль в филиале',
        'forms.field.accountName': 'Название счёта',
        'forms.field.accountType': 'Тип счёта',
        'forms.field.bankInstitution': 'Банк или учреждение',
        'forms.field.referenceHint': 'Отображаемый идентификатор',
        'forms.field.sharedAccount': 'Связанный личный счёт',
        'forms.field.budgetName': 'Название бюджета',
        'forms.field.budgetCeiling': 'Лимит бюджета',
        'forms.field.periodStart': 'Начало периода',
        'forms.field.periodEnd': 'Конец периода',
        'forms.field.amount': 'Сумма',
        'forms.field.financialAccount': 'Счёт списания',
        'forms.field.destinationAccount': 'Счёт назначения',
        'forms.field.category': 'Категория',
        'forms.field.currency': 'Валюта',
        'forms.field.occurredAt': 'Дата и время',
        'forms.field.description': 'Описание',
        'forms.field.transactionType': 'Тип операции',
        'forms.validation.minItems':
            'Поле «{field}» должно содержать не менее {min} элементов.',
        'forms.validation.maxItems':
            'Поле «{field}» не должно содержать более {max} элементов.',
        'forms.validation.maxItemLength':
            'Каждый элемент поля «{field}» не должен превышать {max} символов.',
        'forms.validation.uniqueItems':
            'Поле «{field}» не должно содержать повторяющиеся значения.',
        'dashboard.layout.redo': 'Повторить',
        'dashboard.layout.revert': 'Вернуться к сохранённому макету',
        'dashboard.layout.reset': 'Сбросить макет',
        'dashboard.layout.save': 'Сохранить макет',
        'dashboard.layout.saved': 'Макет панели сохранён.',
        'dashboard.layout.saveError': 'Не удалось сохранить макет панели.',
        'dashboard.layout.widgetMoved':
            '{title} перемещён на позицию {position}.',
        'dashboard.layout.widgetShown': '{title} теперь отображается.',
        'dashboard.layout.widgetHidden': '{title} теперь скрыт.',
        'dashboard.layout.layoutReset':
            'Макет восстановлен до расположения по умолчанию.',
        'dashboard.layout.moveUp': 'Переместить «{title}» вверх',
        'dashboard.layout.moveDown': 'Переместить «{title}» вниз',
        'dashboard.layout.widthHalf': 'Половина ширины',
        'dashboard.layout.widthFull': 'Полная ширина',
        'dashboard.layout.setHalfWidth': 'Половина ширины для «{title}»',
        'dashboard.layout.setFullWidth': 'Полная ширина для «{title}»',
        'dashboard.layout.widgetWidthChanged':
            'Ширина «{title}» изменена: {size}.',
        'dashboard.layout.show': 'Показать',
        'dashboard.layout.hide': 'Скрыть',
        'dashboard.layout.hideWidget': 'Скрыть карточку «{title}»',
        'dashboard.layout.showWidget': 'Показать карточку «{title}»',
        'dashboard.layout.drag': 'Переместить «{title}»',
        'dashboard.layout.widget.profile': 'Личный профиль',
        'dashboard.layout.widget.activity': 'Календарь активности',
        'dashboard.layout.widget.onboarding': 'Начало работы',
        'dashboard.layout.widget.active': 'Активные рабочие пространства',
        'dashboard.layout.widget.insights': 'Обзор активности',
        'dashboard.layout.widget.quickAccess': 'Быстрый доступ',
        'dashboard.layout.profile': 'Профиль макета',
        'dashboard.layout.profileDefault': 'По умолчанию',
        'dashboard.layout.profileName': 'Название профиля',
        'dashboard.layout.profileCreate': 'Создать профиль',
        'dashboard.layout.profileDelete': 'Удалить профиль',
        'dashboard.layout.profileLimit':
            'Можно сохранить не более пяти профилей макета.',
        'dashboard.layout.profileNewName': 'Новый макет',
        'dashboard.achievements.title': 'Полученные достижения',
        'dashboard.achievements.all': 'Все задания',
        'dashboard.achievements.award': 'Показать достижение: {title}',
        'dashboard.achievements.points': '{count} баллов',
        'dashboard.achievements.completed': 'Выполнено',
        'dashboard.achievements.fallback': 'Это задание успешно выполнено.',
        'dashboard.achievements.completedAt': 'Дата выполнения:',
        'dashboard.achievements.empty':
            'В аккаунте пока нет подтверждённых достижений. Выполняйте задания Lenya, чтобы получить значки в этом разделе.',
        'dashboard.active.kicker': 'Активность',
        'dashboard.active.title': 'Мои самые активные бизнес-пространства',
        'dashboard.active.description':
            'На основе успешных действий за последние 30 дней.',
        'dashboard.active.range': 'Последние 30 дней',
        'dashboard.active.count': 'Подтверждённая активность',
        'dashboard.active.days': 'Активные дни',
        'dashboard.active.lastActivity': 'Последняя активность:',
        'dashboard.active.enter': 'Открыть бизнес-пространство',
        'dashboard.active.emptyTitle': 'Пока нет активности для рейтинга',
        'dashboard.active.emptyDescription':
            'После подтверждённых действий в доступных вам бизнес-пространствах самые активные из них появятся здесь.',
        'dashboard.insights.kicker': 'Обзор показателей',
        'dashboard.insights.title': 'Аналитика моего аккаунта',
        'dashboard.insights.period': 'Активность за последние 30 дней',
        'dashboard.insights.workspaces.title': 'Доступные пространства',
        'dashboard.insights.workspaces.caption':
            'Активные пространства, к которым у вас есть доступ',
        'dashboard.insights.activities.title': 'Подтверждённые действия',
        'dashboard.insights.activities.caption': 'Действия, выполненные вами',
        'dashboard.insights.days.title': 'Активные дни',
        'dashboard.insights.days.caption': 'Дни с подтверждённой активностью',
        'dashboard.insights.missions.title': 'Выполненные задания',
        'dashboard.insights.missions.caption':
            'Выполнения, записанные в аккаунте',
        'dashboard.quick.kicker': 'Доступные инструменты',
        'dashboard.quick.title': 'Быстрый доступ',
        'dashboard.quick.description':
            'Ярлыки выбраны с учётом разрешений активного рабочего пространства.',
        'dashboard.workspace.groupEmpty': 'Пока нет: {title}.',
        'dashboard.workspace.accountLabel': 'Выбранный аккаунт',
        'dashboard.workspace.subscriptionLabel': 'Текущая подписка',
        'dashboard.workspace.subscriptionSummary':
            'План {plan} · Статус {status}',
        'dashboard.workspace.subscriptionUnavailable':
            'Информация о подписке недоступна',
        'dashboard.workspace.plans': 'Планы',
        'dashboard.workspace.emptyTitle': 'Нет активного рабочего пространства',
        'dashboard.workspace.archivedDescription':
            'Архивные пространства доступны в отдельном разделе архива. При наличии разрешений их можно восстановить.',
        'dashboard.workspace.createDescription':
            'Для начала создайте своё первое бизнес-пространство. Данные организации и филиалов можно настроить позже.',
        'dashboard.workspace.plansDescription':
            'Посмотрите доступные планы, чтобы узнать об условиях создания бизнес-пространств.',
        'dashboard.workspace.createFirst': 'Создать первый бизнес',
        'workspace.create.field.name': 'Название рабочего пространства',
        'workspace.create.field.profile': 'Вид деятельности',
        'workspace.create.field.organizationName': 'Название организации',
        'workspace.create.field.legalName': 'Юридическое название',
        'workspace.create.field.businessType': 'Тип бизнеса',
        'workspace.create.field.industryType': 'Отрасль',
        'workspace.create.field.contractingType': 'Тип договора',
        'workspace.create.field.registrationNumber': 'Регистрационный номер',
        'workspace.create.field.taxId': 'Налоговый идентификатор',
        'workspace.create.field.email': 'Электронная почта',
        'workspace.create.field.phone': 'Телефон',
        'workspace.create.field.website': 'Веб-сайт',
        'workspace.create.field.countryCode': 'Код страны',
        'workspace.create.field.province': 'Область / регион',
        'workspace.create.field.city': 'Город',
        'workspace.create.field.address': 'Адрес',
        'workspace.create.field.postalCode': 'Почтовый индекс',
        'workspace.create.field.timezone': 'Часовой пояс',
        'workspace.create.field.currency': 'Валюта',
        'workspace.create.field.optionalModules': 'Дополнительные модули',
        'brand.field.displayName': 'Отображаемое название бренда',
        'brand.field.slogan': 'Слоган бренда',
        'brand.field.description': 'Описание бизнеса',
        'brand.upload.required': 'Выберите файл изображения логотипа.',
        'brand.upload.invalidType':
            'Допускаются только изображения JPEG, PNG или WebP.',
        'brand.upload.tooLarge':
            'Размер файла логотипа не должен превышать 5 МБ.',
        'apiTokens.field.name': 'Название подключения',
        'apiTokens.field.scopes': 'Разрешения токена',
        'apiTokens.field.expiresAt': 'Срок действия',
        'chequeReminders.field.cheque': 'Чек',
        'chequeReminders.field.remindOn': 'Дата напоминания',
        'chequeReminders.field.note': 'Примечание',
        'chequeReminders.status.pending': 'Ожидает',
        'chequeReminders.status.completed': 'Выполнено',
        'chequeReminders.status.cancelled': 'Отменено',
        'chequeReminders.confirm.complete':
            'Отметить напоминание по чеку {cheque} как выполненное? Это окончательный статус.',
        'chequeReminders.confirm.cancel':
            'Отменить напоминание по чеку {cheque}? История будет сохранена.',
        'chequeReminders.action.completed':
            'Напоминание по чеку {cheque} отмечено как выполненное.',
        'chequeReminders.action.cancelled':
            'Напоминание по чеку {cheque} отменено; история сохранена.',
        'chequeReminders.action.failed':
            'Не удалось изменить статус напоминания. Проверьте его состояние и права доступа.',
        'chequeReminders.inbox.markRead': 'Отметить как прочитанное',
        'chequeReminders.inbox.readSuccess':
            'Уведомление о напоминании отмечено как прочитанное.',
        'chequeReminders.inbox.readFailed':
            'Не удалось отметить уведомление как прочитанное. Повторите попытку.',
        'chequeReminders.create.submit': 'Создать напоминание',
        'chequeReminders.create.saving': 'Сохранение…',
        'chequeReminders.create.success': 'Напоминание о сроке чека создано.',
        'chequeReminders.create.failed':
            'Не удалось создать напоминание. Проверьте форму и права доступа.',
        'chequeReminders.action.complete': 'Выполнено',
        'chequeReminders.action.cancel': 'Отменить',
        'chequeReminders.action.saving': 'Сохранение…',
        'cheques.field.direction': 'Направление чека',
        'cheques.field.chequeBook': 'Чековая книжка',
        'cheques.field.account': 'Банковский счёт',
        'cheques.field.branch': 'Филиал',
        'cheques.field.search': 'Поиск',
        'cheques.field.status': 'Статус чека',
        'cheques.field.perPage': 'Элементов на странице',
        'cheques.field.number': 'Номер чека',
        'cheques.field.bank': 'Банк',
        'cheques.field.party': 'Получатель / эмитент',
        'cheques.field.amount': 'Сумма',
        'cheques.field.currency': 'Валюта',
        'cheques.field.exchangeRate': 'Обменный курс',
        'cheques.field.issueDate': 'Дата выдачи',
        'cheques.field.dueDate': 'Срок платежа',
        'cheques.field.payable': 'ID документа к оплате',
        'cheques.field.receivable': 'ID документа к получению',
        'cheques.field.reference': 'Ссылка',
        'cheques.field.note': 'Примечание',
        'cheques.field.firstNumber': 'Первый номер',
        'cheques.field.lastNumber': 'Последний номер',
        'cheques.field.accountReference':
            'Несекретный идентификатор / последние четыре цифры',
        'cheques.field.series': 'Серия',
        'cheques.field.holderName': 'Имя нового держателя',
        'cheques.field.holderReference': 'Идентификатор держателя',
        'cheques.field.transferType': 'Тип передачи',
        'cheques.validation.numberOrder':
            'Последний номер должен быть больше или равен первому.',
        'cheques.validation.numberFormat':
            'Номер чека может содержать только английские буквы, цифры и дефисы.',
        'cheques.validation.currency':
            'Код валюты должен состоять ровно из трёх заглавных английских букв.',
        'cheques.validation.accountReferenceDigits':
            'Идентификатор счёта не должен содержать более четырёх цифр. Не вводите полный номер счёта.',
        'cheques.validation.bookRange':
            'Диапазон чековой книжки не может превышать 10 000 листов.',
        'cheques.validation.holderDifferent':
            'Новый держатель должен отличаться от текущего держателя.',
        'cheques.validation.holderReferenceDigits':
            'Идентификатор держателя не должен содержать более четырёх цифр. Не вводите полный или конфиденциальный идентификатор.',
        'cheques.validation.allocationSum':
            'Общая сумма распределения должна точно равняться сумме чека.',
        'cheques.validation.allocationUnique':
            'Каждый документ можно выбрать в распределении только один раз.',
        'cheques.direction.incoming': 'полученный',
        'cheques.direction.outgoing': 'выданный',
        'cheques.confirm.settle':
            'Завершить погашение {direction} чека {cheque}, записав операцию в главную книгу? Это повлияет на финансовый учёт.',
        'cheques.confirm.settleAllocations':
            'Завершить многодокументное погашение чека {cheque} по {count} документам на точную сумму {amount} {currency}?',
        'cheques.confirm.reverseSettlement':
            'Отменить погашение чека {cheque}, создав обратную запись в главной книге? Это повлияет на финансовый учёт.',
        'cheques.settlement.recorded':
            'Погашение чека {cheque} записано в главную книгу.',
        'cheques.settlement.failed':
            'Не удалось погасить чек. Проверьте его статус и финансовые права.',
        'cheques.settlement.allocated':
            'Распределения по чеку {cheque} записаны в главную книгу.',
        'cheques.settlement.reversed':
            'Сторнирование погашения чека {cheque} записано в главную книгу.',
        'cheques.field.reversalReason': 'Причина отмены погашения',
        'cheques.holder.transferType.endorsement': 'Индоссамент',
        'cheques.holder.transferType.custody': 'Передача на хранение',
        'cheques.confirm.holderTransfer':
            'Передать чек {cheque} от держателя {from} держателю {to} способом «{type}»? Действие будет записано в историю чека.',
        'cheques.holder.transferred':
            'Передача держателя чека {cheque} зарегистрирована.',
        'cheques.holder.transferFailed':
            'Не удалось зарегистрировать передачу держателя. Проверьте статус чека и финансовые разрешения.',
        'cheques.calendar.confirm.disableOverride':
            'Отключить исключение календаря «{label}» на дату {date}? Для дня снова будет действовать политика календаря по умолчанию.',
        'cheques.status.registered': 'Зарегистрирован',
        'cheques.status.deposited': 'Передан в банк',
        'cheques.status.issued': 'Выписан',
        'cheques.status.cleared': 'Погашен',
        'cheques.status.returned': 'Возвращён',
        'cheques.status.voided': 'Аннулирован',
        'cheques.confirm.transition':
            'Изменить статус чека {cheque} с «{from}» на «{to}»? Изменение будет сохранено в истории.',
        'cheques.status.updated': 'Статус чека {cheque} изменён на «{status}».',
        'cheques.status.updateFailed':
            'Статус чека не изменён. Проверьте его текущее состояние и финансовые разрешения.',
        'cheques.field.printTemplate': 'Название шаблона печати',
        'cheques.field.paperSize': 'Размер бумаги',
        'cheques.field.headerText': 'Текст заголовка',
        'cheques.field.footerText': 'Текст нижнего колонтитула',
        'cheques.field.workingDays': 'Рабочие дни',
        'cheques.field.calendarDate': 'Дата исключения',
        'cheques.field.calendarLabel': 'Название исключения',
        'cheques.field.calendarStatus': 'Статус дня',
        'cheques.calendar.title': 'Рабочий календарь пространства',
        'cheques.calendar.description':
            'Общие рабочие дни для расчёта и переноса сроков чеков в этом рабочем пространстве.',
        'cheques.calendar.defaultPolicy':
            'Пока календарь не настроен, все семь дней считаются рабочими.',
        'cheques.calendar.adjustmentPolicy':
            'Срок, выпавший на нерабочий день, переносится на следующий рабочий день.',
        'cheques.calendar.saveWorkingDays': 'Сохранить рабочие дни',
        'cheques.calendar.overrideTitle': 'Исключения календаря',
        'cheques.calendar.addOverride': 'Сохранить исключение',
        'cheques.calendar.workingDay': 'Рабочий день',
        'cheques.calendar.holiday': 'Нерабочий день',
        'cheques.calendar.disableOverride': 'Отключить исключение',
        'cheques.calendar.noOverrides': 'Исключения календаря не добавлены.',
        'cheques.calendar.history': 'История изменений календаря',
        'cheques.calendar.noEvents':
            'Изменения календаря ещё не зарегистрированы.',
        'cheques.calendar.updatedAt': 'Последнее обновление',
        'cheques.calendar.readOnly':
            'Изменять общий календарь может только финансовый администратор рабочего пространства.',
        'cheques.calendar.requiresDays':
            'Сначала сохраните еженедельные рабочие дни, затем добавляйте исключения.',
        'cheques.calendar.event.created': 'Рабочий календарь создан',
        'cheques.calendar.event.workingDaysUpdated':
            'Еженедельные рабочие дни обновлены',
        'cheques.calendar.event.overrideCreated':
            'Добавлено исключение календаря',
        'cheques.calendar.event.overrideUpdated':
            'Исключение календаря обновлено',
        'cheques.calendar.event.overrideReactivated':
            'Исключение календаря повторно включено',
        'cheques.calendar.event.overrideDisabled':
            'Исключение календаря отключено',
        'cheques.calendar.weekday.monday': 'Понедельник',
        'cheques.calendar.weekday.tuesday': 'Вторник',
        'cheques.calendar.weekday.wednesday': 'Среда',
        'cheques.calendar.weekday.thursday': 'Четверг',
        'cheques.calendar.weekday.friday': 'Пятница',
        'cheques.calendar.weekday.saturday': 'Суббота',
        'cheques.calendar.weekday.sunday': 'Воскресенье',
        'cheques.calendar.savedDays': 'Рабочие дни сохранены.',
        'cheques.calendar.savedOverride': 'Исключение календаря сохранено.',
        'cheques.calendar.disabledOverride': 'Исключение календаря отключено.',
        'cheques.calendar.disableFailed':
            'Не удалось отключить исключение. Обновите календарь и повторите попытку.',
        'branchTransfers.field.destinationBranch': 'Филиал назначения',
        'branchTransfers.field.reason': 'Причина перемещения',
        'branchTransfers.field.notes': 'Дополнительные примечания',
        'branchTransfers.field.items': 'Позиции перемещения',
        'branchTransfers.field.product': 'Товар',
        'branchTransfers.field.sourceWarehouse': 'Склад отправления',
        'branchTransfers.field.destinationWarehouse': 'Склад назначения',
        'branchTransfers.field.quantity': 'Количество',
        'branchTransfers.validation.duplicateItem':
            'Одну и ту же комбинацию товара и склада можно добавить только один раз в перемещение.',
        'branchTransfers.validation.maxItems':
            'Перемещение может содержать не более 100 позиций.',
        'branchTransfers.validation.reasonMax':
            'Причина отклонения или отмены не должна превышать 2 000 символов.',
        'financialPayment.field.amount': 'Сумма платежа / поступления',
        'financialPayment.field.account': 'Финансовый счёт',
        'financialPayment.field.exchangeRate': 'Курс к базовой валюте',
        'financialPayment.field.note': 'Примечание к платежу / поступлению',
        'financialPayment.purchase.confirm':
            'Записать в главную книгу платёж {amount} {currency} по заказу на закупку {order}?',
        'financialPayment.purchase.result.saved':
            'Платёж записан в главную книгу.',
        'financialPayment.purchase.result.failed':
            'Платёж не записан. Проверьте остаток заказа, финансовые права и ошибки сервера.',
        'operations.cash.confirm.openShift':
            'Открыть кассовую смену с начальным остатком {amount} {currency}?',
        'operations.cash.confirm.movement.in':
            'Зарегистрировать поступление {amount} {currency} для смены №{shift}?',
        'operations.cash.confirm.movement.out':
            'Зарегистрировать выплату {amount} {currency} из смены №{shift}?',
        'operations.cash.confirm.closeShift':
            'Закрыть кассовую смену №{shift}? Итоговый подсчёт и разница остатка будут сохранены в истории.',
        'operations.cash.result.opened': 'Кассовая смена открыта.',
        'operations.cash.result.movement.in':
            'Поступление в кассу зарегистрировано.',
        'operations.cash.result.movement.out':
            'Выплата из кассы зарегистрирована.',
        'operations.cash.result.closed':
            'Кассовая смена закрыта; итоговый подсчёт сохранён в истории.',
        'operations.cash.result.alreadyRecorded':
            'Это кассовое движение уже зарегистрировано. Обновите список смен и не отправляйте его повторно.',
        'operations.result.processing': 'Операция выполняется…',
        'operations.result.saved': 'Операция успешно завершена.',
        'operations.result.validationFailed': 'Проверка данных не пройдена.',
        'operations.result.receiptMissingAmount':
            'Укажите количество или вес для приёмки.',
        'operations.result.posInvalidAmount':
            'Итоговая сумма POS должна быть больше нуля.',
        'operations.result.purchaseReturnInvalidQuantity':
            'Укажите допустимое количество возврата поставщику, не превышающее оставшееся количество для возврата по каждой позиции.',
        'operations.result.purchaseReturnFinancialRequired':
            'Для регистрации возврата средств от поставщика укажите положительную сумму, финансовый счёт и категорию доходов.',
        'operations.result.purchaseReturnNoItems':
            'Не выбраны позиции для возврата поставщику.',
        'operations.result.saleReturnInvalidQuantity':
            'Укажите допустимое количество возврата от клиента, не превышающее оставшееся количество для возврата по каждой позиции.',
        'operations.result.saleReturnFinancialRequired':
            'Для регистрации возврата средств клиенту укажите положительную сумму, финансовый счёт и категорию расходов.',
        'operations.result.saleReturnNoItems':
            'Не выбраны позиции для возврата от клиента.',
        'financialPayment.receivable.status.open': 'Открыта',
        'financialPayment.receivable.status.partiallyPaid': 'Частично получено',
        'financialPayment.receivable.status.paid': 'Погашена',
        'financialPayment.payable.status.draft': 'Черновик',
        'financialPayment.payable.status.open': 'Открытая задолженность',
        'financialPayment.payable.status.partiallyPaid': 'Частично оплачено',
        'financialPayment.payable.status.paid': 'Оплачено',
        'financialPayment.payable.status.cancelled': 'Нет остатка к оплате',
        'financialPayment.receivable.received':
            'Поступление и запись погашения по дебиторской задолженности {number} зарегистрированы.',
        'financialPayment.receivable.receiveFailed':
            'Не удалось зарегистрировать поступление. Проверьте сумму, валюту и счёт.',
        'financialPayment.payable.posted':
            'Документ задолженности {number} зарегистрирован в главной книге.',
        'financialPayment.payable.postFailed':
            'Не удалось зарегистрировать задолженность. Проверьте курс валюты и финансовые разрешения.',
        'financialPayment.payable.paymentRecorded':
            'Платёж по задолженности {number} зарегистрирован.',
        'financialPayment.payable.paymentFailed':
            'Не удалось зарегистрировать платёж. Проверьте остаток, валюту счёта и курс.',
        'financialPayment.paymentStatus.recorded': 'Платёж зарегистрирован',
        'financialPayment.paymentStatus.reversed': 'Платёж сторнирован',
        'financialPayment.action.receive': 'Зарегистрировать поступление',
        'financialPayment.action.receiving': 'Регистрация…',
        'financialPayment.action.postDocument':
            'Зарегистрировать задолженность',
        'financialPayment.action.pay': 'Зарегистрировать платёж',
        'financialPayment.action.processing': 'Регистрация…',
        'financialPayment.confirm.receiveReceivable':
            'Записать в главную книгу поступление {amount} {currency} по дебиторскому документу {number} с выбранного счёта?',
        'financialPayment.confirm.postPayable':
            'Провести кредиторский документ {number} в главную книгу с указанным курсом обмена?',
        'financialPayment.confirm.payPayable':
            'Записать в главную книгу оплату {amount} {currency} по кредиторскому документу {number} с выбранного счёта?',
        'bankReconciliation.field.account': 'Банковский счёт',
        'bankReconciliation.field.file': 'Файл CSV',
        'bankReconciliation.field.ledgerEntry': 'ID записи главной книги',
        'bankReconciliation.field.ignoreReason': 'Причина игнорирования',
        'bankReconciliation.field.allocations': 'Распределения',
        'bankReconciliation.field.allocationAmount': 'Сумма распределения',
        'bankReconciliation.upload.required': 'Выберите файл CSV.',
        'bankReconciliation.upload.format':
            'Допускаются только файлы CSV или TXT.',
        'bankReconciliation.upload.size':
            'Размер файла не должен превышать 5 МБ.',
        'bankReconciliation.validation.ignoreReasonRange':
            'Причина должна содержать от 5 до 500 символов.',
        'bankReconciliation.validation.positiveLedgerEntryId':
            'ID записи главной книги должен быть положительным целым числом.',
        'bankReconciliation.confirm.match':
            'Сопоставить банковскую операцию {transaction} с записью главной книги №{entry}? Счёт, сумма, направление и дата должны полностью совпадать.',
        'bankReconciliation.confirm.chequeMatch':
            'Сопоставить банковскую операцию {transaction} с соответствующим погашенным чеком?',
        'bankReconciliation.confirm.ignore':
            'Убрать банковскую операцию {transaction} из очереди сверки с этой причиной? Причина будет сохранена в истории.',
        'bankReconciliation.confirm.restore':
            'Вернуть банковскую операцию {transaction} в очередь сверки?',
        'bankReconciliation.confirm.allocate':
            'Распределить банковскую операцию {transaction} между {count} записями главной книги? Общая сумма распределения должна точно совпадать с суммой банковской операции.',
        'dataExchange.field.duplicatePolicy': 'Политика обработки дубликатов',
        'dataExchange.field.resource': 'Тип данных',
        'dataExchange.field.file': 'Файл для импорта',
        'dataExchange.field.format': 'Формат экспорта',
        'dataExchange.field.branch': 'Филиал',
        'dataExchange.field.from': 'Начальная дата',
        'dataExchange.field.to': 'Конечная дата',
        'dataExchange.field.status': 'Статус',
        'dataExchange.field.search': 'Поиск',
        'dataExchange.field.columns': 'Столбцы экспорта',
        'dataExchange.upload.required': 'Выберите файл для импорта.',
        'dataExchange.upload.format':
            'Допускаются только файлы CSV, TXT или XLSX.',
        'dataExchange.upload.size':
            'Размер файла импорта не должен превышать 10 МБ.',
        'dashboard.workspace.viewPlans': 'Посмотреть планы',
        'dashboard.workspace.sectionLabel': 'ОБЗОР РАБОЧИХ ПРОСТРАНСТВ',
        'dashboard.workspace.sectionTitle': 'Ваши рабочие пространства',
        'dashboard.workspace.sectionDescription':
            'Выберите пространство, чтобы открыть доступные в нём инструменты и разделы.',
        'dashboard.workspace.resultPrefix': 'Показано',
        'dashboard.workspace.unit': 'пространств',
        'dashboard.workspace.searchPlaceholder':
            'Поиск пространства, организации или владельца',
        'dashboard.workspace.searchAria': 'Поиск рабочих пространств',
        'dashboard.workspace.sortLabel': 'Сортировка',
        'dashboard.workspace.sortAria': 'Сортировка пространств',
        'dashboard.workspace.sortName': 'Название пространства',
        'dashboard.workspace.sortBranches': 'Количество филиалов',
        'dashboard.workspace.resetFilters': 'Сбросить фильтры',
        'dashboard.workspace.filterAria': 'Фильтр по типу пространства',
        'dashboard.workspace.filterAll': 'Все бизнес-пространства',
        'dashboard.workspace.filterCommercial': 'Коммерческие',
        'dashboard.workspace.filterIndustrial': 'Промышленные',
        'dashboard.workspace.filterContracting': 'Подрядные',
        'dashboard.workspace.filterShared': 'Совместные',
        'dashboard.workspace.noResultsTitle':
            'По этим фильтрам ничего не найдено',
        'dashboard.workspace.noResultsDescription':
            'Измените поисковый запрос или выбранный тип пространства, чтобы увидеть больше результатов.',
        'dashboard.workspace.showAll': 'Показать все пространства',
        'dashboard.workspace.personal.title': 'Личное пространство',
        'dashboard.workspace.personal.description':
            'Постоянный бесплатный доступ к личным финансам, независимо от выбранного плана или арендатора.',
        'dashboard.workspace.commercial.title': 'Коммерческие пространства',
        'dashboard.workspace.commercial.description':
            'Магазины, рестораны, кафе, игровые центры, гостиницы и размещение.',
        'dashboard.workspace.industrial.title': 'Промышленные пространства',
        'dashboard.workspace.industrial.description':
            'Заводы, производственные мастерские, изготовление и сборка.',
        'dashboard.workspace.contracting.title': 'Подрядные пространства',
        'dashboard.workspace.contracting.description':
            'Независимые подрядчики, подрядные компании и проектные организации.',
        'dashboard.workspace.shared.title': 'Совместные пространства',
        'dashboard.workspace.shared.description':
            'Пространства, где вы участник, но не владелец. В каждой карточке указаны ваша роль и владелец.',
        'dashboard.workspace.archived.title': 'Архивные пространства',
        'dashboard.workspace.archived.description':
            'Эти пространства больше не активны. Восстановить их может только владелец.',
        'dashboard.security.title':
            'У каждого пространства свои границы и правила доступа.',
        'dashboard.security.description':
            'Финансовые, операционные и управленческие разделы отображаются согласно разрешениям, выданным сервером для соответствующего пространства. Переключение аккаунта и пространства использует существующие безопасные процессы.',
        'dashboard.profile.activityAria':
            'Личный профиль и календарь активности',
        'workspace.card.role.owner': 'Владелец',
        'workspace.card.role.admin': 'Администратор',
        'workspace.card.role.manager': 'Руководитель',
        'workspace.card.role.member': 'Участник',
        'workspace.card.branch.first': 'Создать первый филиал',
        'workspace.card.branch.activate': 'Активировать филиалы',
        'workspace.card.branch.prepare': 'Настроить филиалы',
        'workspace.card.open.manufacturing': 'Открыть управление производством',
        'workspace.card.open.projects': 'Открыть управление проектами',
        'workspace.card.open.store': 'Открыть панель магазина',
        'workspace.card.open.cafe': 'Открыть панель кафе',
        'workspace.card.open.restaurant': 'Открыть панель ресторана',
        'workspace.card.open.gaming': 'Открыть панель игрового центра',
        'workspace.card.open.hospitality': 'Открыть панель размещения',
        'workspace.card.open.hotel': 'Открыть панель отеля',
        'workspace.card.badge.personal': 'Личное · Бесплатно навсегда',
        'workspace.card.badge.business': 'Бизнес',
        'workspace.card.badge.archived': 'В архиве',
        'workspace.card.badge.readOnly': 'Только чтение',
        'workspace.card.description.personal': 'Личное финансовое пространство',
        'workspace.card.description.business':
            'Пространство управления бизнесом',
        'workspace.card.badge.collaborative': 'Совместное пространство',
        'workspace.card.badge.owned': 'Ваша собственность',
        'workspace.card.role.label': 'Ваша роль: {role}',
        'workspace.card.owner.label': 'Владелец: {owner}',
        'workspace.card.archived.note':
            'Это пространство находится в архиве. Организационные и финансовые данные не удалены; операции отключены до восстановления.',
        'workspace.card.restoring': 'Восстановление…',
        'workspace.card.restore': 'Восстановить пространство',
        'workspace.card.restoreOwnerOnly':
            'Восстановить пространство может его владелец, при этом на текущем плане должна быть свободная ёмкость.',
        'workspace.card.readOnly.subscription':
            'Из-за ограничений подписки пространство доступно только для чтения. Данные сохранены; новые операции станут доступны после восстановления прав записи.',
        'workspace.card.readOnly.access':
            'У вас есть только доступ для чтения. Для добавления или изменения данных обратитесь к владельцу или руководителю.',
        'workspace.card.personal': 'Личное пространство',
        'workspace.card.branches': 'Филиалы',
        'workspace.card.open.personalFinance': 'Открыть личные финансы',
        'workspace.card.personalFinanceUnavailable':
            'Личные финансы не включены в текущий план.',
        'workspace.card.open.financialAccounts': 'Финансовые счета',
        'workspace.card.open.operations': 'Панель операций',
        'workspace.card.open.manufacturingModule': 'Производство и завод',
        'workspace.card.open.projectsModule': 'Проекты и подрядчики',
        'workspace.card.open.financialReports': 'Финансовые отчёты',
        'workspace.card.manage.workspaceSettings': 'Настройки пространства',
        'workspace.card.manage.organizationSettings': 'Настройки организации',
        'workspace.card.manage.branches': 'Управление филиалами',
        'workspace.card.manage.members': 'Управление участниками',
        'workspace.card.restoreDialog.title': 'Восстановить пространство?',
        'workspace.card.restoreDialog.description':
            'Снова активировать пространство «{name}»? Существующие данные будут сохранены и не удалятся.',
        'workspace.card.restoreDialog.cancel': 'Отмена',
        'workspace.switcher.label': 'Активное пространство аккаунта',
        'workspace.switcher.unselected': 'Пространство аккаунта не выбрано',
        'workspace.switcher.switching': 'Переключение пространства аккаунта…',
        'workspace.switcher.secure':
            'Переключение выполняется через существующий защищённый процесс.',
        'workspace.switcher.singleUnselected':
            'Доступно одно пространство аккаунта. Выберите его для активации.',
        'workspace.switcher.single':
            'Сейчас доступно только одно пространство аккаунта.',
        'workspace.switcher.none': 'Нет доступных пространств для выбора.',
        'workspace.quota.limitUnknown':
            'В данных плана не указано числовое ограничение.',
        'workspace.quota.aria': 'Состояние квоты бизнес-пространств',
        'workspace.quota.title': 'Вместимость бизнес-пространств',
        'workspace.quota.unit': 'бизнес-пространств',
        'workspace.quota.noCapacity':
            'Создание бизнес-пространств не включено в текущий план.',
        'workspace.quota.canCreate':
            'Текущая подписка позволяет создавать бизнес-пространства.',
        'workspace.quota.cannotCreate':
            'Посмотрите условия планов, чтобы узнать о создании дополнительных пространств.',
        'workspace.quota.viewPlans': 'Посмотреть планы',
        'workspace.quota.planPrefix': 'План {name} · ',
        'workspace.branchDialog.actionCreate': 'Создать первый филиал',
        'workspace.branchDialog.actionManage':
            'Активировать или управлять филиалами',
        'workspace.branchDialog.actionView': 'Посмотреть состояние филиалов',
        'workspace.branchDialog.title': 'Сначала настройте филиал',
        'workspace.branchDialog.description':
            'Для использования бизнес-пространства требуется хотя бы один активный филиал. Запрос на вход в панель ещё не отправлялся.',
        'workspace.branchDialog.noBranches':
            'Для этого пространства ещё не созданы филиалы.',
        'workspace.branchDialog.featureContext':
            'Чтобы продолжить, сначала активируйте филиал: {feature}',
        'workspace.branchDialog.noActiveBranches':
            'В этом пространстве нет активных филиалов. Можно активировать существующий филиал.',
        'workspace.branchDialog.step.open': 'Откройте управление филиалами.',
        'workspace.branchDialog.step.createOrActivate':
            'Если филиалов нет, создайте один; иначе активируйте неактивный филиал.',
        'workspace.branchDialog.step.reopen':
            'После активации филиала снова откройте бизнес-панель.',
        'workspace.branchDialog.readOnly':
            'Это пространство доступно только для чтения. Владелец должен сначала восстановить права записи через подписку.',
        'workspace.branchDialog.noPermission':
            'У вашей учётной записи нет разрешения на просмотр или управление филиалами. Попросите владельца или руководителя создать или активировать филиал.',
        'workspace.branchDialog.viewOnly':
            'Вы можете просматривать состояние филиалов. Для создания или активации обратитесь к владельцу или руководителю пространства.',
        'workspace.branchDialog.dismiss': 'Не сейчас',
        'onboarding.title': 'Начало работы с Lenya',
        'onboarding.description':
            'Несколько коротких шагов помогут познакомиться с личным пространством. Выполните их сейчас или вернитесь позже.',
        'onboarding.summary': 'Выполнено: {completed} из {total}',
        'onboarding.progress': 'Прогресс настройки',
        'onboarding.progressAria': 'Прогресс настройки аккаунта',
        'onboarding.state.completed': 'Готово',
        'onboarding.state.later': 'Позже',
        'onboarding.state.restore': 'Восстановить',
        'onboarding.state.saving': 'Сохранение…',
        'onboarding.state.skipped': 'Отложено',
        'onboarding.message.missingToken':
            'Не удалось сохранить прогресс. Повторите попытку.',
        'onboarding.message.saved': 'Этот шаг сохранён в вашем аккаунте.',
        'onboarding.message.failed':
            'Не удалось сохранить изменения. Предыдущее состояние восстановлено.',
        'onboarding.step.profile.title': 'Заполнить профиль',
        'onboarding.step.profile.description':
            'Проверьте основные данные аккаунта и способы связи.',
        'onboarding.step.profile.action': 'Посмотреть профиль',
        'onboarding.step.appearance.title': 'Настроить внешний вид',
        'onboarding.step.appearance.description':
            'Выберите режим отображения и цветовую палитру.',
        'onboarding.step.appearance.action': 'Настройки внешнего вида',
        'onboarding.step.workspace.title': 'Знакомство с рабочим пространством',
        'onboarding.step.workspace.description':
            'Узнайте о доступных личных и бизнес-пространствах.',
        'onboarding.step.workspace.action': 'Посмотреть пространства',
        'onboarding.step.learning.title': 'Открыть центр обучения',
        'onboarding.step.learning.description':
            'Изучите руководства и основные функции Lenya.',
        'onboarding.step.learning.action': 'Перейти к обучению',
        'contextualHelp.button': 'Справка',
        'contextualHelp.openAria':
            'Справка — Открыть контекстную справку этой страницы',
        'contextualHelp.tipsHeading': 'Полезные советы',
        'contextualHelp.tourHeading': 'Краткий обзор',
        'contextualHelp.progressAria': 'Прогресс руководства страницы',
        'contextualHelp.stepCount': 'Шаг {current} из {total}',
        'contextualHelp.previous': 'Назад',
        'contextualHelp.next': 'Далее',
        'contextualHelp.finish': 'Завершить руководство',
        'contextualHelp.dismissAuto':
            'Больше не показывать это руководство автоматически',
        'contextualHelp.spotlightAction': 'Выделить этот раздел',
        'contextualHelp.spotlightStarted':
            'Раздел для этого шага ненадолго выделен.',
        'contextualHelp.spotlightUnavailable':
            'Раздел для этого шага недоступен на этой странице.',
        'contextualHelp.relatedGuide': 'Руководство по этому разделу',
        'contextualHelp.learningCenter': 'Открыть центр обучения',
        'contextualHelp.saved':
            'Настройка показа руководства сохранена в аккаунте.',
        'contextualHelp.local':
            'Синхронизация аккаунта недоступна; руководство скрыто до конца сеанса.',
        'contextualHelp.saving': 'Сохранение настройки…',
        'contextualHelp.dashboard.title': 'Личная панель',
        'contextualHelp.dashboard.description':
            'Просматривайте активность, рабочие пространства и часто используемые ярлыки в одном месте.',
        'contextualHelp.dashboard.tips':
            'Разместите важные карточки вверху.\nИспользуйте навигацию или поиск команд, чтобы быстро находить инструменты.\nНастройте порядок доступных карточек в параметрах макета.',
        'contextualHelp.dashboard.step.1.title': 'Обзор панели',
        'contextualHelp.dashboard.step.1.description':
            'Проверьте активность, уведомления и сводные данные в карточках панели.',
        'contextualHelp.dashboard.step.2.title': 'Найдите быстрый переход',
        'contextualHelp.dashboard.step.2.description':
            'Откройте нужный инструмент через навигацию или поиск команд.',
        'contextualHelp.dashboard.step.3.title': 'Настройте макет',
        'contextualHelp.dashboard.step.3.description':
            'Измените порядок или скройте карточки, которые можно настраивать.',
        'contextualHelp.appearance.title': 'Настройки внешнего вида',
        'contextualHelp.appearance.description':
            'Настройте режим отображения и цветовую палитру Lenya под свои предпочтения.',
        'contextualHelp.appearance.tips':
            'Отдельно выберите светлый, тёмный режим или режим системы.\nПалитра меняет акцентные интерактивные цвета, сохраняя стиль Lenya.\nСохранённый выбор восстановится при следующем посещении.',
        'contextualHelp.appearance.step.1.title': 'Выберите режим отображения',
        'contextualHelp.appearance.step.1.description':
            'Включите светлый, тёмный режим или следование настройкам системы.',
        'contextualHelp.appearance.step.2.title': 'Просмотрите палитру',
        'contextualHelp.appearance.step.2.description':
            'Выберите палитру и оцените её влияние на кнопки и индикаторы.',
        'contextualHelp.appearance.step.3.title': 'Сохраните настройки',
        'contextualHelp.appearance.step.3.description':
            'Подтвердите сохранение в аккаунте, чтобы синхронизировать выбор между устройствами.',
        'contextualHelp.assistant.title': 'Интеллектуальный помощник',
        'contextualHelp.assistant.description':
            'Используйте помощника для планирования и выполнения задач, проверяя результат перед сохранением.',
        'contextualHelp.assistant.tips':
            'Чётко укажите цель, ограничения и ожидаемый результат.\nПеред выполнением проверьте предложения и предварительный просмотр действий.\nНе пропускайте подтверждение для важных операций.',
        'contextualHelp.assistant.step.1.title': 'Определите цель',
        'contextualHelp.assistant.step.1.description':
            'Опишите запрос обычным языком и добавьте необходимый контекст.',
        'contextualHelp.assistant.step.2.title': 'Проверьте план',
        'contextualHelp.assistant.step.2.description':
            'Просмотрите предлагаемые действия и шаги, требующие подтверждения.',
        'contextualHelp.assistant.step.3.title': 'Проверьте результат',
        'contextualHelp.assistant.step.3.description':
            'Отредактируйте или подтвердите результат; ручной способ остаётся доступен.',
        'contextualHelp.finance.title': 'Личные финансы',
        'contextualHelp.finance.description':
            'Просматривайте финансовую информацию с помощью доступных фильтров и категорий.',
        'contextualHelp.finance.tips':
            'Перед записью операции проверьте сумму, дату и категорию.\nДля сравнения отчётов используйте одинаковые периоды и фильтры.\nПроверяйте итоговые значения на странице сведений операции.',
        'contextualHelp.finance.step.1.title': 'Выберите финансовый раздел',
        'contextualHelp.finance.step.1.description':
            'Откройте нужный раздел доходов, расходов или отчётов.',
        'contextualHelp.finance.step.2.title': 'Настройте период',
        'contextualHelp.finance.step.2.description':
            'Примените нужные фильтры даты и категории.',
        'contextualHelp.finance.step.3.title': 'Проверьте результат',
        'contextualHelp.finance.step.3.description':
            'Перед принятием решения проверьте итоги и подробности.',
        'contextualHelp.workspace.title': 'Рабочее пространство',
        'contextualHelp.workspace.description':
            'Управляйте проектами, участниками и инструментами с учётом своей роли и разрешений.',
        'contextualHelp.workspace.tips':
            'Предоставляйте доступ только тем людям и ролям, которым он необходим.\nПеред передачей владения или удалением проверьте последствия.\nОтслеживайте состояние проекта на его отдельной странице.',
        'contextualHelp.workspace.step.1.title':
            'Проверьте активное пространство',
        'contextualHelp.workspace.step.1.description':
            'Найдите активную среду и доступные разделы в навигации.',
        'contextualHelp.workspace.step.2.title':
            'Просмотрите участников и задачи',
        'contextualHelp.workspace.step.2.description':
            'Проверьте доступных вам участников, роли и активность.',
        'contextualHelp.workspace.step.3.title': 'Проверьте изменения',
        'contextualHelp.workspace.step.3.description':
            'Перед сохранением важного изменения ещё раз проверьте данные и права.',
        'contextualHelp.workspace.step.4.title': 'Управление участниками аккаунта',
        'contextualHelp.workspace.step.4.description':
            'Проверяйте участников, роли и доступ; меняйте статус аккаунта только при наличии разрешения.',
        'contextualHelp.admin.title': 'Центр администрирования',
        'contextualHelp.admin.description':
            'Просматривайте административные инструменты и отчёты в пределах своих полномочий.',
        'contextualHelp.admin.tips':
            'Фильтруйте отчёты по чёткому периоду и области данных.\nПросматривайте сведения пользователей только при наличии соответствующих прав и служебной необходимости.\nВажные действия должны требовать подтверждения и сохраняться в журнале.',
        'contextualHelp.admin.step.1.title': 'Выберите область',
        'contextualHelp.admin.step.1.description':
            'Укажите административный раздел и нужный аккаунт или рабочее пространство.',
        'contextualHelp.admin.step.2.title': 'Настройте отчёт',
        'contextualHelp.admin.step.2.description':
            'Перед анализом выберите период и показатели.',
        'contextualHelp.admin.step.3.title': 'Проверьте действие',
        'contextualHelp.admin.step.3.description':
            'Убедитесь в наличии прав и понятных последствиях, затем выполните действие.',
        'contextualHelp.general.title': 'Справка по странице',
        'contextualHelp.general.description':
            'Используйте эти подсказки, чтобы понять страницу и безопаснее выполнять действия.',
        'contextualHelp.general.tips':
            'Заголовок страницы и цепочка навигации показывают ваше местоположение.\nИспользуйте контекстные меню и поиск команд для дополнительных возможностей.\nСообщения о состоянии объясняют результат и следующий шаг.',
        'contextualHelp.general.step.1.title': 'Изучите страницу',
        'contextualHelp.general.step.1.description':
            'Просмотрите заголовок, описание и основные разделы.',
        'contextualHelp.general.step.2.title': 'Выберите действие',
        'contextualHelp.general.step.2.description':
            'Используйте элементы управления, доступные вашему аккаунту.',
        'contextualHelp.general.step.3.title': 'Проверьте результат',
        'contextualHelp.general.step.3.description':
            'Прочитайте сообщение об успехе или ошибке и при необходимости исправьте действие.',
        'ownership.title': 'Запросы на передачу владения',
        'ownership.description':
            'Владелец рабочего пространства меняется только после вашего подтверждения и повторного ввода пароля. Срок действия запроса — 72 часа.',
        'ownership.success.accepted':
            'Владение рабочим пространством передано вам.',
        'ownership.success.declined': 'Запрос на передачу владения отклонён.',
        'ownership.error.submit':
            'Не удалось отправить ответ. Проверьте состояние запроса и пароль.',
        'ownership.pending': 'Отправка ответа…',
        'ownership.error.tenantSwitch':
            'Не удалось активировать пространство аккаунта, связанное с запросом.',
        'ownership.confirm.decline':
            'Отклонить запрос {sender} на передачу владения «{workspace}»? Текущий владелец останется прежним.',
        'ownership.fallback.workspace': 'Рабочее пространство',
        'ownership.fallback.owner': 'Текущий владелец',
        'ownership.request.from': 'Запрос от {sender}',
        'ownership.request.accountSpace': 'Пространство аккаунта: {tenant}',
        'ownership.request.expiresIn': 'Ответить до:',
        'ownership.action.accept': 'Принять владение',
        'ownership.action.decline': 'Отклонить запрос',
        'ownership.dialog.title': 'Подтвердите личность для принятия владения',
        'ownership.dialog.description':
            'После принятия вы станете владельцем «{workspace}», а прежний владелец останется администратором. Пространство аккаунта и подписка не передаются.',
        'ownership.password.label': 'Ваш текущий пароль',
        'ownership.password.required': 'Введите текущий пароль.',
        'ownership.dialog.cancel': 'Отмена',
        'ownership.dialog.confirm': 'Подтвердить и принять',
        'ownership.dialog.submitting': 'Отправка…',
        'activity.title': 'Моя активность',
        'activity.heading': 'История вашей активности в Lenya',
        'activity.description':
            'Реальные действия, записанные в аккаунте, по дням и в одном окне.',
        'activity.stats.aria': 'Статистика активности за выбранный период',
        'activity.stats.activeDays': 'Активные дни',
        'activity.stats.totalActivities': 'Записанные действия',
        'activity.stats.currentStreak': 'Текущая серия',
        'activity.stats.longestStreak': 'Самая длинная серия',
        'activity.stats.currentMonth': 'Активность в этом месяце',
        'activity.stats.activePercentage': 'Активные дни за период',
        'activity.unit.days': 'дней',
        'activity.calendar.title': 'Календарь активности',
        'activity.calendar.totalCount':
            'За последние {range} дней: {count} действий',
        'activity.calendar.range.30': '30 дней',
        'activity.calendar.range.90': '90 дней',
        'activity.calendar.range.365': '12 месяцев',
        'activity.calendar.range.aria': 'Период графика',
        'activity.calendar.aria': 'Календарь активности',
        'activity.calendar.loading': 'Загрузка календаря активности…',
        'activity.calendar.error': 'Не удалось загрузить историю активности.',
        'activity.calendar.retry': 'Повторить',
        'activity.calendar.setupRequired':
            'История активности станет доступна после обновления базы данных.',
        'activity.calendar.outsideRange': 'Вне выбранного периода',
        'activity.calendar.intensity': 'Интенсивность: {level}',
        'activity.calendar.noActivity': 'Нет активности',
        'activity.calendar.dayDescription':
            '{date} · {count} действий · Интенсивность: {level} · {types}',
        'activity.legend.less': 'Меньше',
        'activity.legend.more': 'Больше',
        'activity.empty':
            'За этот период значимая активность ещё не зарегистрирована. Календарь обновится после реальных действий в Lenya.',
        'activity.details.title': 'Сведения о выбранном дне',
        'activity.details.close': 'Закрыть сведения о дне',
        'activity.details.loading': 'Загрузка активности за этот день…',
        'activity.details.error': 'Не удалось загрузить сведения за этот день.',
        'activity.details.none': 'В этот день нет записанной активности.',
        'activity.footnote.validActions': 'Только реальные и успешные действия',
        'activity.footnote.excludesViews':
            'Входы в систему и просмотры страниц не учитываются',
        'activity.intensity.none': 'Нет активности',
        'activity.intensity.low': 'Низкая',
        'activity.intensity.medium': 'Средняя',
        'activity.intensity.high': 'Высокая',
        'activity.intensity.veryHigh': 'Очень высокая',
        'activity.category.finance': 'Финансовая и бухгалтерская активность',
        'activity.category.workspace': 'Управление рабочим пространством',
        'activity.category.restaurant': 'Управление рестораном',
        'activity.category.gaming': 'Управление игровым центром',
        'activity.category.manufacturing': 'Управление производством',
        'activity.category.projects': 'Управление проектами',
        'activity.category.general': 'Активность в Lenya',
        'activity.event.workspace.updated': 'Рабочее пространство обновлено',
        'activity.event.workspace.archived':
            'Рабочее пространство архивировано',
        'activity.event.workspace.restored':
            'Рабочее пространство восстановлено',
        'activity.event.workspace.organization.updated':
            'Данные организации обновлены',
        'activity.event.workspace.role.created': 'Создана роль',
        'activity.event.workspace.role.deleted': 'Роль удалена',
        'activity.event.workspace.member.added': 'Добавлен участник',
        'activity.event.workspace.member.updated': 'Права участника обновлены',
        'activity.event.workspace.member.reactivated':
            'Участник повторно активирован',
        'activity.event.workspace.member.removed': 'Участник удалён',
        'activity.event.workspace.invitation.created': 'Приглашение отправлено',
        'activity.event.workspace.invitation.accepted': 'Приглашение принято',
        'activity.event.workspace.invitation.revoked': 'Приглашение отозвано',
        'activity.event.workspace.branch.created': 'Создан филиал',
        'activity.event.workspace.branch.updated': 'Филиал обновлён',
        'activity.event.workspace.branch.deleted': 'Филиал удалён',
        'activity.event.financial.transaction.recorded':
            'Финансовая операция записана',
        'activity.event.financial.transaction.reversed':
            'Финансовая операция отменена',
        'activity.event.financial.account.created': 'Создан финансовый счёт',
        'activity.event.financial.account.updated': 'Финансовый счёт обновлён',
        'activity.event.financial.budget.created': 'Создан бюджет',
        'activity.event.financial.saving_goal.created':
            'Создана цель накопления',
        'activity.event.payroll.employee.created': 'Добавлен сотрудник',
        'activity.event.payroll.contract.created': 'Создан договор',
        'activity.event.payroll.run.approved': 'Расчёт зарплаты утверждён',
        'activity.event.tax_invoice.profile.saved':
            'Настройки налогового счёта сохранены',
        'activity.event.restaurant.order.created': 'Создан заказ ресторана',
        'activity.event.restaurant.order.status_changed':
            'Статус заказа обновлён',
        'activity.event.restaurant.reservation.created': 'Создано бронирование',
        'activity.event.gaming.session.started': 'Игровой сеанс начат',
        'activity.event.gaming.session.ended': 'Игровой сеанс завершён',
        'activity.event.manufacturing.production_order.created':
            'Создан производственный заказ',
        'activity.event.manufacturing.production_order.status_changed':
            'Статус производственного заказа обновлён',
        'activity.event.projects.project.created': 'Создан проект',
        'workspace.project.stageEdit.open': 'Изменить',
        'workspace.project.stageEdit.formLabel': 'Изменить этап проекта',
        'workspace.project.stageEdit.immutableCode': 'Код зарегистрированного этапа фиксирован и не может быть изменён.',
        'workspace.project.stageEdit.title': 'Название этапа',
        'workspace.project.stageEdit.parent': 'Родительский этап (необязательно)',
        'workspace.project.stageEdit.weight': 'Вес (%)',
        'workspace.project.stageEdit.budget': 'Бюджет ({currency})',
        'workspace.project.stageEdit.plannedStart': 'Плановое начало',
        'workspace.project.stageEdit.plannedFinish': 'Плановое завершение',
        'workspace.project.stageEdit.save': 'Сохранить изменения',
        'workspace.project.stageEdit.cancel': 'Отмена',
        'activity.event.projects.progress.submitted':
            'Отправлен отчёт о ходе проекта',
        'activity.event.projects.valuation.created': 'Создана оценка проекта',
        'branch.switcher.label': 'Активный филиал',
        'branch.switcher.aria': 'Выбрать активный филиал',
        'branch.switcher.main': 'Главный филиал',
        'workspace.onboardingStepper.aria':
            'Этапы создания бизнес-пространства',
        'workspace.onboardingStepper.position': 'Этап {current} из {total}',
        'workspace.onboardingStepper.announce':
            'Этап {current} из {total}: {step}',
        'branch.card.main': 'Главный филиал',
        'branch.card.status.active': 'Активен',
        'branch.card.status.inactive': 'Неактивен',
        'branch.card.code': 'Код филиала: {code}',
        'branch.card.postalCode': 'Почтовый индекс: {code}',
        'branch.card.staff': 'Сотрудники',
        'branch.card.transfers': 'Перемещения',
        'branch.card.operations.restaurant': 'Операции ресторана',
        'branch.card.operations.gaming': 'Операции игрового центра',
        'branch.card.operations.hospitality': 'Операции отеля',
        'branch.card.edit': 'Изменить',
        'branch.card.delete': 'Удалить',
        'branch.card.deleteMainTitle':
            'Для удаления главного филиала сначала необходимо выбрать филиал-замену',
        'branch.card.staffAria': 'Список сотрудников филиала {name}',
        'branch.card.transfersAria': 'Перемещения филиала {name}',
        'branch.card.editAria': 'Изменить филиал {name}',
        'branch.card.deleteAria': 'Удалить филиал {name}',
        'notifications.aria.unread': 'Непрочитанных уведомлений: {count}',
        'notifications.aria.default': 'Уведомления',
        'notifications.summary.unread': 'Непрочитанных уведомлений: {count}',
        'notifications.summary.allRead': 'Вы просмотрели все уведомления',
        'notifications.counter.overflow': '99+',
        'notifications.title': 'Уведомления',
        'notifications.action.markAllRead': 'Отметить все как прочитанные',
        'notifications.markAllRead.success':
            'Все непрочитанные уведомления отмечены как прочитанные.',
        'notifications.markAllRead.error':
            'Не удалось отметить уведомления как прочитанные. Проверьте подключение и повторите попытку.',
        'notifications.markRead.success':
            'Уведомление отмечено как прочитанное.',
        'notifications.markRead.error':
            'Не удалось отметить уведомление как прочитанное. Повторите попытку.',
        'notifications.empty.title': 'Пока нет уведомлений',
        'notifications.empty.description':
            'Важные сообщения аккаунта будут отображаться здесь.',
        'notifications.action.viewAll': 'Все уведомления',
        'workspace.group.01.description':
            'Быстрый доступ к общим инструментам аккаунта и рабочего пространства',
        'workspace.group.02.description':
            'Управление профилем, безопасностью и внешним видом приложения',
        'workspace.item.001.description':
            'Обзор пространств, подписки и состояния аккаунта',
        'workspace.item.002.description':
            'Общение с ИИ Lenya для анализа информации и выполнения задач',
        'workspace.item.003.description':
            'Создание нового бизнес-пространства для организации',
        'workspace.item.004.description':
            'Просмотр текущего плана и включённых возможностей',
        'workspace.item.005.description':
            'Сравнение функций, лимитов и стоимости подписок',
        'workspace.item.006.description':
            'Чтение важных объявлений и сообщений аккаунта',
        'workspace.item.007.description':
            'Отслеживание активных миссий и полученных баллов',
        'workspace.item.008.description':
            'Изменение личных данных и контактной информации',
        'workspace.item.009.description':
            'Управление паролем, сеансами и способами входа',
        'workspace.item.010.description':
            'Выбор режима отображения и настройка внешнего вида Lenya',
        'workspace.group.03.description':
            'Управление повседневными финансами, планированием и отчётами',
        'workspace.group.04.description':
            'Рабочие процессы продаж, закупок, склада и кассы',
        'workspace.item.011.description':
            'Обзор доходов, расходов и финансового состояния',
        'workspace.item.012.description': 'Счета и места хранения средств',
        'workspace.item.013.description':
            'Запись и просмотр доходов и расходов',
        'workspace.item.014.description':
            'Управление бюджетами и лимитами расходов',
        'workspace.item.015.description':
            'Создание и отслеживание финансовых целей',
        'workspace.item.016.description':
            'Управление регулярными платежами и поступлениями',
        'workspace.item.017.description': 'Финансовые события и сроки оплаты',
        'workspace.item.018.description': 'Анализ и экспорт финансовых отчётов',
        'workspace.item.019.description':
            'Текущая активность рабочего пространства',
        'workspace.item.020.description':
            'Каталог товаров, услуг и единиц измерения',
        'workspace.item.021.description':
            'Остатки, движение товаров и перемещения',
        'workspace.item.022.description': 'Заказы на продажу и возвраты',
        'workspace.item.023.description': 'Заказы на закупку и приёмка товаров',
        'workspace.item.024.description':
            'Касса продаж и быстрое оформление заказов',
        'workspace.item.025.description': 'Клиенты и поставщики',
        'workspace.item.026.description':
            'Кассовые смены и регистрация платежей',
        'workspace.group.05.description':
            'Безопасный обмен данными, внешние интеграции и связь с аудиторией',
        'workspace.group.06.description':
            'Инструменты розничной торговли: каталог, заказы, продажи и операции магазина',
        'workspace.group.07.description':
            'Планирование производства, производственные заказы и учёт себестоимости',
        'workspace.group.08.description':
            'Управление проектами, договорами и периодическими отчётами',
        'workspace.group.09.description':
            'Счета, главная книга, бюджеты и финансовые отчёты',
        'workspace.item.027.description':
            'Управление разрешениями приложений и внешними подключениями',
        'workspace.item.028.description':
            'Настройка событий и автоматической доставки данных',
        'workspace.item.029.description':
            'Безопасный импорт, экспорт и передача данных рабочего пространства',
        'workspace.item.030.description':
            'Управление SMS, шаблонами и согласием получателей',
        'workspace.item.031.description':
            'Обзор магазина и доступ к повседневным операциям',
        'workspace.item.032.description':
            'Управление каталогом продукции и сведениями о товарах',
        'workspace.item.033.description':
            'Контроль остатков и просмотр движения товаров',
        'workspace.item.034.description':
            'Управление поставщиками и заказами на закупку',
        'workspace.item.035.description':
            'Регистрация продаж и контроль торговых операций',
        'workspace.item.036.description':
            'Отслеживание заказов от создания до завершения',
        'workspace.item.037.description':
            'Управление карточками клиентов и контактами',
        'workspace.item.038.description':
            'Управление записями и сведениями о поставщиках',
        'workspace.item.039.description':
            'Управление вариантами товаров, ценами и резервами запасов',
        'workspace.item.040.description':
            'Регистрация и отслеживание оплаты закупочных заказов',
        'workspace.item.041.description': 'Анализ продаж и состояния запасов',
        'workspace.item.042.description':
            'Переход в рабочую среду управления производством и заводом',
        'workspace.item.043.description':
            'Обзор проектов и состояния их выполнения',
        'workspace.item.044.description':
            'Анализ результатов и прогресса за выбранные периоды',
        'workspace.item.045.description':
            'Управление финансовыми счетами, кассами и остатками',
        'workspace.item.046.description':
            'Регистрация и просмотр проводок и документов главной книги',
        'workspace.item.047.description':
            'Планирование бюджетов и контроль расходов',
        'workspace.item.048.description':
            'Регистрация и отслеживание входящих и исходящих чеков',
        'workspace.item.049.description':
            'Просмотр сроков погашения и давности чеков',
        'workspace.item.050.description':
            'Напоминания о сроках и контроль финансовых обязательств',
        'workspace.item.051.description':
            'Управление электронными налоговыми счетами',
        'workspace.item.052.description':
            'Ведение регистрационных налоговых сведений и документов',
        'workspace.item.053.description':
            'Просмотр фискальной памяти и статуса отправки счетов',
        'workspace.item.054.description':
            'Управление кредиторской задолженностью и платежами контрагентам',
        'workspace.item.055.description':
            'Управление дебиторской задолженностью и поступлениями от контрагентов',
        'workspace.item.056.description':
            'Сверка банковских операций с финансовыми документами',
        'workspace.item.057.description':
            'Просмотр остатков на счетах и ликвидности',
        'workspace.item.058.description':
            'Анализ тенденций и входящих и исходящих денежных потоков',
        'workspace.item.059.description':
            'Просмотр сводных и аналитических финансовых отчётов',
        'workspace.group.10.description':
            'Управление программами лояльности, участниками, уровнями и кампаниями',
        'workspace.group.11.description':
            'Управление сотрудниками, договорами и циклом начисления зарплаты',
        'workspace.item.060.description':
            'Управление участниками программы и уровнями лояльности',
        'workspace.item.061.description':
            'Настройка преимуществ, баллов и правил лояльности',
        'workspace.item.062.description':
            'Управление базовыми начислениями, льготами и удержаниями',
        'workspace.item.063.description':
            'Регистрация и просмотр посещаемости, смен и рабочего времени',
        'workspace.item.064.description':
            'Просмотр расчётов зарплаты, удержаний и сумм выплат',
        'workspace.item.065.description':
            'Проверка исправлений и корректировок зарплаты',
        'workspace.item.066.description':
            'Просмотр истории и изменений трудовых договоров',
        'workspace.item.067.description':
            'Управление категориями и позициями меню ресторана',
        'workspace.item.068.description':
            'Просмотр зала, столов и состояния обслуживания',
        'workspace.item.069.description':
            'Формирование счетов столов и оплата заказов',
        'workspace.item.070.description':
            'Контроль очереди заказов на приготовление',
        'workspace.item.071.description':
            'Управление зарегистрированными заказами и их отслеживание',
        'workspace.item.072.description':
            'Управление бронированиями и запросами клиентов',
        'workspace.item.073.description': 'Анализ продаж и работы ресторана',
        'workspace.item.074.description':
            'Переход в среду управления игровым центром',
        'workspace.item.075.description':
            'Управление активными и завершёнными игровыми сеансами',
        'workspace.item.076.description':
            'Просмотр и управление игровыми станциями',
        'workspace.item.077.description':
            'Настройка тарифов и пакетов игрового времени',
        'workspace.item.078.description':
            'Управление бронированием станций и временных слотов',
        'workspace.item.079.description':
            'Управление клиентами в листе ожидания',
        'workspace.item.080.description':
            'Анализ сеансов и эффективности игровых станций',
        'workspace.group.14.description':
            'Настройка организации, филиалов, участников и отчётов',
        'workspace.group.rental.description':
            'Управление активами для аренды, бронированиями, договорами, передачей и возвратом',
        'workspace.item.081.description':
            'Работа отеля и объекта размещения, номера и заселение гостей',
        'workspace.item.082.description':
            'Проверка свободных номеров и доступной вместимости',
        'workspace.item.083.description':
            'Календарный просмотр бронирований и доступности',
        'workspace.item.084.description':
            'Управление бронированиями и сведениями о проживании гостей',
        'workspace.item.085.description':
            'Создание нового бронирования для гостя',
        'workspace.item.086.description':
            'Управление списком номеров и их состоянием',
        'workspace.item.087.description':
            'Создание и управление категориями номеров',
        'workspace.item.088.description':
            'Настройка тарифов и стоимости проживания',
        'workspace.item.089.description':
            'Регистрация прибытия гостей и оформление заселения',
        'workspace.item.090.description':
            'Управление счетами, услугами и расходами гостей',
        'workspace.item.091.description':
            'Контроль подготовки номеров и уборки',
        'workspace.item.092.description':
            'Анализ бронирований, загрузки и доходов объекта',
        'workspace.item.093.description':
            'Сведения и настройки рабочего пространства',
        'workspace.item.094.description':
            'Юридические и организационные данные бизнеса',
        'workspace.item.095.description':
            'Управление филиалами, адресами и операционными сведениями',
        'workspace.item.096.description':
            'Участники рабочего пространства, приглашения и роли',
        'workspace.item.097.description':
            'Управление сотрудниками и доступом выбранного филиала',
        'workspace.item.098.description':
            'Отслеживание перемещения запасов между филиалами',
        'projects.confirm.approveContractRevision':
            'Утвердить редакцию договора {revision}? После утверждения она станет основанием для дальнейших операций проекта.',
        'projects.confirm.approveProgress':
            'Утвердить отчёт о ходе работ {report} с учётом весовых коэффициентов? Утверждение будет записано в историю проекта.',
        'projects.confirm.rejectProgress':
            'Вернуть отчёт о ходе работ {report} на доработку? Указанная причина: {reason}',
        'projects.prompt.progressRejectionReason':
            'Укажите причину возврата отчёта о ходе работ на доработку:',
        'projects.validation.progressRejectionReason':
            'Причина должна содержать не менее 5 символов.',
        'projects.confirm.approveValuation':
            'Утвердить акт выполненных работ {valuation} и записать бухгалтерский документ в общую главную книгу? Это повлияет на финансовый учёт.',
        'projects.confirm.approveStageWeights':
            'Утвердить веса этапов проекта «{project}»? Расчёт выполнения будет использовать эти веса.',
        'workspace.item.099.description': 'Анализ работы и состояния филиалов',
        'workspace.item.100.description':
            'Переход в рабочую среду управления арендой',
        'workspace.item.101.description':
            'Управление списком сдаваемых в аренду активов',
        'workspace.item.102.description':
            'Создание и отслеживание бронирований арендуемых активов',
        'workspace.item.103.description':
            'Управление договорами аренды и условиями передачи',
        'profile.page.title': 'Настройки профиля',
        'profile.heading.title': 'Информация профиля',
        'profile.heading.description':
            'Управление именем и адресом электронной почты аккаунта.',
        'profile.verification.title':
            'Электронная почта аккаунта не подтверждена',
        'profile.verification.description':
            'Чтобы получить доступ к рабочему пространству, откройте ссылку подтверждения из письма. При необходимости можно запросить новую ссылку.',
        'profile.verification.sent':
            'Новая ссылка для подтверждения отправлена.',
        'profile.verification.aria': 'Отправить письмо подтверждения повторно',
        'profile.verification.resend':
            'Отправить ссылку подтверждения повторно',
        'profile.field.name': 'Имя',
        'profile.field.namePlaceholder': 'Полное имя',
        'profile.field.email': 'Электронная почта',
        'profile.field.currentPassword': 'Текущий пароль',
        'profile.field.currentPasswordPlaceholder': 'Текущий пароль',
        'profile.field.currentPasswordHelp':
            'Для изменения электронной почты требуется текущий пароль.',
        'profile.action.save': 'Сохранить изменения',
        'privacy.page.title': 'Конфиденциальность и данные использования',
        'privacy.heading.description':
            'Выбор и управление структурированными событиями, которые записываются для улучшения продукта.',
        'privacy.analytics.title': 'Аналитика использования продукта',
        'privacy.analytics.description':
            'Это необязательный выбор, по умолчанию он выключен. Структурированные события помогают понять использование модулей и функций; личное содержимое не включается в аналитику.',
        'privacy.analytics.enabled': 'Аналитика использования включена',
        'privacy.analytics.disabled': 'Аналитика использования выключена',
        'privacy.action.saving': 'Сохранение…',
        'privacy.action.disable': 'Отключить и удалить историю аналитики',
        'privacy.action.enable':
            'Согласиться и включить аналитику использования',
        'privacy.action.savedEnabled':
            'Согласие на аналитику использования включено.',
        'privacy.action.savedDisabled':
            'Согласие отключено, а история аналитики этого аккаунта удалена.',
        'privacy.action.failed':
            'Не удалось сохранить настройку конфиденциальности. Повторите попытку.',
        'privacy.export.confirm':
            'Подготовить копию личных данных аккаунта для скачивания? Может потребоваться повторно подтвердить пароль.',
        'privacy.export.reauth':
            'Перед загрузкой файла может потребоваться повторно подтвердить пароль аккаунта.',
        'privacy.consentDate': 'Согласие включено: {date}',
        'privacy.recorded.title': 'Какая информация записывается?',
        'privacy.recorded.event':
            'Название события и использованный структурированный модуль или функция.',
        'privacy.recorded.context':
            'Время события и его связь с активным аккаунтом, tenant и рабочим пространством.',
        'privacy.recorded.session':
            'Идентификаторы сеансов хранятся только в виде HMAC, исходные идентификаторы не сохраняются.',
        'privacy.recorded.examples':
            'Примеры событий: просмотр модуля, создание рабочего пространства и филиала.',
        'privacy.retention': 'Срок хранения аналитических событий: {days} дн.',
        'privacy.notRecorded.title':
            'Какая информация не сохраняется в этой аналитике?',
        'privacy.notRecorded.conversations':
            'Текст разговоров Flame, сообщения, файлы и личное содержимое.',
        'privacy.notRecorded.credentials':
            'Пароли, токены, данные карт и суммы платежей.',
        'privacy.notRecorded.search':
            'Поисковые запросы, свободный текст форм, полные URL страниц и IP-адреса.',
        'privacy.notRecorded.ai':
            'Приватные аргументы и результаты инструментов ИИ.',
        'privacy.export.title': 'Скачать копию данных аккаунта',
        'privacy.export.description':
            'Скачайте JSON-файл с основными данными аккаунта и историей членства в Tenant, рабочих пространствах и филиалах. Общие операционные и финансовые записи не включаются.',
        'privacy.export.action': 'Скачать данные аккаунта',
        'privacy.export.scope':
            'Для защиты других участников экспорт не включает содержимое AI-разговоров, общие финансовые и операционные записи, подробности аудита и секреты входа или восстановления доступа.',
        'privacy.sessions.title': 'Сеансы и восстановление аккаунта',
        'privacy.sessions.description':
            'В настройках безопасности просматривайте устройства и активные сеансы, меняйте пароль и управляйте двухфакторной аутентификацией и ключами доступа.',
        'privacy.sessions.action': 'Управление безопасностью и сеансами',
        'privacy.account.title': 'Сведения об аккаунте и удаление данных',
        'privacy.account.description':
            'Проверьте данные профиля и возможность удаления аккаунта. Полное удаление доступно только после безопасного урегулирования истории владения и членства.',
        'privacy.account.action': 'Открыть настройки аккаунта',
        'privacy.disableNotice':
            'При выключении этой настройки существующие аналитические события аккаунта удаляются, а новые перестают записываться. Операционные данные рабочего пространства, финансовые записи, подписки и разговоры Flame не затрагиваются.',
        'feedback.page.title': 'Отзыв о продукте Lenya',
        'feedback.heading.title': 'Отзыв о продукте',
        'feedback.heading.description':
            'Поделитесь мнением с командой Lenya, выбрав несколько структурированных вариантов.',
        'feedback.success': 'Ваш отзыв отправлен. Спасибо за участие.',
        'feedback.rating.label': 'Насколько вы в целом довольны Lenya?',
        'feedback.rating.aria': 'Оценка удовлетворённости от одного до пяти',
        'feedback.category.label': 'Категория отзыва',
        'feedback.category.placeholder': 'Выберите категорию',
        'feedback.module.label': 'Связанный модуль (необязательно)',
        'feedback.feature.label': 'Связанная функция (необязательно)',
        'feedback.none': 'Не выбрано',
        'feedback.privacyNotice':
            'Форма собирает только оценку и структурированные категории. Свободный текст, номера телефонов и платёжные данные не собираются. Отправка отзыва не зависит от согласия на поведенческую аналитику.',
        'feedback.action.submitting': 'Отправка…',
        'feedback.action.submit': 'Отправить отзыв',
        'feedback.category.missing_feature': 'Необходимой функции нет',
        'feedback.category.ease_of_use': 'Удобство использования',
        'feedback.category.performance': 'Производительность',
        'feedback.category.reliability': 'Надёжность и ошибки',
        'feedback.category.support': 'Нужна помощь или поддержка',
        'feedback.category.billing': 'Подписка и оплата',
        'feedback.category.other': 'Другое',
        'feedback.module.dashboard': 'Панель управления',
        'feedback.module.subscriptions': 'Подписки',
        'feedback.module.growth': 'Развитие',
        'feedback.module.personalFinance': 'Личные финансы',
        'feedback.module.workspace': 'Рабочее пространство',
        'feedback.module.projects': 'Проекты',
        'feedback.module.store': 'Магазин',
        'feedback.module.operations': 'Операции',
        'feedback.module.manufacturing': 'Производство',
        'feedback.module.restaurant': 'Ресторан',
        'feedback.module.hospitality': 'Гостиничный бизнес',
        'feedback.module.gaming': 'Игровой центр',
        'feedback.module.payroll': 'Зарплата',
        'feedback.module.reports': 'Отчёты',
        'feedback.module.settings': 'Настройки',
        'feedback.module.members': 'Участники',
        'feedback.module.integrations': 'Интеграции',
        'feedback.feature.workspacePersonal': 'Настроить личное пространство',
        'feedback.feature.workspaceBusiness': 'Создать бизнес-пространство',
        'feedback.feature.workspaceBranch': 'Создать филиал',
        'settings.layout.title': 'Настройки аккаунта',
        'settings.layout.description':
            'Управление личными данными, безопасностью и внешним видом аккаунта',
        'settings.layout.navAria': 'Разделы настроек аккаунта',
        'settings.nav.profile': 'Профиль',
        'settings.nav.avatar': 'Выбрать аватар',
        'settings.nav.security': 'Безопасность',
        'settings.nav.privacy': 'Конфиденциальность и данные',
        'settings.nav.feedback': 'Отзыв о продукте',
        'settings.nav.appearance': 'Внешний вид',
        'settings.nav.notifications': 'Уведомления',
        'notificationsSettings.page.title': 'Настройки уведомлений',
        'notificationsSettings.page.description':
            'Выберите категории объявлений, которые будут отображаться во входящих.',
        'notificationsSettings.section.title': 'Настройки получения',
        'notificationsSettings.section.description':
            'Эти параметры действуют для новых объявлений и сохраняются отдельно для аккаунта.',
        'notificationsSettings.category.product.title': 'Обновления продукта',
        'notificationsSettings.category.product.description':
            'Новые функции, выпуски и новости продукта.',
        'notificationsSettings.category.workspace.title':
            'Активность рабочего пространства',
        'notificationsSettings.category.workspace.description':
            'Приглашения, изменения участников и общие объявления.',
        'notificationsSettings.category.billing.title': 'Подписка и оплата',
        'notificationsSettings.category.billing.description':
            'Напоминания о продлении, счета и статус платежей.',
        'notificationsSettings.category.security.title':
            'Безопасность аккаунта',
        'notificationsSettings.category.security.description':
            'Входы и события безопасности; такие уведомления всегда включены.',
        'notificationsSettings.action.save': 'Сохранить настройки',
        'notificationsSettings.action.saving': 'Сохранение…',
        'notificationsSettings.action.saved':
            'Настройки уведомлений сохранены.',
        'notificationsSettings.action.failed':
            'Не удалось сохранить настройки уведомлений. Повторите попытку.',
        'notificationsSettings.mandatory': 'Всегда включено',
        'notifications.category.product': 'Продукт',
        'notifications.category.workspace': 'Рабочее пространство',
        'notifications.category.billing': 'Оплата',
        'notifications.category.security': 'Безопасность',
        'security.page.title': 'Настройки безопасности',
        'security.password.title': 'Изменить пароль',
        'security.password.description':
            'Для защиты аккаунта используйте длинный и трудно угадываемый пароль.',
        'security.password.current': 'Текущий пароль',
        'security.password.currentPlaceholder': 'Текущий пароль',
        'security.password.new': 'Новый пароль',
        'security.password.newPlaceholder': 'Новый пароль',
        'security.password.confirm': 'Подтвердите пароль',
        'security.password.confirmPlaceholder': 'Подтвердите пароль',
        'security.password.save': 'Сохранить пароль',
        'security.password.show': 'Показать пароль',
        'security.password.hide': 'Скрыть пароль',
        'security.sessions.title': 'Активные сеансы',
        'security.sessions.description':
            'Просмотрите устройства, вошедшие в аккаунт, и завершите неизвестные сеансы.',
        'security.sessions.currentDevice': 'Это устройство',
        'security.sessions.signedInDevice': 'Устройство вошло в аккаунт',
        'security.sessions.current': 'Текущий сеанс',
        'security.sessions.unknownDevice': 'Неизвестное устройство',
        'security.sessions.unknownIp': 'Неизвестный IP-адрес',
        'security.sessions.lastActive': 'Последняя активность: {date}',
        'security.sessions.end': 'Завершить сеанс',
        'security.sessions.confirmEndPrompt':
            'Завершить этот сеанс? Устройству потребуется войти снова.',
        'security.sessions.confirmLogoutAllPrompt':
            'Завершить все сеансы, включая текущий? После этого вы выйдете из аккаунта.',
        'security.sessions.currentPassword': 'Текущий пароль',
        'security.sessions.confirmEnd': 'Подтвердить завершение сеанса',
        'security.sessions.empty':
            'Активные сеансы, хранящиеся в базе данных, не найдены.',
        'security.sessions.logoutAll': 'Выйти на всех устройствах',
        'security.sessions.confirmLogoutAll':
            'Подтвердить выход на всех устройствах',
        'security.sessions.logoutWarning':
            'Это действие также завершит сеанс на текущем устройстве. Для продолжения требуется текущий пароль.',
        'security.sessions.unavailable':
            'Управление сеансами недоступно в этой среде, поскольку не используется драйвер сеансов Laravel для базы данных.',
        'security.delete.title': 'Удалить аккаунт',
        'security.delete.descriptionAllowed':
            'Удалите аккаунт после подтверждения пароля.',
        'security.delete.descriptionBlocked':
            'Аккаунт нельзя удалить, пока он подключён к рабочему пространству.',
        'security.delete.warningTitle': 'Предупреждение',
        'security.delete.warningDescription':
            'Действуйте осторожно: это действие необратимо.',
        'security.delete.action.open': 'Удалить аккаунт',
        'security.delete.dialog.title':
            'Вы уверены, что хотите удалить аккаунт?',
        'security.delete.dialog.description':
            'После удаления данные аккаунта и связанные ресурсы будут удалены навсегда. Введите пароль для подтверждения.',
        'security.delete.password': 'Пароль',
        'security.delete.passwordPlaceholder': 'Пароль',
        'security.delete.cancel': 'Отмена',
        'security.delete.confirm': 'Удалить аккаунт',
        'security.delete.blocked.title': 'Удаление аккаунта сейчас недоступно',
        'security.delete.blocked.description':
            'Ваш аккаунт связан с одним или несколькими рабочими пространствами. Чтобы сохранить их данные, сначала передайте владение и урегулируйте членство в пространствах, а затем запросите удаление аккаунта.',
        'security.twoFactor.title': 'Двухфакторная аутентификация',
        'security.twoFactor.description':
            'Управление настройками двухфакторного входа в аккаунт.',
        'security.twoFactor.enabledDescription':
            'При входе будет запрашиваться безопасный одноразовый код. Получите его в приложении-аутентификаторе с поддержкой TOTP на телефоне.',
        'security.twoFactor.disable': 'Отключить двухфакторную аутентификацию',
        'security.twoFactor.enableDescription':
            'После включения двухфакторной аутентификации при входе потребуется защищённый код из приложения с поддержкой TOTP на телефоне.',
        'security.twoFactor.continueSetup': 'Продолжить настройку',
        'security.twoFactor.enable': 'Включить двухфакторную аутентификацию',
        'security.twoFactor.recovery.title':
            'Коды восстановления двухфакторной аутентификации',
        'security.twoFactor.recovery.description':
            'Коды восстановления помогут, если у вас нет доступа к устройству двухфакторной проверки. Храните их в надёжном менеджере паролей.',
        'security.twoFactor.recovery.hide': 'Скрыть',
        'security.twoFactor.recovery.show': 'Показать',
        'security.twoFactor.recovery.regenerate': 'Создать новые коды',
        'security.twoFactor.recovery.aria': 'Коды восстановления',
        'security.twoFactor.recovery.loading': 'Загрузка кодов восстановления',
        'security.twoFactor.recovery.warning':
            'Каждый код восстановления можно использовать только один раз для входа; после использования он удаляется. Чтобы получить новые коды, воспользуйтесь кнопкой выше.',
        'security.twoFactor.modal.manualEntry': 'Или введите код вручную',
        'security.twoFactor.modal.setupKey': 'Ключ настройки',
        'security.twoFactor.modal.copyKey': 'Скопировать ключ настройки',
        'security.twoFactor.modal.code': 'Код двухфакторной проверки',
        'security.twoFactor.modal.back': 'Назад',
        'security.twoFactor.modal.confirm': 'Подтвердить',
        'security.twoFactor.modal.successTitle':
            'Двухфакторная аутентификация включена',
        'security.twoFactor.modal.successDescription':
            'Двухфакторная аутентификация включена. Отсканируйте QR-код или введите ключ настройки в приложение-аутентификатор.',
        'security.twoFactor.modal.close': 'Закрыть',
        'security.twoFactor.modal.verifyTitle': 'Проверить код аутентификатора',
        'security.twoFactor.modal.verifyDescription':
            'Введите шестизначный код из приложения-аутентификатора.',
        'security.twoFactor.modal.next': 'Продолжить',
        'security.twoFactor.modal.enableTitle':
            'Включить двухфакторную аутентификацию',
        'security.twoFactor.modal.enableDescription':
            'Чтобы завершить настройку, отсканируйте QR-код или введите ключ настройки в приложение-аутентификатор.',
        'security.passkeys.title': 'Ключи доступа',
        'security.passkeys.description':
            'Управление ключами доступа аккаунта для входа без пароля.',
        'security.passkeys.empty.title':
            'Ключи доступа ещё не зарегистрированы',
        'security.passkeys.empty.description':
            'Добавьте ключ доступа, чтобы входить без пароля.',
        'security.passkeys.action.add': 'Добавить ключ доступа',
        'security.passkeys.unsupported':
            'Этот браузер не поддерживает ключи доступа.',
        'security.passkeys.name': 'Название ключа доступа',
        'security.passkeys.namePlaceholder': 'Например: ноутбук или телефон',
        'security.passkeys.nameHint':
            'Укажите название, чтобы позже распознать этот ключ доступа.',
        'security.passkeys.action.register': 'Зарегистрировать ключ доступа',
        'security.passkeys.action.registering': 'Регистрация…',
        'security.passkeys.cancel': 'Отмена',
        'security.passkeys.action.delete': 'Удалить ключ доступа',
        'security.passkeys.deleteTitle': 'Удалить ключ доступа',
        'security.passkeys.deleteDescription':
            'Удалить ключ доступа «{name}»? После удаления вы больше не сможете входить с его помощью.',
        'security.passkeys.deleting': 'Удаление…',
        'security.passkeys.added': 'Добавлен: {date}',
        'security.passkeys.lastUsed': 'Последнее использование: {date}',
        'common.error.title': 'Произошла ошибка.',
        'avatar.page.title': 'Выбрать аватар',
        'avatar.heading.description':
            'Открывайте персонажей Visi по мере продвижения в Lenya Club.',
        'avatar.preview.aria': 'Предпросмотр выбранного аватара',
        'avatar.selected': 'Выбранный персонаж',
        'avatar.description':
            'Эмоции, естественные движения и текстовые реакции доступны для всех открытых персонажей.',
        'avatar.xp': 'Ваш опыт: {xp} XP',
        'avatar.livePreview': 'Живой предпросмотр аватара помощника',
        'avatar.gallery.title': 'Персонажи Visi',
        'avatar.gallery.description':
            'Выполняйте миссии и учебные задания, чтобы открывать новых персонажей.',
        'avatar.gallery.unlockedCount': 'Открыто: {unlocked} из {total}',
        'avatar.requirement.locked': 'Требуется {xp} XP',
        'avatar.requirement.base': 'Стартовый персонаж',
        'avatar.requirement.unlocked': 'Открывается при {xp} XP',
        'avatar.save.pending': 'Сохранение…',
        'avatar.save.action': 'Сохранить аватар',
        'avatar.save.error': 'Не удалось сохранить аватар.',
        'avatar.save.unsaved': 'Новый выбор ещё не сохранён.',
        'avatar.save.saved': 'Текущий аватар сохранён.',
        'avatar.figure.keeper.name': 'Хранитель',
        'avatar.figure.keeper.description':
            'Спокойная форма с небольшой головой и широким корпусом.',
        'avatar.figure.visitor.name': 'Спутник',
        'avatar.figure.visitor.description':
            'Мягкий, сбалансированный образ для общения.',
        'avatar.figure.sprout.name': 'Росток',
        'avatar.figure.sprout.description':
            'Дружелюбный персонаж с более выразительным лицом.',
        'avatar.figure.sentinel.name': 'Страж',
        'avatar.figure.sentinel.description': 'Прочная геометрическая форма.',
        'avatar.figure.lantern.name': 'Фонарь',
        'avatar.figure.lantern.description':
            'Компактный образ с колоннообразной формой.',
        'avatar.figure.flame.name': 'Пламя',
        'avatar.figure.flame.description':
            'Знакомый персонаж Пламя с динамичной формой.',
        'avatar.figure.warden.name': 'Защитник',
        'avatar.figure.warden.description':
            'Купольная форма с уверенным присутствием.',
        'announcements.page.title': 'Объявления',
        'announcements.page.eyebrow': 'LENYA • UPDATES',
        'announcements.page.heading': 'Центр уведомлений',
        'announcements.page.description':
            'Официальные новости и объявления Lenya в одном месте.',
        'announcements.page.unreadCount': 'Непрочитано: {count}',
        'announcements.page.totalCount': 'Объявлений: {count}',
        'announcements.page.action.markAllRead': 'Отметить все как прочитанные',
        'announcements.page.setup.title': 'Центр уведомлений ещё не настроен',
        'announcements.page.setup.description':
            'Необходимые таблицы ещё не созданы в этой среде. Выполните следующую команду из корневой папки проекта, чтобы включить этот раздел:',
        'announcements.page.status.new': 'Новое',
        'announcements.page.status.read': 'Прочитано',
        'announcements.page.action.markRead': 'Отметить как прочитанное',
        'announcements.page.bulk.selected': 'Выбрано: {count}',
        'announcements.page.bulk.available':
            'На этой странице доступно для групповой обработки: {count}',
        'announcements.page.bulk.clear': 'Снять выделение',
        'announcements.page.bulk.toolbar': 'Групповые действия с объявлениями',
        'announcements.page.bulk.selectAll':
            'Выбрать подходящие непрочитанные объявления',
        'announcements.page.bulk.archiveSelected': 'Архивировать выбранное',
        'announcements.page.bulk.archiveConfirmTitle':
            'Подтвердите групповую архивацию',
        'announcements.page.bulk.archiveConfirmDescription':
            'Выбранные объявления будут перемещены в архив. Обязательные уведомления безопасности нельзя выбрать или изменить этим действием.',
        'announcements.page.bulk.archiveConfirmAction': 'Переместить в архив',
        'announcements.page.bulk.archiveWarning':
            'Архивацию можно отменить; содержимое не удаляется, уведомления безопасности остаются без изменений.',
        'announcements.page.bulk.archived': 'В архиве: {count}',
        'announcements.page.bulk.markSelectedRead':
            'Отметить выбранное как прочитанное',
        'announcements.page.bulk.selectItem': 'Выбрать объявление: {title}',
        'announcements.page.bulk.confirmTitle':
            'Подтвердите групповую отметку о прочтении',
        'announcements.page.bulk.confirmDescription':
            'Выбранные объявления будут отмечены как прочитанные. Изменить можно только объявления, назначенные вашей учётной записи.',
        'announcements.page.bulk.confirmAction': 'Отметить как прочитанное',
        'announcements.page.bulk.cancel': 'Назад',
        'announcements.page.bulk.warning':
            'Изменится только статус прочтения; содержимое объявлений не удаляется.',
        'announcements.page.bulk.resultTitle':
            'Результат групповой обработки объявлений',
        'announcements.page.bulk.requested': 'Проверено: {count}',
        'announcements.page.bulk.updated': 'Отмечено прочитанным: {count}',
        'announcements.page.bulk.unchanged': 'Без изменений: {count}',
        'announcements.page.bulk.failed': 'Не удалось: {count}',
        'announcements.page.empty.title': 'Входящих объявлений нет',
        'announcements.page.empty.description':
            'Здесь будут отображаться объявления, отправленные вам.',
        'announcements.page.search.label': 'Поиск объявлений',
        'announcements.page.search.placeholder':
            'Поиск по заголовку или тексту объявления',
        'announcements.page.search.submit': 'Найти',
        'announcements.page.category.label': 'Категория объявления',
        'announcements.page.category.all': 'Все категории',
        'announcements.page.view.aria': 'Фильтр объявлений',
        'announcements.page.view.all': 'Все',
        'announcements.page.view.unread': 'Непрочитанные',
        'announcements.page.view.archived': 'Архив',
        'announcements.page.action.archive': 'В архив',
        'announcements.page.action.restore': 'Восстановить',
        'announcements.page.archive.success': 'Объявление перемещено в архив.',
        'announcements.page.archive.error':
            'Не удалось архивировать объявление. Повторите попытку.',
        'announcements.page.restore.success':
            'Объявление восстановлено во входящие.',
        'announcements.page.restore.error':
            'Не удалось восстановить объявление. Повторите попытку.',
        'announcements.page.empty.search.title': 'Совпадений не найдено',
        'announcements.page.empty.search.description':
            'Измените поисковый запрос и попробуйте снова.',
        'announcements.page.empty.archive.title': 'Архив пуст',
        'announcements.page.empty.archive.description':
            'Архивированные объявления будут отображаться здесь.',
        'announcements.page.pagination.aria': 'Пагинация объявлений',
        'announcements.page.pagination.previous': 'Назад',
        'announcements.page.pagination.next': 'Далее',
        'personalFinance.navigation.overview': 'Обзор',
        'personalFinance.navigation.accounts': 'Счета и активы',
        'personalFinance.navigation.transactions': 'Операции',
        'personalFinance.navigation.budgets': 'Бюджеты',
        'personalFinance.navigation.goals': 'Цели накопления',
        'personalFinance.navigation.recurring': 'Регулярные операции',
        'personalFinance.navigation.calendar': 'Финансовый календарь',
        'personalFinance.navigation.reports': 'Отчёты',
        'personalFinance.transactions.title': 'Операции',
        'personalFinance.transactions.subtitle':
            'Журнал доходов, расходов и переводов в личном пространстве «{workspace}».',
        'personalFinance.transactions.actions.create': 'Добавить операцию',
        'personalFinance.transactions.actions.addCategory':
            'Добавить категорию',
        'personalFinance.transactions.actions.cancel': 'Отмена',
        'personalFinance.transactions.category.title': 'Добавить категорию',
        'personalFinance.transactions.category.description':
            'Выберите тип, название, значок и цвет. После сохранения категория сразу добавится и будет выбрана.',
        'personalFinance.transactions.category.type': 'Тип категории',
        'personalFinance.transactions.category.typePlaceholder':
            'Выберите тип категории',
        'personalFinance.transactions.category.typeMenu':
            'Выберите тип категории',
        'personalFinance.transactions.category.expenseDescription':
            'Покупки, счета и другие расходы',
        'personalFinance.transactions.category.incomeDescription':
            'Зарплата, продажи и другие поступления',
        'personalFinance.transactions.category.name': 'Название категории',
        'personalFinance.transactions.category.namePlaceholder':
            'Например, продукты или зарплата',
        'personalFinance.transactions.category.iconLabel': 'Значок категории',
        'personalFinance.transactions.category.iconSelect': 'Выбрать значок',
        'personalFinance.transactions.category.iconOption':
            'Выбрать значок {name}',
        'personalFinance.transactions.category.colorLabel': 'Цвет категории',
        'personalFinance.transactions.category.colorSelect': 'Выбрать цвет',
        'personalFinance.transactions.category.colorOption':
            'Выбрать цвет {color}',
        'personalFinance.transactions.category.saving': 'Сохранение…',
        'personalFinance.transactions.category.create':
            'Создать и добавить категорию',
        'personalFinance.transactions.category.toast.notFound':
            'Категория сохранена, но не найдена в списке. Обновите страницу.',
        'personalFinance.transactions.category.toast.created':
            'Категория «{name}» успешно создана.',
        'personalFinance.transactions.category.toast.createdDescription':
            'Спасибо, что уделяете время порядку в финансах.',
        'personalFinance.transactions.category.toast.refreshFailed':
            'Категория сохранена, но обновить список не удалось. Обновите страницу.',
        'personalFinance.transactions.category.toast.saveFailed':
            'Не удалось сохранить категорию.',
        'personalFinance.transactions.form.title': 'Новая операция',
        'personalFinance.transactions.form.description':
            'Операция записывается в двойную бухгалтерскую книгу. После записи её нельзя изменить или удалить; исправление выполняется сторнированием.',
        'personalFinance.transactions.form.type': 'Тип операции',
        'personalFinance.transactions.form.typePlaceholder':
            'Выберите тип операции',
        'personalFinance.transactions.form.typeMenu':
            'Тип финансового движения',
        'personalFinance.transactions.form.expenseDescription':
            'Запись платежей и расходов',
        'personalFinance.transactions.form.incomeDescription':
            'Запись поступлений и входящих средств',
        'personalFinance.transactions.form.transferLabel':
            'Перевод между счетами',
        'personalFinance.transactions.form.transferDescription':
            'Перемещение средств без записи дохода или расхода',
        'personalFinance.transactions.form.amount': 'Сумма',
        'personalFinance.transactions.form.sourceAccount': 'Счёт списания',
        'personalFinance.transactions.form.sourceAccountPlaceholder':
            'Выберите исходный счёт',
        'personalFinance.transactions.form.sourceAccountMenu': 'Ваши счета',
        'personalFinance.transactions.form.sourceAccountEmpty':
            'Сначала создайте активный счёт.',
        'personalFinance.transactions.form.sourceAccountHint':
            'Активный счёт · валюта {currency}',
        'personalFinance.transactions.form.destinationAccount':
            'Счёт назначения',
        'personalFinance.transactions.form.destinationAccountPlaceholder':
            'Выберите счёт назначения',
        'personalFinance.transactions.form.destinationAccountMenu':
            'Счета в той же валюте',
        'personalFinance.transactions.form.destinationAccountEmpty':
            'Нет доступных счетов в той же валюте.',
        'personalFinance.transactions.form.destinationAccountHint':
            'Счёт назначения · валюта {currency}',
        'personalFinance.transactions.form.categoryAria': 'Категория',
        'personalFinance.transactions.form.categoryRequired':
            'Выберите категорию для записи дохода или расхода.',
        'personalFinance.transactions.form.currency': 'Валюта',
        'personalFinance.transactions.form.currencyPlaceholder':
            'Определяется автоматически по выбранному счёту',
        'personalFinance.transactions.form.dateTime': 'Дата и время',
        'personalFinance.transactions.form.descriptionLabel':
            'Описание (необязательно)',
        'personalFinance.transactions.form.descriptionPlaceholder':
            'Краткое описание операции',
        'personalFinance.transactions.form.saving': 'Сохранение…',
        'personalFinance.transactions.form.submit':
            'Записать в финансовый журнал',
        'personalFinance.transactions.form.accountRequired':
            'Сначала создайте активный счёт.',
        'personalFinance.transactions.ledger.title': 'Журнал операций',
        'personalFinance.transactions.ledger.description':
            'Финансовых записей в личном пространстве: {count}',
        'personalFinance.transactions.ledger.searchPlaceholder':
            'Поиск по описаниям, счетам или категориям…',
        'personalFinance.transactions.ledger.searchAria': 'Поиск операций',
        'personalFinance.transactions.ledger.typeFilterAria':
            'Фильтр по типу операции',
        'personalFinance.transactions.ledger.typeFilterPlaceholder': 'Все типы',
        'personalFinance.transactions.ledger.typeFilterMenu':
            'Показать операции',
        'personalFinance.transactions.ledger.all': 'Все',
        'personalFinance.transactions.ledger.allDescription':
            'Показать все операции',
        'personalFinance.transactions.ledger.incomeDescription':
            'Поступления и входящие средства',
        'personalFinance.transactions.ledger.expenseDescription':
            'Платежи и расходы',
        'personalFinance.transactions.ledger.transferDescription':
            'Переводы между счетами',
        'personalFinance.transactions.ledger.reversalDescription':
            'Сторнированные операции',
        'personalFinance.transactions.ledger.apply': 'Применить фильтры',
        'personalFinance.transactions.ledger.clear': 'Сбросить фильтры',
        'personalFinance.transactions.entry.reversed': 'Сторнирована',
        'personalFinance.transactions.entry.reversalOf': 'Сторно записи №{id}',
        'personalFinance.transactions.entry.noDescription': 'Без описания',
        'personalFinance.transactions.reverse.reasonPlaceholder':
            'Причина сторнирования (необязательно)',
        'personalFinance.transactions.reverse.confirm': 'Подтвердить сторно',
        'personalFinance.transactions.reverse.action': 'Сторнировать операцию',
        'personalFinance.transactions.empty.title':
            'Нет операций для отображения.',
        'personalFinance.transactions.empty.description':
            'Добавьте первый доход, расход или перевод, чтобы начать вести личный журнал.',
        'personalFinance.transactions.pagination':
            'Постраничная навигация по операциям',
        'personalFinance.shell.titleSuffix': 'Личные финансы Lenya',
        'personalFinance.shell.brandSubtitle': 'Личные финансы',
        'personalFinance.shell.navigationLabel': 'Навигация по личным финансам',
        'personalFinance.shell.connectedTitle': 'Подключено к главной книге',
        'personalFinance.shell.demoTitle': 'Демо-среда',
        'personalFinance.shell.connectedDescription':
            'Этот раздел получает данные из главной книги вашего личного пространства. Суммы отображаются отдельно для каждой валюты.',
        'personalFinance.shell.demoDescription':
            'Числа и события в этом разделе являются примерами и не отражают реальное финансовое положение.',
        'personalFinance.shell.statusConnected': 'Подключено к главной книге',
        'personalFinance.shell.statusDemo': 'Демонстрация',
        'personalFinance.shell.demoNotice':
            'Все данные и суммы в этой среде вымышлены. Транзакции, платежи, переводы и изменения не сохраняются.',
        'personalFinance.shell.footerLive':
            'Эта страница получает данные из главной книги и счетов вашего личного пространства.',
        'personalFinance.shell.footerDemo':
            'Демо Personal Finance · Валюта указана для примера · Подключение финансового ядра ещё не включено.',
        'personalFinance.shell.tableEmpty': 'Нет данных для отображения.',
        'personalFinance.shell.progressDefault': 'Прогресс',
        'personalFinance.shell.cashflowIncome': 'Пример дохода',
        'personalFinance.shell.cashflowExpense': 'Пример расхода',
        'personalFinance.shell.cashflowAria':
            'Пример графика доходов и расходов за двенадцать периодов',
        'personalFinance.shell.cashflowStart': 'Начало периода',
        'personalFinance.shell.cashflowMiddle': 'Середина периода',
        'personalFinance.shell.cashflowEnd': 'Конец периода',
        'personalFinance.shell.disabledAction':
            'Доступно после подключения финансового ядра.',
        'personalFinance.overview.title': 'Финансовый обзор',
        'personalFinance.overview.subtitle':
            'Финансовый обзор личного пространства «{workspace}» с учётом доходов и расходов всех принадлежащих вам компаний',
        'personalFinance.overview.income':
            'Доход за текущий месяц · {currency}',
        'personalFinance.overview.expense':
            'Расходы за текущий месяц · {currency}',
        'personalFinance.overview.net': 'Чистый денежный поток · {currency}',
        'personalFinance.overview.period': 'С {from} по {to}',
        'personalFinance.overview.refundHint':
            'После учёта зарегистрированных отмен',
        'personalFinance.overview.netHint': 'Доходы минус расходы',
        'personalFinance.overview.emptyMonth':
            'В этом месяце ещё не зарегистрировано финансовых операций.',
        'personalFinance.overview.workspacesAria':
            'Рабочие пространства, включённые в обзор',
        'personalFinance.overview.workspacesHeading':
            'Рабочие пространства в этом отчёте:',
        'personalFinance.overview.workspacePersonal': 'Личное',
        'personalFinance.overview.workspaceBusiness': 'Бизнес',
        'personalFinance.overview.accountsTitle':
            'Объединённые финансовые счета',
        'personalFinance.overview.accountsDescription':
            'Каждый общий банковский счёт отображается один раз. Остатки рассчитываются по всем вашим компаниям, валюты не суммируются.',
        'personalFinance.overview.accountType.cash': 'Наличные',
        'personalFinance.overview.accountType.bank': 'Банк',
        'personalFinance.overview.accountType.wallet': 'Кошелёк',
        'personalFinance.overview.accountType.other': 'Другое',
        'personalFinance.overview.accountShared': 'Общий для пространств',
        'personalFinance.overview.accountInactive': 'Неактивен',
        'personalFinance.overview.accountSourceWorkspaces':
            'Подключённые пространства: {workspaces}',
        'personalFinance.overview.accountsEmpty':
            'Финансовые счета ещё не созданы.',
        'personalFinance.overview.budgetsTitle': 'Активные бюджеты',
        'personalFinance.overview.budgetsDescription':
            'Фактическое использование рассчитывается по операциям главной книги в пределах периода каждого бюджета.',
        'personalFinance.overview.budgetPeriod': 'С {from} по {to}',
        'personalFinance.overview.budgetsEmpty':
            'Нет активных бюджетов для отображения.',
        'personalFinance.overview.transactionsTitle': 'Последние операции',
        'personalFinance.overview.transactionsDescription':
            'Последние доходы и расходы, зарегистрированные в личном пространстве и принадлежащих вам компаниях',
        'personalFinance.overview.transactionsEmpty':
            'Операции ещё не зарегистрированы.',
        'personalFinance.overview.transactionType.income': 'Доход',
        'personalFinance.overview.transactionType.expense': 'Расход',
        'personalFinance.overview.transactionType.transfer': 'Перевод',
        'personalFinance.overview.transactionType.reversal': 'Отмена',
        'personalFinance.overview.transactionWorkspacePersonal':
            'Личное пространство',
        'personalFinance.overview.transactionCategoryUncategorized':
            'Без категории',
        'personalFinance.accounts.title': 'Счета и активы',
        'personalFinance.accounts.subtitle':
            'Ваши основные счета в личном пространстве «{workspace}»; остатки включают связанные счета принадлежащих вам компаний.',
        'personalFinance.accounts.action.create': 'Добавить счёт',
        'personalFinance.accounts.metric.total': 'Всего счетов',
        'personalFinance.accounts.metric.totalHint': 'Зарегистрированные счета',
        'personalFinance.accounts.metric.active': 'Активные счета',
        'personalFinance.accounts.metric.activeHint': 'Доступны для операций',
        'personalFinance.accounts.metric.currencies': 'Валюты',
        'personalFinance.accounts.metric.currenciesHint':
            'Остатки в разных валютах не суммируются',
        'personalFinance.accounts.status.confirmDeactivate':
            'Отключить счёт «{name}»?',
        'personalFinance.accounts.status.confirmActivate':
            'Повторно активировать счёт «{name}»?',
        'personalFinance.accounts.status.pending': 'Изменение статуса счёта…',
        'personalFinance.accounts.status.deactivated': 'Счёт отключён.',
        'personalFinance.accounts.status.activated':
            'Счёт повторно активирован.',
        'personalFinance.accounts.status.error':
            'Не удалось изменить статус счёта. Проверьте его состояние и права доступа.',
        'personalFinance.accounts.form.editTitle': 'Изменить счёт',
        'personalFinance.accounts.form.createTitle': 'Добавить счёт',
        'personalFinance.accounts.form.description':
            'Валюта должна быть трёхбуквенным кодом ISO 4217, например EUR или USD.',
        'personalFinance.accounts.field.name': 'Название счёта',
        'personalFinance.accounts.field.type': 'Тип счёта',
        'personalFinance.accounts.field.currency': 'Валюта',
        'personalFinance.accounts.field.institution':
            'Название учреждения (необязательно)',
        'personalFinance.accounts.field.reference':
            'Отображаемый идентификатор (необязательно)',
        'personalFinance.accounts.field.typeAria': 'Тип счёта',
        'personalFinance.accounts.field.typePlaceholder': 'Выбрать тип счёта',
        'personalFinance.accounts.field.typeMenu': 'Выберите тип счёта',
        'personalFinance.accounts.option.bankDescription': 'Банковский счёт',
        'personalFinance.accounts.option.cashDescription': 'Наличные средства',
        'personalFinance.accounts.option.walletDescription':
            'Цифровой или внутренний кошелёк',
        'personalFinance.accounts.option.otherDescription':
            'Другие финансовые счета',
        'personalFinance.accounts.form.saving': 'Сохранение…',
        'personalFinance.accounts.form.save': 'Сохранить счёт',
        'personalFinance.accounts.form.cancel': 'Отмена',
        'personalFinance.accounts.form.lockedHelp':
            'У этого счёта есть история в главной книге. Тип и валюта заблокированы для сохранения целостности учёта. Название и отображаемые сведения можно изменить.',
        'personalFinance.accounts.list.title': 'Список счетов',
        'personalFinance.accounts.list.description':
            'Поиск и фильтрация счетов, связанных с главной книгой',
        'personalFinance.accounts.search.placeholder':
            'Поиск по названию, валюте или идентификатору…',
        'personalFinance.accounts.search.aria': 'Поиск счетов',
        'personalFinance.accounts.filter.all': 'Все',
        'personalFinance.accounts.status.active': 'Активен',
        'personalFinance.accounts.status.inactive': 'Неактивен',
        'personalFinance.accounts.institution.unknown': 'Учреждение не указано',
        'personalFinance.accounts.sharedWorkspaces':
            'В ваших компаниях: {workspaces}',
        'personalFinance.accounts.action.edit': 'Изменить',
        'personalFinance.accounts.action.deactivate': 'Отключить',
        'personalFinance.accounts.action.activate': 'Включить',
        'personalFinance.accounts.state.saving': 'Сохранение…',
        'personalFinance.accounts.empty':
            'Нет счетов, соответствующих этому фильтру.',
        'personalFinance.budgets.title': 'Бюджеты',
        'personalFinance.budgets.subtitle':
            'Бюджеты личного пространства «{workspace}»; использование рассчитывается по главной книге.',
        'personalFinance.budgets.action.create': 'Новый бюджет',
        'personalFinance.budgets.metric.total': 'Всего бюджетов',
        'personalFinance.budgets.metric.totalHint':
            'Зарегистрированные бюджеты',
        'personalFinance.budgets.metric.active': 'Активные бюджеты',
        'personalFinance.budgets.metric.activeHint': 'Под наблюдением',
        'personalFinance.budgets.metric.exceeded': 'Превышение лимита',
        'personalFinance.budgets.metric.exceededHint': 'Требует проверки',
        'personalFinance.budgets.status.confirmArchive':
            'Архивировать бюджет «{name}»? Данные использования и история сохранятся.',
        'personalFinance.budgets.status.confirmReactivate':
            'Повторно активировать бюджет «{name}»?',
        'personalFinance.budgets.status.pending': 'Изменение статуса бюджета…',
        'personalFinance.budgets.status.archived': 'Бюджет архивирован.',
        'personalFinance.budgets.status.reactivated':
            'Бюджет повторно активирован.',
        'personalFinance.budgets.status.error':
            'Не удалось изменить статус бюджета. Проверьте состояние и права доступа.',
        'personalFinance.budgets.form.createTitle': 'Создать бюджет',
        'personalFinance.budgets.form.description':
            'Использование бюджета рассчитывается по расходным операциям выбранной категории и периода. Разные валюты не суммируются.',
        'personalFinance.budgets.form.noExpenseCategories':
            'У вас пока нет активной категории расходов. Сначала перейдите на',
        'personalFinance.budgets.form.noExpenseCategoriesLink':
            'страницу операций',
        'personalFinance.budgets.form.noExpenseCategoriesHint':
            'и создайте категорию расходов.',
        'personalFinance.budgets.field.name': 'Название бюджета',
        'personalFinance.budgets.field.namePlaceholder':
            'Например, расходы на дом',
        'personalFinance.budgets.field.target': 'Лимит бюджета',
        'personalFinance.budgets.field.currency': 'Валюта',
        'personalFinance.budgets.field.startDate': 'Начало периода',
        'personalFinance.budgets.field.endDate': 'Конец периода',
        'personalFinance.budgets.form.saving': 'Сохранение…',
        'personalFinance.budgets.form.save': 'Сохранить бюджет',
        'personalFinance.budgets.form.cancel': 'Отмена',
        'personalFinance.budgets.list.title': 'Личные бюджеты',
        'personalFinance.budgets.list.description':
            'Зарегистрировано бюджетов: {count} · суммы разделены по валютам',
        'personalFinance.budgets.status.active': 'Активен',
        'personalFinance.budgets.status.inactive': 'Архивирован',
        'personalFinance.budgets.period': 'С {from} по {to}',
        'personalFinance.budgets.usage.active': 'Использование бюджета',
        'personalFinance.budgets.usage.archived':
            'Последнее зарегистрированное использование',
        'personalFinance.budgets.usage.progress':
            'Использование бюджета «{name}»',
        'personalFinance.goals.progress': 'Прогресс цели «{name}»',
        'personalFinance.reports.expenseShare':
            'Доля расходов «{name}» {currency}',
        'personalFinance.budgets.amount.actual': 'Фактические расходы',
        'personalFinance.budgets.amount.target': 'Установленный лимит',
        'personalFinance.budgets.amount.exceeded': 'Превышение лимита',
        'personalFinance.budgets.amount.remaining': 'Остаток',
        'personalFinance.budgets.action.saving': 'Сохранение…',
        'personalFinance.budgets.action.archive': 'Архивировать бюджет',
        'personalFinance.budgets.action.reactivate': 'Повторно активировать',
        'personalFinance.budgets.empty.title': 'Бюджеты ещё не созданы.',
        'personalFinance.budgets.empty.description':
            'Чтобы начать, выберите категорию расходов и установите лимит бюджета.',
        'personalFinance.budgets.empty.action': 'Создать первый бюджет',
        'personalFinance.goals.title': 'Цели накоплений',
        'personalFinance.goals.subtitle':
            'Прогресс рассчитывается по фактическим остаткам выбранных счетов в реестре «{workspace}».',
        'personalFinance.goals.action.new': 'Новая цель',
        'personalFinance.goals.metric.active': 'Активные цели',
        'personalFinance.goals.metric.activeHint': 'Назначенные счета',
        'personalFinance.goals.metric.completed': 'Выполненные цели',
        'personalFinance.goals.metric.completedHint': 'По остатку на счёте',
        'personalFinance.goals.metric.accounts': 'Доступные счета',
        'personalFinance.goals.metric.accountsHint': 'Активные счета без цели',
        'personalFinance.goals.status.archiveConfirm':
            'Архивировать цель «{name}»? Остаток счёта и операции не изменятся.',
        'personalFinance.goals.status.activateConfirm':
            'Повторно активировать «{name}»?',
        'personalFinance.goals.status.updating': 'Обновление статуса цели…',
        'personalFinance.goals.status.archived': 'Цель архивирована.',
        'personalFinance.goals.status.reactivated':
            'Цель повторно активирована.',
        'personalFinance.goals.status.error':
            'Не удалось изменить цель. Проверьте её статус и права доступа.',
        'personalFinance.goals.form.title': 'Создать цель накоплений',
        'personalFinance.goals.form.description':
            'Каждая цель связана с отдельным счётом. Пополнения и списания по этому счёту обновляют прогресс.',
        'personalFinance.goals.form.noAccounts':
            'Нет доступных активных счетов без цели. Сначала откройте',
        'personalFinance.goals.form.accountsPage': 'страницу счетов',
        'personalFinance.goals.form.noAccountsHint':
            'чтобы создать накопительный счёт или освободить существующий.',
        'personalFinance.goals.field.name': 'Название цели',
        'personalFinance.goals.field.namePlaceholder':
            'Например, резервный фонд',
        'personalFinance.goals.field.account': 'Накопительный счёт',
        'personalFinance.goals.field.accountPlaceholder':
            'Выберите накопительный счёт',
        'personalFinance.goals.field.accountMenu':
            'Выберите счёт для накоплений',
        'personalFinance.goals.field.accountDescription':
            'Накопительный счёт · {currency}',
        'personalFinance.goals.field.targetAmount': 'Целевая сумма',
        'personalFinance.goals.field.targetDate':
            'Целевая дата (необязательно)',
        'personalFinance.goals.form.saving': 'Сохранение…',
        'personalFinance.goals.form.save': 'Сохранить цель',
        'personalFinance.goals.form.cancel': 'Отмена',
        'personalFinance.goals.list.title': 'Цели накоплений',
        'personalFinance.goals.list.description':
            'Целей: {count} · остатки считываются напрямую из реестра',
        'personalFinance.goals.status.completed': 'Выполнена',
        'personalFinance.goals.status.active': 'Активна',
        'personalFinance.goals.status.archivedLabel': 'В архиве',
        'personalFinance.goals.card.dueDate': 'Срок',
        'personalFinance.goals.card.balance': 'Остаток на счёте',
        'personalFinance.goals.card.target': 'Целевая сумма',
        'personalFinance.goals.card.percentComplete': 'Выполнено: {value}%',
        'personalFinance.goals.card.achieved': 'Цель достигнута',
        'personalFinance.goals.card.remaining': 'Осталось: {amount}',
        'personalFinance.goals.card.archive': 'Архивировать цель',
        'personalFinance.goals.card.activate': 'Повторно активировать',
        'personalFinance.goals.empty.title': 'Цели накоплений ещё не созданы.',
        'personalFinance.goals.empty.description':
            'Назначьте счёт цели. Текущий остаток и будущие операции будут определять прогресс.',
        'personalFinance.goals.empty.action': 'Создать первую цель',
        'personalFinance.reports.title': 'Отчёты и анализ',
        'personalFinance.reports.subtitle':
            'Анализируйте доходы, расходы и их структуру по реестру операций.',
        'personalFinance.reports.error.invalidRange':
            'Неверный диапазон дат. Проверьте начальную и конечную даты.',
        'personalFinance.reports.error.load':
            'Не удалось загрузить отчёт. Повторите попытку.',
        'personalFinance.reports.action.export': 'Экспорт CSV',
        'personalFinance.reports.filter.from': 'С',
        'personalFinance.reports.filter.to': 'По',
        'personalFinance.reports.filter.apply': 'Применить период',
        'personalFinance.reports.summary.currency': 'Отчёт в {currency}',
        'personalFinance.reports.summary.income': 'Общий доход',
        'personalFinance.reports.summary.expense': 'Общие расходы',
        'personalFinance.reports.summary.net': 'Чистый денежный поток',
        'personalFinance.reports.summary.afterReversals':
            'С учётом корректировок и сторно',
        'personalFinance.reports.summary.netHint': 'Доходы минус расходы',
        'personalFinance.reports.summary.empty':
            'За этот период доходы и расходы не зарегистрированы.',
        'personalFinance.reports.trend.title': 'Динамика по месяцам',
        'personalFinance.reports.trend.description':
            'Сравнение ежемесячных поступлений и расходов по каждой валюте.',
        'personalFinance.reports.trend.income': 'Доход',
        'personalFinance.reports.trend.expense': 'Расходы',
        'personalFinance.reports.trend.empty':
            'За этот период нет помесячных данных.',
        'personalFinance.reports.chart.incomeAria':
            'Доход за {month}: {amount}',
        'personalFinance.reports.chart.incomeTitle': 'Доход: {amount}',
        'personalFinance.reports.chart.expenseAria':
            'Расходы за {month}: {amount}',
        'personalFinance.reports.chart.expenseTitle': 'Расходы: {amount}',
        'personalFinance.reports.categories.title': 'Структура расходов',
        'personalFinance.reports.categories.description':
            'Доля категории рассчитывается только среди расходов в той же валюте.',
        'personalFinance.reports.categories.empty':
            'За этот период нет категорий расходов.',
        'personalFinance.reports.categories.percentShare':
            '{value}% расходов в этой валюте',
        'personalFinance.reports.month.01': 'Фарвардин',
        'personalFinance.reports.month.02': 'Ордибехешт',
        'personalFinance.reports.month.03': 'Хордад',
        'personalFinance.reports.month.04': 'Тир',
        'personalFinance.reports.month.05': 'Мордад',
        'personalFinance.reports.month.06': 'Шахривар',
        'personalFinance.reports.month.07': 'Мехр',
        'personalFinance.reports.month.08': 'Абан',
        'personalFinance.reports.month.09': 'Азер',
        'personalFinance.reports.month.10': 'Дей',
        'personalFinance.reports.month.11': 'Бахман',
        'personalFinance.reports.month.12': 'Эсфанд',
        'moneyInput.placeholder': 'Например: 1 000 000',
        'moneyInput.currency.rial': 'Иранский риал',
        'moneyInput.currency.amount': 'Сумма',
        'moneyInput.helper': 'Разделители тысяч добавляются автоматически',
        'moneyInput.suffix': 'Сумма',
        'moneyInput.toman.title': 'Эквивалент в томанах',
        'moneyInput.toman.unit': 'томанов',
        'moneyInput.toman.rialEmpty':
            'Введите сумму в риалах, чтобы увидеть эквивалент в томанах.',
        'moneyInput.toman.onlyRial':
            'Эквивалент в томанах доступен только для сумм в риалах.',
        'moneyInput.toman.noCurrency':
            'Выберите валюту, чтобы определить доступность пересчёта.',
        'moneyInput.error.invalid': 'Введите корректную сумму.',
        'moneyInput.error.minimum': 'Сумма должна быть не меньше {amount}.',
        'moneyInput.error.maximum': 'Сумма не может превышать {amount}.',
        'personalFinance.calendar.title': 'Финансовый календарь',
        'personalFinance.calendar.subtitle':
            'Финансовые события личного пространства «{workspace}»',
        'personalFinance.calendar.month.title': 'План на месяц',
        'personalFinance.calendar.month.description':
            'Календарь операций, сроков целей накопления и дат начала или окончания активных бюджетов.',
        'personalFinance.calendar.previousMonth': 'Предыдущий месяц',
        'personalFinance.calendar.nextMonth': 'Следующий месяц',
        'personalFinance.calendar.dayEventCount': 'Событий: {count}',
        'personalFinance.calendar.eventsFor': 'События за {date}',
        'personalFinance.calendar.eventsDescription':
            'События загружаются из реестра, целей накопления и активных бюджетов.',
        'personalFinance.calendar.eventType.transaction': 'Записанная операция',
        'personalFinance.calendar.eventType.goal': 'Срок цели накопления',
        'personalFinance.calendar.eventType.budget': 'Период бюджета',
        'personalFinance.calendar.event.transaction.income':
            'Поступление дохода',
        'personalFinance.calendar.event.transaction.expense': 'Расход записан',
        'personalFinance.calendar.event.transaction.transfer':
            'Перевод средств',
        'personalFinance.calendar.event.transaction.reversal':
            'Сторно операции',
        'personalFinance.calendar.event.transaction.default':
            'Финансовая операция',
        'personalFinance.calendar.event.goalDeadline': 'Срок цели: {name}',
        'personalFinance.calendar.event.budgetStart': 'Начало бюджета: {name}',
        'personalFinance.calendar.event.budgetEnd': 'Окончание бюджета: {name}',
        'personalFinance.calendar.empty.title': 'На этот день событий нет',
        'personalFinance.calendar.empty.description':
            'Переключайте месяцы, чтобы просматривать события.',
        'bulkAction.preview.selectedCount': 'Выбрано элементов',
        'bulkAction.selection.limitReached':
            'Достигнут лимит выбора: {count}. Очистите выбор, чтобы продолжить.',
        'bulkAction.preview.moreItems': 'и ещё {count}',
        'bulkAction.preview.processing': 'Выполняется…',
        'projects.bulk.selection': 'Выбрано проектов: {count}',
        'projects.bulk.total': 'Проектов на этой странице: {count}',
        'projects.bulk.clear': 'Снять выделение',
        'projects.bulk.aria': 'Массовые действия с проектами',
        'projects.bulk.selectAll': 'Выбрать все проекты на этой странице',
        'projects.bulk.selectItem': 'Выбрать проект',
        'projects.bulk.export': 'Экспорт',
        'projects.bulk.export.title': 'Экспорт выбранных проектов',
        'projects.bulk.export.description':
            'Экспортируются только проекты, доступные вам в этой рабочей области. Финансовые данные включаются только при наличии права на их просмотр.',
        'projects.bulk.export.confirm': 'Создать CSV-файл',
        'projects.bulk.export.cancel': 'Назад',
        'projects.bulk.tableAria': 'Проекты рабочей области',
        'adminIntelligence.customer.pageTitle': 'Customer 360',
        'adminIntelligence.customer.eyebrow':
            'CUSTOMER 360 / ПОДТВЕРЖДЁННАЯ УЧЁТНАЯ ЗАПИСЬ',
        'adminIntelligence.customer.description':
            'Сводная информация об учётной записи, членстве, рабочих пространствах, подписках и структурированных действиях в Lenya.',
        'adminIntelligence.customer.featureKicker': 'ИСПОЛЬЗОВАНИЕ ФУНКЦИЙ',
        'adminIntelligence.customer.featureAdoption':
            'Использование функций этой учётной записью',
        'adminIntelligence.customer.analyticsDisabled': 'Аналитика отключена',
        'adminIntelligence.customer.consentRequired':
            'Для этой учётной записи не включено согласие на анализ опыта, поэтому данные об использовании не собирались.',
        'adminIntelligence.customer.featuresWithEvents': 'Функции с событиями',
        'adminIntelligence.customer.trackedFeatures': 'Отслеживаемые функции',
        'adminIntelligence.customer.unknownFeatureKeys': 'Ключи вне каталога',
        'adminIntelligence.customer.partialCoverage':
            'В отчёте показаны только структурированные события, зарегистрированные с согласия пользователя. Отсутствие наблюдений не доказывает, что функция не использовалась; покрытие пока неполное.',
        'adminIntelligence.customer.tableCaption':
            'Количество и время использования функций этой учётной записи',
        'adminIntelligence.customer.feature': 'Функция',
        'adminIntelligence.customer.section': 'Раздел',
        'adminIntelligence.customer.usageCount': 'Использований',
        'adminIntelligence.customer.firstUse': 'Первое использование',
        'adminIntelligence.customer.lastUse': 'Последнее использование',
        'adminIntelligence.customer.dataStatus': 'Состояние данных',
        'adminIntelligence.customer.usageRecorded':
            'Использование зарегистрировано',
        'adminIntelligence.customer.noFeatureEvent':
            'Событие не зарегистрировано',
        'adminIntelligence.customer.unregisteredFeatures':
            'Зарегистрированные ключи вне каталога',
        'adminIntelligence.customer.notAvailable': '—',
        'adminIntelligence.customer.recordedUses':
            'Зафиксировано использований: {count}',
        'adminIntelligence.customer.unknownFeatureSummary':
            'Использований: {count} · Первое: {first} · Последнее: {last}',
        'adminIntelligence.customer.platformAdmin': 'Администратор платформы',
        'adminIntelligence.customer.account': 'Учётная запись',
        'adminIntelligence.customer.memberSince': 'Дата регистрации: {date}',
        'adminIntelligence.customer.reportDate': 'Отчёт от {date}',
        'adminIntelligence.customer.backToCustomers':
            'Вернуться к списку клиентов',
        'adminIntelligence.customer.emailNotSet':
            'Электронная почта не указана',
        'adminIntelligence.customer.metric.organizationMembership':
            'Членство в организациях',
        'adminIntelligence.customer.metric.organizationMembershipNote':
            'Тенанты с активным членством',
        'adminIntelligence.customer.metric.workspaces': 'Рабочие пространства',
        'adminIntelligence.customer.metric.workspacesNote':
            'Доступные и не архивные пространства',
        'adminIntelligence.customer.metric.activeBranches': 'Активные филиалы',
        'adminIntelligence.customer.metric.activeBranchesNote':
            'Во всех доступных пространствах',
        'adminIntelligence.customer.metric.trackedInteractions':
            'Зафиксированные действия',
        'adminIntelligence.customer.metric.trackedInteractionsNote':
            'Только структурированные события',
        'adminIntelligence.customer.tenantKicker': 'ОРГАНИЗАЦИИ И ПОДПИСКИ',
        'adminIntelligence.customer.connectedOrganizations':
            'Подключённые организации и подписки',
        'adminIntelligence.customer.noActiveOrganization':
            'Для этой учётной записи не зарегистрировано активное членство в организации.',
        'adminIntelligence.customer.rolePrefix': 'Роль:',
        'adminIntelligence.customer.subscriptionNotRecorded':
            'Подписка не зарегистрирована',
        'adminIntelligence.customer.planPrefix': 'Тариф:',
        'adminIntelligence.customer.notDefined': 'Не определено',
        'adminIntelligence.customer.startsAt': 'Начало: {date}',
        'adminIntelligence.customer.endsAt': 'Окончание: {date}',
        'adminIntelligence.customer.renewalStopped':
            'Следующее продление будет остановлено',
        'adminIntelligence.customer.activityKicker':
            'АКТИВНОСТЬ УЧЁТНОЙ ЗАПИСИ',
        'adminIntelligence.customer.latestActivity':
            'Последние зарегистрированные действия',
        'adminIntelligence.customer.noEvents': 'Нет событий',
        'adminIntelligence.customer.noProductEvents':
            'Для этой учётной записи пока не зарегистрированы события продукта.',
        'adminIntelligence.customer.noModule': 'Без модуля',
        'adminIntelligence.customer.workspaceKicker':
            'ПРОФИЛЬ РАБОЧЕГО ПРОСТРАНСТВА',
        'adminIntelligence.customer.workspaceProfile':
            'Пространства, бизнес-профили и разрешения модулей',
        'adminIntelligence.customer.workspaceCount':
            'Рабочих пространств: {count}',
        'adminIntelligence.customer.noActiveWorkspaces':
            'Для этой учётной записи не найдено активное рабочее пространство с действительным членством.',
        'adminIntelligence.customer.personalWorkspace': 'Личное пространство',
        'adminIntelligence.customer.businessWorkspace':
            'Рабочее пространство бизнеса',
        'adminIntelligence.customer.profilePrefix': 'Профиль:',
        'adminIntelligence.customer.organizationRolePrefix':
            'Роль в организации:',
        'adminIntelligence.customer.activeBranchesPrefix': 'Активные филиалы:',
        'adminIntelligence.customer.baseProfileModules':
            'Основные модули профиля',
        'adminIntelligence.customer.noStandardProfile':
            'Для этого пространства не зарегистрирован стандартный профиль.',
        'adminIntelligence.customer.licensedModules':
            'Модули, разрешённые тарифом',
        'adminIntelligence.customer.licensedModulesMissing':
            'Для подключённого тарифа не зарегистрирован список разрешённых модулей; их активация не предполагается.',
        'adminIntelligence.customer.privacyNote':
            'В этом административном представлении используются только разрешённые данные о членстве и событиях. Текст разговоров Flame, пароли, платёжные данные и личные записи сотрудников не отображаются.',
        'adminIntelligence.customer.role.owner': 'Владелец',
        'adminIntelligence.customer.role.admin': 'Администратор',
        'adminIntelligence.customer.role.manager': 'Менеджер пространства',
        'adminIntelligence.customer.role.member': 'Участник',
        'adminIntelligence.customer.role.employee': 'Сотрудник',
        'adminIntelligence.customer.subscription.active': 'Активна',
        'adminIntelligence.customer.subscription.canceled': 'Отменена',
        'adminIntelligence.customer.subscription.expired': 'Истекла',
        'adminIntelligence.customer.subscription.past_due': 'Просрочена',
        'adminIntelligence.customer.subscription.suspended': 'Приостановлена',
        'adminIntelligence.customer.event.user.registered':
            'Учётная запись создана',
        'adminIntelligence.customer.event.workspace.created':
            'Рабочее пространство создано',
        'adminIntelligence.customer.event.module.viewed': 'Просмотр раздела',
        'adminIntelligence.customer.event.feature.used': 'Функция использована',
        'adminIntelligence.customer.module.auth': 'Аутентификация',
        'adminIntelligence.customer.module.dashboard': 'Панель управления',
        'adminIntelligence.customer.module.subscriptions': 'Подписки',
        'adminIntelligence.customer.module.growth': 'Развитие',
        'adminIntelligence.customer.module.personal-finance': 'Личные финансы',
        'adminIntelligence.customer.module.workspace': 'Рабочее пространство',
        'adminIntelligence.customer.module.projects': 'Проекты',
        'adminIntelligence.customer.module.store': 'Магазин',
        'adminIntelligence.customer.module.operations': 'Операции',
        'adminIntelligence.customer.module.manufacturing': 'Производство',
        'adminIntelligence.customer.module.restaurant': 'Ресторан',
        'adminIntelligence.customer.module.hospitality': 'Гостиничный бизнес',
        'adminIntelligence.customer.module.gaming': 'Игры',
        'adminIntelligence.customer.module.payroll': 'Расчёт зарплаты',
        'adminIntelligence.customer.module.reports': 'Отчёты',
        'adminIntelligence.customer.module.settings': 'Настройки',
        'adminIntelligence.customer.module.members': 'Участники',
        'adminIntelligence.customer.module.integrations': 'Интеграции',
        'adminIntelligence.customer.module.finance': 'Финансы',
        'adminIntelligence.customer.module.branches': 'Филиалы',
        'adminIntelligence.customer.module.inventory': 'Склад',
        'adminIntelligence.customer.module.rental': 'Аренда',
        'adminIntelligence.customer.module.industry_workflows':
            'Отраслевые процессы',
        'adminIntelligence.customer.feature.workspace.personal.provision':
            'Настроить личное пространство',
        'adminIntelligence.customer.feature.workspace.business.create':
            'Создать рабочее пространство бизнеса',
        'adminIntelligence.customer.feature.workspace.branch.create':
            'Создать филиал',
        'adminIntelligence.customer.feature.workspace.member.add':
            'Пригласить участника пространства',
        'adminIntelligence.customer.feature.workspace.member.update':
            'Управлять ролью и статусом участника',
        'adminIntelligence.customer.feature.workspace.member.remove':
            'Удалить доступ участника',
        'adminIntelligence.customer.feature.workspace.role.create':
            'Создать пользовательскую роль',
        'adminIntelligence.customer.feature.financial.account.create':
            'Создать финансовый счёт',
        'adminIntelligence.customer.feature.financial.category.create':
            'Создать категорию личных финансов',
        'adminIntelligence.customer.feature.workspace.financial-category.create':
            'Создать финансовую категорию пространства',
        'adminIntelligence.customer.feature.workspace.cost-center.create':
            'Создать центр затрат',
        'adminIntelligence.customer.feature.workspace.ledger.transaction.record':
            'Записать операцию в главной книге пространства',
        'adminIntelligence.customer.feature.financial.budget.create':
            'Создать бюджет',
        'adminIntelligence.customer.feature.financial.transaction.record':
            'Записать личную финансовую операцию',
        'adminIntelligence.customer.feature.personal-finance.saving-goal.create':
            'Создать цель накопления',
        'adminIntelligence.customer.feature.gaming.payment.receive':
            'Записать оплату игрового сеанса',
        'adminIntelligence.customer.feature.projects.project.create':
            'Создать подрядный проект',
        'adminIntelligence.customer.feature.projects.contract_revision.approve':
            'Утвердить изменение договора',
        'adminIntelligence.customer.feature.projects.progress_report.approve':
            'Утвердить отчёт о ходе работ',
        'adminIntelligence.customer.feature.projects.progress_report.reject':
            'Вернуть отчёт о ходе работ на исправление',
        'adminIntelligence.customer.feature.projects.valuation.approve':
            'Утвердить акт выполненных работ',
        'adminIntelligence.customer.feature.projects.stage_weights.approve':
            'Утвердить веса этапов проекта',
        'adminIntelligence.customer.feature.experience.contextual_help.view':
            'Посмотреть контекстную справку',
        'adminIntelligence.customer.feature.experience.contextual_help.dismiss':
            'Закрыть или завершить контекстную справку',
        'adminIntelligence.customer.feature.experience.onboarding.step.complete':
            'Завершить этап начальной настройки',
        'adminIntelligence.customer.feature.experience.onboarding.step.skip':
            'Пропустить этап начальной настройки',
        'adminIntelligence.customer.feature.experience.feature_discovery.view':
            'Открыть центр поиска функций',
        'adminIntelligence.customer.feature.experience.feature_discovery.pin':
            'Закрепить функцию из центра открытий',
        'adminIntelligence.customer.feature.experience.feature_discovery.unpin':
            'Открепить функцию из центра открытий',
        'adminIntelligence.customer.feature.dashboard.layout.save':
            'Сохранить макет панели',
        'adminIntelligence.customer.feature.store.purchase.payment.record':
            'Записать оплату покупки в магазине',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.record':
            'Записать погашение чека в главной книге',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.allocate':
            'Распределить погашение чека по нескольким документам',
        'adminIntelligence.customer.feature.workspace.cheque.settlement.reverse':
            'Сторнировать запись о погашении чека',
        'adminIntelligence.customer.feature.workspace.cheque.status.transition':
            'Изменить статус чека',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.create':
            'Создать напоминание о сроке чека',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.complete':
            'Завершить напоминание о чеке',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.cancel':
            'Отменить напоминание о чеке',
        'adminIntelligence.customer.feature.workspace.cheque.reminder.read':
            'Прочитать уведомление о чеке',
        'adminIntelligence.customer.feature.workspace.cheque.holder.transfer':
            'Передать держателя чека и зарегистрировать индоссамент',
        'adminIntelligence.customer.feature.workspace.cheque.calendar.override.disable':
            'Отключить исключение календаря чеков',
        'adminIntelligence.customer.feature.workspace.financial_receivable.payment.receive':
            'Записать оплату дебиторской задолженности',
        'adminIntelligence.customer.feature.workspace.financial_payable.post':
            'Провести запись кредиторской задолженности в главную книгу',
        'adminIntelligence.customer.feature.workspace.financial_payable.payment.record':
            'Записать погашение задолженности',
        'adminIntelligence.customer.feature.operations.inventory.adjustment':
            'Записать корректировку запасов',
        'adminIntelligence.customer.feature.operations.inventory.transfer':
            'Переместить запасы между складами',
        'adminIntelligence.customer.feature.operations.inventory.stocktake':
            'Записать результаты инвентаризации',
        'adminIntelligence.customer.feature.operations.purchase.receive':
            'Принять закупочную поставку',
        'adminIntelligence.customer.feature.operations.purchase.return':
            'Записать возврат поставщику',
        'adminIntelligence.customer.feature.operations.sale.return':
            'Записать возврат от покупателя',
        'adminIntelligence.customer.feature.operations.sale.finalize':
            'Завершить продажу',
        'adminIntelligence.customer.feature.operations.pos.finalize':
            'Завершить продажу через POS',
        'adminIntelligence.customer.feature.operations.cash.shift.open':
            'Открыть кассовую смену',
        'adminIntelligence.customer.feature.operations.cash.shift.movement':
            'Записать поступление или выплату наличных',
        'adminIntelligence.customer.feature.operations.cash.shift.close':
            'Закрыть кассовую смену',
        'adminIntelligence.customer.feature.workspace.member.bulk_status.update':
            'Массово изменить статус участников пространства',
        'adminIntelligence.customer.feature.workspace.invitation.bulk_revoke':
            'Массово отозвать приглашения',
        'adminIntelligence.customer.feature.workspace.branch.member.bulk_status.update':
            'Массово изменить статус участников филиала',
        'adminIntelligence.customer.feature.workspace.announcement.bulk_mark_read':
            'Массово отметить объявления как прочитанные',
        'adminIntelligence.customer.feature.workspace.announcement.mark_read':
            'Отметить объявление как прочитанное',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.import':
            'Импортировать банковскую выписку',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.match':
            'Сопоставить банковскую операцию с главной книгой',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.cheque_match':
            'Сопоставить банковскую операцию с чеком',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.allocate':
            'Распределить банковскую операцию по нескольким документам',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.ignore':
            'Убрать операцию из очереди сопоставления',
        'adminIntelligence.customer.feature.workspace.bank_reconciliation.restore':
            'Вернуть операцию в очередь сопоставления',
        'adminIntelligence.customer.profile.commercial.retail':
            'Розничная торговля',
        'adminIntelligence.customer.profile.commercial.restaurant': 'Ресторан',
        'adminIntelligence.customer.profile.commercial.cafe': 'Кафе',
        'adminIntelligence.customer.profile.commercial.gaming_center':
            'Игровой центр',
        'adminIntelligence.customer.profile.commercial.hotel': 'Отель',
        'adminIntelligence.customer.profile.commercial.guest_house':
            'Гостевой дом',
        'adminIntelligence.customer.profile.commercial.rental_goods':
            'Прокат товаров',
        'adminIntelligence.customer.profile.commercial.auto_service':
            'Автосервис',
        'adminIntelligence.customer.profile.commercial.sports_facility':
            'Спортивный комплекс',
        'adminIntelligence.customer.profile.commercial.medical_practice':
            'Администрирование медицинской практики',
        'adminIntelligence.customer.profile.commercial.beauty_clinic':
            'Клиника эстетической медицины',
        'adminIntelligence.customer.profile.commercial.insurance_agency':
            'Страховое агентство',
        'adminIntelligence.customer.profile.commercial.distribution':
            'Дистрибуция',
        'adminIntelligence.customer.profile.commercial.property_agency':
            'Агентство недвижимости',
        'adminIntelligence.customer.profile.commercial.hair_salon':
            'Салон красоты',
        'adminIntelligence.customer.profile.commercial.car_wash': 'Автомойка',
        'adminIntelligence.customer.profile.commercial.after_sales':
            'Послепродажное обслуживание',
        'adminIntelligence.customer.profile.commercial.confectionery':
            'Кондитерские изделия и орехи',
        'adminIntelligence.customer.profile.commercial.supermarket':
            'Супермаркет',
        'adminIntelligence.customer.profile.commercial.iron':
            'Магазин металлопроката',
        'adminIntelligence.customer.profile.commercial.tile_ceramic':
            'Плитка и керамика',
        'adminIntelligence.customer.profile.commercial.glass': 'Магазин стекла',
        'adminIntelligence.customer.profile.commercial.paint_tools':
            'Магазин красок и инструментов',
        'adminIntelligence.customer.profile.commercial.building_materials':
            'Строительные материалы',
        'adminIntelligence.customer.profile.commercial.clothing': 'Одежда',
        'adminIntelligence.customer.profile.commercial.bags_shoes':
            'Сумки и обувь',
        'adminIntelligence.customer.profile.commercial.eyewear': 'Оптика',
        'adminIntelligence.customer.profile.commercial.textile_trade':
            'Торговля текстилем',
        'adminIntelligence.customer.profile.commercial.cosmetics':
            'Косметика и средства личного ухода',
        'adminIntelligence.customer.profile.commercial.auto_parts':
            'Автозапчасти',
        'adminIntelligence.customer.profile.commercial.tire': 'Продажа шин',
        'adminIntelligence.customer.profile.commercial.battery':
            'Магазин аккумуляторов',
        'adminIntelligence.customer.profile.commercial.computer_mobile':
            'Компьютеры и мобильные устройства',
        'adminIntelligence.customer.profile.commercial.home_appliances':
            'Бытовая техника',
        'adminIntelligence.customer.profile.commercial.electronics':
            'Электроника',
        'adminIntelligence.customer.profile.commercial.watch': 'Продажа часов',
        'adminIntelligence.customer.profile.commercial.gold_jewelry':
            'Ювелирные изделия',
        'adminIntelligence.customer.profile.industrial.bakery_grains':
            'Выпечка и зерновые',
        'adminIntelligence.customer.profile.industrial.recycling':
            'Переработка и вторсырьё',
        'adminIntelligence.customer.profile.industrial.wood_mdf':
            'Дерево и МДФ',
        'adminIntelligence.customer.profile.industrial.stone_processing':
            'Обработка камня',
        'adminIntelligence.customer.profile.commercial.currency_exchange':
            'Обмен валют',
        'adminIntelligence.customer.profile.commercial.other_services':
            'Прочие услуги',
        'adminIntelligence.customer.profile.industrial.other_manufacturing':
            'Прочее производство',
        'adminIntelligence.customer.profile.commercial.stationery':
            'Канцелярские и учебные товары',
        'adminIntelligence.customer.profile.commercial.bedding':
            'Постельные принадлежности',
        'adminIntelligence.customer.profile.commercial.carpet':
            'Ковры и ковровые покрытия',
        'adminIntelligence.customer.profile.commercial.protein_foods':
            'Продажа белковых продуктов',
        'adminIntelligence.customer.profile.commercial.safety_equipment':
            'Средства безопасности и пожарное оборудование',
        'adminIntelligence.customer.profile.commercial.haberdashery':
            'Галантерея',
        'adminIntelligence.customer.profile.commercial.medical_supplies':
            'Медицинские, лабораторные и стоматологические товары',
        'adminIntelligence.customer.profile.commercial.trading_company':
            'Торговая компания',
        'adminIntelligence.customer.profile.commercial.china_crystal':
            'Фарфор, стекло и столовая посуда',
        'adminIntelligence.customer.profile.commercial.kitchenware':
            'Кухонные принадлежности и оборудование',
        'adminIntelligence.customer.profile.commercial.baby_goods':
            'Товары для детей',
        'adminIntelligence.customer.profile.commercial.sporting_goods':
            'Спортивные товары',
        'adminIntelligence.customer.profile.commercial.handicrafts':
            'Ремёсла и прикладное искусство',
        'adminIntelligence.customer.profile.commercial.disposable_goods':
            'Одноразовые товары',
        'adminIntelligence.customer.profile.commercial.animal_feed':
            'Продажа кормов для животных',
        'adminIntelligence.customer.profile.commercial.butcher':
            'Мясная лавка и продажа мяса',
        'adminIntelligence.customer.profile.commercial.print_copy_center':
            'Центр печати и копирования',
        'adminIntelligence.customer.profile.commercial.heating_cooling':
            'Отопление, охлаждение и HVAC',
        'adminIntelligence.customer.profile.industrial.tannery':
            'Дубление и обработка кожи',
        'adminIntelligence.customer.profile.commercial.produce_market':
            'Рынок фруктов и овощей',
        'adminIntelligence.customer.profile.commercial.catering':
            'Кейтеринг и питание',
        'adminIntelligence.customer.profile.commercial.legacy':
            'Прочая коммерческая деятельность',
        'adminIntelligence.customer.profile.industrial.factory': 'Завод',
        'adminIntelligence.customer.profile.industrial.workshop':
            'Производственная мастерская',
        'adminIntelligence.customer.profile.industrial.production_unit':
            'Производственное подразделение',
        'adminIntelligence.customer.profile.industrial.assembly_unit':
            'Сборочное подразделение',
        'adminIntelligence.customer.profile.contracting.independent':
            'Независимый подрядчик',
        'adminIntelligence.customer.profile.contracting.company':
            'Подрядная компания',
        'adminIntelligence.customer.profile.contracting.project_team':
            'Проектная организация',
        'adminIntelligence.customer.module.project_accounting':
            'Проектный учёт',
        'adminIntelligence.index.title': 'Центр аналитики Lenya',
        'adminIntelligence.index.description':
            'Аналитика клиентов, поведения продукта и возможностей роста на основе данных — без догадок, демонстрационных данных и доступа к личному содержимому пользователей.',
        'adminIntelligence.index.platformAccess':
            'Доступ администратора платформы',
        'adminIntelligence.index.updatedAt': 'Обновлено {date}',
        'adminIntelligence.index.navigationLabel': 'Разделы центра аналитики',
        'adminIntelligence.index.analyticsNavigation': 'Навигация по аналитике',
        'adminIntelligence.index.privacyNotice':
            'Сохраняются только необходимые структурированные данные. Текст бесед Flame и свободный пользовательский контент не включаются в маркетинговую аналитику.',
        'adminIntelligence.index.customerSearch':
            'Поиск клиента по имени или электронной почте',
        'adminIntelligence.index.customers.cohortLabel': 'Группа аккаунтов',
        'adminIntelligence.index.customers.cohort.all': 'Все активные аккаунты',
        'adminIntelligence.index.customers.cohort.new':
            'Новые аккаунты за период',
        'adminIntelligence.index.customers.cohort.active':
            'Пользователи с событиями по согласию за период',
        'adminIntelligence.index.customers.cohort.consented':
            'Аккаунты с согласием на аналитику',
        'adminIntelligence.index.customers.cohortCounts.all':
            'Все активные аккаунты',
        'adminIntelligence.index.customers.cohortCounts.new': 'Новые аккаунты',
        'adminIntelligence.index.customers.cohortCounts.newNote':
            'Созданы в выбранном периоде',
        'adminIntelligence.index.customers.cohortCounts.active':
            'Активные пользователи',
        'adminIntelligence.index.customers.cohortCounts.activeNote':
            'События с согласием за выбранный период',
        'adminIntelligence.index.customers.cohortCounts.consented':
            'Согласие на аналитику',
        'adminIntelligence.index.customers.cohortCounts.consentedNote':
            'Текущее согласие аккаунта',
        'adminIntelligence.index.customers.cohortNote':
            'Группы могут пересекаться. Активность учитывает только события, записанные с согласием за выбранный период; отсутствие события не означает отсутствие использования.',
        'adminIntelligence.index.customers.plan': 'Тариф',
        'adminIntelligence.index.customers.plan.personal': 'Личный',
        'adminIntelligence.index.customers.plan.business': 'Бизнес (старый)',
        'adminIntelligence.index.customers.plan.growth': 'Рост (старый)',
        'adminIntelligence.index.customers.plan.start': 'Старт',
        'adminIntelligence.index.customers.plan.growth_3':
            'Рост (3 пространства)',
        'adminIntelligence.index.customers.plan.professional':
            'Профессиональный',
        'adminIntelligence.index.customers.plan.enterprise': 'Корпоративный',
        'adminIntelligence.index.customers.planBreakdownTitle':
            'Активные подписки по тарифам',
        'adminIntelligence.index.customers.planCountLabel': 'аккаунтов',
        'adminIntelligence.index.customers.workspaceProfileBreakdownTitle':
            'Бизнес-пространства по профилям',
        'adminIntelligence.index.customers.workspaceCountLabel': 'пространств',
        'adminIntelligence.index.customers.consentingMemberLabel':
            'участников с согласием',
        'adminIntelligence.index.customers.noPlanData':
            'На дату окончания отчета активные подписки не найдены.',
        'adminIntelligence.index.customers.noWorkspaceProfileData':
            'Не найдено бизнес-пространств с активным участником, давшим согласие.',
        'adminIntelligence.index.customers.dimensionMeasurementNote':
            'Тарифы учитываются, если подписка активна на дату окончания отчета. Профили включают только неархивные бизнес-пространства хотя бы с одним активным участником с согласием на аналитику; это текущие агрегаты, а не события за выбранный период.',
        'adminIntelligence.index.customers.cohortTrendTitle':
            'Ежедневные регистрации и активность',
        'adminIntelligence.index.customers.eventsInRange': 'События за период',
        'adminIntelligence.index.fromDate': 'С даты',
        'adminIntelligence.index.toDate': 'По дату',
        'adminIntelligence.index.applyFilters': 'Применить фильтры',
        'adminIntelligence.index.downloadCsv': 'Скачать CSV',
        'adminIntelligence.index.csvPrivacy':
            'Экспорт содержит только агрегированные показатели, не позволяющие идентифицировать пользователей.',
        'adminIntelligence.index.section.overview': 'Обзор',
        'adminIntelligence.index.section.customers': 'Аналитика клиентов',
        'adminIntelligence.index.section.behavior': 'Поведение пользователей',
        'adminIntelligence.index.section.needs': 'Выявление потребностей',
        'adminIntelligence.index.section.products': 'Эффективность продуктов',
        'adminIntelligence.index.section.growth': 'Продажи и рост',
        'adminIntelligence.index.section.flame': 'Аналитика Flame',
        'adminIntelligence.index.section.health': 'Здоровье клиентов',
        'adminIntelligence.index.section.opportunities': 'Возможности роста',
        'adminIntelligence.index.section.personalization': 'Персонализация',
        'adminIntelligence.index.section.feedback': 'Отзывы',
        'adminIntelligence.index.section.trends': 'Тенденции',
        'adminIntelligence.index.section.experiments': 'Эксперименты',
        'adminIntelligence.index.section.privacy': 'Конфиденциальность',
        'adminIntelligence.index.section.reports': 'Отчёты',
        'adminIntelligence.index.status.available': 'Данные записаны',
        'adminIntelligence.index.status.insufficient': 'Недостаточно данных',
        'adminIntelligence.index.empty.noSyntheticData':
            'Примерные или расчётные значения не выдаются за реальные данные.',
        'adminIntelligence.index.overview.noEvents':
            'За выбранный период события ещё не зарегистрированы.',
        'adminIntelligence.index.overview.trendAria':
            'Количество событий, зарегистрированных за каждый день выбранного периода',
        'adminIntelligence.index.overview.noModuleData':
            'Недостаточно данных для сравнения модулей.',
        'adminIntelligence.index.overview.views': 'просмотров',
        'adminIntelligence.index.overview.users': 'пользователей',
        'adminIntelligence.index.overview.registeredUsers':
            'Зарегистрированные пользователи',
        'adminIntelligence.index.overview.registeredUsersNote':
            'Активные учётные записи в системе',
        'adminIntelligence.index.overview.activeWorkspaces':
            'Активные рабочие пространства',
        'adminIntelligence.index.overview.activeWorkspacesNote':
            'Неархивные пространства',
        'adminIntelligence.index.overview.organizations': 'Организации',
        'adminIntelligence.index.overview.organizationsNote':
            'Зарегистрированные организации',
        'adminIntelligence.index.overview.behaviorEvents': 'События поведения',
        'adminIntelligence.index.overview.selectedRange': 'За выбранный период',
        'adminIntelligence.index.overview.subscriptions': 'Подписки',
        'adminIntelligence.index.overview.subscriptionsNote':
            'Существующие записи о подписках',
        'adminIntelligence.index.overview.activityTrend':
            'Динамика зарегистрированной активности',
        'adminIntelligence.index.overview.activeUsersCaption':
            'активных пользователей по зарегистрированным данным',
        'adminIntelligence.index.overview.topModules':
            'Самые посещаемые модули',
        'adminIntelligence.index.overview.latestEvents':
            'Последние зарегистрированные события',
        'adminIntelligence.index.overview.noModule': 'Без модуля',
        'adminIntelligence.index.overview.subscriptionHealth':
            'Статус подписок',
        'adminIntelligence.index.overview.noSubscriptionData':
            'Нет данных о состоянии подписок.',
        'adminIntelligence.index.customers.totalUsers': 'Всего пользователей',
        'adminIntelligence.index.customers.totalUsersNote':
            'Из основной таблицы пользователей',
        'adminIntelligence.index.customers.usersWithEvents':
            'Пользователи с событиями',
        'adminIntelligence.index.customers.usersWithEventsNote':
            'Только на основе зарегистрированных событий',
        'adminIntelligence.index.customers.accountWorkspaceView':
            'Аккаунты и рабочие пространства',
        'adminIntelligence.index.customers.maxResults': 'До 50 результатов',
        'adminIntelligence.index.customers.noSearchResults':
            'Клиенты по запросу не найдены.',
        'adminIntelligence.index.customers.customer': 'Клиент',
        'adminIntelligence.index.customers.workspaces': 'Пространства',
        'adminIntelligence.index.customers.organizations': 'Организации',
        'adminIntelligence.index.customers.events': 'События',
        'adminIntelligence.index.customers.lastActivity':
            'Последняя активность',
        'adminIntelligence.index.customers.emailNotSet':
            'Электронная почта не указана',
        'adminIntelligence.index.customers.openCustomerProfile':
            'Открыть профиль клиента',
        'adminIntelligence.index.customers.insufficientActivity':
            'Данные об аккаунтах и членстве доступны, но зарегистрированных событий пока недостаточно для анализа взаимодействия каждого клиента.',
        'adminIntelligence.index.event.page_view': 'Просмотр страницы',
        'adminIntelligence.index.event.cta_click': 'Нажатие призыва к действию',
        'adminIntelligence.index.event.lead_submit': 'Отправка заявки',
        'adminIntelligence.index.event.demo_request': 'Запрос демонстрации',
        'adminIntelligence.index.event.trial_activation':
            'Пробный период активирован',
        'adminIntelligence.index.event.purchase': 'Покупка',
        'adminIntelligence.index.event.module.viewed': 'Просмотр модуля',
        'adminIntelligence.index.event.feature.used': 'Использование функции',
        'adminIntelligence.index.event.workflow.started':
            'Рабочий процесс запущен',
        'adminIntelligence.index.event.workflow.completed':
            'Рабочий процесс завершён',
        'adminIntelligence.index.event.workflow.failed':
            'Сбой рабочего процесса',
        'adminIntelligence.index.event.plan.comparison.viewed':
            'Просмотр сравнения тарифов',
        'adminIntelligence.index.event.checkout.started':
            'Начало оформления заказа',
        'adminIntelligence.index.event.subscription.activated':
            'Подписка активирована',
        'adminIntelligence.index.event.subscription.upgraded':
            'Подписка обновлена',
        'adminIntelligence.index.event.subscription.cancelled':
            'Подписка отменена',
        'adminIntelligence.index.event.flame.action.completed':
            'Действие Flame завершено',
        'adminIntelligence.index.event.search.no_results':
            'Поиск не дал результатов',
        'adminIntelligence.index.event.support.requested': 'Запрос поддержки',

        'accountDeletion.review.title': 'Проверка запроса на удаление аккаунта',
        'accountDeletion.review.status.label': 'Статус',
        'accountDeletion.review.description':
            'Если у аккаунта есть история членства или владения в Tenant, рабочем пространстве или филиале, физическое удаление заблокировано до проверки общих данных. Запрос запускает ручную проверку и не удаляет аккаунт.',
        'accountDeletion.review.status.pending': 'Ожидает проверки',
        'accountDeletion.review.status.in_review': 'На рассмотрении',
        'accountDeletion.review.status.approved':
            'Одобрено для ручной обработки',
        'accountDeletion.review.requestedAt': 'Дата запроса',
        'accountDeletion.review.cancel': 'Отменить запрос',
        'accountDeletion.review.submit': 'Запросить проверку',
        'accountDeletion.review.submitting': 'Отправка запроса...',
        'workspace.rbac.title': 'Пользовательские роли',
        'workspace.rbac.description':
            'Выбирайте только те права, которые нужны каждой роли. Владение рабочей областью, управление участниками и подпиской нельзя делегировать пользовательской роли.',
        'workspace.rbac.permissionsTitle': 'Разрешения рабочей области',
        'workspace.rbac.permissionsDescription':
            'Эти разрешения доступны только в этой рабочей области и могут выдаваться пользовательским ролям. Реальная операция защищена только тогда, когда серверная проверка этой операции проверяет тот же ключ разрешения.',
        'workspace.rbac.definitionCodeLabel': 'Код разрешения',
        'workspace.rbac.definitionNameLabel': 'Название разрешения',
        'workspace.rbac.definitionDescriptionLabel': 'Описание',
        'workspace.rbac.definitionCreate':
            'Создать пользовательское разрешение',
        'workspace.rbac.definitionCreating': 'Сохранение...',
        'workspace.rbac.definitionDelete': 'Удалить определение',
        'workspace.rbac.definitionDeleteTitle':
            'Удалить пользовательское разрешение',
        'workspace.rbac.definitionDeleteDescription':
            'Удалить определение «{name}»? Его можно удалить, только если ни одна пользовательская роль его не использует.',
        'workspace.rbac.definitionCreated':
            'Определение пользовательского разрешения создано.',
        'workspace.rbac.definitionDeleted': 'Определение «{name}» удалено.',
        'workspace.rbac.definitionDeleteFailed':
            'Не удалось удалить определение. Возможно, пользовательская роль ещё использует это разрешение.',
        'workspace.rbac.roleNameLabel': 'Название роли',
        'workspace.rbac.roleCreate': 'Создать пользовательскую роль',
        'workspace.rbac.roleCreating': 'Сохранение...',
        'workspace.rbac.roleUpdate': 'Сохранить изменения роли',
        'workspace.rbac.roleCancel': 'Отменить редактирование',
        'workspace.rbac.roleEdit': 'Изменить',
        'workspace.rbac.roleCopy': 'Копировать',
        'workspace.rbac.roleDelete': 'Удалить роль',
        'workspace.rbac.rolePermissionsCount': 'Активных разрешений: {count}',
        'workspace.rbac.roleEmpty': 'Пользовательские роли ещё не созданы.',
        'workspace.rbac.roleCopySuffix': 'копия',
        'workspace.rbac.roleCopyTitle': 'Копировать пользовательскую роль',
        'workspace.rbac.roleCopyDescription':
            'Выберите новое название для независимой копии роли «{name}». Участники и приглашения исходной роли не копируются.',
        'workspace.rbac.roleCopyName': 'Новое название роли',
        'workspace.rbac.roleCopySubmit': 'Создать копию',
        'workspace.rbac.roleCopied': 'Создана независимая копия роли «{name}».',
        'workspace.rbac.roleCopyFailed':
            'Не удалось скопировать роль. Проверьте её название и разрешения.',
        'workspace.rbac.roleDeleteTitle': 'Удалить пользовательскую роль',
        'workspace.rbac.roleDeleteDescription':
            'Удалить роль «{name}»? Роль нельзя удалить, пока её используют участники или приглашения.',
        'workspace.rbac.roleDeleted': 'Роль «{name}» удалена.',
        'workspace.rbac.roleDeleteFailed':
            'Не удалось удалить роль. Возможно, её ещё использует участник или приглашение.',
        'workspace.rbac.confirmCancel': 'Отмена',
        'workspace.rbac.role.owner': 'Владелец',
        'workspace.rbac.role.admin': 'Администратор',
        'workspace.rbac.role.manager': 'Руководитель',
        'workspace.rbac.role.member': 'Участник',
        'workspace.rbac.role.custom': 'Пользовательская роль',
        'workspace.rbac.group.workspace': 'Рабочая область',
        'workspace.rbac.group.members': 'Участники',
        'workspace.rbac.group.branches': 'Филиалы',
        'workspace.rbac.group.finance': 'Финансы',
        'workspace.rbac.group.payroll': 'Зарплата',
        'workspace.rbac.group.tax_invoices': 'Электронные налоговые счета',
        'workspace.rbac.group.cheques': 'Чеки и банковские операции',
        'workspace.rbac.group.operations': 'Операции и запасы',
        'workspace.rbac.group.procurement': 'Закупки',
        'workspace.rbac.group.manufacturing': 'Производство',
        'workspace.rbac.group.projects': 'Проекты и контракты',
        'workspace.rbac.group.restaurant': 'Ресторан',
        'workspace.rbac.group.gaming': 'Игровой центр',
        'workspace.rbac.group.store': 'Магазин',
        'workspace.rbac.group.hospitality': 'Гостиничный сервис',
        'workspace.rbac.group.industry_workflows': 'Отраслевые процессы',
        'workspace.rbac.group.rental': 'Аренда',
        'workspace.rbac.group.reports': 'Отчёты',
        'workspace.rbac.group.workspace_custom': 'Разрешения рабочей области',

        // Built-in Workspace permission labels.
        'workspace.rbac.permission.workspace.view': 'Просмотр рабочей области',
        'workspace.rbac.permission.members.view':
            'Просмотр участников и приглашений',
        'workspace.rbac.permission.branches.view': 'Просмотр филиалов',
        'workspace.rbac.permission.branches.manage': 'Управление филиалами',
        'workspace.rbac.permission.finance.view':
            'Просмотр финансовой информации',
        'workspace.rbac.permission.finance.manage':
            'Регистрация и управление финансовыми операциями',
        'workspace.rbac.permission.payroll.view':
            'Просмотр профилей сотрудников и договоров',
        'workspace.rbac.permission.payroll.compensation.view':
            'Просмотр сумм зарплат, удержаний и расчётных листков',
        'workspace.rbac.permission.payroll.manage':
            'Управление сотрудниками, договорами и зарплатой',
        'workspace.rbac.permission.tax_invoices.view':
            'Просмотр налоговых счетов',
        'workspace.rbac.permission.tax_invoices.manage':
            'Управление и отправка налоговых счетов',
        'workspace.rbac.permission.cheques.view':
            'Просмотр чеков и чековых книжек',
        'workspace.rbac.permission.cheques.manage':
            'Управление чеками и их статусами',
        'workspace.rbac.permission.operations.view':
            'Просмотр операций и запасов',
        'workspace.rbac.permission.operations.manage':
            'Управление операциями и запасами',
        'workspace.rbac.permission.procurement.view':
            'Просмотр заявок на закупку',
        'workspace.rbac.permission.procurement.request':
            'Создание и отслеживание заявок на закупку',
        'workspace.rbac.permission.procurement.approve':
            'Утверждение или возврат заявок на закупку',
        'workspace.rbac.permission.procurement.evaluate':
            'Регистрация и оценка предложений поставщиков',
        'workspace.rbac.permission.procurement.manage':
            'Управление политикой и процессом закупок',
        'workspace.rbac.permission.manufacturing.view':
            'Просмотр производства и заказов',
        'workspace.rbac.permission.manufacturing.manage':
            'Управление рецептурами и производством',
        'workspace.rbac.permission.projects.view':
            'Просмотр проектов и договоров',
        'workspace.rbac.permission.projects.manage':
            'Управление проектами и договорами',
        'workspace.rbac.permission.restaurant.view':
            'Просмотр информации ресторана',
        'workspace.rbac.permission.restaurant.manage':
            'Управление работой ресторана',
        'workspace.rbac.permission.gaming.view': 'Просмотр игрового центра',
        'workspace.rbac.permission.gaming.manage':
            'Управление ежедневной работой игрового центра',
        'workspace.rbac.permission.gaming.configuration.manage':
            'Управление тарифами, пакетами и настройками игрового центра',
        'workspace.rbac.permission.gaming.payments.receive':
            'Приём и регистрация платежей по игровым сессиям',
        'workspace.rbac.permission.store.view': 'Просмотр работы магазина',
        'workspace.rbac.permission.store.manage': 'Управление работой магазина',
        'workspace.rbac.permission.hospitality.view':
            'Просмотр номеров и стойки регистрации',
        'workspace.rbac.permission.hospitality.manage':
            'Управление номерами, бронированиями и заселением',
        'workspace.rbac.permission.industry_workflows.view':
            'Просмотр отраслевых процессов',
        'workspace.rbac.permission.industry_workflows.manage':
            'Создание и управление отраслевыми процессами',
        'workspace.rbac.permission.rental.view':
            'Просмотр активов, бронирований и договоров аренды',
        'workspace.rbac.permission.rental.manage':
            'Управление активами, бронированием, выдачей и возвратом',
        'workspace.rbac.permission.reports.view': 'Просмотр отчётов',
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
