<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XRegister;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XTiming;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;

/**
 * The chip's registers, and its GPIO1 and XSHUT pins. Every conversation starts with a 16-bit register index, high
 * byte first. A read follows it with a repeated START; several writes are one checked transaction, with the bus
 * released between them.
 */
class VL6180XTransport
{
    public function __construct(
        protected readonly I2CTransport $bus,
        protected readonly ?DigitalInTransport $gpio1 = null,
        protected readonly ?DigitalOutTransport $xshut = null,
    ) {}

    public function bus(): I2CTransport
    {
        return $this->bus;
    }

    /** The input wired to GPIO1, or null when the pin is not wired. The chip pulls it low and lets it go. */
    public function interruptPin(): ?DigitalInTransport
    {
        return $this->gpio1;
    }

    /** The output wired to XSHUT, or null when the pin is not wired. */
    public function shutdownPin(): ?DigitalOutTransport
    {
        return $this->xshut;
    }

    /** Resets the chip through XSHUT and waits for it to start. Does nothing when the pin is not wired. */
    public function reset(): void
    {
        if (is_null($this->xshut)) {
            return;
        }

        $this->xshut->low();
        usleep(VL6180XTiming::RESET->microseconds());
        $this->xshut->high();
        usleep(VL6180XTiming::MCU_BOOT->microseconds());
    }

    /** @throws VL6180XException when the chip does not answer */
    public function read(VL6180XRegister $register, int $length = 1): string
    {
        return $this->run((new Transaction)->write(pack('n', $register->value))->read($length), "read of {$register->name}")->reads[0];
    }

    /**
     * @param  list<array{VL6180XRegister|int, string}>  $writes  each register, or the index of one ST does not name,
     *                                                           and the bytes from it on
     *
     * @throws VL6180XException when the chip does not acknowledge one
     */
    public function writes(array $writes): void
    {
        $transaction = new Transaction;

        foreach ($writes as [$register, $bytes]) {
            $transaction = $transaction->isEmpty() ? $transaction : $transaction->release();
            $transaction->write(pack('n', is_int($register) ? $register : $register->value).$bytes);
        }

        $names = array_map(fn (array $write): string => is_int($write[0]) ? sprintf('0x%03X', $write[0]) : $write[0]->name, $writes);
        $this->run($transaction, 'write of '.implode(', ', $names));
    }

    /** Releases GPIO1 and XSHUT. The bus connection belongs to its driver and stays open. */
    public function close(): void
    {
        $this->gpio1?->close();
        $this->xshut?->close();
    }

    private function run(Transaction $transaction, string $what): TransactionOutcome
    {
        try {
            $outcome = TransactionRunner::run($this->bus, $transaction);
        } catch (GPIOLevelException $refusal) {
            throw VL6180XException::busCannotSend($this->bus::class, $refusal);
        }

        return $outcome->completed ? $outcome : throw VL6180XException::refused($what);
    }
}
