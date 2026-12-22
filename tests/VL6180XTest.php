<?php

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XLightGain;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XRangeError;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeInterruptPin;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeOutputPin;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeVL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XException;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XSettings;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XTransport;

it('boots a chip fresh out of reset with ST\'s private registers, then the settings', function (): void {
    [$tof, $chip] = sensor();

    expect($tof->hasBooted())->toBeTrue()
        ->and($chip->transactions)->toBe([
            ['r 000 1'],
            ['r 016 1'],
            [
                'w 207 01', 'w 208 01', 'w 096 00', 'w 097 FD', 'w 0E3 00', 'w 0E4 04', 'w 0E5 02', 'w 0E6 01', 'w 0E7 03', 'w 0F5 02',
                'w 0D9 05', 'w 0DB CE', 'w 0DC 03', 'w 0DD F8', 'w 09F 00', 'w 0A3 3C', 'w 0B7 00', 'w 0BB 3C', 'w 0B2 09', 'w 0CA 09',
                'w 198 01', 'w 1B0 17', 'w 1AD 00', 'w 0FF 05', 'w 100 05', 'w 199 05', 'w 1A6 1B', 'w 1AC 3E', 'w 1A7 1F', 'w 030 00',
                'w 016 00',
            ],
            ['w 011 10', 'w 10A 30', 'w 01B 091E', 'w 031 FF', 'w 02E 01', 'w 03E 09460031', 'w 019 FF00', 'w 03A FFFF0000'],
        ]);
});

it('leaves the private registers of a chip not reset since, and stops what it was left doing', function (): void {
    [, $chip] = running();
    $chip->transactions = [];

    $tof = new VL6180X(new VL6180XTransport($chip), boot_now: true);

    expect(array_slice($chip->transactions, 0, 5))->toBe([['r 000 1'], ['r 016 1'], ['r 04D 2'], ['w 038 01'], ['r 04D 2']])
        ->and($chip->registers[0x04E] & 0x01)->toBe(0x01)
        ->and($chip->registers[0x2A3])->toBe(0)
        ->and($tof->measure()->range->millimetres)->toBe(30);
});

it('resets the chip through XSHUT when it is wired', function (): void {
    $chip = new FakeVL6180X;
    $chip->registers[0x016] = 0;
    $chip->registers[0x01C] = 0x3F;
    $xshut = new FakeOutputPin(21);
    $xshut->wired = fn (bool $level) => $level ? $chip->reset() : null;

    new VL6180X(new VL6180XTransport($chip, xshut: $xshut), boot_now: true);

    expect($xshut->state)->toBeTrue()
        ->and($chip->registers[0x207])->toBe(0x01)
        ->and($chip->registers[0x01C])->toBe(0x1E);
});

it('refuses another chip, an absent one, and measuring before boot', function (): void {
    $other = new FakeVL6180X;
    $other->registers[0] = 0xEE;
    $absent = new FakeVL6180X;
    $absent->present = false;

    expect(fn () => new VL6180X(new VL6180XTransport($other), boot_now: true))->toThrow(VL6180XException::class, 'says it is 0xEE')
        ->and($other->registers[0x207])->toBe(0)
        ->and(fn () => new VL6180X(new VL6180XTransport($absent), boot_now: true))->toThrow(VL6180XException::class, 'read of MODEL_ID')
        ->and(fn () => (new VL6180X(new VL6180XTransport(new FakeVL6180X)))->measure())->toThrow(VL6180XException::class, 'not been booted')
        ->and(fn () => (new VL6180X(new VL6180XTransport(new FakeVL6180X)))->start())->toThrow(VL6180XException::class, 'not been booted');
});

it('measures light then range, each as a single shot', function (): void {
    [$tof, $chip] = sensor();
    $chip->transactions = [];

    $reading = $tof->measure();

    expect($reading->range->millimetres)->toBe(30)
        ->and($reading->range->error)->toBe(VL6180XRangeError::NONE)
        ->and($reading->light->counts)->toBe(200)
        ->and($reading->light->lux)->toEqualWithDelta(200 * 0.32 / 1.01 * 2, 0.001)
        ->and($chip->transactions)->toBe([
            ['w 014 24', 'w 015 07', 'w 038 01'], ['r 04D 22'], ['r 04D 22'], ['w 015 07'],
            ['w 014 24', 'w 015 07', 'w 018 01'], ['r 04D 22'], ['r 04D 22'], ['w 015 07'],
        ]);
});

it('measures only what is enabled', function (): void {
    [$tof, $chip] = sensor(new VL6180XSettings(light: false));
    $range = $tof->measure();
    $tof->configure(new VL6180XSettings(range: false));
    $light = $tof->measure();

    expect($range->light)->toBeNull()
        ->and($range->range->millimetres)->toBe(30)
        ->and($light->range)->toBeNull()
        ->and($light->light->counts)->toBe(200);
});

it('gives no distance when the chip found none, and says when light is past its ceiling', function (): void {
    [$tof, $chip] = sensor();
    $chip->range = [255, 13];
    $chip->light = [0xFFFF, 1];

    $reading = $tof->measure();

    expect($reading->range->millimetres)->toBeNull()
        ->and($reading->range->error)->toBe(VL6180XRangeError::RAW_RANGING_ALGO_OVERFLOW)
        ->and($reading->light->saturated)->toBeTrue();
});

it('gives up on a chip that finishes nothing', function (): void {
    [$tof, $chip] = sensor(new VL6180XSettings(light: false));
    $chip->measures = false;

    expect(fn () => $tof->measure())->toThrow(VL6180XException::class, 'finished no range measurement');
});

it('runs both in interleaved mode from the light side, and one alone from its own', function (VL6180XSettings $settings, array $started, array $stopped): void {
    [$tof, $chip] = sensor($settings);

    $tof->start();
    $tof->start();

    expect(array_slice($chip->transactions, -2))->toBe([$started, ['r 04D 2']])
        ->and($tof->running())->toBeTrue();

    $tof->stop();
    $writes = array_slice($chip->transactions, -3);

    expect($writes)->toBe([$stopped, ['r 04D 2'], ['w 2A3 00', 'w 015 07']])
        ->and($tof->running())->toBeFalse()
        ->and($tof->watched())->toBe([]);

    $before = count($chip->transactions);
    $tof->stop();

    expect(count($chip->transactions))->toBe($before);
})->with([
    'both' => [fn () => new VL6180XSettings, ['w 2A3 01', 'w 014 24', 'w 015 07', 'w 038 03'], ['w 038 01']],
    'range' => [fn () => new VL6180XSettings(light: false), ['w 2A3 00', 'w 014 04', 'w 015 07', 'w 018 03'], ['w 018 01']],
    'light' => [fn () => new VL6180XSettings(range: false), ['w 2A3 00', 'w 014 20', 'w 015 07', 'w 038 03'], ['w 038 01']],
]);

it('measures while running, and runs on after with its windows', function (): void {
    [$tof, $chip] = running();
    $tof->watchRange(0, 100);

    expect($tof->measure()->range->millimetres)->toBe(30)
        ->and($tof->running())->toBeTrue()
        ->and(array_slice($chip->transactions, -2))->toBe([['w 2A3 01', 'w 014 23', 'w 015 07', 'w 038 03'], ['r 04D 2']]);
});

it('writes a window between two measurements, range in millimetres and light in counts', function (): void {
    [$tof, $chip] = running();

    $tof->watchRange(50, 120);

    expect($chip->last())->toBe(['w 017 01', 'w 019 7832', 'w 03A FFFF0000', 'w 014 23', 'w 017 00', 'w 015 01']);

    $tof->watchLight(32, 640);
    $per_count = $tof->settings()->luxPerCount();

    expect($chip->word(0x03C))->toBe((int) round(32 / $per_count))
        ->and($chip->word(0x03A))->toBe((int) round(640 / $per_count))
        ->and($chip->registers[0x014])->toBe(0x1B);

    $tof->unwatch(VL6180XInterruptFunction::RANGE);

    expect($chip->registers[0x014])->toBe(0x1C)
        ->and($tof->rangeWindow())->toBeNull()
        ->and($tof->lightWindow())->toBe([32.0, 640.0]);
});

it('keeps the light window in lux through a change of gain, and drops the window of what is turned off', function (): void {
    [$tof, $chip] = running();
    $tof->watchLight(10, 100);
    $tof->watchRange(0, 100);

    $tof->configure($faster = new VL6180XSettings(range: false, gain: VL6180XLightGain::X10, integration_ms: 80));

    expect($chip->word(0x03A))->toBe((int) round(100 / $faster->luxPerCount()))
        ->and($tof->lightWindow())->toBe([10.0, 100.0])
        ->and($tof->rangeWindow())->toBeNull()
        ->and($tof->running())->toBeTrue()
        ->and($chip->registers[0x014])->toBe(0x18);
});

it('refuses windows that are not windows, or on what is not measured', function (string $what, array $window): void {
    [$tof, $chip] = sensor(new VL6180XSettings(light: false));
    $before = count($chip->transactions);

    expect(fn () => $tof->$what(...$window))->toThrow(VL6180XException::class)
        ->and(count($chip->transactions))->toBe($before);
})->with([
    'upside down' => ['watchRange', [100, 50]],
    'past 255 mm' => ['watchRange', [0, 256]],
    'light turned off' => ['watchLight', [0, 100]],
]);

it('changes what boot writes when configured before it', function (): void {
    $chip = new FakeVL6180X;
    $tof = new VL6180X(new VL6180XTransport($chip));
    $tof->configure(new VL6180XSettings(convergence_ms: 20));

    expect($chip->transactions)->toBe([]);

    $tof->boot();

    expect($chip->registers[0x01C])->toBe(20);
});

it('stops the chip and releases its pins on close', function (): void {
    [$tof, $chip] = running($pin = new FakeInterruptPin(20));

    $tof->close();

    expect($chip->registers[0x04E] & 0x01)->toBe(0x01)
        ->and($pin->closed())->toBeTrue();
});
