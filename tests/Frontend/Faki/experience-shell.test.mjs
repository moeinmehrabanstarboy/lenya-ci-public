import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

void test('FAKI is the assistant identity while Lenya remains the product brand', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );

    assert.ok(experience.includes('فاکی | دستیار هوشمند Lenya'));
    assert.ok(experience.includes('شخصیت دیجیتال فاکی، دستیار هوشمند Lenya'));
    assert.ok(experience.includes('<strong>Lenya</strong>'));
    assert.ok(chat.includes('فاکی!'));
    assert.ok(chat.includes('<h1 className="truncate font-bold">فاکی</h1>'));
    assert.ok(chat.includes('گفتگوی فاکی، دستیار هوشمند Lenya'));
    assert.ok(composer.includes('FAKI / LIVE VOICE'));
    assert.ok(composer.includes('گفت‌وگوی زنده با فاکی'));
    const sharedLiveVoiceContract = read(
        '../../../tests/Frontend/Assistant4/vertical-ux-contract.test.mjs',
    );
    assert.ok(sharedLiveVoiceContract.includes('FAKI / LIVE VOICE'));
    assert.ok(sharedLiveVoiceContract.includes('نوبت فاکی'));
    assert.equal(sharedLiveVoiceContract.includes('LENYA / LIVE VOICE'), false);
    assert.equal(sharedLiveVoiceContract.includes('نوبت لنیا'), false);
    assert.ok(
        sharedLiveVoiceContract.includes('FAKI replies'),
        'The shared Live Voice contract must use the current assistant identity.',
    );
    const sharedBrowserTest = read(
        '../../../tests/Browser/Assistant4/assistant4.browser.test.mjs',
    );
    assert.ok(sharedBrowserTest.includes('FAKI replies'));
    assert.equal(sharedBrowserTest.includes('Lenya replies'), false);
    assert.ok(sharedBrowserTest.includes('گفتگوی فاکی، دستیار هوشمند Lenya'));
    assert.equal(sharedBrowserTest.includes('گفتگوی Lenya AI'), false);
    assert.ok(
        sharedBrowserTest.includes(
            "getByRole('article', { name: 'پاسخ فاکی' })",
        ),
        'Browser response assertions must target the chat article, not the mirrored stage bubble.',
    );
    const realApiBrowserTest = read(
        '../../../tests/Browser/Assistant4/assistant4.real-api.browser.test.mjs',
    );
    const realActionsBrowserTest = read(
        '../../../tests/Browser/Assistant4/assistant4.real-actions.browser.test.mjs',
    );
    const fakeRuntime = read('../../../tests/Support/FakeAiRuntime.php');
    const coreChatApiTest = read(
        '../../../tests/Feature/Ai/CoreChatApiTest.php',
    );
    for (const [name, source] of [
        ['real API browser', realApiBrowserTest],
        ['real actions browser', realActionsBrowserTest],
    ]) {
        assert.ok(
            source.includes('گفتگوی فاکی، دستیار هوشمند Lenya'),
            name + ' must use the FAKI accessible region.',
        );
        assert.equal(
            source.includes('گفتگوی Lenya AI'),
            false,
            name + ' must not query the legacy region.',
        );
    }
    assert.ok(realApiBrowserTest.includes('پاسخ آزمایشی فاکی'));
    assert.equal(realApiBrowserTest.includes('پاسخ آزمایشی لنیا'), false);
    assert.ok(
        realApiBrowserTest.includes(
            "getByRole('article', { name: 'پاسخ فاکی' })",
        ),
        'Real API response assertions must target the chat article, not the mirrored stage bubble.',
    );
    assert.ok(fakeRuntime.includes("RuntimeChunk::text('آزمایشی فاکی')"));
    assert.ok(coreChatApiTest.includes("'content' => 'پاسخ آزمایشی فاکی'"));
    assert.equal(
        coreChatApiTest.includes("'content' => 'پاسخ آزمایشی لنیا'"),
        false,
    );
    assert.ok(message.includes('پاسخ صوتی فاکی'));

    for (const [name, source] of [
        ['chat', chat],
        ['composer', composer],
        ['message', message],
    ]) {
        assert.equal(
            source.includes('لنیا'),
            false,
            name + ' still uses the former assistant name.',
        );
    }
});

void test('Text Chat, Voice Message and Live Voice remain connected to the existing assistant chat', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );

    assert.ok(experience.includes("setMode('text')"));
    assert.ok(experience.includes("setMode('voice-message')"));
    assert.ok(experience.includes("setMode('live-voice')"));
    assert.ok(experience.includes('AudioLines,'));
    assert.ok(experience.includes('<AudioLines aria-hidden="true" />'));
    assert.ok(experience.includes('<AssistantChat'));
    assert.ok(experience.includes('experienceMode={mode}'));
    assert.ok(experience.includes('lenya-ai-experience__assistant-bubble'));
    assert.ok(
        experience.includes('onAssistantTextChange={setAssistantResponseText}'),
    );
    assert.ok(composer.includes("experienceMode === 'live-voice'"));
    assert.ok(composer.includes("experienceMode === 'voice-message'"));
});

void test('audio modes retain the hidden-transcript and hidden-message-body contract', () => {
    const composer = read(
        '../../../resources/js/components/ai/assistant-composer.tsx',
    );
    const message = read(
        '../../../resources/js/components/ai/assistant-message.tsx',
    );

    assert.ok(composer.includes("experienceMode === 'live-voice'"));
    assert.ok(composer.includes("experienceMode !== 'live-voice'"));
    assert.ok(message.includes("displayMode === 'hidden'"));
    assert.ok(message.includes("displayMode === 'audio'"));
});

void test('reference geometry, responsive breakpoints and reduced-motion behavior are retained', () => {
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );

    assert.ok(
        styles.includes('grid-template-columns: 286px minmax(0, 1fr) 395px'),
    );
    assert.ok(styles.includes('@media (max-width: 1100px)'));
    assert.ok(styles.includes('@media (max-width: 760px)'));
    assert.ok(styles.includes('@media (prefers-reduced-motion: reduce)'));
});

void test('the FAKI reference file is byte-identical to the approved source image', () => {
    const image = readFileSync(
        new URL(
            '../../../docs/ai-execution/faki/reference/lenya-ai-reference.webp',
            import.meta.url,
        ),
    );
    const expected =
        '58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e';

    assert.equal(createHash('sha256').update(image).digest('hex'), expected);
});

void test('the central assistant bubble follows real text replies and uses generic audio-mode guidance only', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');

    assert.ok(experience.includes('assistantResponseText.trim()'));
    assert.ok(experience.includes('من فاکی هستم.'));
    assert.ok(experience.includes('چه کاری از دستم برمیاد؟'));
    assert.ok(experience.includes('برای ضبط پیام صوتی'));
    assert.ok(experience.includes('برای شروع گفت‌وگوی زنده'));
    assert.ok(chat.includes('onAssistantTextChange(latestAssistantText)'));
    assert.ok(chat.includes("if (experienceMode !== 'text')"));
    assert.ok(chat.includes("onAssistantTextChange('')"));
});

void test('the FAKI shell uses interactive React elements instead of a full-page reference image', () => {
    const experience = read(
        '../../../resources/js/components/ai/lenya-ai-experience.tsx',
    );
    const chat = read('../../../resources/js/components/ai/assistant-chat.tsx');
    const styles = read(
        '../../../resources/js/components/ai/lenya-ai-experience.css',
    );
    const aiChatHook = read('../../../resources/js/hooks/ai/use-ai-chat.ts');
    const aiClient = read('../../../resources/js/lib/ai/client.ts');

    assert.equal(
        experience.includes('lenya-ai-experience__reference'),
        false,
        'The approved image must not be rendered as the application shell.',
    );
    assert.equal(
        experience.includes('/images/lenya-ai-experience-reference.webp'),
        false,
    );
    assert.ok(experience.includes('<nav'));
    assert.ok(experience.includes('navigationItems.map'));
    assert.ok(experience.includes('icon: Bot'));
    assert.ok(experience.includes('icon: Grid2X2'));
    assert.ok(experience.includes('icon: Layers'));
    assert.ok(experience.includes('icon: Scissors'));
    assert.ok(experience.includes('aria-pressed={isActive}'));
    assert.ok(experience.includes('setNavigationSection(item.key)'));
    assert.ok(experience.includes('navigationSection={navigationSection}'));
    assert.ok(experience.includes('<FlameLivingAvatar'));
    const flameLivingAvatar = read(
        '../../../resources/js/components/ai/flame-living-avatar.tsx',
    );
    assert.ok(
        flameLivingAvatar.includes(
            "import FlameAssistantVisual from './flame-assistant-visual'",
        ),
    );
    assert.ok(flameLivingAvatar.includes('<FlameAssistantVisual'));
    assert.equal(
        experience.includes('lenya-ai-experience__character-art'),
        false,
        'The approved Flame visual replaces the previous character illustration.',
    );
    assert.equal(
        styles.includes('opacity: 0.01'),
        false,
        'Interactive sidebar and mode controls must not be hidden beneath an image.',
    );
    assert.equal(
        /(^|\n)\s*color:\s*transparent\s*;/m.test(styles),
        false,
        'Interactive labels must remain visible.',
    );
    assert.ok(styles.includes('.lenya-ai-experience__sidebar > *'));
    assert.ok(styles.includes('opacity: 1'));
    assert.ok(chat.includes("navigationSection === 'memory'"));
    assert.ok(chat.includes("navigationSection === 'tools'"));
    assert.ok(chat.includes("navigationSection === 'automation'"));
    assert.ok(chat.includes('aiClient.listTools<unknown>()'));
    assert.ok(chat.includes('Array.isArray(response)'));
    assert.ok(aiClient.includes('return envelope.data'));
    assert.ok(chat.includes('setAvailableTools([])'));
    assert.ok(chat.includes("tool.operation === 'write'"));
    assert.ok(chat.includes('tool.requiresApproval'));
    assert.ok(chat.includes('toolsLoadedRef'));
    assert.ok(chat.includes('formsLoadedRef'));
    assert.ok(
        chat.includes(
            'opening &&\n            chat.forms.length === 0 &&\n            !chat.formsLoading &&\n            !formsLoadedRef.current',
        ),
    );
    assert.ok(
        chat.includes(
            'chat.loadForms,\n        loadAvailableTools,\n        navigationSection,',
        ),
    );
    assert.equal(
        chat.includes('chat.forms.length,\n        chat.formsLoading,'),
        false,
    );
    assert.ok(chat.includes('toolsRequestVersionRef'));
    assert.ok(chat.includes('currentWorkspaceIdRef.current'));
    assert.ok(chat.includes('chat.resetForms()'));
    assert.ok(
        chat.includes(
            'useLayoutEffect(() => {\n        toolsRequestVersionRef.current += 1;',
        ),
    );
    assert.ok(
        chat.includes('requestVersion !== toolsRequestVersionRef.current'),
    );
    assert.ok(chat.includes('currentWorkspace?.id'));
    assert.ok(aiChatHook.includes('formsRequestSequenceRef'));
    assert.ok(
        aiChatHook.includes(
            'requestSequence !== formsRequestSequenceRef.current',
        ),
    );
    assert.ok(aiChatHook.includes('const resetForms = useCallback'));
    assert.ok(chat.includes('قالب‌های عملیاتی مجاز'));
    assert.ok(chat.includes('عملیات نوشتنی و تأییدشده'));
    assert.ok(chat.includes('data-chat-active="true"'));
});
