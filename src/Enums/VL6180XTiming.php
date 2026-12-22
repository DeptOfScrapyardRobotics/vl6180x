<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Enums;

/** How long the chip takes, from the datasheet, and how often a wait looks. */
enum VL6180XTiming
{
    /** XSHUT held low; 100 ns is enough. */
    case RESET;

    /** From XSHUT high to the first command: 400 us in standby and 1 ms of MCU boot at most. */
    case MCU_BOOT;

    /** How often a wait for a result looks again. */
    case POLL;

    /** Added to a measurement's longest time before it is given up on. */
    case GRACE;

    public function microseconds(): int
    {
        return match ($this) {
            self::RESET => 100,
            self::MCU_BOOT => 2_000,
            self::POLL => 1_000,
            self::GRACE => 50_000,
        };
    }
}
