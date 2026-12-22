<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XFault;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptMode;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** RESULT__INTERRUPT_STATUS_GPIO: what has fired, ranging in bits 2:0, light in bits 5:3, a fault in bits 7:6. */
readonly class VL6180XInterruptStatus extends DataRegister
{
    public function __construct(
        public VL6180XInterruptMode $range = VL6180XInterruptMode::DISABLED,
        public VL6180XInterruptMode $light = VL6180XInterruptMode::DISABLED,
        public VL6180XFault $fault = VL6180XFault::NONE,
    ) {}

    /** @return list<VL6180XInterruptFunction> everything that holds GPIO1 low */
    public function raised(): array
    {
        return [
            ...($this->range === VL6180XInterruptMode::DISABLED ? [] : [VL6180XInterruptFunction::RANGE]),
            ...($this->light === VL6180XInterruptMode::DISABLED ? [] : [VL6180XInterruptFunction::LIGHT]),
            ...($this->fault === VL6180XFault::NONE ? [] : [VL6180XInterruptFunction::FAULT]),
        ];
    }

    public function toBits(): string
    {
        return sprintf('%02b%03b%03b', $this->fault->value, $this->light->value, $this->range->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            VL6180XInterruptMode::from($byte & 0x07),
            VL6180XInterruptMode::from(($byte >> 3) & 0x07),
            VL6180XFault::from(($byte >> 6) & 0x03),
        );
    }

    public static function none(): static
    {
        return new static;
    }
}
