<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use Throwable;

class VL6180XException extends CircuitException
{
    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("VL6180X could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }

    public static function refused(string $what): static
    {
        return new static("VL6180X {$what}: the bus did not take it. Check the sensor's power, wiring and address, and that XSHUT is high.");
    }

    public static function busCannotSend(string $bus, Throwable $previous): static
    {
        return new static("VL6180X cannot talk on its bus [{$bus}]: {$previous->getMessage()}", previous: $previous);
    }

    public static function wrongChip(int $id): static
    {
        return new static(sprintf('The chip at the VL6180X address says it is 0x%02X; a VL6180X says 0xB4.', $id));
    }

    public static function notBooted(): static
    {
        return new static('VL6180X has not been booted: call boot() first.');
    }

    public static function noResult(string $what, int $microseconds): static
    {
        return new static(sprintf('VL6180X finished no %s measurement in %d ms.', $what, intdiv($microseconds, 1000)));
    }

    public static function notStarted(int $microseconds): static
    {
        return new static(sprintf('VL6180X did not start measuring in %d ms.', intdiv($microseconds, 1000)));
    }

    public static function stillMeasuring(int $microseconds): static
    {
        return new static(sprintf('VL6180X did not stop measuring in %d ms.', intdiv($microseconds, 1000)));
    }

    public static function nothingEnabled(): static
    {
        return new static('VL6180X needs range, light or both enabled.');
    }

    public static function notMeasuring(string $what): static
    {
        return new static("VL6180X cannot watch {$what}: it is not enabled in its settings.");
    }

    public static function unsupported(string $setting, int|float $value, string $choices): static
    {
        return new static(sprintf('VL6180X has no %s of %s: use %s.', $setting, self::number($value), $choices));
    }

    public static function periodTooShort(int $period_ms, int $shortest_ms): static
    {
        return new static("VL6180X cannot finish its measurements every {$period_ms} ms with these settings: use a period_ms of {$shortest_ms} or more, or a shorter integration_ms or convergence_ms.");
    }

    public static function windowOutOfRange(int|float $low, int|float $high, string $limits): static
    {
        return new static(sprintf('VL6180X window [%s, %s] must run upward within %s.', self::number($low), self::number($high), $limits));
    }

    /** NAN has no text of its own that PHP gives without a warning. */
    private static function number(int|float $value): string
    {
        return is_nan($value) ? 'NAN' : (string) $value;
    }
}
