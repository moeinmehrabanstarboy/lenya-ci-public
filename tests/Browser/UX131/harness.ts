type Ux131PageModule = {
    default?: unknown;
};

type Ux131Window = Window & {
    __lenyaUx131PageModules?: Record<string, () => Promise<Ux131PageModule>>;
    __lenyaUx131LoadPage?: (
        pagePath: string,
    ) => Promise<{ pagePath: string; defaultType: string }>;
};

const pageModules = import.meta.glob<Ux131PageModule>(
    '/resources/js/pages/**/*.tsx',
);

const browserWindow = window as Ux131Window;
browserWindow.__lenyaUx131PageModules = pageModules;
browserWindow.__lenyaUx131LoadPage = async (pagePath: string) => {
    const modulePath = pagePath.startsWith('/')
        ? pagePath
        : `/${pagePath}`;
    const loadPage = pageModules[modulePath];

    if (!loadPage) {
        throw new Error(`The Vite page module was not found: ${modulePath}`);
    }

    const pageModule = await loadPage();
    const pageComponent = pageModule.default;
    const defaultType = typeof pageComponent;

    if (
        pageComponent === undefined ||
        pageComponent === null ||
        (defaultType !== 'function' && defaultType !== 'object')
    ) {
        throw new Error(
            `The page module has no React component default export: ${modulePath}`,
        );
    }

    return {
        pagePath,
        defaultType,
    };
};

document.documentElement.lang = 'fa';
document.documentElement.dir = 'rtl';

const status = document.getElementById('ux131-browser-status');

if (status) {
    status.textContent = `${Object.keys(pageModules).length} page modules are discoverable.`;
}
