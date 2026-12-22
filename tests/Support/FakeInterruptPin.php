<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support;

use GeneralPurposeIO\Contracts\Digital\DigitalEdgeEvent;
use GeneralPurposeIO\Contracts\Digital\SignalEdge;
use GeneralPurposeIO\Digital\DigitalInputTransport;

/**
 * GPIO1: high at rest on its pull-up, low while the chip holds it. A Linux line wakes the loop through a stream,
 * as the kernel's edge fd does; a sampled one, as on an FT232H, has no stream and is sampled by a timer.
 */
final class FakeInterruptPin extends DigitalInputTransport
{
    public bool $level = true;

    /** @var list<DigitalEdgeEvent> edges the hardware holds until drained */
    private array $held = [];

    private int $seqno = 0;

    /** @var array{resource, resource}|null */
    private ?array $pair = null;

    public function __construct(int $pin, public readonly bool $wakes_the_loop = true)
    {
        parent::__construct($pin);

        if ($wakes_the_loop) {
            $this->pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            stream_set_blocking($this->pair[0], false);
        }
    }

    /** The chip sets the level; a change is an edge. */
    public function drive(bool $level): void
    {
        if ($level === $this->level) {
            return;
        }

        $this->level = $level;
        $this->held[] = new DigitalEdgeEvent($this->device ?? 'fake', $this->pin, $level ? SignalEdge::RISING : SignalEdge::FALLING, hrtime(true), ++$this->seqno);

        if (! is_null($this->pair)) {
            fwrite($this->pair[1], 'e');
        }
    }

    public function read(): bool
    {
        return $this->level;
    }

    protected function drainEdges(): array
    {
        if (! is_null($this->pair)) {
            do {
                $read = fread($this->pair[0], 64);
            } while ($read !== '' && $read !== false);
        }

        [$edges, $this->held] = [$this->held, []];

        return $edges;
    }

    protected function awaitEdges(int $timeout_ms): void {}

    protected function edgeStreams(): array
    {
        return is_null($this->pair) ? [] : [$this->pair[0]];
    }

    protected function samplingInterval(): ?float
    {
        return is_null($this->pair) ? 0.005 : null;
    }

    protected function release(): void {}
}
