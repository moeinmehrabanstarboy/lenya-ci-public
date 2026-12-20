import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(path, 'utf8');
const avatar = read('resources/js/components/ai/flame-living-avatar.tsx');
const adapter = read('resources/js/components/ai/flame-avatar-adapter.ts');
const controller = read(
    'resources/js/components/ai/flame-avatar-controller.ts',
);
const host = read('resources/js/components/ai/assistant-host.tsx');
const panel = read('resources/js/components/ai/assistant-floating-panel.tsx');
const chat = read('resources/js/components/ai/assistant-chat.tsx');
const page = read('resources/js/components/ai/lenya-ai-experience.tsx');
const message = read('resources/js/components/ai/assistant-message.tsx');
const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
const backendProvider = read('app/Ai/Flame/FlameExpressionToolProvider.php');
const orchestrator = read('app/Ai/Core/Orchestration/Orchestrator.php');
const gateway = read('app/Ai/Core/Gateway/ChatGateway.php');
const aiProvider = read('app/Providers/AiServiceProvider.php');
const packageJson = JSON.parse(read('package.json'));
const lock = JSON.parse(read('package-lock.json'));

void test('Visi is lazy-loaded as the primary avatar; the original Flame remains the compatibility fallback', () => {
    assert.match(avatar, /import\('visi-react'\)/);
    assert.match(avatar, /<VisiComponent/);
    assert.match(avatar, /fallbackReason/);
    assert.match(avatar, /<FlameAssistantVisual/);
    assert.match(avatar, /webglcontextlost/);
    assert.match(avatar, /didNotRender/);
    assert.match(avatar, /webGlSupportedRef/);
    assert.match(adapter, /figure,/);
    assert.match(adapter, /this\.visi\.character\(\{ figure \}\)/);
    assert.match(controller, /setFigure\(figure: FigureName\)/);
    assert.match(adapter, /ballWhileWorking: false/);
    assert.match(adapter, /colours: flamePalettes\[theme\]/);
});

void test('real assistant states map to the documented Visi activities and feelings', () => {
    for (const activity of ['idle', 'listen', 'think', 'work', 'speak']) {
        assert.ok(controller.includes('visi.' + activity + '()'));
    }
    for (const feeling of ['warm', 'curious', 'delighted', 'unsure']) {
        assert.ok(controller.includes("visi.feel('" + feeling + "'"));
    }
    assert.match(controller, /status !== 'speaking'/);
    assert.match(controller, /expressiveTool\.run\(input\)/);
    assert.match(adapter, /Math\.min\(1, Math\.max\(0, level\)\)/);
});

void test('launcher and full AI page share the Visi avatar and retain the established chat pipeline', () => {
    assert.match(host, /<FlameLivingAvatar/);
    assert.doesNotMatch(host, /FlameAssistantVisual/);
    assert.match(host, /onAudioLevel=\{setAudioLevel\}/);
    assert.match(host, /const \[audioLevel, setAudioLevel\] = useState\(0\)/);
    assert.match(host, /setAudioLevel\(0\)/);
    assert.match(host, /audioLevel=\{audioLevel\}/);
    assert.match(panel, /onAudioLevel=\{onAudioLevel\}/);
    assert.match(chat, /onAudioLevel=\{onAudioLevel\}/);
    assert.match(page, /<FlameLivingAvatar/);
    assert.match(panel, /<AssistantChat/);
    assert.match(page, /<AssistantChat/);
    assert.match(avatar, /lenya-ai:flame-voice-start/);
    assert.match(avatar, /lenya-ai:flame-voice-stop/);
    assert.match(avatar, /lenya-ai:flame-voice-cancel/);
    assert.match(chat, /hasRunningTool/);
});

void test('Visi follows the resolved Lenya theme and persists accessible performance settings', () => {
    assert.match(avatar, /useAppearance/);
    assert.match(avatar, /activeTheme/);
    assert.match(avatar, /data-theme=\{activeTheme\}/);
    assert.match(adapter, /FlameAvatarTheme/);
    assert.match(adapter, /dark:/);
    assert.match(adapter, /light:/);
    assert.match(avatar, /SETTINGS_KEY/);
    assert.match(avatar, /settings\.reducedMotion/);
    assert.match(avatar, /settings\.lowPerformance/);
    assert.match(avatar, /settings\.voiceSync/);
    assert.match(avatar, /settings\.scale \/ 100/);
    assert.match(avatar, /saveSettings\(settings\)/);
    assert.match(avatar, /still=\{reducedMotion\}/);
});

void test('Visi package version and React peer range are pinned consistently', () => {
    assert.equal(packageJson.dependencies['visi-react'], '0.2.0');
    assert.equal(lock.packages[''].dependencies['visi-react'], '0.2.0');
    assert.equal(lock.packages['node_modules/visi-react'].version, '0.2.0');
    assert.equal(
        lock.packages['node_modules/visi-react'].peerDependencies.react,
        '^18.0.0 || ^19.0.0',
    );
});

void test('chat tool activity, playback, and outcomes are distinct visual states', () => {
    assert.match(chat, /if \(hasRunningTool\) return 'working';/);
    assert.match(chat, /if \(outputAudioSpeaking\) return 'speaking';/);
    assert.match(chat, /if \(replySucceeded\) return 'success';/);
    assert.match(chat, /latestAssistantMessage\?\.status === 'error'/);
    assert.match(message, /onPlaybackChange/);
    assert.match(message, /onPlaybackChange\?\.\(message\.id, true\)/);
    assert.match(message, /onPlaybackChange\?\.\(message\.id, false\)/);
    assert.match(message, /onEnded=\{stopOutputAudioAnalysis\}/);
});

void test('model expressions use a bounded server read-only tool and only affect the avatar face', () => {
    assert.match(backendProvider, /TOOL_KEY = 'flame\.express'/);
    assert.match(backendProvider, /'operation' => 'read'/);
    assert.match(backendProvider, /'requires_approval' => false/);
    assert.match(backendProvider, /max\(-1, min\(1, \$number\)\)/);
    assert.match(aiProvider, /FlameServiceProvider::class/);
    assert.match(orchestrator, /RuntimeChunk::event\('flame\.expression'/);
    assert.match(gateway, /SseEmitter::emit\([\s\S]*?'flame\.expression'/);
    assert.match(hook, /event\.type === 'flame\.expression'/);
    assert.match(hook, /normalizeFlameExpression\(payload\)/);
    assert.match(chat, /onAssistantExpressionChange/);
    assert.match(panel, /onAssistantExpressionChange/);
    assert.match(host, /expression=\{assistantExpression\}/);
    assert.match(page, /expression=\{assistantExpression\}/);
    assert.match(avatar, /controllerRef\.current\?\.express\(expression\)/);
    assert.match(controller, /expressiveTool\.run\(input\)/);
});

void test('the bootstrap contract advertises the transient Flame expression stream event', () => {
    const bootstrap = read(
        'app/Http/Controllers/Ai/Core/AiBootstrapController.php',
    );
    assert.match(bootstrap, /'flame\.expression'/);
});

void test('floating assistant opens as a compact top dock over a softened page with a borderless composer', () => {
    const styles = read(
        'resources/js/components/ai/assistant-floating-panel.css',
    );

    assert.match(styles, /align-items:\s*flex-start/);
    assert.match(styles, /backdrop-filter:\s*blur\(11px\)/);
    assert.match(styles, /translateY\(-18px\)/);
    assert.match(styles, /height:\s*min\(70dvh, 560px\)/);
    assert.match(styles, /@media \(max-width: 640px\)/);
    assert.match(styles, /#ai-message-composer[\s\S]*?border:\s*0 !important/);
    assert.match(styles, /prefers-reduced-motion:\s*reduce/);
});

void test('Visi no longer tracks the pointer and receives gentle autonomous idle gestures', () => {
    assert.match(adapter, /followPointer:\s*false/);
    assert.match(controller, /const idleGestures\s*=\s*\[/);
    for (const gesture of [
        'glance',
        'look-away',
        'tilt',
        'eye-lead',
        'soft-nod',
    ]) {
        assert.ok(controller.includes(`'${gesture}'`));
    }
    assert.match(controller, /scheduleIdleMotion\(\)/);
    assert.match(controller, /clearTimeout\(this\.idleMotionTimer\)/);
    assert.match(controller, /visi\.accent\(gesture\)/);
    assert.match(controller, /visi\.accent\('eye-lead'\)/);
});

void test('assistant text is mapped to a distinct safe visual reaction when no explicit model expression exists', () => {
    const state = read('resources/js/components/ai/flame-avatar-state.ts');
    assert.match(state, /inferFlameExpressionFromText/);
    for (const gesture of [
        'soft-nod',
        'glance',
        'small-beat',
        'shake',
        'look-away',
        'up-nod',
        'tilt',
        'eye-lead',
        'lean-in',
    ]) {
        assert.ok(state.includes(`gesture: '${gesture}'`));
    }
    assert.match(chat, /latestAssistantMessage\?\.status === 'complete'/);
    assert.match(
        chat,
        /inferFlameExpressionFromText\(latestAssistantMessage\.content/,
    );
    assert.match(chat, /latestAssistantMessage\?\.flameExpression \?\?/);
});
