<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X;

use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XGPIO1Mode;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XInterruptConfig;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XLightStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Breakouts\VL6180XRangeStatus;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Concerns\ConjuresVL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptMode;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XRegister;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XTiming;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Sensor;
use GeneralPurposeIO\IntegratedCircuits\Bootable;

/**
 * ST's VL6180X time-of-flight range and ambient light sensor on I2C.
 *
 * measure() takes one measurement of each and waits for it. start() has the chip measure on its own every period, and
 * interrupts() delivers each result to handlers, and as mail on an event loop. watchRange() and watchLight() narrow
 * that to results outside a window.
 */
class VL6180X extends Bootable implements Sensor
{
    use ConjuresVL6180X;

    private VL6180XSettings $settings;

    private bool $running = false;

    /** @var array{int, int}|null millimetres */
    private ?array $range_window = null;

    /** @var array{float, float}|null lux; INF is a high threshold no light is above */
    private ?array $light_window = null;

    private ?VL6180XInterrupts $interrupts = null;

    /** @param  VL6180XSettings  $boot_settings  what boot writes */
    public function __construct(
        protected readonly VL6180XTransport $transport,
        VL6180XSettings $boot_settings = new VL6180XSettings,
        bool $boot_now = false,
    ) {
        $this->settings = $boot_settings;

        parent::__construct($boot_now);
    }

    public function transport(): VL6180XTransport
    {
        return $this->transport;
    }

    /**
     * One measurement of each thing enabled, light then range, waiting for them. While the chip is running it is
     * stopped for this and started again after.
     *
     * @throws VL6180XException when it is not booted, does not answer, or does not finish
     */
    public function measure(): VL6180XReading
    {
        $this->ensureBooted();

        if ($running = $this->running) {
            $this->halt();
        }

        try {
            $light = $this->settings->light ? $this->shoot(VL6180XInterruptFunction::LIGHT) : null;
            $range = $this->settings->range ? $this->shoot(VL6180XInterruptFunction::RANGE) : null;
        } finally {
            if ($running) {
                $this->launch();
            }
        }

        return new VL6180XReading($range?->range, $light?->light, ($range ?? $light)->interrupts);
    }

    /**
     * Has the chip measure on its own every period_ms, light then range when both are enabled. Its results come
     * through interrupts().
     *
     * @throws VL6180XException when it is not booted or does not answer
     */
    public function start(): void
    {
        $this->ensureBooted();

        if ($this->running) {
            return;
        }

        $this->launch();
        $this->interrupts?->rerouted();
    }

    /**
     * Stops it, dropping a measurement under way and any interrupt not yet delivered. The chip then rests at about a
     * microamp. Its watches are kept for the next start().
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function stop(): void
    {
        if (! $this->running) {
            return;
        }

        $this->halt();
        $this->interrupts?->rerouted();
    }

    /** Whether the chip is measuring on its own. */
    public function running(): bool
    {
        return $this->running;
    }

    /**
     * The result registers from one read, whatever is flagged: what the interrupt dispatcher reads to learn what
     * fired, and the result it fired for.
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function results(): VL6180XReading
    {
        return VL6180XReading::fromBytes($this->transport->read(VL6180XRegister::RESULT_RANGE_STATUS, 22), $this->settings);
    }

    /**
     * Writes the settings, with the chip stopped meanwhile if it is running. Watches stay in force, except on what the
     * settings turn off; the light window is written again in counts at the new gain and integration time. Before
     * boot it only changes what boot will write.
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function configure(VL6180XSettings $settings): void
    {
        if (! $this->hasBooted()) {
            $this->settings = $settings;

            return;
        }

        if ($running = $this->running) {
            $this->halt();
        }

        $this->settings = $settings;
        $this->range_window = $settings->range ? $this->range_window : null;
        $this->light_window = $settings->light ? $this->light_window : null;
        $this->load();

        if ($running) {
            $this->launch();
        }

        $this->interrupts?->rerouted();
    }

    /** The settings the driver last wrote, or will write at boot. */
    public function settings(): VL6180XSettings
    {
        return $this->settings;
    }

    /**
     * Interrupts for a range outside a window, in millimetres, and no longer for every one. The chip reads 255 when it
     * finds no target, so (100, 255) fires for something nearer than 100 mm, and (0, 100) for something farther or
     * for nothing there.
     *
     * @throws VL6180XException when it is not booted, range is not enabled, the window is not one, or the chip does
     *                          not answer
     */
    public function watchRange(int $low, int $high): void
    {
        $this->ensureBooted();

        match (true) {
            ! $this->settings->range => throw VL6180XException::notMeasuring('range'),
            $low < 0 || $high > 255 || $low > $high => throw VL6180XException::windowOutOfRange($low, $high, '0 to 255 mm'),
            default => null,
        };

        $this->range_window = [$low, $high];
        $this->route(VL6180XInterruptFunction::RANGE);
    }

    /**
     * Interrupts for light outside a window, in lux, and no longer for every result. INF as the high end is never
     * passed. The window keeps its lux when the gain or the integration time changes.
     *
     * @throws VL6180XException when it is not booted, light is not enabled, the window is not one, or the chip does
     *                          not answer
     */
    public function watchLight(float $low, float $high = INF): void
    {
        $this->ensureBooted();

        match (true) {
            ! $this->settings->light => throw VL6180XException::notMeasuring('light'),
            is_nan($low) || is_nan($high) || $low < 0 || $low > $high => throw VL6180XException::windowOutOfRange($low, $high, '0 lux and up'),
            default => null,
        };

        $this->light_window = [$low, $high];
        $this->route(VL6180XInterruptFunction::LIGHT);
    }

    /**
     * Drops the windows of the ones named, or both when none is: every result interrupts again.
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function unwatch(VL6180XInterruptFunction ...$functions): void
    {
        $this->ensureBooted();

        $functions = $functions === [] ? [VL6180XInterruptFunction::RANGE, VL6180XInterruptFunction::LIGHT] : $functions;

        if (in_array(VL6180XInterruptFunction::RANGE, $functions, true)) {
            $this->range_window = null;
        }

        if (in_array(VL6180XInterruptFunction::LIGHT, $functions, true)) {
            $this->light_window = null;
        }

        $this->route(...$functions);
    }

    /** @return array{int, int}|null the watched range window in millimetres, or null when every range interrupts */
    public function rangeWindow(): ?array
    {
        return $this->range_window;
    }

    /** @return array{float, float}|null the watched light window in lux, or null when every light result interrupts */
    public function lightWindow(): ?array
    {
        return $this->light_window;
    }

    /**
     * What the chip interrupts for now: nothing while it is stopped.
     *
     * @return list<VL6180XInterruptFunction>
     */
    public function watched(): array
    {
        return ! $this->running ? [] : [
            ...($this->settings->range ? [VL6180XInterruptFunction::RANGE] : []),
            ...($this->settings->light ? [VL6180XInterruptFunction::LIGHT] : []),
            VL6180XInterruptFunction::FAULT,
        ];
    }

    /** What each measurement interrupts for while the chip runs. */
    public function interruptConfig(): VL6180XInterruptConfig
    {
        $mode = fn (bool $enabled, ?array $window): VL6180XInterruptMode => match (true) {
            ! $enabled => VL6180XInterruptMode::DISABLED,
            is_null($window) => VL6180XInterruptMode::NEW_SAMPLE_READY,
            default => VL6180XInterruptMode::OUT_OF_WINDOW,
        };

        return new VL6180XInterruptConfig(
            $mode($this->settings->range, $this->range_window),
            $mode($this->settings->light, $this->light_window),
        );
    }

    /**
     * Clears the interrupts named, or all when none is, which lets GPIO1 go until the next one.
     *
     * @throws VL6180XException when the chip does not answer
     */
    public function clearInterrupts(VL6180XInterruptFunction ...$functions): void
    {
        $functions = $functions === [] ? VL6180XInterruptFunction::cases() : $functions;

        $this->transport->writes([$this->clearing(...$functions)]);
    }

    /** The chip's interrupt dispatcher. $name keys its mail and its place on a loop; vl6180x when not given. */
    public function interrupts(?string $name = null): VL6180XInterrupts
    {
        $this->interrupts ??= new VL6180XInterrupts($this, $name ?? 'vl6180x');

        return $this->interrupts;
    }

    /** Stops the chip, takes the dispatcher off its loop and releases the pins. The bus connection belongs to its driver. */
    public function close(): void
    {
        try {
            $this->stop();
        } finally {
            $this->interrupts?->detach();
            $this->transport->close();
        }
    }

    /**
     * Resets the chip when XSHUT is wired, checks the ID, stops what an earlier program left running, loads ST's
     * private registers if the chip was reset since they were last loaded, then writes the settings.
     *
     * @throws VL6180XException when the chip is missing, or is another one
     */
    protected function _boot(): void
    {
        $this->transport->reset();

        if (($id = ord($this->transport->read(VL6180XRegister::MODEL_ID))) !== 0xB4) {
            throw VL6180XException::wrongChip($id);
        }

        if ((ord($this->transport->read(VL6180XRegister::SYSTEM_FRESH_OUT_OF_RESET)) & 0x01) === 0x01) {
            $this->transport->writes([...$this->privateRegisters(), [VL6180XRegister::SYSTEM_FRESH_OUT_OF_RESET, "\x00"]]);
        } else {
            $this->halt();
        }

        $this->load();
    }

    /** Writes the settings and the windows. The chip is stopped, which recalibrating needs. */
    private function load(): void
    {
        $settings = $this->settings;
        $period = chr(intdiv($settings->period_ms, 10) - 1);

        $this->transport->writes([
            [VL6180XRegister::SYSTEM_MODE_GPIO1, chr((new VL6180XGPIO1Mode)->toByte())],
            [VL6180XRegister::READOUT_AVERAGING_SAMPLE_PERIOD, chr($settings->averaging)],
            [VL6180XRegister::SYSRANGE_INTERMEASUREMENT_PERIOD, $period.chr($settings->convergence_ms)],
            [VL6180XRegister::SYSRANGE_VHV_REPEAT_RATE, chr($settings->vhv_repeat_rate)],
            [VL6180XRegister::SYSRANGE_VHV_RECALIBRATE, "\x01"],
            [VL6180XRegister::SYSALS_INTERMEASUREMENT_PERIOD, $period.chr($settings->gain->toByte()).pack('n', $settings->integration_ms - 1)],
            ...$this->thresholds(),
        ]);
    }

    /**
     * Starts continuous measuring: both together are ST's interleaved mode, which the light side drives. The chip
     * takes up to a millisecond to act on it and reads as ready until then, so this waits for that: a stop sent
     * earlier would be taken for a second start.
     */
    private function launch(): void
    {
        $this->transport->writes([
            [VL6180XRegister::INTERLEAVED_MODE_ENABLE, chr($this->settings->range && $this->settings->light ? 1 : 0)],
            [VL6180XRegister::SYSTEM_INTERRUPT_CONFIG_GPIO, chr($this->interruptConfig()->toByte())],
            $this->clearing(...VL6180XInterruptFunction::cases()),
            [$this->startRegister(), "\x03"],
        ]);
        $this->running = true;

        $this->until(VL6180XTiming::GRACE->microseconds(), fn (): ?bool => $this->ready() === [true, true] ? null : true)
            ?? throw VL6180XException::notStarted(VL6180XTiming::GRACE->microseconds());
    }

    /**
     * Ends whatever the chip is measuring and waits until it takes a new command. The start bit written while it runs
     * stops it at once; the datasheet's other way, writing 0, lets one more measurement through first. On a resting
     * chip the bit would start one, so for a chip an earlier program left it goes only to the side that is not ready:
     * light, when both are running.
     */
    private function halt(): void
    {
        $running = $this->running ? $this->startRegister() : match ($this->ready()) {
            [true, true] => null,
            [false, true] => VL6180XRegister::SYSRANGE_START,
            default => VL6180XRegister::SYSALS_START,
        };

        if (! is_null($running)) {
            $this->transport->writes([[$running, "\x01"]]);
        }

        $this->running = false;
        $limit = $this->settings->measurementMicroseconds() + VL6180XTiming::GRACE->microseconds();

        $this->until($limit, fn (): ?bool => $this->ready() === [true, true] ? true : null)
            ?? throw VL6180XException::stillMeasuring($limit);

        $this->transport->writes([
            [VL6180XRegister::INTERLEAVED_MODE_ENABLE, "\x00"],
            $this->clearing(...VL6180XInterruptFunction::cases()),
        ]);
    }

    /** The side continuous measuring is started and stopped from. */
    private function startRegister(): VL6180XRegister
    {
        return $this->settings->light ? VL6180XRegister::SYSALS_START : VL6180XRegister::SYSRANGE_START;
    }

    /** @return array{bool, bool} whether range, and light, would take a new command */
    private function ready(): array
    {
        [$range, $light] = str_split($this->transport->read(VL6180XRegister::RESULT_RANGE_STATUS, 2));

        return [VL6180XRangeStatus::fromByte(ord($range))->device_ready, VL6180XLightStatus::fromByte(ord($light))->device_ready];
    }

    /** One single-shot measurement, on a stopped chip, waited for by its new-sample flag. */
    private function shoot(VL6180XInterruptFunction $function): VL6180XReading
    {
        $light = $function === VL6180XInterruptFunction::LIGHT;

        $this->transport->writes([
            [VL6180XRegister::SYSTEM_INTERRUPT_CONFIG_GPIO, chr((new VL6180XInterruptConfig)->toByte())],
            $this->clearing(...VL6180XInterruptFunction::cases()),
            [$light ? VL6180XRegister::SYSALS_START : VL6180XRegister::SYSRANGE_START, "\x01"],
        ]);

        $limit = $this->settings->measurementMicroseconds() + VL6180XTiming::GRACE->microseconds();
        $reading = $this->until($limit, function () use ($function): ?VL6180XReading {
            $reading = $this->results();

            return in_array($function, $reading->interrupts->raised(), true) ? $reading : null;
        }) ?? throw VL6180XException::noResult($function->property(), $limit);

        $this->transport->writes([$this->clearing(...VL6180XInterruptFunction::cases())]);

        return $reading;
    }

    /** What $look gives, asked until it is not null; null once $limit_us passed before a look that found nothing. */
    private function until(int $limit_us, callable $look): mixed
    {
        $deadline = hrtime(true) + $limit_us * 1_000;

        while (true) {
            $last = hrtime(true) >= $deadline;

            if (! is_null($found = $look()) || $last) {
                return $found;
            }

            usleep(VL6180XTiming::POLL->microseconds());
        }
    }

    /** Changes what a running chip interrupts for, between two measurements, and clears what the old windows raised. */
    private function route(VL6180XInterruptFunction ...$functions): void
    {
        $this->transport->writes([
            [VL6180XRegister::SYSTEM_GROUPED_PARAMETER_HOLD, "\x01"],
            ...$this->thresholds(),
            [VL6180XRegister::SYSTEM_INTERRUPT_CONFIG_GPIO, chr($this->interruptConfig()->toByte())],
            [VL6180XRegister::SYSTEM_GROUPED_PARAMETER_HOLD, "\x00"],
            $this->clearing(...$functions),
        ]);
    }

    /** @return list<array{VL6180XRegister, string}> */
    private function thresholds(): array
    {
        [$near, $far] = $this->range_window ?? [0, 255];
        [$dark, $bright] = $this->light_window ?? [0, INF];
        $counts = fn (float $lux): int => (int) min(0xFFFF, round($lux / $this->settings->luxPerCount()));

        return [
            [VL6180XRegister::SYSRANGE_THRESH_HIGH, chr($far).chr($near)],
            [VL6180XRegister::SYSALS_THRESH_HIGH, pack('n2', $counts($bright), $counts($dark))],
        ];
    }

    /** @return array{VL6180XRegister, string} */
    private function clearing(VL6180XInterruptFunction ...$functions): array
    {
        return [VL6180XRegister::SYSTEM_INTERRUPT_CLEAR, chr(VL6180XInterruptFunction::clearing(...$functions))];
    }

    private function ensureBooted(): void
    {
        if (! $this->hasBooted()) {
            throw VL6180XException::notBooted();
        }
    }

    /**
     * The registers ST has written after every reset, without naming them (application note AN4545, SR03 settings).
     *
     * @return list<array{int, string}>
     */
    private function privateRegisters(): array
    {
        return array_map(fn (array $write): array => [$write[0], chr($write[1])], [
            [0x207, 0x01], [0x208, 0x01], [0x096, 0x00], [0x097, 0xFD],
            [0x0E3, 0x00], [0x0E4, 0x04], [0x0E5, 0x02], [0x0E6, 0x01],
            [0x0E7, 0x03], [0x0F5, 0x02], [0x0D9, 0x05], [0x0DB, 0xCE],
            [0x0DC, 0x03], [0x0DD, 0xF8], [0x09F, 0x00], [0x0A3, 0x3C],
            [0x0B7, 0x00], [0x0BB, 0x3C], [0x0B2, 0x09], [0x0CA, 0x09],
            [0x198, 0x01], [0x1B0, 0x17], [0x1AD, 0x00], [0x0FF, 0x05],
            [0x100, 0x05], [0x199, 0x05], [0x1A6, 0x1B], [0x1AC, 0x3E],
            [0x1A7, 0x1F], [0x030, 0x00],
        ]);
    }
}
