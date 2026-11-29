<?php

use App\Enums\ErrorSeverityEnum;
use App\Events\AlertOpenedEvent;
use App\Events\AlertResolvedEvent;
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

    Event::assertListening(AlertOpenedEvent::class, [LogAlertChanges::class, 'handleOpened']);
    Event::assertListening(AlertResolvedEvent::class, [LogAlertChanges::class, 'handleResolved']);
});

test('an opened alert is logged at its severity', function () {
    $alert = Alert::factory()->create(['severity' => ErrorSeverityEnum::Critical]);

    (new LogAlertChanges)->handleOpened(new AlertOpenedEvent($alert));

    $this->logger->shouldHaveReceived('log')
        ->with('critical', 'Alert opened.', Mockery::on(fn (array $context) => $context['alert_id'] === $alert->id))
        ->once();
});

test('a resolved alert is logged as info', function () {
    $alert = Alert::factory()->create();

    (new LogAlertChanges)->handleResolved(new AlertResolvedEvent($alert));

    $this->logger->shouldHaveReceived('info')
        ->with('Alert resolved.', Mockery::on(fn (array $context) => $context['alert_id'] === $alert->id))
        ->once();
});
