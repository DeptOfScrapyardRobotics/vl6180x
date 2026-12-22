<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Concerns;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XI2CAddress;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XLightGain;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XException;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XSettings;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XTransport;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\Digital\LineBias;
use Voyager\Vessel\ControlPanel;

/**
 * The i2c() factory the circuit catalog calls. Its parameters are the keys of a config/circuits/vl6180x.php entry, so
 * app('circuit')->conjure('vl6180x') builds a wired, booted sensor from the app's config alone. A bus or pin device
 * that is not connected yet is connected here; one the app already connected is shared as it is. The bus is connected
 * before GPIO1 and XSHUT, so pins on an FT232H ride its context.
 */
trait ConjuresVL6180X
{
    /**
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $gpio1
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $xshut
     * @param  int  $period_ms  10 to 2550
     * @param  int  $convergence_ms  1 to 63
     * @param  int  $averaging  0 to 255
     * @param  int  $vhv_repeat_rate  0 to 255
     * @param  float  $gain  1, 1.25, 1.67, 2.5, 5, 10, 20 or 40
     * @param  int  $integration_ms  1 to 464
     */
    public static function i2c(
        string $driver,
        string|int $device,
        int $slave = VL6180XI2CAddress::DEFAULT->value,
        array $gpio1 = [],
        array $xshut = [],
        bool $range = true,
        bool $light = false,
        int $period_ms = 100,
        int $convergence_ms = 30,
        int $averaging = 48,
        int $vhv_repeat_rate = 255,
        float $gain = 1,
        int $integration_ms = 50,
        float $lux_per_count = 0.32,
        bool $boot_now = true,
    ): static {
        $settings = new VL6180XSettings(
            $range,
            $light,
            $period_ms,
            $convergence_ms,
            $averaging,
            $vhv_repeat_rate,
            VL6180XLightGain::fromMultiplier($gain),
            $integration_ms,
            $lux_per_count,
        );

        $bus = ControlPanel::getInstance()->make('gpio.i2c')->driver($driver);
        $i2c = $bus->device($device, $slave) ?? $bus->connectTo($device)->register()->device($device, $slave);

        if (is_null($i2c)) {
            throw VL6180XException::notConnected('I2C', $driver, $device);
        }

        return new static(new VL6180XTransport($i2c, static::inputLine($gpio1), static::outputLine($xshut)), $settings, $boot_now);
    }

    /**
     * GPIO1, or null when its config is not enabled. The input asks for a pull-up, so the line rests high while the
     * chip lets it go; a driver that sets no bias leaves that to the breakout's own resistor.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $line
     */
    protected static function inputLine(array $line): ?DigitalInTransport
    {
        if (! ($line['enabled'] ?? false)) {
            return null;
        }

        $pins = ControlPanel::getInstance()->make('gpio.digital')->driver($line['driver']);
        $pin = $pins->input($line['device'], $line['pin'], LineBias::PULL_UP)
            ?? $pins->connectTo($line['device'])->register()->input($line['device'], $line['pin'], LineBias::PULL_UP);

        return $pin ?? throw VL6180XException::notConnected('DigitalIO', $line['driver'], $line['device']);
    }

    /**
     * XSHUT, or null when its config is not enabled.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $line
     */
    protected static function outputLine(array $line): ?DigitalOutTransport
    {
        if (! ($line['enabled'] ?? false)) {
            return null;
        }

        $pins = ControlPanel::getInstance()->make('gpio.digital')->driver($line['driver']);
        $pin = $pins->output($line['device'], $line['pin'])
            ?? $pins->connectTo($line['device'])->register()->output($line['device'], $line['pin']);

        return $pin ?? throw VL6180XException::notConnected('DigitalIO', $line['driver'], $line['device']);
    }
}
