import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import { AssistantShell } from '@/components/ai/assistant-host';
import '/resources/css/app.css';

const element = document.getElementById('app');

if (!element) {
    throw new Error('The Assistant 4 browser fixture root element is missing.');
}

const page = JSON.parse(element.dataset.page ?? 'null');

if (new URLSearchParams(window.location.search).get('launcher') === 'true') {
    page.url = '/dashboard';
}

if (!page || page.component !== 'ai/index') {
    throw new Error(
        'The Assistant 4 browser fixture has an invalid Inertia page.',
    );
}

void createInertiaApp({
    page,
    layout: () => AssistantShell,
    resolve: async (name) => {
        if (name !== 'ai/index') {
            throw new Error(`Unexpected Assistant 4 fixture page: ${name}`);
        }

        return (await import('@/pages/ai/index')).default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
