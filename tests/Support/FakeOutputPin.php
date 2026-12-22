<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support;

use Closure;
use GeneralPurposeIO\Digital\DigitalOutputTransport;

/** XSHUT, which tells the chip each level it is given. */
final class FakeOutputPin extends DigitalOutputTransport
{
    public bool $state = false;

    /** @var (Closure(bool): void)|null */
    public ?Closure $wired = null;

    public function read(): bool
    {
        return $this->state;
    }

    public function write(bool $state): bool
    {
        $this->state = $state;
        $this->wired?->__invoke($state);

        return $state;
    }

    protected function release(): void {}
}
