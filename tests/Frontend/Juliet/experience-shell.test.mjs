import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(path, import.meta.url), 'utf8');

test(
    'the AI route renders the dedicated experience instead of the generic page shell',
    () => {
        const page = read('../../../resources/js/pages/ai/index.tsx');
        const experience = read(
            '../../../resources/js/components/ai/lenya-ai-experience.tsx',
        );

        assert.match(page, /LenyaAiExperience/);
        assert.match(experience, /AssistantChat variant="panel"/);
        assert.match(
            experience,
            /lenya-ai-experience-reference\\.webp/,
        );
    },
);

test(
    'the full-screen AI route bypasses the generic app header and layout',
    () => {
        const app = read('../../../resources/js/app.tsx');

        assert.match(app, /case name === 'ai\\/index':\\s*return null;/);
    },
);

test(
    'the dashboard preserves its three-panel structure and Persian direction',
    () => {
        const experience = read(
            '../../../resources/js/components/ai/lenya-ai-experience.tsx',
        );
        const styles = read(
            '../../../resources/js/components/ai/lenya-ai-experience.css',
        );

        assert.match(experience, /dir="rtl"/);
        assert.match(experience, /lenya-ai-experience__sidebar/);
        assert.match(experience, /lenya-ai-experience__stage/);
        assert.match(experience, /lenya-ai-experience__chat-panel/);
        assert.match(
            styles,
            /grid-template-columns:\\s*274px minmax\\(0, 1fr\\) 350px/,
        );
    },
);

test(
    'the experience keeps a responsive compact layout and reduced-motion support',
    () => {
        const styles = read(
            '../../../resources/js/components/ai/lenya-ai-experience.css',
        );

        assert.match(styles, /@media \\(max-width: 1100px\\)/);
        assert.match(styles, /@media \\(max-width: 760px\\)/);
        assert.match(styles, /@media \\(prefers-reduced-motion: reduce\\)/);
        assert.match(styles, /overflow: hidden/);
    },
);
