<?php

use DeptOfScrapyardRobotics\Sensors\VL6180X\Providers\VL6180XServiceProvider;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XException;
use GeneralPurposeIO\Contracts\Digital\LineBias;

/** The provider's config with the app's i2c entry over it, and the provider booted onto the bench's catalog. */
function conjureBench(array $i2c = []): array
{
    $bench = fakeBench(['circuits' => ['vl6180x' => ['configs' => ['i2c' => ['driver' => 'fake', 'device' => 1, ...$i2c]]]]]);
    $provider = new VL6180XServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

it('conjures a booted sensor from config, connecting the bus and no pin', function (): void {
    $bench = conjureBench();

    $tof = $bench['app']->make('circuit')->conjure('vl6180x');

    expect($tof)->toBeInstanceOf(VL6180X::class)
        ->and($tof->hasBooted())->toBeTrue()
        ->and($bench['i2c']->opened)->toBe([1])
        ->and($tof->settings()->light)->toBeFalse()
        ->and($tof->transport()->interruptPin())->toBeNull()
        ->and($tof->transport()->shutdownPin())->toBeNull()
        ->and($bench['digital']->opened)->toBe([]);
});

it('takes GPIO1 with a pull-up and XSHUT as an output when they are enabled, from one device', function (): void {
    $bench = conjureBench([
        'gpio1' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpiochip0', 'pin' => 20],
        'xshut' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpiochip0', 'pin' => 21],
        'light' => true,
    ]);

    $tof = $bench['app']->make('circuit')->conjure('vl6180x');
    $pin = $bench['digital']->inputs['gpiochip0:20'];
    $chip = $bench['i2c']->slaves['1:41'];
    $chip->attach($pin);
    $tof->start();
    $chip->land();

    expect($bench['digital']->opened)->toBe(['gpiochip0'])
        ->and($bench['digital']->biases['gpiochip0:20'])->toBe(LineBias::PULL_UP)
        ->and($bench['digital']->outputs['gpiochip0:21']->state)->toBeTrue()
        ->and($tof->interrupts()->poll())->toHaveCount(2);

    $tof->close();

    expect($pin->closed())->toBeTrue()
        ->and($bench['digital']->outputs['gpiochip0:21']->closed())->toBeTrue();
});

it('takes the settings the config names', function (): void {
    $bench = conjureBench([
        'range' => false, 'light' => true, 'period_ms' => 250, 'convergence_ms' => 45, 'averaging' => 100, 'vhv_repeat_rate' => 10,
        'gain' => 2.5, 'integration_ms' => 200, 'lux_per_count' => 0.5,
    ]);

    $tof = $bench['app']->make('circuit')->conjure('vl6180x');
    $registers = $bench['i2c']->slaves['1:41']->registers;

    expect([$registers[0x01B], $registers[0x01C], $registers[0x10A], $registers[0x031], $registers[0x03E], $registers[0x03F], $registers[0x041]])
        ->toBe([24, 45, 100, 10, 24, 0x43, 199])
        ->and($tof->settings()->range)->toBeFalse()
        ->and($tof->settings()->light)->toBeTrue()
        ->and($tof->settings()->lux_per_count)->toBe(0.5);
});

it('refuses settings the chip lacks before it touches the bus', function (array $i2c): void {
    $bench = conjureBench($i2c);

    expect(fn () => $bench['app']->make('circuit')->conjure('vl6180x'))->toThrow(VL6180XException::class)
        ->and($bench['i2c']->opened)->toBe([]);
})->with([
    'gain' => [['gain' => 3]],
    'a period too short for its measurements' => [['light' => true, 'integration_ms' => 100]],
]);

it('shares a bus the app already connected, and leaves the sensor unbooted when the config says so', function (): void {
    $bench = conjureBench(['boot_now' => false]);
    $bench['app']->make('gpio.i2c')->driver('fake')->connectTo(1)->register();

    $tof = $bench['app']->make('circuit')->conjure('vl6180x');

    expect($bench['i2c']->opened)->toBe([1])
        ->and($tof->hasBooted())->toBeFalse()
        ->and($bench['i2c']->slaves['1:41']->transactions)->toBe([]);
});
