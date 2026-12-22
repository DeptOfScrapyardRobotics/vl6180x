<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XLightError;

/** One light result. When $saturated the counts were at their ceiling, and the light is brighter than $lux says. */
final readonly class VL6180XLight
{
    public function __construct(
        public int $counts,
        public float $lux,
        public bool $saturated,
        public VL6180XLightError $error = VL6180XLightError::NONE,
    ) {}

    public static function fromCounts(int $counts, VL6180XLightError $error, VL6180XSettings $settings): self
    {
        return new self(
            $counts,
            $counts * $settings->luxPerCount(),
            $counts === 0xFFFF || $error === VL6180XLightError::OVERFLOW,
            $error,
        );
    }

    /** @return array{counts: int, lux: float, saturated: bool, error: int} */
    public function toArray(): array
    {
        return ['counts' => $this->counts, 'lux' => $this->lux, 'saturated' => $this->saturated, 'error' => $this->error->value];
    }

    /** @param  array{counts: int, lux: float, saturated: bool, error: int}  $data */
    public static function fromArray(array $data): self
    {
        return new self($data['counts'], $data['lux'], $data['saturated'], VL6180XLightError::from($data['error']));
    }
}
