import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(path, 'utf8');

const visual = read('resources/js/components/ai/flame-assistant-visual.tsx');
const visualStyles = read(
    'resources/js/components/ai/flame-assistant-visual.css',
);
const host = read('resources/js/components/ai/assistant-host.tsx');
const panel = read('resources/js/components/ai/assistant-floating-panel.tsx');
const chat = read('resources/js/components/ai/assistant-chat.tsx');
const panelStyles = read(
    'resources/js/components/ai/assistant-floating-panel.css',
);
const composer = read('resources/js/components/ai/assistant-composer.tsx');
const messages = read('resources/js/components/ai/assistant-message.tsx');
const experience = read('resources/js/components/ai/lenya-ai-experience.tsx');

void test('flame visual keeps the transparent canvas and the original wake/orbit states', () => {
    assert.match(visual, /getContext\('2d', \{ alpha: true \}\)/);
    assert.match(visual, /flame-active-change/);
    assert.match(visual, /orbitMode = next \? 'entering' : 'exiting'/);
    assert.match(visual, /eyeMode = 'waking'/);
    assert.match(visual, /eyeMode = 'sleeping'/);
    assert.match(visual, /haloProgress = 0/);
    assert.match(visual, /orbitMode === 'visible'/);
    assert.match(
        visualStyles,
        /\.flame-assistant-visual\s*\{[\s\S]*?background:\s*transparent/,
    );
});

void test('canvas animation releases browser resources and respects reduced motion', () => {
    assert.match(visual, /cancelAnimationFrame\(animationFrame\)/);
    assert.match(visual, /observer\?\.disconnect\(\)/);
    assert.match(visual, /prefers-reduced-motion:\s*reduce/);
    assert.match(visualStyles, /prefers-reduced-motion:\s*reduce/);
    assert.match(visual, /visibilitychange/);
});

void test('only the AI launcher uses the flame; the launcher retains voice and keyboard access', () => {
    assert.match(host, /FlameAssistantVisual/);
    assert.doesNotMatch(host, /MessageCircle/);
    assert.match(host, /onFlameClick=\{toggleAssistant\}/);
    assert.ok(host.includes("'باز کردن دستیار هوشمند'"));
    assert.ok(host.includes("'بستن دستیار هوشمند'"));
    assert.match(host, /url\.split\('\?'\)\[0\] === '\/ai'/);
    assert.match(host, /<AssistantLauncher \/>/);
    assert.match(host, /onMicrophoneClick=\{openVoiceComposer\}/);
    assert.match(visual, /lenya-ai:flame-voice-start/);
    assert.match(visual, /lenya-ai:flame-voice-stop/);
    assert.match(visual, /onPointerDown=/);
    assert.match(visual, /onPointerUp=/);
    assert.match(composer, /lenya-ai:flame-voice-start/);
    assert.match(composer, /lenya-ai:flame-voice-stop/);
    assert.match(composer, /voice\.startRecording\(\)/);
    assert.match(composer, /voice\.stopRecording\(\)/);
    assert.match(host, /focus\(\{ preventScroll: true \}\)/);
});

void test('floating panel reuses the established AI chat and its three interaction modes', () => {
    assert.match(panel, /<AssistantChat/);
    assert.match(panel, /experienceMode=\{experienceMode\}/);
    assert.match(panel, /onAssistantStatusChange=\{onStatusChange\}/);
    assert.match(panel, /'voice-message'/);
    assert.match(panel, /'live-voice'/);
});

void test('flame status is sourced from real runtime, text and voice activity', () => {
    assert.match(
        chat,
        /runtimeStatus === 'error' \|\| runtimeStatus === 'unavailable'/,
    );
    assert.match(chat, /chat\.sending/);
    assert.match(chat, /onAssistantStatusChange=\{setComposerStatus\}/);
    assert.match(composer, /liveVoice\.status === 'recording'/);
    assert.match(composer, /liveVoice\.status === 'speaking'/);
    assert.match(composer, /voice\.status === 'transcribing'/);
    assert.match(
        composer,
        /onAssistantStatusChange\?\.\(assistantVisualStatus\)/,
    );
});

void test('full AI page uses the flame and retains text, voice-message and live-voice chat', () => {
    assert.match(experience, /<FlameAssistantVisual/);
    assert.match(experience, /<AssistantChat/);
    assert.match(experience, /'voice-message'/);
    assert.match(experience, /'live-voice'/);
    assert.match(experience, /onAssistantStatusChange=\{setAssistantStatus\}/);
    assert.match(experience, /navigationSection=\{navigationSection\}/);
});

void test('floating assistant is a centered body-level modal above the application chrome', () => {
    assert.match(panel, /createPortal\([\s\S]*document\.body/);
    assert.match(panel, /aria-modal="true"/);
    assert.match(panel, /className="flame-assistant-overlay"/);
    assert.match(panel, /hideHeader/);
    assert.match(
        panel,
        /onClick=\{\(event\) => \{[\s\S]*event\.target === event\.currentTarget/,
    );
    assert.match(
        panelStyles,
        /\.flame-assistant-overlay\s*\{[\s\S]*?position:\s*fixed;[\s\S]*?z-index:\s*2147483000;[\s\S]*?align-items:\s*center;[\s\S]*?justify-content:\s*center/,
    );
    assert.match(
        panelStyles,
        /@media \(max-width: 520px\)[\s\S]*?height:\s*min\(92dvh/,
    );
});

void test('the floating chat removes the duplicate toolbar but keeps the full-page toolbar', () => {
    assert.match(chat, /hideHeader = false/);
    assert.match(
        chat,
        /\{!hideHeader \? \([\s\S]*?<header className="flex shrink-0 items-center justify-between/,
    );
    assert.match(panel, /<AssistantChat[\s\S]*?hideHeader/);
    assert.match(panel, /<header className="flame-assistant-panel__header">/);
});

void test('the launcher flame, orbital ring and microphone have separate breathing room', () => {
    assert.match(visual, /const scale = Math\.min\(width, height\) \* 0\.82/);
    assert.match(
        visual,
        /const eyeSpread = Math\.min\(width \* 0\.075, scale \* 0\.12\)/,
    );
    assert.match(
        visual,
        /const eyeWidth = Math\.max\(7, Math\.min\(34, scale \* 0\.13\)\)/,
    );
    assert.match(
        visualStyles,
        /\.flame-assistant-visual--launcher[\s\S]*?height: 126px;[\s\S]*?margin-top: 8px;/,
    );
});

void test('text composer starts on one line and expands as the user types', () => {
    assert.match(composer, /rows=\{1\}/);
    assert.match(composer, /Math\.min\([\s\S]*?textarea\.scrollHeight/);
    assert.match(composer, /max-h-44/);
    assert.match(
        composer,
        /overflowY =\s*textarea\.scrollHeight > 176 \? 'auto' : 'hidden'/,
    );
    assert.match(composer, /aria-label="نوشتن پیام برای فاکی"/);
    assert.match(
        panelStyles,
        /#ai-message-composer\s*\{[\s\S]*?height:\s*44px;[\s\S]*?max-height:\s*176px;/,
    );
});

void test('flame eyes use one mirrored, aligned shape with a stable cool-white finish', () => {
    assert.match(visual, /const eyeY = base - flameHeight \* 0\.405/);
    assert.match(visual, /context\.bezierCurveTo\(/);
    assert.match(visual, /eyeFill\.addColorStop\(0\.62, '#e8fbff'\)/);
    assert.doesNotMatch(visual, /if \(side < 0\)/);
    assert.match(visual, /A gentle curved lid keeps the sleeping flame expressive/);
});

void test('audio message bubbles and media controls have distinct dark-mode contrast', () => {
    assert.match(panel, /flame-assistant-panel dark/);
    assert.match(messages, /data-display-mode=\{displayMode\}/);
    assert.match(messages, /data-message-role=\{isUser \? 'user' : 'assistant'\}/);
    assert.match(
        panelStyles,
        /article\[data-display-mode='audio'\]\[data-message-role='user'\][\s\S]*?color: #f0f7ff !important/,
    );
    assert.match(
        panelStyles,
        /article\[data-display-mode='audio'\]\[data-message-role='assistant'\][\s\S]*?color: #edf5ff !important/,
    );
    assert.match(
        panelStyles,
        /article\[data-display-mode='audio'\] audio[\s\S]*?color-scheme: dark/,
    );
});

void test('voice-message and live-voice controls use readable state colors in the portal', () => {
    assert.match(composer, /data-experience-mode=\{experienceMode\}/);
    assert.match(composer, /data-voice-control="message"/);
    assert.match(composer, /data-live-voice-status=\{liveVoice\.status\}/);
    assert.match(
        panelStyles,
        /\[data-voice-control='message'\]\[data-voice-status='recording'\][\s\S]*?color: #ffb7c4/,
    );
    assert.match(
        panelStyles,
        /#lenya-live-voice-stage\[data-live-voice-status='speaking'\][\s\S]*?border-color: rgba\(167, 139, 250/,
    );
    assert.match(
        panelStyles,
        /#lenya-live-voice-stage[\s\S]*?textarea[\s\S]*?background: #07172d !important;[\s\S]*?color: #f4f8ff !important/,
    );
});

void test('chat mode is exposed to the floating panel theme for stable voice surfaces', () => {
    assert.match(chat, /data-experience-mode=\{experienceMode\}/);
    assert.match(
        panelStyles,
        /section\[data-experience-mode='voice-message'\][\s\S]*?\[data-chat-messages\][\s\S]*?rgba\(5, 16, 32, 0\.36\)/,
    );
    assert.match(
        panelStyles,
        /section\[data-experience-mode='live-voice'\][\s\S]*?\[data-chat-messages\]/,
    );
});
