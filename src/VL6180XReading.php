<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XInterruptStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XLightStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XRangeStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;

/** Results read together. Each is null when it is not enabled, or when the reading is of the other one. */
final readonly class VL6180XReading
{
    public function __construct(
        public ?VL6180XRange $range,
        public ?VL6180XLight $light,
        public VL6180XInterruptStatus $interrupts = new VL6180XInterruptStatus,
    ) {}

    /** Decodes RESULT__RANGE_STATUS to RESULT__RANGE_VAL, 22 bytes read at once. */
    public static function fromBytes(string $bytes, VL6180XSettings $settings): self
    {
        ['range' => $range, 'light' => $light, 'interrupts' => $interrupts, 'counts' => $counts, 'millimetres' => $millimetres]
            = unpack('Crange/Clight/Cinterrupts/ncounts/x16/Cmillimetres', $bytes);

        return new self(
            $settings->range ? VL6180XRange::fromResult($millimetres, VL6180XRangeStatus::fromByte($range)->error) : null,
            $settings->light ? VL6180XLight::fromCounts($counts, VL6180XLightStatus::fromByte($light)->error, $settings) : null,
            VL6180XInterruptStatus::fromByte($interrupts),
        );
    }

    /** The result one interrupt is about, without the other, which may be from an earlier round. */
    public function of(VL6180XInterruptFunction $function): self
    {
        return new self(
            $function === VL6180XInterruptFunction::RANGE ? $this->range : null,
            $function === VL6180XInterruptFunction::LIGHT ? $this->light : null,
            $this->interrupts,
        );
    }

    /** @return array{range: array{millimetres: int|null, error: int}|null, light: array{counts: int, lux: float, saturated: bool, error: int}|null, interrupts: int} */
    public function toArray(): array
    {
        return ['range' => $this->range?->toArray(), 'light' => $this->light?->toArray(), 'interrupts' => $this->interrupts->toByte()];
    }

    /** @param  array{range: array{millimetres: int|null, error: int}|null, light: array{counts: int, lux: float, saturated: bool, error: int}|null, interrupts: int}  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            is_null($data['range']) ? null : VL6180XRange::fromArray($data['range']),
            is_null($data['light']) ? null : VL6180XLight::fromArray($data['light']),
            VL6180XInterruptStatus::fromByte($data['interrupts']),
        );
    }
}
