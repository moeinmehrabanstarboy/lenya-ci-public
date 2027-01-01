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
const chatHook = read('resources/js/hooks/ai/use-ai-chat.ts');
const panelStyles = read(
    'resources/js/components/ai/assistant-floating-panel.css',
);
const composer = read('resources/js/components/ai/assistant-composer.tsx');
const messages = read('resources/js/components/ai/assistant-message.tsx');
const experience = read('resources/js/components/ai/lenya-ai-experience.tsx');
const experienceStyles = read(
    'resources/js/components/ai/lenya-ai-experience.css',
);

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
    assert.match(host, /<FlameLivingAvatar/);
    assert.doesNotMatch(host, /FlameAssistantVisual/);
    assert.doesNotMatch(host, /MessageCircle/);
    assert.match(host, /onFlameClick=\{toggleAssistant\}/);
    assert.ok(host.includes("'باز کردن دستیار هوشمند'"));
    assert.ok(host.includes("'بستن دستیار هوشمند'"));
    assert.match(host, /url\.split\('\?'\)\[0\] === '\/ai'/);
    assert.match(host, /<AssistantLauncher \/>/);
    assert.match(host, /onMicrophoneClick=\{openVoiceComposer\}/);
    assert.match(host, /showMicrophone=\{awake\}/);
    assert.match(visual, /data-visible=\{active && showMicrophone/);
    assert.match(
        visual,
        /disabled=\{\s*!active\s*\|\|\s*!showMicrophone\s*\|\|\s*!onMicrophoneClick\s*\|\|\s*microphoneBusy\s*\}/,
    );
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

void test('Flame status comes from real runtime, message, tool and voice activity', () => {
    assert.match(
        chat,
        /runtimeStatus === 'error' \|\|[\s\S]*runtimeStatus === 'unavailable'/,
    );
    assert.match(chat, /Boolean\(chat\.error\)/);
    assert.match(chat, /latestAssistantMessage\?\.status === 'error'/);
    assert.match(chat, /if \(outputAudioSpeaking\) return 'speaking'/);
    assert.match(chat, /if \(hasRunningTool\) return 'working'/);
    assert.match(chat, /if \(replySucceeded\) return 'success'/);
    assert.match(chat, /chat\.sending/);
    assert.match(composer, /liveVoice\.status === 'recording'/);
    assert.match(composer, /liveVoice\.status === 'speaking'/);
    assert.match(composer, /voice\.status === 'transcribing'/);
    assert.match(
        composer,
        /onAssistantStatusChange\?\.\(assistantVisualStatus\)/,
    );
});

void test('AI chat loads registered navigation targets even when no workspace is active', () => {
    assert.ok(chat.includes('.listNavigationTargets<unknown>()'));
    const navigationEffectStart = chat.indexOf('setNavigationTargets([]);');
    const navigationEffectEnd = chat.indexOf(
        'useLayoutEffect',
        navigationEffectStart,
    );
    const navigationEffect = chat.slice(
        navigationEffectStart,
        navigationEffectEnd,
    );
    assert.ok(navigationEffect.includes('.listNavigationTargets<unknown>()'));
    assert.doesNotMatch(navigationEffect, /if \(!currentWorkspace\?\.id\)/);
});

void test('full AI page uses the flame and retains text, voice-message and live-voice chat', () => {
    assert.match(experience, /<FlameLivingAvatar/);
    assert.match(experience, /<AssistantChat/);
    assert.match(experience, /'voice-message'/);
    assert.match(experience, /'live-voice'/);
    assert.match(experience, /onAssistantStatusChange=\{setAssistantStatus\}/);
    assert.match(experience, /navigationSection=\{navigationSection\}/);
});

void test('floating modal uses a persistent accessible portal and transitions without unmounting the flame', () => {
    assert.ok(panel.includes('createPortal('));
    assert.ok(panel.includes('document.body'));
    assert.ok(panel.includes('setPortalReady(true)'));
    assert.ok(panel.includes('if (!portalReady) return null;'));
    assert.ok(panel.includes("role={open ? 'dialog' : undefined}"));
    assert.ok(panel.includes('aria-modal={open ? true : undefined}'));
    assert.ok(
        panel.includes("aria-label={open ? 'پنل شناور Lenya AI' : undefined}"),
    );
    assert.doesNotMatch(panel, /aria-label="پنل شناور Lenya AI"/);
    assert.ok(panel.includes('aria-hidden={!open}'));
    assert.ok(panel.includes('inert={!open}'));
    assert.ok(panel.includes("data-open={open ? 'true' : 'false'}"));
    assert.ok(panel.includes('event.target === event.currentTarget'));
    assert.ok(panel.includes('if (!open || !portalReady) return;'));
    assert.ok(panelStyles.includes('.flame-assistant-overlay {'));
    assert.ok(panelStyles.includes('z-index: 2147483000;'));
    assert.ok(panelStyles.includes('pointer-events: none;'));
    assert.ok(panelStyles.includes('transition: opacity 460ms'));
    assert.ok(panelStyles.includes('transform 520ms cubic-bezier'));
    assert.ok(panelStyles.includes('visibility: hidden;'));
    assert.ok(panelStyles.includes('height: min(92dvh, 52rem);'));
    assert.match(host, /<AssistantFloatingPanel\s+open=\{open\}/);
    assert.ok(host.includes('launcher={launcher}'));
});

void test('AI chat surfaces hide the redundant inner toolbar', () => {
    assert.ok(chat.includes('hideHeader = false'));
    assert.ok(chat.includes('{!hideHeader ? ('));
    assert.ok(panel.includes('<AssistantChat'));
    assert.ok(panel.includes('hideHeader'));
    assert.ok(experience.includes('<AssistantChat'));
    assert.ok(experience.includes('hideHeader'));
    assert.ok(panel.includes('flame-assistant-panel__header'));
    assert.ok(host.includes('launcher={launcher}'));
    assert.ok(panel.includes('{launcher}'));
    assert.ok(panel.includes("role={open ? 'dialog' : undefined}"));
    assert.ok(panel.includes('dialog.querySelectorAll<HTMLElement>('));
    assert.ok(panelStyles.includes('.flame-assistant-overlay::before'));
});

void test('launcher flame and microphone have separate spacing', () => {
    assert.ok(visual.includes('const scale = Math.min(width, height) * 0.82;'));
    assert.ok(visual.includes('const eyeY = base - flameHeight * 0.405;'));
    assert.ok(visualStyles.includes('height: 126px;'));
    assert.ok(visualStyles.includes('margin-top: 8px;'));
});

void test('text composer stays compact and expands without growing past its limit', () => {
    assert.ok(composer.includes('rows={1}'));
    assert.ok(composer.includes('textarea.scrollHeight'));
    assert.ok(composer.includes('min-h-11'));
    assert.ok(composer.includes('max-h-36'));
    const resizeLogic = composer.slice(
        composer.indexOf('const nextHeight'),
        composer.indexOf('textarea.style.overflowY'),
    );
    assert.ok(resizeLogic.includes('144'));
    assert.ok(panelStyles.includes('height: 44px;'));
    assert.ok(panelStyles.includes('max-height: 144px;'));
    assert.ok(composer.includes('rounded-[1.25rem]'));
    assert.ok(composer.includes('text-[13px]'));
    assert.ok(composer.includes('size-9'));
});

void test('welcome content uses the extra vertical room left by the removed toolbar', () => {
    assert.ok(
        experienceStyles.includes('padding-top: clamp(1.5rem, 5vh, 3.25rem);'),
    );
});

void test('flame eyes use a simplified glowing slit design with the existing wake and sleep animation', () => {
    assert.ok(visual.includes('Two smooth light slits'));
    assert.ok(visual.includes('quadraticCurveTo('));
    assert.ok(visual.includes("eyeFill.addColorStop(0, '#082337')"));
    assert.ok(visual.includes("eyeFill.addColorStop(1, '#d8fbff')"));
    assert.ok(visual.includes("context.strokeStyle = '#f2feff'"));
    assert.ok(!visual.includes('Larger mirrored visor geometry'));
    assert.ok(!visual.includes('eyeWidth * 0.5'));
    assert.ok(visual.includes("eyeMode === 'sleeping'"));
    assert.ok(visual.includes('[1220, 1]'));
});

void test('flame glyphs rise from the core, scatter outward and fade like burning embers', () => {
    assert.ok(visual.includes('glyph: string;'));
    assert.ok(visual.includes('particle.drift * (0.012 + progress * 0.038)'));
    assert.ok(visual.includes('particle.glyph'));
    assert.ok(visual.includes('Math.pow(1 - progress, 1.35)'));
    assert.ok(visual.includes('particles.length >= 110'));
    assert.ok(!visual.includes('const rows = Math.floor(flameHeight / 13)'));
});

void test('launcher can be dragged, clamped to the viewport and restored after navigation or reload', () => {
    assert.ok(host.includes('lenya.ai.flame-launcher.position.v1'));
    assert.ok(host.includes('window.localStorage.getItem'));
    assert.ok(host.includes('window.localStorage.setItem'));
    assert.ok(host.includes('setPointerCapture(event.pointerId)'));
    assert.ok(host.includes('onPointerMove={handleLauncherPointerMove}'));
    assert.ok(host.includes('Math.hypot('));
    assert.ok(host.includes('clampLauncherPosition('));
    assert.ok(host.includes('suppressClickRef.current'));
    assert.match(
        visual,
        /aria-keyshortcuts=\{\s*variant === 'launcher'\s*\?\s*'Alt\+ArrowUp/,
    );
    assert.ok(host.includes("data-dragging={dragging ? 'true' : 'false'}"));
    assert.ok(visualStyles.includes('touch-action: none'));
    assert.ok(panelStyles.includes('flame-launcher-drag-wiggle'));
    assert.ok(panelStyles.includes("data-dragging='true'"));
});

void test('audio messages and media controls have readable contrast', () => {
    assert.ok(panel.includes('flame-assistant-panel dark'));
    assert.ok(messages.includes('data-display-mode={displayMode}'));
    assert.ok(
        messages.includes("data-message-role={isUser ? 'user' : 'assistant'}"),
    );
    assert.ok(
        panelStyles.includes(
            "article[data-display-mode='audio'][data-message-role='user']",
        ),
    );
    assert.ok(panelStyles.includes('color: #f0f7ff !important'));
    assert.ok(panelStyles.includes('color-scheme: dark'));
});

void test('voice-message and live-voice controls use distinct state colors', () => {
    assert.ok(composer.includes('data-experience-mode={experienceMode}'));
    assert.ok(composer.includes('data-voice-control="message"'));
    assert.ok(composer.includes('data-live-voice-status={liveVoice.status}'));
    assert.ok(
        panelStyles.includes(
            "[data-voice-control='message'][data-voice-status='recording']",
        ),
    );
    assert.ok(
        panelStyles.includes(
            "#lenya-live-voice-stage[data-live-voice-status='speaking']",
        ),
    );
    assert.ok(panelStyles.includes('background: #07172d !important;'));
});

void test('chat viewport styling follows the selected voice mode', () => {
    assert.ok(chat.includes('data-experience-mode={experienceMode}'));
    assert.ok(
        panelStyles.includes("section[data-experience-mode='voice-message']"),
    );
    assert.ok(
        panelStyles.includes("section[data-experience-mode='live-voice']"),
    );
});

void test('launcher microphone rail hides and leaves focus order while open', () => {
    assert.ok(visual.includes('showMicrophone = true'));
    assert.ok(
        visual.includes(
            "data-visible={active && showMicrophone ? 'true' : 'false'}",
        ),
    );
    assert.ok(visual.includes('!showMicrophone'));
    assert.ok(host.includes('showMicrophone={awake}'));
    assert.ok(visual.includes('tabIndex={active && showMicrophone ? 0 : -1}'));
});

void test('launcher remains above the floating panel and keeps its normal stacking level after close', () => {
    assert.match(host, /zIndex: dragging \? 2147483001 : open \? 2 : 80/);
});

void test('flame launcher uses release velocity, damped wall bounce and reduced-motion fallback', () => {
    assert.match(host, /velocityX:\s*0/);
    assert.match(host, /velocityY:\s*0/);
    assert.match(host, /launchWithInertia/);
    assert.match(host, /requestAnimationFrame\(animate\)/);
    assert.match(host, /const restitution = 0\.58/);
    assert.match(host, /const friction = Math\.pow\(0\.982/);
    assert.match(host, /speed < 520/);
    assert.match(host, /prefers-reduced-motion:\s*reduce/);
    assert.match(host, /physicsAnimatingRef\.current/);
    assert.match(host, /data-throwing=\{throwing \? 'true' : 'false'\}/);
    assert.match(panelStyles, /flame-launcher-flight/);
    assert.match(panelStyles, /data-throwing='true'/);
});

void test('launcher microphone icon omits the decorative horizontal foot line', () => {
    assert.match(visual, /M43 29v3a17 17 0 0 0 34 0v-3M60 49v9/);
    assert.doesNotMatch(visual, /M51 58h18/);
    assert.match(host, /setDragging\(false\)/);
});

void test('waking and sleeping the launcher toggles the microphone rail', () => {
    assert.match(host, /setAwake\(true\)/);
    assert.match(host, /setAwake\(false\)/);
    assert.match(host, /showMicrophone=\{awake\}/);
    assert.match(visual, /active && showMicrophone \? 'true' : 'false'/);
});

void test('failed or interrupted streams rotate idempotency identity unless the server confirms the request is still processing', () => {
    assert.match(
        chatHook,
        /stream can be cut after the server has finalized the request/,
    );
    assert.match(chatHook, /reason instanceof AiApiError/);
    assert.match(chatHook, /reason\.code === 'request_in_progress'/);
    assert.match(
        chatHook,
        /requestId: requestStillProcessing\s*\? pending\.requestId\s*:\s*newId\(\)/,
    );
    assert.match(
        chatHook,
        /controller\.signal\.aborted[\s\S]*?requestId: newId\(\)/,
    );
});

void test('floating assistant exposes actionable recovery and polished quick-start prompts', () => {
    assert.match(chat, /assistant-floating-error/);
    assert.match(chat, /data-ai-error-state="true"/);
    assert.match(chat, /onClick=\{\(\) => void chat\.retry\(\)\}/);
    assert.match(chat, /assistant-floating-suggestions/);
    assert.match(chat, /handleSend\(suggestion\)/);
    assert.match(panelStyles, /assistant-floating-error__retry/);
    assert.match(panelStyles, /assistant-floating-suggestion/);
    assert.match(panelStyles, /prefers-reduced-motion:\s*reduce/);
});

void test('floating welcome content and quick-start suggestions share a valid React fragment', () => {
    const panelWelcome = chat.slice(
        chat.indexOf(
            "variant === 'panel' ? (",
            chat.indexOf('data-chat-messages'),
        ),
        chat.indexOf('<div className="mx-auto flex min-h-full max-w-xl'),
    );
    assert.match(
        panelWelcome,
        /<>[\s\S]*lenya-ai-experience__welcome[\s\S]*assistant-floating-suggestions[\s\S]*<\/>/,
    );
});

void test('assistant starts new conversations in the active workspace while preserving private mode without a workspace', () => {
    assert.match(
        chat,
        /const chat = useAiChat\(currentWorkspace \? 'workspace' : 'private'\)/,
    );
    assert.match(
        chatHook,
        /export function useAiChat\(initialScope: AiScope = 'private'\)/,
    );
    assert.match(chatHook, /useState<AiScope>\(initialScope\)/);
    assert.match(chat, /const currentWorkspace = lockPrivateScope\s*\? null/);
    assert.match(chat, /value=\{chat\.scope\}/);
    assert.match(chat, /changeScope\(event\.target\.value as AiScope\)/);
});
