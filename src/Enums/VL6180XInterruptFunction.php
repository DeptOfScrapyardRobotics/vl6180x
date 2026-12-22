<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Enums;

/** What the chip interrupts for. Each value is its bit in SYSTEM__INTERRUPT_CLEAR. */
enum VL6180XInterruptFunction: int
{
    case RANGE = 0x01;
    case LIGHT = 0x02;
    case FAULT = 0x04;

    /** Its name in mail: vl6180x.range. */
    public function property(): string
    {
        return strtolower($this->name);
    }

    /** SYSTEM__INTERRUPT_CLEAR for the ones given and no other. */
    public static function clearing(self ...$functions): int
    {
        return array_reduce($functions, fn (int $bits, self $function): int => $bits | $function->value, 0);
    }
}
