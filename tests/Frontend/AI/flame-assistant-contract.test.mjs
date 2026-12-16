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
const composer = read('resources/js/components/ai/assistant-composer.tsx');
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
