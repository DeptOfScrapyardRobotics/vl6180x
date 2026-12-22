<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support;

use GeneralPurposeIO\Contracts\NutsAndBolts\SegmentKind;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transacts;
use GeneralPurposeIO\I2C\I2CTransport;

/**
 * The chip as the one on fnk answers: 16-bit indexes, auto-increment, ID 0xB4. The start bit starts a measurement on a
 * resting side and stops a running one. A single shot is finished by the $reads_per_result'th read of its results; a
 * running chip finishes a round when the test calls land(). A finished result is judged by the interrupt config, and
 * GPIO1 is low while anything is flagged. A side that is measuring, or running between two, is not ready.
 */
final class FakeVL6180X extends I2CTransport implements Transacts
{
    /** @var array<int, int> */
    public array $registers = [];

    /** @var list<list<string>> each transaction's conversations: "w 018 03", "r 04D 22" */
    public array $transactions = [];

    /** @var array{int, int} the range in mm and its error, as the next result will have them */
    public array $range = [30, 0];

    /** @var array{int, int} the light counts and its error */
    public array $light = [200, 0];

    public int $reads_per_result = 2;

    /** Whether it finishes measurements at all. */
    public bool $measures = true;

    public bool $present = true;

    public ?FakeInterruptPin $pin = null;

    /** What is measuring: '', 'range' or 'light', once or over and over. */
    private string $side = '';

    private bool $continuous = false;

    private int $left = 0;

    public function __construct(int $address = 0x29)
    {
        parent::__construct($address);
        $this->reset();
    }

    public function reset(): void
    {
        $this->registers = array_fill(0, 0x2A4, 0);
        $this->registers[0x000] = 0xB4;
        $this->registers[0x016] = $this->registers[0x04D] = $this->registers[0x04E] = 0x01;
        [$this->side, $this->continuous] = ['', false];
    }

    public function transact(Transaction $transaction): TransactionOutcome
    {
        $this->transactions[] = [];

        if (! $this->present) {
            return TransactionOutcome::refused(0);
        }

        [$pointer, $reads] = [0, []];

        foreach ($transaction->segments() as $segment) {
            match ($segment->kind) {
                SegmentKind::WRITE => $pointer = $this->written($segment->bytes),
                SegmentKind::READ => $reads[] = $this->bytes($pointer, $segment->length),
                SegmentKind::RELEASE => null,
            };
        }

        return TransactionOutcome::completed($reads);
    }

    /** Wires GPIO1, which then follows the flags. */
    public function attach(FakeInterruptPin $pin): void
    {
        $this->pin = $pin;
        $this->drivePin();
    }

    /** A running chip finishes one round: light then range in interleaved mode, else the side that runs. */
    public function land(): void
    {
        if (! $this->continuous) {
            return;
        }

        foreach ($this->registers[0x2A3] === 1 ? ['light', 'range'] : [$this->side] as $side) {
            $this->finish($side);
        }
    }

    /** @return list<string> the last transaction */
    public function last(): array
    {
        return $this->transactions[count($this->transactions) - 1];
    }

    public function word(int $register): int
    {
        return ($this->registers[$register] << 8) | $this->registers[$register + 1];
    }

    public function handle(): string
    {
        return 'fake';
    }

    public function probe(): bool
    {
        return $this->present;
    }

    public function read(int $len): array|false
    {
        return false;
    }

    public function write(array|string $data): int
    {
        return -1;
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return false;
    }

    public function bulkWrite(array|string $messages): array|false
    {
        return false;
    }

    protected function release(): void {}

    private function written(string $bytes): int
    {
        $register = unpack('n', $bytes)[1];
        $data = substr($bytes, 2);

        if ($data === '') {
            return $register;
        }

        $this->log(sprintf('w %03X %s', $register, strtoupper(bin2hex($data))));

        foreach (array_values(unpack('C*', $data)) as $i => $byte) {
            $this->store($register + $i, $byte);
        }

        $this->drivePin();

        return $register;
    }

    private function store(int $register, int $byte): void
    {
        match (true) {
            $register === 0x015 => $this->registers[0x04F] &= ~((($byte & 1) ? 0x07 : 0) | (($byte & 2) ? 0x38 : 0) | (($byte & 4) ? 0xC0 : 0)),
            $register === 0x018 => $this->start('range', $byte),
            $register === 0x038 => $this->start('light', $byte),
            default => $this->registers[$register] = $byte,
        };
    }

    private function start(string $side, int $byte): void
    {
        if (($byte & 0x01) === 0) {
            return;
        }

        if ($this->side === $side) {
            [$this->side, $this->continuous] = ['', false];
            $this->registers[0x04D] |= 0x01;
            $this->registers[0x04E] |= 0x01;

            return;
        }

        [$this->side, $this->continuous, $this->left] = [$side, ($byte & 0x02) !== 0, $this->reads_per_result];
        $this->registers[$side === 'range' ? 0x04D : 0x04E] &= ~0x01;
    }

    private function bytes(int $register, int $length): string
    {
        $this->log(sprintf('r %03X %d', $register, $length));

        if ($register === 0x04D && $length > 2 && $this->side !== '' && ! $this->continuous && $this->measures && --$this->left <= 0) {
            $side = $this->side;
            $this->side = '';
            $this->finish($side);
        }

        return pack('C*', ...array_slice($this->registers, $register, $length));
    }

    private function finish(string $side): void
    {
        $ready = $this->continuous ? 0 : 1;

        if ($side === 'range') {
            [$this->registers[0x062], $error] = $this->range;
            $this->registers[0x04D] = ($error << 4) | $ready;
            $this->registers[0x04F] |= $this->judged($this->registers[0x014] & 0x07, $this->range[0], $this->registers[0x01A], $this->registers[0x019]);
        } else {
            [$counts, $error] = $this->light;
            [$this->registers[0x050], $this->registers[0x051]] = [$counts >> 8, $counts & 0xFF];
            $this->registers[0x04E] = ($error << 4) | $ready;
            $this->registers[0x04F] |= $this->judged(($this->registers[0x014] >> 3) & 0x07, $counts, $this->word(0x03C), $this->word(0x03A)) << 3;
        }

        $this->drivePin();
    }

    private function judged(int $mode, int $value, int $low, int $high): int
    {
        return match ($mode) {
            4 => 4,
            3 => $value < $low || $value > $high ? 3 : 0,
            default => 0,
        };
    }

    /** Sets a fault, as the chip does when its laser safety check fails. */
    public function fail(int $fault): void
    {
        $this->registers[0x04F] |= $fault << 6;
        $this->drivePin();
    }

    private function drivePin(): void
    {
        $this->pin?->drive($this->registers[0x04F] === 0);
    }

    private function log(string $line): void
    {
        $this->transactions[count($this->transactions) - 1][] = $line;
    }
}
