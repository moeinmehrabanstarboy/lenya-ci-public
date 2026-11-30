<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class SubscriptionExpirationScheduleTest extends TestCase
{
    public function test_subscription_expiration_command_is_scheduled_hourly(): void
    {
        $events = app(Schedule::class)->events();

        $expirationEvents = array_values(array_filter(
            $events,
            static fn ($event): bool => is_string($event->command ?? null)
                && str_contains($event->command, 'subscriptions:expire'),
        ));

        $this->assertCount(1, $expirationEvents);
        $this->assertSame('0 * * * *', $expirationEvents[0]->expression);
    }
}
