import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('game attempts preserve scenario and ruleset snapshots at start', () => {
    const service = read('app/Services/LenyaClub/LenyaClubGameService.php');
    const migration = read(
        'database/migrations/2026_12_30_163000_version_lenya_club_game_attempts.php',
    );
    const model = read('app/Models/LenyaClubGameAttempt.php');

    assert.ok(service.includes("'scenario_version_snapshot'"));
    assert.ok(service.includes("'ruleset_version_snapshot'"));
    assert.ok(service.includes("'scenario_snapshot' => $snapshot"));
    assert.ok(service.includes("'scenarioVersion' =>"));
    assert.ok(service.includes("'rulesetVersion' =>"));
    assert.ok(model.includes("'scenario_snapshot' => 'array'"));
    assert.ok(migration.includes('scenario_snapshot'));
    assert.ok(migration.includes('scenario_version_snapshot'));
    assert.ok(migration.includes('ruleset_version_snapshot'));
});

void test('legacy successful attempts retain their completion record during snapshot migration', () => {
    const migration = read(
        'database/migrations/2026_12_30_163000_version_lenya_club_game_attempts.php',
    );

    assert.ok(
        migration.includes(
            "'lenya_club_game_attempts.status as attempt_status'",
        ),
    );
    assert.ok(
        migration.includes(
            "'lenya_club_game_attempts.answer_code as attempt_answer_code'",
        ),
    );
    assert.ok(migration.includes('$wasSuccessfullyCompleted'));
    assert.ok(
        migration.includes(
            "'current_step_index' => $wasSuccessfullyCompleted ? 1 : 0",
        ),
    );
    assert.ok(
        migration.includes("'step_responses' => json_encode($legacyResponses"),
    );
});

void test('multi-step game attempts retain wrong answers, resume and award only on final success', () => {
    const service = read('app/Services/LenyaClub/LenyaClubGameService.php');
    const page = read('resources/js/pages/club/games/attempt.tsx');
    const model = read('app/Models/LenyaClubGameAttempt.php');

    assert.ok(service.includes("'step_responses' => $responses"));
    assert.ok(service.includes("'current_step_index' => $nextStepIndex"));
    assert.ok(service.includes('if (! $isCorrect)'));
    assert.ok(service.includes('if ($isFinalStep)'));
    assert.ok(service.includes("->record($user, 'game'"));
    assert.ok(model.includes("'step_feedback' => 'array'"));
    assert.ok(page.includes('stepFeedback.correct'));
    assert.ok(page.includes('می‌توانی همین مرحله را دوباره امتحان کنی'));
    assert.ok(page.includes('aria-valuenow={'));
    assert.ok(page.includes('motion-reduce:transition-none'));
});

void test('Flame Lab uses one server-owned private conversation and no client-side quota reservation', () => {
    const controller = read(
        'app/Http/Controllers/LenyaClubFlameLabController.php',
    );
    const page = read('resources/js/pages/club/flame/index.tsx');
    const assistant = read('resources/js/components/ai/assistant-chat.tsx');
    const routes = read('routes/web.php');

    assert.ok(controller.includes("['club_context' => 'flame_lab']"));
    assert.ok(
        controller.includes(
            "'conversationId' => (string) $conversation->getKey()",
        ),
    );
    assert.ok(page.includes('initialConversationId={conversationId}'));
    assert.ok(page.includes('lockConversation'));
    assert.ok(page.includes("fetch('/club/flame/quota'"));
    assert.ok(!page.includes('reserveRequest'));
    assert.ok(!page.includes('onBeforeSend='));
    assert.ok(assistant.includes('handledFixedConversationRef'));
    assert.ok(assistant.includes('onAfterSend?: () => void | Promise<void>'));
    assert.ok(assistant.includes('lockConversation?: boolean'));
    assert.ok(routes.includes("Route::get('/club/flame/quota'"));
});

void test('stale step requests are rejected or safely replayed using the submitted step index', () => {
    const service = read('app/Services/LenyaClub/LenyaClubGameService.php');
    const controller = read(
        'app/Http/Controllers/LenyaClubGamesController.php',
    );
    const page = read('resources/js/pages/club/games/attempt.tsx');

    assert.ok(service.includes('?int $expectedStepIndex = null'));
    assert.ok(service.includes('$expectedStepIndex !== $stepIndex'));
    assert.ok(service.includes('$wasAlreadyRecorded'));
    assert.ok(
        controller.includes(
            "'step_index' => ['required', 'integer', 'min:0', 'max:11']",
        ),
    );
    assert.ok(
        controller.includes("$data['answer_code'], (int) $data['step_index']"),
    );
    assert.ok(page.includes('step_index: attempt.currentStepIndex'));
    assert.ok(page.includes("onSuccess: () => form.reset('answer_code')"));
    assert.ok(page.includes('form.transform((data) => ({'));
});

void test('Club admin exposes aggregate Start campaign participation and reward lifecycle without user identities', () => {
    const controller = read(
        'app/Http/Controllers/Growth/LenyaClubAdminController.php',
    );
    const page = read('resources/js/pages/admin/growth/club/index.tsx');

    assert.ok(controller.includes("'campaign' => $campaignReport"));
    assert.ok(controller.includes('COUNT(DISTINCT user_id) as participants'));
    assert.ok(controller.includes('participantsWithCompletedMission'));
    assert.ok(controller.includes('campaignPointsAwarded'));
    assert.ok(controller.includes("DB::table('user_points_ledger')"));
    assert.ok(
        controller.includes("->where('source_type', 'platform_mission')"),
    );
    assert.ok(controller.includes("->where('entry_type', 'mission_award')"));
    assert.ok(controller.includes("->sum('points_delta')"));
    assert.ok(controller.includes("->withCount('attempts')"));
    assert.ok(controller.includes("->withCount('posters')"));
    assert.ok(
        controller.includes(
            "'attemptsCount' => (int) $scenario->attempts_count",
        ),
    );
    assert.ok(
        controller.includes("'postersCount' => (int) $template->posters_count"),
    );
    assert.ok(controller.includes("where('code', 'start-30d-route-v1')"));
    assert.ok(controller.includes("'grants' => ["));
    assert.ok(page.includes('گزارش مسیر ۳۰ روز پلن Start'));
    assert.ok(page.includes('campaign.pointsAwarded'));
    assert.ok(page.includes('campaign.missions.map'));
    assert.ok(page.includes('campaign.reward.redemptions.scheduled'));
    assert.ok(page.includes('campaign.reward.grants.voucher'));
    assert.ok(!page.includes('campaign.participantEmails'));
});

void test('scenario creation starts without a previous scenario and updates preserve omitted step definitions', () => {
    const admin = read(
        'app/Http/Controllers/Growth/LenyaClubAdminController.php',
    );
    const storeStart = admin.indexOf('public function storeGameScenario');
    const updateStart = admin.indexOf('public function updateGameScenario');
    const validatorStart = admin.indexOf(
        'private function validateScenarioSteps',
    );
    const store = admin.slice(storeStart, updateStart);
    const update = admin.slice(updateStart, validatorStart);

    assert.ok(store.includes("$steps = filled($data['steps'] ?? null)"));
    assert.ok(!store.includes('$scenario->steps'));
    assert.ok(update.includes(': $scenario->steps;'));
});

void test('admin scenario edits increment versions and expose validated multi-step JSON without changing old attempts', () => {
    const admin = read(
        'app/Http/Controllers/Growth/LenyaClubAdminController.php',
    );
    const page = read('resources/js/pages/admin/growth/club/index.tsx');
    const scenarios = read('app/Models/LenyaClubGameScenario.php');

    assert.ok(
        admin.includes("'scenario_version' => $previousScenarioVersion +"),
    );
    assert.ok(admin.includes("'ruleset_version' => $previousRulesetVersion +"));
    assert.ok(admin.includes('private function validateScenarioSteps'));
    assert.ok(
        admin.includes(
            "'steps' => ['nullable', 'string', 'max:60000', 'json']",
        ),
    );
    assert.ok(page.includes('مراحل چندگانه (JSON Array'));
    assert.ok(page.includes('نسخه {scenario.scenarioVersion}'));
    assert.ok(!page.includes('disabled={hasAttempts}'));
    assert.ok(scenarios.includes("'steps' => 'array'"));
});

void test('Lenya Club summary metrics live inside the progress card with distinct glass level and activity surfaces', () => {
    const page = read('resources/js/pages/club/index.tsx');
    const styles = read('resources/css/lenya-club.css');
    const progressCardStart = page.indexOf(
        '<Card className="lenya-club-progress-card overflow-hidden">',
    );
    const progressCardEnd = page.indexOf(
        '\n                    </Card>',
        progressCardStart,
    );
    const statGridStart = page.indexOf(
        'mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3',
        progressCardStart,
    );
    const levelIcon = 'lenya-club-icon-tile flex size-10';
    const badgeIcon = 'lenya-club-icon-tile flex size-11';

    assert.ok(progressCardStart >= 0, 'The Club progress card must exist.');
    assert.ok(
        progressCardEnd > progressCardStart &&
            statGridStart > progressCardStart &&
            statGridStart < progressCardEnd,
        'The summary metric grid must be nested inside the progress card.',
    );
    assert.ok(page.includes(levelIcon));
    assert.ok(page.includes(badgeIcon));
    assert.ok(page.includes('lenya-club-history-row'));
    assert.ok(styles.includes('.lenya-club-level-card.is-current'));
    assert.ok(styles.includes('var(--lenya-glass-surface)'));
    assert.ok(styles.includes('backdrop-filter: blur(26px)'));
    assert.ok(styles.includes('.lenya-club-icon-tile.is-locked'));
    assert.ok(styles.includes('.lenya-club-activity,'));
    assert.ok(styles.includes('.lenya-club-history-row'));
});

void test('Club hero is a compact data-backed command panel with high-contrast glass actions and metrics', () => {
    const page = read('resources/js/pages/club/index.tsx');
    const styles = read('resources/css/lenya-club.css');

    assert.ok(page.includes('lenya-club-hero-overview'));
    assert.ok(page.includes('lenya-club-hero-level-panel'));
    assert.ok(page.includes('lenya-club-hero-progress-track'));
    assert.ok(page.includes('heroProgressPercent'));
    assert.ok(page.includes('earnedBadgeCount'));
    assert.ok(page.includes('stats.totalMissions'));
    assert.ok(page.includes('profile.activityStreakDays'));
    assert.ok(page.includes("data-state={enabled ? 'active' : 'paused'}"));
    assert.ok(page.includes('lenya-club-hero-action--primary'));
    assert.ok(styles.includes('.lenya-club-hero-layout'));
    assert.ok(styles.includes('.lenya-club-hero-metrics'));
    assert.ok(styles.includes('.lenya-club-hero-action:focus-visible'));
    assert.ok(styles.includes('.dark .lenya-club-hero'));
    assert.ok(styles.includes(".dark .lenya-club-page [data-slot='card']"));
    assert.ok(styles.includes("@media (prefers-reduced-transparency: reduce)"));
    assert.ok(styles.includes("@media (prefers-contrast: more)"));
    assert.ok(styles.includes("@media (prefers-reduced-motion: reduce)"));
});

void test('Club level cards share the unlocked and locked icon-tile Liquid Glass material', () => {
    const styles = read('resources/css/lenya-club.css');
    const materialMarker = styles.indexOf(
        '/* Level cards share the exact Liquid Glass material used by their icon tiles. */',
    );
    const levelCardStart = styles.indexOf(
        '.lenya-club-page .lenya-club-level-card {',
        materialMarker,
    );
    const levelCardEnd = styles.indexOf('\n}', levelCardStart);
    const levelCardStyles = styles.slice(levelCardStart, levelCardEnd);

    assert.ok(levelCardStart >= 0, 'The shared level-card material must exist.');
    assert.ok(
        levelCardStyles.includes(
            'linear-gradient(145deg, var(--lenya-glass-highlight), transparent 58%)',
        ),
        'Level cards must use the same layered highlight as unlocked icon tiles.',
    );
    assert.ok(
        levelCardStyles.includes(
            'color-mix(\n            in srgb,\n            var(--lenya-glass-control) 88%,\n            var(--lenya-glass-reflection)\n        )',
        ),
        'Level cards must use the same translucent control tint as icon tiles.',
    );
    assert.ok(
        levelCardStyles.includes('backdrop-filter: blur(16px) saturate(1.22)'),
        'Level cards must use the same glass blur as icon tiles.',
    );
    assert.ok(
        styles.includes('.lenya-club-page .lenya-club-level-card.is-current {') &&
            styles.includes('.lenya-club-page .lenya-club-level-card.is-locked {'),
        'Current and locked levels must retain their semantic glass states.',
    );
    assert.ok(
        styles.includes('.dark .lenya-club-page .lenya-club-level-card.is-current {') &&
            styles.includes('.dark .lenya-club-page .lenya-club-level-card.is-locked {'),
        'Dark mode must preserve the current and locked level treatments.',
    );
});

