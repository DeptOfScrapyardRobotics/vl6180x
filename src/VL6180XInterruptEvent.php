<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use Voyager\Contracts\Signals\NamedSignal;

/**
 * One interrupt that fired, mailed as <source>.<function>: vl6180x.range. $timestamp_ns is GPIO1's falling edge, or
 * hrtime(true) when the flags were read for a pin that is not wired. $reading holds the result it fired for, and the
 * flags; for a fault it holds only the flags.
 */
final readonly class VL6180XInterruptEvent implements NamedSignal
{
    public function __construct(
        public string $source,
        public VL6180XInterruptFunction $function,
        public int|float $timestamp_ns,
        public VL6180XReading $reading,
    ) {}

    public function name(): string
    {
        return "{$this->source}.{$this->function->property()}";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return [
            'source' => $this->source,
            'function' => $this->function->value,
            'timestamp_ns' => $this->timestamp_ns,
            'reading' => $this->reading->toArray(),
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            $data['source'],
            VL6180XInterruptFunction::from($data['function']),
            $data['timestamp_ns'],
            VL6180XReading::fromArray($data['reading']),
        );
    }
}
