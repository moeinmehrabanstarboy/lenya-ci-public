<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $scenarioColumns = [
            'scenario_version' => ! Schema::hasColumn('lenya_club_game_scenarios', 'scenario_version'),
            'ruleset_version' => ! Schema::hasColumn('lenya_club_game_scenarios', 'ruleset_version'),
            'steps' => ! Schema::hasColumn('lenya_club_game_scenarios', 'steps'),
        ];

        if (in_array(true, $scenarioColumns, true)) {
            Schema::table('lenya_club_game_scenarios', function (Blueprint $table) use ($scenarioColumns): void {
                if ($scenarioColumns['scenario_version']) {
                    $table->unsignedInteger('scenario_version')->default(1);
                }
                if ($scenarioColumns['ruleset_version']) {
                    $table->unsignedInteger('ruleset_version')->default(1);
                }
                if ($scenarioColumns['steps']) {
                    $table->json('steps')->nullable();
                }
            });
        }

        $attemptColumns = [
            'scenario_version_snapshot' => ! Schema::hasColumn('lenya_club_game_attempts', 'scenario_version_snapshot'),
            'ruleset_version_snapshot' => ! Schema::hasColumn('lenya_club_game_attempts', 'ruleset_version_snapshot'),
            'scenario_snapshot' => ! Schema::hasColumn('lenya_club_game_attempts', 'scenario_snapshot'),
            'current_step_index' => ! Schema::hasColumn('lenya_club_game_attempts', 'current_step_index'),
            'step_responses' => ! Schema::hasColumn('lenya_club_game_attempts', 'step_responses'),
            'step_feedback' => ! Schema::hasColumn('lenya_club_game_attempts', 'step_feedback'),
        ];

        if (in_array(true, $attemptColumns, true)) {
            Schema::table('lenya_club_game_attempts', function (Blueprint $table) use ($attemptColumns): void {
                if ($attemptColumns['scenario_version_snapshot']) {
                    $table->unsignedInteger('scenario_version_snapshot')->default(1);
                }
                if ($attemptColumns['ruleset_version_snapshot']) {
                    $table->unsignedInteger('ruleset_version_snapshot')->default(1);
                }
                if ($attemptColumns['scenario_snapshot']) {
                    $table->json('scenario_snapshot')->nullable();
                }
                if ($attemptColumns['current_step_index']) {
                    $table->unsignedSmallInteger('current_step_index')->default(0);
                }
                if ($attemptColumns['step_responses']) {
                    $table->json('step_responses')->nullable();
                }
                if ($attemptColumns['step_feedback']) {
                    $table->json('step_feedback')->nullable();
                }
            });
        }

        DB::table('lenya_club_game_attempts')
            ->join('lenya_club_game_scenarios', 'lenya_club_game_scenarios.id', '=', 'lenya_club_game_attempts.scenario_id')
            ->select([
                'lenya_club_game_attempts.id as attempt_id',
                'lenya_club_game_attempts.status as attempt_status',
                'lenya_club_game_attempts.answer_code as attempt_answer_code',
                'lenya_club_game_attempts.is_correct as attempt_is_correct',
                'lenya_club_game_attempts.completed_at as attempt_completed_at',
                'lenya_club_game_attempts.created_at as attempt_created_at',
                'lenya_club_game_scenarios.game_key',
                'lenya_club_game_scenarios.scenario_key',
                'lenya_club_game_scenarios.title',
                'lenya_club_game_scenarios.description',
                'lenya_club_game_scenarios.difficulty',
                'lenya_club_game_scenarios.scenario_data',
                'lenya_club_game_scenarios.question',
                'lenya_club_game_scenarios.options',
                'lenya_club_game_scenarios.correct_option',
                'lenya_club_game_scenarios.explanation',
                'lenya_club_game_scenarios.xp_reward',
                'lenya_club_game_scenarios.scenario_version',
                'lenya_club_game_scenarios.ruleset_version',
                'lenya_club_game_scenarios.steps',
            ])
            ->orderBy('lenya_club_game_attempts.id')
            ->chunk(200, function ($attempts): void {
                foreach ($attempts as $attempt) {
                    $scenarioData = is_array($attempt->scenario_data)
                        ? $attempt->scenario_data
                        : json_decode((string) $attempt->scenario_data, true, 32, JSON_THROW_ON_ERROR);
                    $options = is_array($attempt->options)
                        ? $attempt->options
                        : json_decode((string) $attempt->options, true, 16, JSON_THROW_ON_ERROR);
                    $configuredSteps = $attempt->steps === null
                        ? null
                        : (is_array($attempt->steps)
                            ? $attempt->steps
                            : json_decode((string) $attempt->steps, true, 32, JSON_THROW_ON_ERROR));

                    $legacyStep = [[
                        'key' => 'step-1',
                        'title' => (string) $attempt->title,
                        'question' => (string) $attempt->question,
                        'scenarioData' => $scenarioData,
                        'options' => $options,
                        'correctOption' => (string) $attempt->correct_option,
                        'explanation' => (string) $attempt->explanation,
                    ]];

                    $snapshot = [
                        'scenarioKey' => (string) $attempt->scenario_key,
                        'gameKey' => (string) $attempt->game_key,
                        'title' => (string) $attempt->title,
                        'description' => (string) $attempt->description,
                        'difficulty' => (string) $attempt->difficulty,
                        'scenarioVersion' => max(1, (int) $attempt->scenario_version),
                        'rulesetVersion' => max(1, (int) $attempt->ruleset_version),
                        'xpReward' => (int) $attempt->xp_reward,
                        'steps' => $configuredSteps ?: $legacyStep,
                    ];

                    $wasSuccessfullyCompleted = $attempt->attempt_status === 'completed'
                        && (bool) $attempt->attempt_is_correct === true;
                    $legacyResponses = $wasSuccessfullyCompleted ? [[
                        'step_index' => 0,
                        'step_key' => 'step-1',
                        'answer_code' => (string) $attempt->attempt_answer_code,
                        'is_correct' => true,
                        'attempt_number' => 1,
                        'answered_at' => (string) ($attempt->attempt_completed_at ?: $attempt->attempt_created_at),
                    ]] : [];

                    DB::table('lenya_club_game_attempts')
                        ->where('id', $attempt->attempt_id)
                        ->update([
                            'scenario_version_snapshot' => $snapshot['scenarioVersion'],
                            'ruleset_version_snapshot' => $snapshot['rulesetVersion'],
                            'scenario_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            'current_step_index' => $wasSuccessfullyCompleted ? 1 : 0,
                            'step_responses' => json_encode($legacyResponses, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                }
            });

    }

    public function down(): void
    {
        if (DB::table('lenya_club_game_attempts')->exists()) {
            throw new RuntimeException('Cannot roll back game version snapshots while persisted game attempts depend on them.');
        }

        if (DB::table('lenya_club_game_scenarios')->whereNotNull('steps')->exists()) {
            throw new RuntimeException('Cannot roll back the multi-step game format while scenarios contain steps.');
        }

        Schema::table('lenya_club_game_attempts', function (Blueprint $table): void {
            $table->dropColumn([
                'scenario_version_snapshot',
                'ruleset_version_snapshot',
                'scenario_snapshot',
                'current_step_index',
                'step_responses',
                'step_feedback',
            ]);
        });

        Schema::table('lenya_club_game_scenarios', function (Blueprint $table): void {
            $table->dropColumn(['scenario_version', 'ruleset_version', 'steps']);
        });
    }
};
