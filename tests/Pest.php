<?php

/*
| Proven against FakeVL6180X, which answers as the chip on fnk did, with a
| FakeInterruptPin on its GPIO1. Nothing here touches a bus or a pin.
*/

use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XSettings;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XTransport;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeVL6180X;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeDigitalIOConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeI2CConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\FakeInterruptPin;
use GeneralPurposeIO\Digital\DigitalOConnectionManager;
use GeneralPurposeIO\I2C\I2CConnectionManager;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use Voyager\Config\Repository;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Deadlined;
use Voyager\Contracts\IOPools\MailHandler;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\Vessel\ControlPanel;

/*
| A Venusian app's core defines config() over the container's config repository;
| CircuitRegistry::conjure() calls it. A package suite has no core, so this
| stands in for it the same way.
*/
if (! function_exists('config')) {
    function config(array|string|null $key = null, mixed $default = null): mixed
    {
        $config = ControlPanel::getInstance()->make('config');

        return match (true) {
            is_null($key) => $config,
            is_array($key) => $config->set($key),
            default => $config->get($key, $default),
        };
    }
}

/**
 * The shared container as an app sets it up: config, the circuit catalog, and the I2C and digital managers, each with
 * a 'fake' driver.
 *
 * @return array{i2c: FakeI2CConnectionDriver, digital: FakeDigitalIOConnectionDriver, app: ConfigPathVessel}
 */
function fakeBench(array $config = []): array
{
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('circuit', new CircuitRegistry);
    ControlPanel::setInstance($app);

    $bench = ['i2c' => new FakeI2CConnectionDriver, 'digital' => new FakeDigitalIOConnectionDriver, 'app' => $app];
    $app->registerInstance('gpio.i2c', (new I2CConnectionManager($app))->extend('fake', fn () => $bench['i2c']));
    $app->registerInstance('gpio.digital', (new DigitalOConnectionManager($app))->extend('fake', fn () => $bench['digital']));

    return $bench;
}

/**
 * A booted sensor over a FakeVL6180X, with its GPIO1 where one is given.
 *
 * @return array{VL6180X, FakeVL6180X}
 */
function sensor(VL6180XSettings $settings = new VL6180XSettings, ?FakeInterruptPin $gpio1 = null): array
{
    $chip = new FakeVL6180X;
    $gpio1 && $chip->attach($gpio1->boundTo('gpio0'));

    return [new VL6180X(new VL6180XTransport($chip, $gpio1), $settings, boot_now: true), $chip];
}

/**
 * The same, started: its results land only when the test says so.
 *
 * @return array{VL6180X, FakeVL6180X}
 */
function running(?FakeInterruptPin $gpio1 = null, VL6180XSettings $settings = new VL6180XSettings): array
{
    [$tof, $chip] = sensor($settings, $gpio1);
    $tof->start();

    return [$tof, $chip];
}

/**
 * A loop on the select backend, the way IOPools builds one, whose mail lands in $mail. The first delivery stops it:
 * a test waits on its mail, not on a moment. Five seconds with no mail stop it too, and the test then fails on the
 * mail it expected.
 *
 * @param  list<object>  $mail
 */
function testLoop(array &$mail): EventLoop
{
    $registry = new ResourceRegistry;
    $handler = new class($mail) implements MailHandler
    {
        public function __construct(private array &$mail) {}

        public function handOff(array $mail, LoopInterface $loop): void
        {
            array_push($this->mail, ...$mail);
            $loop->stop();
        }
    };

    $loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend, 1_000_000), new GuzzlePromiseEngine, $handler);
    loopGuard($loop, $loop->at(5.0, fn () => $loop->stop()));

    return $loop;
}

/** The timer that stops a test loop after five seconds with no mail. Given one, it is kept for that loop. */
function loopGuard(EventLoop $loop, ?Deadlined $guard = null): ?Deadlined
{
    static $guards = new WeakMap;

    if (! is_null($guard)) {
        $guards[$loop] = $guard;
    }

    return $guards[$loop] ?? null;
}

/**
 * Whether the loop holds a timer besides its guard: a sampler. With none, the guard is the soonest thing due; a
 * sampler comes due sooner. No clock is read.
 */
function samplerDue(EventLoop $loop): bool
{
    return $loop->registry->soonestDue() !== loopGuard($loop)->dueAt();
}

pest()->afterEach(function (): void {
    ControlPanel::setInstance(null);
})->in(__DIR__);
