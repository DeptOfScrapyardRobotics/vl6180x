<?php

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XFault;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeInterruptPin;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XInterruptEvent;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XSettings;

/** The names of a list of events or mail. */
function named(array $events): array
{
    return array_map(fn (VL6180XInterruptEvent $event): string => $event->name(), $events);
}

it('delivers each result of a round once, with its own half of the reading', function (): void {
    [$tof, $chip] = running();
    $seen = [];
    $tof->interrupts()->on(VL6180XInterruptFunction::RANGE, function (VL6180XInterruptEvent $event) use (&$seen): void {
        $seen[] = $event;
    });
    $chip->land();

    [$range, $light] = $tof->interrupts()->poll();

    expect($seen)->toBe([$range])
        ->and($range->name())->toBe('vl6180x.range')
        ->and($range->reading->range->millimetres)->toBe(30)
        ->and($range->reading->light)->toBeNull()
        ->and($light->name())->toBe('vl6180x.light')
        ->and($light->reading->light->counts)->toBe(200)
        ->and($light->reading->range)->toBeNull()
        ->and(array_slice($chip->transactions, -2))->toBe([['r 04D 22'], ['w 015 03']])
        ->and($tof->interrupts()->poll())->toBe([]);
});

it('reads nothing from the bus while a wired pin is high, or while the chip is stopped', function (?FakeInterruptPin $pin, bool $running): void {
    [$tof, $chip] = running($pin);
    $running || $tof->stop();
    $before = count($chip->transactions);

    expect($tof->interrupts()->poll())->toBe([])
        ->and(count($chip->transactions))->toBe($before);
})->with([
    'wired and quiet' => [fn () => new FakeInterruptPin(20), true],
    'unwired and stopped' => [fn () => null, false],
]);

it('serves the pin when it falls, and when it sits low with no edge to show for it', function (bool $edge): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20));
    $chip->land();
    $edge || $pin->pollEdges(true, true);

    expect(named($tof->interrupts()->poll()))->toBe(['vl6180x.range', 'vl6180x.light'])
        ->and($pin->level)->toBeTrue();
})->with(['fell' => true, 'sits low' => false]);

it('delivers only results outside a window', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20), new VL6180XSettings(light: false, period_ms: 50));
    $tof->watchRange(0, 100);
    $chip->land();

    expect($pin->level)->toBeTrue()
        ->and($tof->interrupts()->poll())->toBe([]);

    $chip->range = [255, 13];
    $chip->land();
    [$event] = $tof->interrupts()->poll();

    expect($event->reading->range->millimetres)->toBeNull()
        ->and($pin->level)->toBeTrue();
});

it('clears a flag of a mode no longer in force without delivering it', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20), new VL6180XSettings(light: false, period_ms: 50));
    $tof->watchRange(0, 100);
    $chip->registers[0x014] = 0x04;     // the measurement under way still runs by the config before
    $chip->land();

    expect($pin->level)->toBeFalse()
        ->and($tof->interrupts()->poll())->toBe([])
        ->and($pin->level)->toBeTrue();
});

it('clears before the handlers run, so a handler can move the window it fired for', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20), new VL6180XSettings(light: false, period_ms: 50));
    $tof->watchRange(60, 255);
    $tof->interrupts()->on(VL6180XInterruptFunction::RANGE, fn () => $tof->watchRange(0, 80));
    $chip->land();

    expect(named($tof->interrupts()->poll()))->toBe(['vl6180x.range']);

    $chip->land();

    expect($pin->level)->toBeTrue();

    $chip->range = [120, 0];
    $chip->land();

    expect($pin->level)->toBeFalse();
});

it('reads again for one that fires after the read, which its clear leaves holding the pin low', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20), new VL6180XSettings(light: false, period_ms: 50));
    $again = true;
    $tof->interrupts()->on(VL6180XInterruptFunction::RANGE, function () use ($chip, &$again): void {
        if ($again) {
            $again = false;
            $chip->range = [70, 0];
            $chip->land();
        }
    });
    $chip->land();

    $events = $tof->interrupts()->poll();

    expect(array_map(fn (VL6180XInterruptEvent $event): ?int => $event->reading->range->millimetres, $events))->toBe([30, 70])
        ->and($pin->level)->toBeTrue();
});

it('ends its check when a handler stops the chip', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20));
    $tof->interrupts()->on(VL6180XInterruptFunction::RANGE, fn () => $tof->stop());
    $chip->land();

    expect(named($tof->interrupts()->poll()))->toBe(['vl6180x.range', 'vl6180x.light'])
        ->and($pin->level)->toBeTrue()
        ->and($tof->running())->toBeFalse();
});

it('delivers a fault inside the chip', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20));
    $chip->fail(1);

    [$event] = $tof->interrupts()->poll();

    expect($event->name())->toBe('vl6180x.fault')
        ->and($event->reading->interrupts->fault)->toBe(VL6180XFault::LASER_SAFETY)
        ->and($pin->level)->toBeTrue();
});

it('waits for the next result, and gives up when none comes', function (?FakeInterruptPin $pin): void {
    [$tof, $chip] = running($pin);

    expect($tof->interrupts()->wait(5))->toBe([]);

    $chip->land();

    expect($tof->interrupts()->wait(5_000))->toHaveCount(2);
})->with([
    'in the pin\'s listen()' => fn () => new FakeInterruptPin(20),
    'polling an unwired pin' => fn () => null,
]);

it('mails what a wired pin wakes the loop for, with no timer', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$tof, $chip] = running(new FakeInterruptPin(20));
    $tof->interrupts('door')->attach($loop);
    $loop->at(0.02, fn () => $chip->land());

    $loop->run();

    expect(named($mail))->toBe(['door.range', 'door.light'])
        ->and(samplerDue($loop))->toBeFalse();
});

it('samples a pin that cannot wake the loop, and an unwired one, on a timer', function (?FakeInterruptPin $pin): void {
    $mail = [];
    $loop = testLoop($mail);
    [$tof, $chip] = running($pin);
    $tof->interrupts()->attach($loop, 0.005);
    $loop->at(0.02, fn () => $chip->land());

    $loop->run();

    expect(named($mail))->toBe(['vl6180x.range', 'vl6180x.light'])
        ->and(samplerDue($loop))->toBeTrue();

    $tof->close();

    expect(samplerDue($loop))->toBeFalse()
        ->and($loop->registry->wakeables())->not->toHaveKey('vl6180x');
})->with([
    'sampled, as on an FT232H' => fn () => new FakeInterruptPin(4, wakes_the_loop: false),
    'unwired' => fn () => null,
]);

it('keeps the timer only while the chip runs', function (): void {
    $mail = [];
    $loop = testLoop($mail);
    [$tof] = sensor();
    $tof->interrupts()->attach($loop);

    expect(samplerDue($loop))->toBeFalse();

    $tof->start();

    expect(samplerDue($loop))->toBeTrue();

    $tof->stop();

    expect(samplerDue($loop))->toBeFalse();
});

it('drops a handler, and carries an event across as data', function (): void {
    [$tof, $chip] = running();
    $count = 0;
    $handler = function () use (&$count): void {
        $count++;
    };
    $tof->interrupts()->on(VL6180XInterruptFunction::LIGHT, $handler)->off(VL6180XInterruptFunction::LIGHT, $handler);
    $chip->land();

    $events = $tof->interrupts()->poll();

    expect($count)->toBe(0);

    foreach ($events as $event) {
        expect(VL6180XInterruptEvent::fromData(json_decode(json_encode($event->toData()), true)))->toEqual($event)
            ->and($event->uuid())->toStartWith($event->name().'.');
    }
});
