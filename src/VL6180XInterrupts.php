<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use Closure;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\WakesOnEdges;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\Pumpable;

/**
 * Delivers the chip's range, light and fault interrupts to handlers, and as mail on a loop.
 *
 * Once start() has the chip running, every result interrupts, or with watchRange() and watchLight() only those outside
 * a window. With GPIO1 wired, the chip is read once the pin falls, or while it sits low; with no pin, it is read on
 * every check. One check reads the flags and the results in one transaction, clears the interrupts it saw, and
 * dispatches each. Only those are cleared, so one that fires between the read and the clear keeps the pin low and is
 * read next.
 *
 * poll() never waits and wait() blocks. attach() puts the dispatcher on a loop: a wired pin that wakes the loop wakes
 * it, and a timer checks one that cannot, unwired or sampled.
 */
final class VL6180XInterrupts implements Pumpable, Wakeable
{
    /** @var array<int, list<Closure(VL6180XInterruptEvent): void>> by VL6180XInterruptFunction value */
    private array $handlers = [];

    /** @var list<VL6180XInterruptEvent> found on the loop, mailed on its next pump */
    private array $mail = [];

    private ?LoopInterface $loop = null;

    private ?Timer $sampler = null;

    private float $interval_s = 0.01;

    public function __construct(
        private readonly VL6180X $chip,
        public readonly string $name,
    ) {}

    /** @param  Closure(VL6180XInterruptEvent): void  $handler */
    public function on(VL6180XInterruptFunction $function, Closure $handler): static
    {
        $this->handlers[$function->value][] = $handler;

        return $this;
    }

    /** Drops one handler, or every handler for the function when none is given. */
    public function off(VL6180XInterruptFunction $function, ?Closure $handler = null): static
    {
        $this->handlers[$function->value] = is_null($handler) ? [] : array_values(array_filter(
            $this->handlers[$function->value] ?? [],
            fn (Closure $registered): bool => $registered !== $handler,
        ));

        return $this;
    }

    /** @return list<Closure(VL6180XInterruptEvent): void> */
    public function handlers(VL6180XInterruptFunction $function): array
    {
        return $this->handlers[$function->value] ?? [];
    }

    /**
     * Checks once, dispatches what fired, never waits. Nothing is read from the bus while the chip is stopped, or
     * while a wired pin is high and has not fallen.
     *
     * @return list<VL6180XInterruptEvent>
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function poll(): array
    {
        if ($this->chip->watched() === []) {
            return [];
        }

        if (is_null($input = $this->chip->transport()->interruptPin())) {
            return $this->dispatch(null);
        }

        $fallen = $input->pollEdges(false, true);

        if ($fallen === [] && $input->read()) {
            return [];
        }

        // the newest: an older edge was for something already read and cleared
        return $this->dispatch($fallen === [] ? null : end($fallen)->timestamp);
    }

    /**
     * Blocks until something fires or $timeout_ms passes. With the pin wired it waits in the pin's listen();
     * otherwise it checks every $poll_interval_us.
     *
     * @return list<VL6180XInterruptEvent>
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function wait(int $timeout_ms, int $poll_interval_us = 1_000): array
    {
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;

        while (true) {
            if (($events = $this->poll()) !== []) {
                return $events;
            }

            $remaining_ns = $deadline - hrtime(true);

            if ($remaining_ns <= 0) {
                return [];
            }

            $input = $this->chip->transport()->interruptPin();

            if (! is_null($input) && $this->chip->watched() !== []) {
                $edge = $input->listen((int) ceil($remaining_ns / 1_000_000), false, true);

                if (! is_null($edge) && ($events = $this->dispatch($edge->timestamp)) !== []) {
                    return $events;
                }

                continue;
            }

            usleep((int) min($poll_interval_us, ceil($remaining_ns / 1_000)));
        }
    }

    /**
     * Puts the dispatcher on $loop under its name. A wired pin that wakes the loop wakes it; while the chip
     * runs with a pin that cannot, a timer named <name>.sampler checks every $interval_s. Handlers run when a check
     * finds something, and the loop mails each event. A first check runs at once, so a pin already low is served.
     *
     * @throws VL6180XException when the chip does not answer the first check
     */
    public function attach(LoopInterface $loop, float $interval_s = 0.01): static
    {
        $this->detach();
        [$this->loop, $this->interval_s] = [$loop, $interval_s];
        $loop->resource($this->name, $this);
        $this->settle();
        array_push($this->mail, ...$this->poll());

        return $this;
    }

    /** Takes the dispatcher and its timer off the loop. */
    public function detach(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        $this->sampler?->cancel();
        $this->loop->forget("{$this->name}.sampler");
        $this->loop->forget($this->name);
        [$this->loop, $this->sampler] = [null, null];
    }

    /** The chip calls this when what it watches changes, so the timer follows it. */
    public function rerouted(): void
    {
        $this->settle();
    }

    public function wakes(): array
    {
        $input = $this->chip->transport()->interruptPin();

        return $input instanceof WakesOnEdges && $this->chip->watched() !== [] ? $input->wakes() : [];
    }

    public function woke(array $fired): void
    {
        array_push($this->mail, ...$this->poll());
    }

    public function pump(): array
    {
        [$mail, $this->mail] = [$this->mail, []];

        return $mail;
    }

    /** On a loop, a timer while the chip runs with a pin that cannot wake it; none otherwise. */
    private function settle(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        $input = $this->chip->transport()->interruptPin();
        $sampled = $this->chip->watched() !== [] && (! $input instanceof WakesOnEdges || $input->wakes() === []);

        if ($sampled === ! is_null($this->sampler)) {
            return;
        }

        if (! $sampled) {
            $this->sampler->cancel();
            $this->loop->forget("{$this->name}.sampler");
            $this->sampler = null;

            return;
        }

        $this->sampler = $this->loop->every($this->interval_s, function (): void {
            array_push($this->mail, ...$this->poll());
        }, "{$this->name}.sampler");
    }

    /**
     * One read of the flags and the results; every interrupt they report is cleared and becomes an event. A flag of a
     * mode no longer in force, from a measurement under way when a window was set or dropped, is cleared and is no
     * event. While a wired pin is still low after that, something fired meanwhile and gave no new edge, so it reads
     * again, at most eight times.
     *
     * @param  int|float|null  $edge_ns  when the pin fell, for a check an edge started
     * @return list<VL6180XInterruptEvent>
     */
    private function dispatch(int|float|null $edge_ns): array
    {
        $events = [];

        for ($pass = 0; $pass < 8 && $this->chip->watched() !== []; $pass++) {
            $reading = $this->chip->results();
            $now = hrtime(true);
            $raised = $reading->interrupts->raised();

            if ($raised === []) {
                return $events;
            }

            $config = $this->chip->interruptConfig();
            $fired = array_filter($raised, fn (VL6180XInterruptFunction $function): bool => match ($function) {
                VL6180XInterruptFunction::RANGE => $reading->interrupts->range === $config->range,
                VL6180XInterruptFunction::LIGHT => $reading->interrupts->light === $config->light,
                VL6180XInterruptFunction::FAULT => true,
            });

            // cleared before the handlers run, so a window a handler moves is judged from a clean flag
            $this->chip->clearInterrupts(...$raised);

            foreach ($fired as $function) {
                $event = new VL6180XInterruptEvent($this->name, $function, $edge_ns ?? $now, $reading->of($function));
                $events[] = $event;

                foreach ($this->handlers($function) as $handler) {
                    $handler($event);
                }
            }

            $edge_ns = null;
            $input = $this->chip->transport()->interruptPin();

            if (is_null($input) || $input->read()) {
                return $events;
            }
        }

        return $events;
    }
}
