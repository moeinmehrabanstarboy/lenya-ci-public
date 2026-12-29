import { createInertiaApp } from '@inertiajs/react';
import {
    Component,
    createElement,
    type ComponentType,
    type ReactNode,
} from 'react';
import { createRoot } from 'react-dom/client';

import '/resources/css/app.css';

type PageFixture = {
    component: string;
    props: Record<string, unknown>;
    inference: string;
};

type FixtureDocument = {
    schema_version: number;
    scope_page_count: number;
    pages: Record<string, PageFixture>;
};

type RenderStatus = {
    status: 'loading' | 'ready' | 'error';
    pagePath: string;
    message?: string;
};

type Ux131Window = Window & {
    __lenyaUx131RenderStatus?: RenderStatus;
};

type BoundaryProps = {
    children: ReactNode;
    pagePath: string;
};

type BoundaryState = {
    error: string | null;
};

class PageRenderBoundary extends Component<BoundaryProps, BoundaryState> {
    state: BoundaryState = { error: null };

    static getDerivedStateFromError(error: Error): BoundaryState {
        return { error: error.message };
    }

    componentDidCatch(error: Error): void {
        const browserWindow = window as Ux131Window;
        browserWindow.__lenyaUx131RenderStatus = {
            status: 'error',
            pagePath: this.props.pagePath,
            message: error.message,
        };
    }

    render(): ReactNode {
        if (this.state.error) {
            return createElement(
                'div',
                { role: 'alert', 'data-ux131-render-error': '' },
                this.state.error,
            );
        }

        return this.props.children;
    }
}

const browserWindow = window as Ux131Window;
const pagePath = new URLSearchParams(window.location.search).get('page') ?? '';
const direction =
    new URLSearchParams(window.location.search).get('dir') === 'ltr'
        ? 'ltr'
        : 'rtl';
const theme =
    new URLSearchParams(window.location.search).get('theme') === 'dark'
        ? 'dark'
        : 'light';

browserWindow.__lenyaUx131RenderStatus = {
    status: 'loading',
    pagePath,
};

document.documentElement.lang = direction === 'rtl' ? 'fa' : 'en';
document.documentElement.dir = direction;
document.documentElement.classList.toggle('dark', theme === 'dark');
document.body.classList.add('font-sans', 'antialiased');

async function mountPage(): Promise<void> {
    if (!pagePath.startsWith('resources/js/pages/') || !pagePath.endsWith('.tsx')) {
        throw new Error('The requested UX131 page path is outside the inventory.');
    }

    const fixtureResponse = await fetch(
        '/tests/Browser/UX131/page-props.generated.json',
        { cache: 'no-store' },
    );

    if (!fixtureResponse.ok) {
        throw new Error(
            'The generated TypeScript page fixtures are unavailable: ' +
                fixtureResponse.status,
        );
    }

    const fixtureDocument =
        (await fixtureResponse.json()) as FixtureDocument;

    if (fixtureDocument.scope_page_count !== 131) {
        throw new Error('The fixture document does not contain the exact 131-page scope.');
    }

    const pageFixture = fixtureDocument.pages[pagePath];

    if (!pageFixture) {
        throw new Error('No typed page fixture exists for ' + pagePath);
    }

    const modulePath = '/' + pagePath;
    const pageModuleLoader = import.meta.glob<{ default?: unknown }>(
        '/resources/js/pages/**/*.tsx',
    )[modulePath];

    if (!pageModuleLoader) {
        throw new Error('The Vite page module was not found: ' + modulePath);
    }

    const pageModule = await pageModuleLoader();

    if (pageModule.default === undefined || pageModule.default === null) {
        throw new Error('The page module has no default React export: ' + pagePath);
    }

    const rootElement = document.getElementById('app');

    if (!rootElement) {
        throw new Error('The UX131 page mount element is missing.');
    }

    const sharedFixtureProps = {
        auth: {
            user: {
                id: 131131,
                name: 'Lenya UX131 Browser QA',
                email: 'ux131-browser@example.test',
                email_verified_at: '2026-12-29T12:00:00.000Z',
            },
        },
        errors: {},
        flash: {},
        tenancy: {
            currentTenant: null,
            currentWorkspace: null,
            workspaces: [],
        },
    };

    const componentName = pageFixture.component;
    const page = {
        component: componentName,
        props: {
            ...sharedFixtureProps,
            ...pageFixture.props,
        },
        url: '/__ux131_fixture/' + componentName,
        version: null,
    };

    await createInertiaApp({
        page,
        resolve: async (name) => {
            if (name !== componentName) {
                throw new Error('Unexpected Inertia fixture component: ' + name);
            }

            return pageModule.default as never;
        },
        layout: () => null,
        progress: false,
        setup({ el, App, props }) {
            createRoot(el).render(
                createElement(
                    PageRenderBoundary,
                    { pagePath },
                    createElement(
                        App as ComponentType<Record<string, unknown>>,
                        props as Record<string, unknown>,
                    ),
                ),
            );

            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    const status = browserWindow.__lenyaUx131RenderStatus;

                    if (status?.status === 'loading') {
                        browserWindow.__lenyaUx131RenderStatus = {
                            status: 'ready',
                            pagePath,
                        };
                    }
                });
            });
        },
    });
}

void mountPage().catch((error: unknown) => {
    const message = error instanceof Error ? error.message : String(error);

    browserWindow.__lenyaUx131RenderStatus = {
        status: 'error',
        pagePath,
        message,
    };

    const rootElement = document.getElementById('app');

    if (rootElement) {
        const alert = document.createElement('div');
        alert.setAttribute('role', 'alert');
        alert.setAttribute('data-ux131-render-error', '');
        alert.textContent = message;
        rootElement.replaceChildren(alert);
    }
});
