<?php

use App\Enums\ErrorSeverityEnum;
use App\Events\AlertOpened;
use App\Events\AlertResolved;
use App\Listeners\LogAlertChanges;
use App\Models\Alert;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

beforeEach(function () {
    $this->logger = Mockery::spy(LoggerInterface::class);
    Log::shouldReceive('channel')->with('alerts')->andReturn($this->logger);
});

test('listens to both alert events', function () {
    Event::fake();

    Event::assertListening(AlertOpened::class, [LogAlertChanges::class, 'handleOpened']);
    Event::assertListening(AlertResolved::class, [LogAlertChanges::class, 'handleResolved']);
});

test('an opened alert is logged at its severity', function () {
    $alert = Alert::factory()->create(['severity' => ErrorSeverityEnum::Critical]);

    (new LogAlertChanges)->handleOpened(new AlertOpened($alert));

    $this->logger->shouldHaveReceived('log')
        ->with('critical', 'Alert opened.', Mockery::on(fn (array $context) => $context['alert_id'] === $alert->id))
        ->once();
});

test('a resolved alert is logged as info', function () {
    $alert = Alert::factory()->create();

    (new LogAlertChanges)->handleResolved(new AlertResolved($alert));

    $this->logger->shouldHaveReceived('info')
        ->with('Alert resolved.', Mockery::on(fn (array $context) => $context['alert_id'] === $alert->id))
        ->once();
});
