<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubGameScenario;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\LenyaClubGameService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LenyaClubGamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_inventory_decision_awards_server_verified_xp_once(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'inventory');

        $completed = $attempt;
        foreach ($attempt->scenario_snapshot['steps'] as $stepIndex => $step) {
            $completed = $games->submit(
                $user,
                $completed,
                (string) $step['correctOption'],
                (int) $stepIndex,
            );
        }
        $retry = $games->submit($user, $completed, 'not-the-same-answer');

        $this->assertSame('completed', $completed->status);
        $this->assertTrue((bool) $completed->is_correct);
        $this->assertSame($completed->getKey(), $retry->getKey());
        $this->assertSame((int) $completed->xp_awarded, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseCount('lenya_club_game_attempts', 1);
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
    }

    public function test_wrong_financial_answer_does_not_award_xp_in_the_simulation(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'financial');
        $firstStep = $attempt->scenario_snapshot['steps'][0];
        $wrongOption = collect($firstStep['options'])
            ->first(fn (array $option): bool => $option['key'] !== $firstStep['correctOption'])['key'];

        $first = $games->submit($user, $attempt, $wrongOption, 0);

        $this->assertSame('in_progress', $first->status);
        $this->assertNull($first->is_correct);
        $this->assertSame(0, (int) $first->xp_awarded);
        $this->assertSame(0, (int) $first->current_step_index);
        $this->assertFalse((bool) data_get($first->step_feedback, 'correct'));
        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('lenya_club_xp_ledger', 0);

        $expectedXp = (int) $attempt->scenario_snapshot['xpReward'];
        $completed = $first;
        while ($completed->status !== 'completed') {
            $stepIndex = (int) $completed->current_step_index;
            $step = $completed->scenario_snapshot['steps'][$stepIndex];
            $completed = $games->submit(
                $user,
                $completed,
                (string) $step['correctOption'],
                $stepIndex,
            );
        }

        $this->assertSame('completed', $completed->status);
        $this->assertTrue((bool) $completed->is_correct);
        $this->assertSame($expectedXp, (int) $completed->xp_awarded);
        $this->assertSame($expectedXp, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
    }

    public function test_multi_step_attempt_retries_wrong_answers_and_uses_immutable_scenario_snapshot(): void
    {
        $user = User::factory()->create();
        LenyaClubGameScenario::query()->where('game_key', 'financial')->update(['is_active' => false]);

        $scenario = LenyaClubGameScenario::query()->create([
            'game_key' => 'financial',
            'scenario_key' => 'financial-multi-step-test',
            'difficulty' => 'medium',
            'title' => 'مدیریت جریان نقدی چندمرحله‌ای',
            'description' => 'یک تمرین دو مرحله‌ای برای تصمیم مالی.',
            'question' => 'مرحله اول را بررسی کن.',
            'scenario_data' => ['openingCash' => 100, 'cashIn' => 40, 'cashOut' => 20],
            'options' => [
                ['key' => 'wait', 'label' => 'صبر کن'],
                ['key' => 'calculate', 'label' => 'محاسبه کن'],
            ],
            'correct_option' => 'calculate',
            'explanation' => 'محاسبه ورودی و خروجی وجه نقد لازم است.',
            'steps' => [
                [
                    'key' => 'cash-balance',
                    'title' => 'محاسبه مانده نقد',
                    'question' => 'مانده نقد پس از دریافت ۴۰ و پرداخت ۲۰ چقدر است؟',
                    'scenario_data' => ['openingCash' => 100, 'cashIn' => 40, 'cashOut' => 20],
                    'options' => [
                        ['key' => '120', 'label' => '۱۲۰'],
                        ['key' => '160', 'label' => '۱۶۰'],
                    ],
                    'correct_option' => '120',
                    'explanation' => '۱۰۰ + ۴۰ − ۲۰ برابر ۱۲۰ است.',
                ],
                [
                    'key' => 'reserve',
                    'title' => 'حفظ نقدینگی',
                    'question' => 'کدام تصمیم برای حفظ وجه نقد امن‌تر است؟',
                    'scenario_data' => ['cashBalance' => 120, 'reserveTarget' => 80],
                    'options' => [
                        ['key' => 'spend-all', 'label' => 'تمام وجه نقد را خرج کن'],
                        ['key' => 'protect', 'label' => 'ذخیره ۸۰ واحدی را حفظ کن'],
                    ],
                    'correct_option' => 'protect',
                    'explanation' => 'ذخیره نقدی از کسری نقدینگی جلوگیری می‌کند.',
                ],
            ],
            'scenario_version' => 7,
            'ruleset_version' => 4,
            'xp_reward' => 70,
            'is_active' => true,
            'sort_order' => 999,
        ]);

        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'financial');

        $this->assertSame(7, (int) $attempt->scenario_version_snapshot);
        $this->assertSame(4, (int) $attempt->ruleset_version_snapshot);
        $this->assertCount(2, $attempt->scenario_snapshot['steps']);

        try {
            $attempt->forceFill(['scenario_snapshot' => []])->save();
            $this->fail('A started game attempt must retain its original scenario snapshot.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('snapshot is immutable', $exception->getMessage());
        }

        $changedSteps = $scenario->steps;
        $changedSteps[0]['question'] = 'پرسش نسخه جدید سناریو';
        $scenario->forceFill([
            'title' => 'نسخه جدید سناریو',
            'question' => 'پرسش نسخه جدید',
            'steps' => $changedSteps,
            'scenario_version' => 8,
            'ruleset_version' => 5,
        ])->save();

        $presentBeforeAnswer = $games->presentAttempt($attempt->fresh('scenario'));
        $this->assertSame('مدیریت جریان نقدی چندمرحله‌ای', $presentBeforeAnswer['scenario']['title']);
        $this->assertSame('مانده نقد پس از دریافت ۴۰ و پرداخت ۲۰ چقدر است؟', $presentBeforeAnswer['scenario']['question']);
        $this->assertSame(2, $presentBeforeAnswer['stepsCount']);

        $wrong = $games->submit($user, $attempt, '160');
        $this->assertSame('in_progress', $wrong->status);
        $this->assertSame(0, (int) $wrong->current_step_index);
        $this->assertSame(0, (int) $wrong->xp_awarded);
        $this->assertSame(1, count($wrong->step_responses));
        $this->assertFalse((bool) data_get($wrong->step_feedback, 'correct'));

        $duplicateWrong = $games->submit($user, $wrong, '160', 0);
        $this->assertSame($wrong->getKey(), $duplicateWrong->getKey());
        $this->assertSame(0, (int) $duplicateWrong->current_step_index);
        $this->assertCount(1, $duplicateWrong->step_responses);

        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));

        try {
            $games->submit($user, $wrong, 'forged-answer', 0);
            $this->fail('An answer that is not in the snapshotted option set must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(0, (int) $wrong->fresh()->current_step_index);
        }

        $this->assertSame($attempt->getKey(), $games->activeAttempt($user, 'financial')?->getKey());

        $firstStep = $games->submit($user, $wrong, '120', 0);
        $this->assertSame('in_progress', $firstStep->status);

        $duplicateFirstStep = $games->submit($user, $firstStep, '120', 0);
        $this->assertSame($firstStep->getKey(), $duplicateFirstStep->getKey());
        $this->assertSame(1, (int) $duplicateFirstStep->current_step_index);
        $this->assertCount(2, $duplicateFirstStep->step_responses);

        try {
            $games->submit($user, $firstStep, 'protect', 0);
            $this->fail('A stale step request with a different answer must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('answer', $exception->errors());
        }
        $this->assertSame(1, (int) $firstStep->current_step_index);
        $this->assertSame(0, (int) data_get($firstStep->step_feedback, 'stepIndex'));
        $this->assertSame(0, (int) $firstStep->xp_awarded);
        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);

        $secondStep = $games->submit($user, $firstStep, 'protect');
        $this->assertSame('completed', $secondStep->status);
        $this->assertTrue((bool) $secondStep->is_correct);
        $this->assertSame(100, (int) $secondStep->score);
        $this->assertSame(70, (int) $secondStep->xp_awarded);
        $this->assertSame(70, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertSame(7, (int) $secondStep->scenario_version_snapshot);
        $this->assertSame(4, (int) $secondStep->ruleset_version_snapshot);
        $this->assertSame('مدیریت جریان نقدی چندمرحله‌ای', $games->presentAttempt($secondStep)['scenario']['title']);

        $retry = $games->submit($user, $secondStep, '120');
        $this->assertSame($secondStep->getKey(), $retry->getKey());
        $this->assertSame(70, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertSame(150, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
        $this->assertDatabaseCount('user_mission_progress', 1);
    }

    public function test_multi_step_financial_and_inventory_scenarios_are_seeded_with_complete_step_content(): void
    {
        $expected = [
            'cash-reserve-decision-medium' => ['financial', 3, 65],
            'settlement-reconciliation-advanced' => ['financial', 4, 75],
            'confirmed-inbound-reorder-medium' => ['inventory', 4, 65],
            'perishable-excess-stock-advanced' => ['inventory', 3, 75],
        ];

        foreach ($expected as $key => [$game, $stepsCount, $xpReward]) {
            $scenario = LenyaClubGameScenario::query()
                ->where('scenario_key', $key)
                ->firstOrFail();

            $this->assertSame($game, $scenario->game_key);
            $this->assertSame($stepsCount, count($scenario->steps));
            $this->assertSame($xpReward, (int) $scenario->xp_reward);
            $this->assertSame($scenario->steps[0]['question'], $scenario->question);
            $this->assertSame($scenario->steps[0]['correct_option'], $scenario->correct_option);

            foreach ($scenario->steps as $step) {
                $optionKeys = array_column($step['options'], 'key');
                $this->assertContains($step['correct_option'], $optionKeys);
                $this->assertNotEmpty($step['explanation']);
            }
        }
    }

    public function test_disabled_account_cannot_start_or_submit_club_game_attempts(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'inventory');

        $user->forceFill(['disabled_at' => now()])->save();

        $this->expectException(AuthorizationException::class);
        $games->submit($user, $attempt, (string) $attempt->scenario->correct_option);
    }
}
