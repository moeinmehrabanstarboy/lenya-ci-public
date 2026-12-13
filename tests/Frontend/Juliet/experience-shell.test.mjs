import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

void test('the AI route renders the dedicated experience instead of the generic page shell', () => {
    const page = read('../../../resources/js/pages/ai/index.tsx');
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );

    assert.match(page, /LenyaAiExperience/);
    assert.ok(
        experience.includes('<AssistantChat') &&
            experience.includes('variant="panel"'),
    );
    assert.match(experience, /lenya-ai-experience-reference\.webp/);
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

void test('the dashboard uses transparent keyboard-accessible hotspots over the reference controls', () => {
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(styles, /grid-template-columns: 286px minmax\(0, 1fr\) 395px/);
    assert.match(styles, /opacity: 0\.01/);
    assert.match(styles, /focus-visible/);
    assert.match(styles, /lenya-ai-experience__welcome-bubble/);
});

void test('the original reference fills the idle frame and chat controls overlay its matching hit areas', () => {
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');

    assert.match(styles, /object-fit: fill/);
    assert.match(styles, /data-chat-active='false'/);
    assert.match(styles, /right: 116px/);
    assert.match(styles, /top: calc\(50% \+ 219px\)/);
    assert.match(chat, /data-chat-active=/);
});

void test('voice-message capture uses the central microphone control while text mode keeps the composer input', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(composer, /isVoiceMessageMode \\?/);
    assert.match(composer, /id="ai-message-composer"/);
});

void test('Live Voice hides every message body and only exposes the session state panel', () => {
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.match(message, /displayMode === 'hidden'/);
    assert.match(chat, /experienceMode === 'live-voice'/);
    assert.match(chat, /onLiveVoiceActiveChange=\{setLiveVoiceActive\}/);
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
    assert.match(composer, /data-voice-status-active=/);
    assert.match(styles, /data-voice-status-active='true'/);
    assert.match(
        styles,
        /button\[aria-label='برای تبدیل گفتار به متن، دکمه را نگه دارید'\]/,
    );
});

void test('the empty mobile conversation keeps its history controls reachable', () => {
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(
        styles,
        /lenya-ai-experience__chat-panel\s*> section\[data-chat-active='false'\]\s*> header\s*\{\s*display: flex/s,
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
    assert.match(composer, /if \(experienceMode === 'voice-message'\)/);
});

void test('the empty-chat visibility rule hides messages without hiding live status regions', () => {
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(chat, /data-chat-messages\s+aria-live="polite"/);
    assert.match(styles, /\[data-chat-messages\]\s*\{\s*visibility: hidden/s);
    assert.doesNotMatch(
        styles,
        /section\[data-chat-active='false'\]\s*\[aria-live='polite'\]/,
    );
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

void test('workspace conversation scope stays reachable on the empty desktop dashboard', () => {
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.match(chat, /aria-label="محدوده گفتگو"/);
    assert.match(
        styles,
        /@media \(min-width: 761px\)[\s\S]*?select\[aria-label='محدوده گفتگو'\]/,
    );
    assert.match(
        styles,
        /select\[aria-label='محدوده گفتگو'\][\s\S]*?pointer-events: auto/,
    );
    assert.match(chat, /aria-label="نمایش فرم‌های قابل استفاده"/);
    assert.match(
        styles,
        /button:not\(\[aria-label='نمایش فرم‌های قابل استفاده'\]\)[\s\S]*?display: none/,
    );
    assert.match(
        styles,
        /button\[aria-label='نمایش فرم‌های قابل استفاده'\][\s\S]*?pointer-events: auto/,
    );
});
