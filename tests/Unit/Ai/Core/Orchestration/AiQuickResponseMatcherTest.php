<?php

namespace Tests\\Unit\\Ai\\Core\\Orchestration;

use App\\Ai\\Core\\Orchestration\\AiQuickResponseMatcher;
use Tests\\TestCase;

class AiQuickResponseMatcherTest extends TestCase
{
    public function test_exact_low_risk_conversational_inputs_receive_prepared_answers(): void
    {
        $matcher = new AiQuickResponseMatcher;

        $cases = [
            'سلام' => 'greeting',
            'درود بر شما!' => 'greeting',
            'HELLO' => 'greeting',
            'صبح بخیر' => 'time_greeting',
            'شب بخیر.' => 'time_greeting',
            'ممنونم' => 'thanks',
            'Thank you!' => 'thanks',
            'خداحافظ' => 'farewell',
            'فعلا' => 'farewell',
            'حالت چطوره؟' => 'wellbeing',
            'اسم شما چیه؟' => 'identity',
        ];

        foreach ($cases as $input => $expectedIntent) {
            $result = $matcher->match($input);

            $this->assertIsArray($result, $input);
            $this->assertSame($expectedIntent, $result['intent'], $input);
            $this->assertNotSame('', $result['text'], $input);
        }
    }

    public function test_operational_questions_and_approval_like_short_replies_never_match(): void
    {
        $matcher = new AiQuickResponseMatcher;

        foreach ([
            'سلام، گزارش موجودی انبار رو چک کن',
            'گزارش موجودی انبار رو چک کن',
            'چه کارهایی می‌توانی انجام بدهی؟',
            'بله',
            'باشه',
            'اوکی',
            'انجام بده',
            'ممنون، فاکتور را هم بررسی کن',
            'سلام و لطفاً گزارش فروش را آماده کن',
            str_repeat('سلام ', 30),
        ] as $input) {
            $this->assertNull($matcher->match($input), $input);
        }
    }
}
