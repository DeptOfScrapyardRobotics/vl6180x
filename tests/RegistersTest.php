<?php

use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XGPIO1Mode;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XInterruptConfig;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XInterruptStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XLightStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XRangeStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XFault;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptMode;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XLightGain;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XException;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XSettings;

it('gives each register byte back', function (string $breakout, array $bytes): void {
    foreach ($bytes as $byte) {
        expect($breakout::fromByte($byte)->toByte())->toBe($byte);
    }
})->with([
    'SYSTEM__MODE_GPIO1' => [VL6180XGPIO1Mode::class, [0x00, 0x10, 0x20, 0x30]],
    'SYSTEM__INTERRUPT_CONFIG_GPIO' => [VL6180XInterruptConfig::class, [0x00, 0x24, 0x1C, 0x23]],
    'RESULT__INTERRUPT_STATUS_GPIO' => [VL6180XInterruptStatus::class, [0x00, 0x24, 0x04, 0x58, 0x80]],
    'RESULT__RANGE_STATUS' => [VL6180XRangeStatus::class, [0x01, 0x00, 0xD1]],
    'RESULT__ALS_STATUS' => [VL6180XLightStatus::class, [0x01, 0x00, 0x11, 0x20]],
]);

it('names what is raised', function (): void {
    $status = VL6180XInterruptStatus::fromByte(0x5C);

    expect($status->range)->toBe(VL6180XInterruptMode::NEW_SAMPLE_READY)
        ->and($status->light)->toBe(VL6180XInterruptMode::OUT_OF_WINDOW)
        ->and($status->fault)->toBe(VL6180XFault::LASER_SAFETY)
        ->and($status->raised())->toBe(VL6180XInterruptFunction::cases())
        ->and(VL6180XInterruptStatus::none()->raised())->toBe([]);
});

it('works lux out with the gain ST measured', function (): void {
    expect((new VL6180XSettings(integration_ms: 50, gain: VL6180XLightGain::X1))->luxPerCount())->toEqualWithDelta(0.6337, 0.0001)
        ->and((new VL6180XSettings(integration_ms: 50, gain: VL6180XLightGain::X20))->luxPerCount())->toEqualWithDelta(0.032, 0.0001)
        ->and((new VL6180XSettings(integration_ms: 50, gain: VL6180XLightGain::X20, lux_per_count: 0.64))->luxPerCount())->toEqualWithDelta(0.064, 0.0001);
});

it('holds the period to what the datasheet says the measurements need', function (): void {
    expect((new VL6180XSettings(period_ms: 101))->period_ms)->toBe(110)
        ->and((new VL6180XSettings(light: false, period_ms: 40))->period_ms)->toBe(40)
        ->and(fn () => new VL6180XSettings(period_ms: 90))->toThrow(VL6180XException::class, 'period_ms of 100 or more')
        ->and(fn () => new VL6180XSettings(light: false, period_ms: 30))->toThrow(VL6180XException::class, 'period_ms of 40 or more');
});

it('refuses what the chip does not have', function (array $settings): void {
    expect(fn () => new VL6180XSettings(...$settings))->toThrow(VL6180XException::class);
})->with([
    'nothing to measure' => [['range' => false, 'light' => false]],
    'period' => [['period_ms' => 2_560]],
    'convergence' => [['convergence_ms' => 64, 'period_ms' => 500]],
    'averaging' => [['averaging' => 256]],
    'averaging longer than convergence' => [['convergence_ms' => 4]],
    'recalibration' => [['vhv_repeat_rate' => 256]],
    'integration' => [['integration_ms' => 465, 'period_ms' => 2_000]],
    'glass' => [['lux_per_count' => 0]],
    'no number' => [['lux_per_count' => NAN]],
]);
