<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XRangeError;

/** One range result. $millimetres is null when the chip found no distance, and $error says why. */
final readonly class VL6180XRange
{
    public function __construct(
        public ?int $millimetres,
        public VL6180XRangeError $error = VL6180XRangeError::NONE,
    ) {}

    public static function fromResult(int $millimetres, VL6180XRangeError $error): self
    {
        return new self($error === VL6180XRangeError::NONE ? $millimetres : null, $error);
    }

    /** @return array{millimetres: int|null, error: int} */
    public function toArray(): array
    {
        return ['millimetres' => $this->millimetres, 'error' => $this->error->value];
    }

    /** @param  array{millimetres: int|null, error: int}  $data */
    public static function fromArray(array $data): self
    {
        return new self($data['millimetres'], VL6180XRangeError::from($data['error']));
    }
}
