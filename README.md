# vl6180x

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/vl6180x.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/vl6180x)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/vl6180x.svg)](LICENSE)

Read ST's VL6180X time-of-flight range and ambient light sensor from PHP over I2C, using the ScrapyardIO GPIO framework.

Describe the wiring in a config file, ask the circuit catalog for the sensor, and call `measure()` for millimetres and lux. Or `start()` it and have each result delivered through its GPIO1 pin to your handlers, or as mail on your event loop.

## Requirements

- PHP 8.4, 8.5 or 8.6, thread-safe or not (8.4.27 or 8.5.12 at least, the framework's floor)
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/i2c`, `gpio/integrated-circuits`, and `gpio/digital` for the GPIO1 and XSHUT pins)
- An adapter for your hardware:
  - `microscrap/scrapyard-linux` (driver `native`) for a Raspberry Pi or other Linux board
  - `microscrap/scrapyard-ftdi` (driver `ftdi`) for FTDI boards such as the FT232H

## Installation

```bash
composer require dept-of-scrapyard-robotics/vl6180x
php computer vendor:publish --tag=vl6180x-config
```

The service provider is discovered automatically. It merges a wiring config under `circuits.vl6180x` and registers the sensor with the circuit catalog. Publishing writes `config/circuits/vl6180x.php`, with `driver => 'none'` until you fill in your bench.

## Quick start

A VL6180X on a Raspberry Pi's I2C bus 1, GPIO1 on GPIO 20 and XSHUT on GPIO 21. The published file lists every setting; these are the ones you have to fill in, and the two pins are optional:

```php
// config/circuits/vl6180x.php
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'native',
            'device' => 1,
            'light' => true,   // off unless turned on
            'gpio1' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 20],
            'xshut' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 21],
        ],
    ],
];
```

```php
$tof = app('circuit')->conjure('vl6180x');   // connected, reset, identified

$reading = $tof->measure();
$reading->range->millimetres;   // 31
$reading->light->lux;           // 126.7
```

Light is off in the published config, so the sensor ranges at its fastest; `'light' => true` turns it on. Some boards sold as a VL6180X carry ST's range-only VL6180: it answers with the same ID and ranges the same, and its light reads 0 lux.

## Measuring

`measure()` takes one measurement of each thing enabled and waits for it: about 30 ms for range alone, about 80 ms with light on too.

- **Range** is `null` in `$reading->range->millimetres` when the sensor found no distance, and `$reading->range->error` says why. With nothing in reach, about 200 mm, that is `RAW_RANGING_ALGO_OVERFLOW` or another error, never a made-up number.
- **Light** has `lux`, the raw `counts`, and `saturated` when it was brighter than the gain and integration time can count.

`$reading->range` or `$reading->light` is `null` when that one is turned off.

## Measuring continuously

`start()` has the sensor measure on its own every `period_ms`, and `stop()` ends it at once. Each result comes through `$tof->interrupts()`:

```php
use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XInterruptFunction;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180XInterruptEvent;

$tof->interrupts()->on(VL6180XInterruptFunction::RANGE, function (VL6180XInterruptEvent $event): void {
    $event->reading->range->millimetres;
});

$tof->start();

$tof->interrupts()->poll();        // checks once, never waits
$tof->interrupts()->wait(1_000);   // blocks for up to a second
```

There are three functions: `RANGE`, `LIGHT`, and `FAULT` for a laser safety or clock fault inside the chip. An event's reading holds the result it is about.

`measure()` works while the sensor runs too. It stops it, measures, and starts it again.

### On an event loop

```php
$tof->interrupts('door')->attach($loop);
$tof->start();
```

Each result is mailed as a `VL6180XInterruptEvent` named `door.range` or `door.light`; handlers still run. A GPIO1 pin on a Linux GPIO line wakes the loop by itself. A pin that cannot, such as one on an FT232H, or no pin at all, is checked by a timer every 10 ms; `attach()` takes another interval as its second argument.

### Only what leaves a window

Give the sensor a window and it interrupts only for results outside it:

```php
$tof->watchRange(100, 255);   // something nearer than 100 mm
$tof->watchRange(0, 120);     // something farther than 120 mm, or nothing there
$tof->watchLight(10, 500);    // darker than 10 lux or brighter than 500
```

The sensor reads 255 when nothing is in reach, which is why an empty view is above `(0, 120)`. `unwatch()` goes back to every result, for both or only the one you name.

While a result stays outside its window the sensor interrupts every period. To hear once when something arrives and once when it leaves, move the window in the handler:

```php
$tof->watchRange(100, 255);

$tof->interrupts()->on(VL6180XInterruptFunction::RANGE, fn (VL6180XInterruptEvent $event) => ($event->reading->range->millimetres ?? 255) < 100
    ? $tof->watchRange(0, 120)       // arrived: wait for it to leave
    : $tof->watchRange(100, 255));   // left: wait for the next
```

## Settings

Each is a key of the config, and a parameter of `VL6180XSettings` for `configure()`:

| Key | Default | |
|---|---|---|
| `range`, `light` | `true`, `false` | what is measured; `new VL6180XSettings` has both on |
| `period_ms` | `100` | how often `start()` measures, 10 to 2550 |
| `convergence_ms` | `30` | the longest a range looks for its target, 1 to 63 |
| `averaging` | `48` | range readout averaging, 0 to 255: more is less noise and more time |
| `vhv_repeat_rate` | `255` | ranges between temperature recalibrations; 0 turns them off |
| `gain` | `1` | light gain: 1, 1.25, 1.67, 2.5, 5, 10, 20 or 40 |
| `integration_ms` | `50` | how long light is gathered, 1 to 464; ST recommends 50 to 100 against lamp flicker |
| `lux_per_count` | `0.32` | with no glass over the sensor; recalibrate it behind glass |

```php
$tof->configure(new VL6180XSettings(light: false, period_ms: 40));   // range alone, 25 times a second
```

The period has to be long enough for what is measured in it. One that is not is refused, and the message names the shortest that works.

## Pins

| Pin | Direction | Use |
|---|---|---|
| GPIO1 | input | the sensor pulls it low when it has a result; the input asks for a pull-up |
| XSHUT | output | boot pulses it low to reset the sensor |

Without XSHUT, boot stops whatever an earlier program left the sensor doing and takes it from there. `close()` stops the sensor and releases both pins; the bus stays open for its other devices.

## Errors

Everything throws `VL6180XException`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`:

- a read or write the sensor does not answer: check its power, wiring and address
- another chip at the address: the model ID is not `0xB4`
- a measurement that does not finish, or a start or stop the sensor does not act on
- measuring before `boot()`
- a setting or window the sensor does not have

## Upgrading from 0.10

| 0.10 | 0.12 |
|---|---|
| `readRange()`, `$tof->range` | `measure()->range->millimetres`, `null` when there is no distance |
| `startMeasurement()`, `statusReady()`, `statusWait()`, `readRangeValue()`, `clearInterrupt()` | `start()` and `interrupts()->poll()` or `->wait()` |
| `$tof->range_status->error` | `measure()->range->error` |
| `VL6180XConfiguration` and the `$tof->als_gain = ...` properties | `VL6180XSettings` and `configure()`, in milliseconds |
| `VL6180XALSGain::GAIN_10` | `VL6180XLightGain::X10` |
| `VL6180XInterruptConfig(range: OUT_OF_WINDOW)` | `watchRange($low, $high)` |
| `Transports\VL6180XI2CTransport` | `VL6180XTransport` |
| `microscrap/scrapyard-usb`, driver `usb` | `microscrap/scrapyard-ftdi`, driver `ftdi` |

GPIO1 is always active low now, so there is no polarity to set.

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against a fake chip that answers as the one on our bench does, so it needs no hardware.

## Security

See [SECURITY.md](SECURITY.md) for the support policy and how to report a vulnerability.

## License

MIT. See [LICENSE](LICENSE).
