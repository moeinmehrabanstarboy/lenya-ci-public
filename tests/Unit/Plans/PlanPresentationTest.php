<?php

namespace Tests\\Unit\\Plans;

use App\\Models\\Plan;
use App\\Support\\Plans\\PlanPresentation;
use PHPUnit\\Framework\\TestCase;

class PlanPresentationTest extends TestCase
{
    public function test_known_corrupted_plan_copy_uses_the_canonical_catalog(): void
    {
        $plan = new Plan([
            'code' => 'business',
            'name' => '????????',
            'tagline' => '???????? ????????',
            'description' => '???????? ????????????',
        ]);

        self::assertSame([
            'name' => 'کسب‌وکار',
            'tagline' => 'امور شخصی و یک کسب‌وکار، کنار هم',
            'description' => 'برای کسانی که علاوه بر امور شخصی، یک کسب‌وکار را هم مدیریت می‌کنند.',
        ], PlanPresentation::resolve($plan));
    }

    public function test_valid_database_copy_is_preserved_instead_of_replaced_by_defaults(): void
    {
        $plan = new Plan([
            'code' => 'business',
            'name' => 'نام سفارشی کسب‌وکار',
            'tagline' => 'توضیح کوتاه سفارشی',
            'description' => 'توضیحات سفارشی پلن',
        ]);

        self::assertSame([
            'name' => 'نام سفارشی کسب‌وکار',
            'tagline' => 'توضیح کوتاه سفارشی',
            'description' => 'توضیحات سفارشی پلن',
        ], PlanPresentation::resolve($plan));
    }

    public function test_unknown_plan_code_does_not_invent_translated_metadata(): void
    {
        $plan = new Plan([
            'code' => 'custom-plan',
            'name' => '????????',
            'tagline' => '????????',
            'description' => null,
        ]);

        self::assertSame([
            'name' => '????????',
            'tagline' => '????????',
            'description' => null,
        ], PlanPresentation::resolve($plan));
    }
}
