<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XLightGain;

/**
 * Everything the chip is told, checked here, and the times it works out to. The defaults are ST's example for ten
 * range and light measurements a second (datasheet table 6), with the light gain at 1.
 */
final readonly class VL6180XSettings
{
    /** Between measurements once started, in the chip's steps of 10 ms. */
    public int $period_ms;

    /**
     * @param  int  $period_ms  how often start() measures, 10 to 2550, rounded up to a step of 10
     * @param  int  $convergence_ms  the longest a range measurement looks for its target, 1 to 63
     * @param  int  $averaging  range readout averaging, 0 to 255: more is less noise and more time
     * @param  int  $vhv_repeat_rate  range measurements between temperature recalibrations, 1 to 255; 0 turns them off
     * @param  int  $integration_ms  how long light is gathered, 1 to 464; ST recommends 50 to 100 against lamp flicker
     * @param  float  $lux_per_count  at a gain of 1 and 100 ms; 0.32 with no glass over the sensor
     *
     * @throws VL6180XException when the chip cannot do it
     */
    public function __construct(
        public bool $range = true,
        public bool $light = true,
        int $period_ms = 100,
        public int $convergence_ms = 30,
        public int $averaging = 48,
        public int $vhv_repeat_rate = 255,
        public VL6180XLightGain $gain = VL6180XLightGain::X1,
        public int $integration_ms = 50,
        public float $lux_per_count = 0.32,
    ) {
        match (true) {
            ! $range && ! $light => throw VL6180XException::nothingEnabled(),
            $period_ms < 10 || $period_ms > 2_550 => throw VL6180XException::unsupported('period_ms', $period_ms, '10 to 2550'),
            $convergence_ms < 1 || $convergence_ms > 63 => throw VL6180XException::unsupported('convergence_ms', $convergence_ms, '1 to 63'),
            $averaging < 0 || $averaging > 255 => throw VL6180XException::unsupported('averaging', $averaging, '0 to 255'),
            $this->averagingMilliseconds() >= $convergence_ms => throw VL6180XException::unsupported('averaging', $averaging, "less, or a convergence_ms above {$this->averagingMilliseconds()}"),
            $vhv_repeat_rate < 0 || $vhv_repeat_rate > 255 => throw VL6180XException::unsupported('vhv_repeat_rate', $vhv_repeat_rate, '0 to 255'),
            $integration_ms < 1 || $integration_ms > 464 => throw VL6180XException::unsupported('integration_ms', $integration_ms, '1 to 464'),
            ! ($lux_per_count > 0 && is_finite($lux_per_count)) => throw VL6180XException::unsupported('lux_per_count', $lux_per_count, 'more than 0'),
            default => null,
        };

        $this->period_ms = 10 * intdiv($period_ms + 9, 10);
        // tenths of a millisecond over 0.9, rounded up: the datasheet's limits, section 2.4.4
        $shortest = 10 * intdiv($this->tenths() + 89, 90);

        if ($this->period_ms < $shortest) {
            throw VL6180XException::periodTooShort($this->period_ms, $shortest);
        }
    }

    /** The longest one round of the enabled measurements takes. */
    public function measurementMicroseconds(): int
    {
        return 100 * $this->tenths();
    }

    /** Lux in one light count at this gain and integration time. */
    public function luxPerCount(): float
    {
        return $this->lux_per_count / $this->gain->actual() * 100 / $this->integration_ms;
    }

    private function averagingMilliseconds(): float
    {
        return round(1.3 + 0.0645 * $this->averaging, 1);
    }

    /** Range takes its convergence time and 5 ms, light its integration time and a tenth, in tenths of a millisecond. */
    private function tenths(): int
    {
        return ($this->range ? 10 * ($this->convergence_ms + 5) : 0) + ($this->light ? 11 * $this->integration_ms : 0);
    }
}
