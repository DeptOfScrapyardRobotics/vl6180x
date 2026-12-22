<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Enums;

use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XException;

/** Light gain, bits 2:0 of SYSALS__ANALOGUE_GAIN. */
enum VL6180XLightGain: int
{
    case X20 = 0;
    case X10 = 1;
    case X5 = 2;
    case X2_5 = 3;
    case X1_67 = 4;
    case X1_25 = 5;
    case X1 = 6;
    case X40 = 7;

    /** @throws VL6180XException when the chip has no such gain */
    public static function fromMultiplier(int|float $multiplier): self
    {
        foreach (self::cases() as $gain) {
            if ($gain->multiplier() === (float) $multiplier) {
                return $gain;
            }
        }

        throw VL6180XException::unsupported('light gain', $multiplier, '1, 1.25, 1.67, 2.5, 5, 10, 20 or 40');
    }

    /** The gain by name. */
    public function multiplier(): float
    {
        return match ($this) {
            self::X20 => 20.0,
            self::X10 => 10.0,
            self::X5 => 5.0,
            self::X2_5 => 2.5,
            self::X1_67 => 1.67,
            self::X1_25 => 1.25,
            self::X1 => 1.0,
            self::X40 => 40.0,
        };
    }

    /** The gain ST measured, which lux is worked out with (datasheet table 14). */
    public function actual(): float
    {
        return match ($this) {
            self::X20 => 20.0,
            self::X10 => 10.32,
            self::X5 => 5.21,
            self::X2_5 => 2.60,
            self::X1_67 => 1.72,
            self::X1_25 => 1.28,
            self::X1 => 1.01,
            self::X40 => 40.0,
        };
    }

    /** SYSALS__ANALOGUE_GAIN: the upper nibble is always 4. */
    public function toByte(): int
    {
        return 0x40 | $this->value;
    }
}
