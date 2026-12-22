<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support;

use GeneralPurposeIO\I2C\I2CConnectionDriver;
use GeneralPurposeIO\I2C\I2CConnectionFactory;

/** Hands out FakeVL6180Xs and keeps each one, keyed device:address. */
final class FakeI2CConnectionDriver extends I2CConnectionDriver
{
    /** @var list<string|int> every bus connectTo() opened */
    public array $opened = [];

    /** @var array<string, FakeVL6180X> */
    public array $slaves = [];

    protected function newConnection(int|string $device): I2CConnectionFactory
    {
        $this->opened[] = $device;

        return new FakeI2CConnectionFactory($device, $this);
    }

    protected function getTransport(string|int $device, int $slave_address): FakeVL6180X
    {
        return $this->slaves["{$device}:{$slave_address}"] = new FakeVL6180X($slave_address);
    }

    protected function closeConnection(mixed $handle): void {}
}
