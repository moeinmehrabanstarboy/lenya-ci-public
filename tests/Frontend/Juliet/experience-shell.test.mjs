import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

void test('the AI route renders the dedicated experience with a DOM-driven shell', () => {
    const page = read('../../../resources/js/pages/ai/index.tsx');
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );

    assert.match(page, /LenyaAiExperience/);
    assert.ok(
        experience.includes('<AssistantChat') &&
            experience.includes('variant="panel"'),
    );
    assert.match(experience, /<nav/);
    assert.match(experience, /navigationItems\.map/);
    assert.doesNotMatch(experience, /<img/);
    assert.doesNotMatch(experience, /lenya-ai-experience-reference\.webp/);
    assert.doesNotMatch(experience, /lenya-ai-experience__reference/);
});

void test('the full-screen AI route bypasses the generic app header and layout', () => {
    const app = read('../../../resources/js/app.tsx');

    assert.match(app, /case name === 'ai\/index':\s*return null;/);
});

void test('the dashboard preserves its three-panel structure and Persian direction', () => {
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
        /grid-template-columns:\s*286px minmax\(0, 1fr\) 395px/,
    );
});

void test('the experience keeps a responsive compact layout and reduced-motion support', () => {
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(styles, /@media \(max-width: 1100px\)/);
    assert.match(styles, /@media \(max-width: 760px\)/);
    assert.match(styles, /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(styles, /overflow: hidden/);
});

void test('audio experiences never render the live transcript review form', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );
    const liveVoice = read('../../../resources/js/hooks/ai/use-live-voice.ts');
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );

    assert.match(composer, /isTextMode && liveVoice\.status === 'reviewing'/);
    assert.match(composer, /experienceMode === 'live-voice'/);
    assert.match(liveVoice, /autoSubmitTranscripts/);
    assert.match(message, /displayMode === 'audio'/);
});

void test('the sidebar uses visible React controls with keyboard-accessible focus', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(experience, /navigationItems\.map/);
    assert.match(experience, /aria-pressed=\{isActive\}/);
    assert.match(experience, /setNavigationSection\(item\.key\)/);
    assert.ok(experience.includes("href: '/settings/appearance'"));
    assert.match(styles, /focus-visible/);
    assert.match(styles, /lenya-ai-experience__nav-item\.is-active/);
    assert.doesNotMatch(styles, /opacity:\s*0\.01/);
});

void test('the reference is comparison-only and the real chat header and controls remain rendered', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');

    assert.doesNotMatch(experience, /lenya-ai-experience-reference\.webp/);
    assert.doesNotMatch(experience, /lenya-ai-experience__reference/);
    assert.doesNotMatch(styles, /object-fit:\s*fill/);
    assert.doesNotMatch(styles, /right:\s*116px/);
    assert.doesNotMatch(styles, /top:\s*calc\(50%\s*\+\s*219px\)/);
    assert.doesNotMatch(styles, /data-chat-active='false'/);
    assert.match(chat, /data-chat-active="true"/);
    assert.match(chat, /aria-label="نمایش گفتگوهای قبلی"/);
    assert.match(chat, /aria-label="محدوده گفتگو"/);
});

void test('voice-message capture and text mode keep their respective composer controls', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(composer, /isVoiceMessageMode\s*\?/);
    assert.match(composer, /id="ai-message-composer"/);
});

void test('Live Voice hides every message body while preserving the explicit session controls', () => {
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(message, /displayMode === 'hidden'/);
    assert.match(
        chat,
        /displayMode=\{[\s\S]*?experienceMode === 'text'[\s\S]*?experienceMode ===\s*'voice-message'[\s\S]*?:\s*'hidden'/,
    );
    assert.match(composer, /experienceMode === 'live-voice'/);
    assert.match(composer, /onLiveVoiceActiveChange\?\.\(liveVoice\.active\)/);
    assert.match(composer, /experienceMode !== 'live-voice'/);
});

void test('switching away from an audio mode releases its active capture session', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(composer, /liveVoice\.stopSession\(\)/);
    assert.match(composer, /voice\.cancelRecording\(\)/);
});

void test('the live voice message body is not mounted and stored voice playback drives the avatar audio level', () => {
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );

    assert.match(message, /displayMode === 'hidden'/);
    assert.match(message, /createMediaElementSource\(audio\)/);
    assert.match(message, /onAudioLevel\?\.\(nextLevel\)/);
    assert.match(chat, /onAudioLevel=\{onAudioLevel\}/);
    assert.match(experience, /onAudioLevel=\{setAudioLevel\}/);
    assert.match(experience, /data-speaking=\{audioLevel > 0\.06/);
});

void test('the interaction mode dock is a named group and the brand uses its visible name', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );

    assert.match(
        experience,
        /className="lenya-ai-experience__mode-dock"\s+role="group"\s+aria-label="انتخاب روش گفتگو"/,
    );
    assert.doesNotMatch(experience, /aria-label="L Lenya Smart Assistant"/);
    assert.match(experience, /<strong>Lenya<\/strong>/);
    assert.match(experience, /<small>Smart Assistant<\/small>/);
});

void test('text and voice-message push-to-talk expose an active microphone status', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(composer, /isTextMode\s*\|\|\s*isVoiceMessageMode/);
    assert.match(composer, /data-voice-status-active=\{/);
    assert.match(composer, /role="status" aria-live="polite"/);
    assert.match(styles, /\.lenya-ai-experience__chat-panel/);
    assert.doesNotMatch(styles, /opacity:\s*0\.01/);
});

void test('mobile navigation and history controls remain reachable in the real chat panel', () => {
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(chat, /aria-label="نمایش گفتگوهای قبلی"/);
    assert.match(
        styles,
        /@media \(max-width: 760px\)[\s\S]*?\.lenya-ai-experience__chat-panel\s*\{[\s\S]*?grid-row: 3;/,
    );
});

void test('text and voice-message push-to-talk survive their active mode lifecycle', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(
        composer,
        /!\['text', 'voice-message'\]\.includes\(experienceMode\)/,
    );
    assert.match(
        composer,
        /\['requesting', 'recording', 'transcribing'\]\.includes\(voice\.status\)/,
    );
    assert.match(composer, /voice\.cancelRecording\(\)/);
    assert.match(
        composer,
        /if \(experienceModeRef\.current === 'voice-message'\)/,
    );
    assert.match(composer, /experienceModeRef\.current = experienceMode/);
});

void test('the empty conversation keeps message and live status regions visible in the React layout', () => {
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(chat, /data-chat-messages/);
    assert.match(chat, /data-chat-active="true"/);
    assert.doesNotMatch(styles, /visibility:\s*hidden/);
    assert.doesNotMatch(styles, /data-chat-active='false'/);
});

void test('Live Voice auto-submits completed utterances using the active mode configuration', () => {
    const liveVoice = read('../../../resources/js/hooks/ai/use-live-voice.ts');

    assert.match(
        liveVoice,
        /if \(autoSubmitTranscripts\)\s*\{\s*submitPendingTranscript\(\)/,
    );
    assert.match(
        liveVoice,
        /\[\s*appendPendingTranscript,\s*autoSubmitTranscripts,/,
    );
});

void test('workspace conversation scope stays reachable in the real desktop chat header', () => {
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(chat, /aria-label="محدوده گفتگو"/);
    assert.match(chat, /value=\{chat\.scope\}/);
    assert.match(chat, /aria-label="نمایش فرم‌های قابل استفاده"/);
    assert.match(styles, /\.lenya-ai-experience__chat-panel\s*>\s*section/);
    assert.doesNotMatch(styles, /section\[data-chat-active='false'\]/);
});
