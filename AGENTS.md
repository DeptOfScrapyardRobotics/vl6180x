# Agent guidelines — dept-of-scrapyard-robotics/vl6180x

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Catalog, transport, loop and adapter semantics belong to `scrapyard-io/framework`'s and Venusian's bundles; point there, do not restate them here.

## Where this package sits

`ext-posi` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` (protocol managers, transports, transactions, the circuit catalog) → **`dept-of-scrapyard-robotics/vl6180x`** (sensor driver) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/vl6180x` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Sensors\VL6180X\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework` or `venusian/framework`. `gpio/i2c`, `gpio/digital`, `venusian-voyager/io-pools` and the adapters are `suggest`.
- **Chip = `Bootable` + `Sensor`.** Boot resets through XSHUT when wired, checks the ID is `0xB4`, loads ST's private registers when the chip is fresh out of reset, or stops it when it is not, and writes the settings.
- **`VL6180XSettings` is everything the chip is told**, checked in its constructor, the period against the datasheet's limits. `configure()` writes it whole with the chip stopped.
- **`measure()` is single shots, light then range**; the chip does one at a time. A running chip is stopped for it and started again.
- **The start bit stops a running chip at once.** Writing 0, the datasheet's way, lets one more measurement through, up to a period later. On a resting chip the bit starts a measurement, so it is written only to a side known to be busy.
- **`start()` waits until the chip has taken the start**, up to 1 ms: until then it reads as ready, and a stop would start it again (seen on the chip).
- **Light is off in the config and in `i2c()`**, on in a bare `VL6180XSettings`. A board sold as a VL6180X can carry the range-only VL6180: same ID, same ranging, 0 lux.
- **Both together are interleaved mode**, started from the light side with the light period. Range and light never run continuously side by side.
- **Interrupts go through `interrupts()`**, the `VL6180XInterrupts` dispatcher, in `adxl34x`'s shape: handlers, `poll()`, `wait()`, and `attach()` onto a loop as a `Wakeable` and `Pumpable` resource that mails `VL6180XInterruptEvent`s. Without a window every result interrupts; with one, results outside it.
- **GPIO1 is the transport's**, a `DigitalInTransport` or null, from the config's `gpio1` key, asked for with a pull-up. Wired, the chip is read only when the pin falls or sits low; unwired, on every check.
- **One check clears only what it read**, before the handlers run. A flag of a mode no longer in force is cleared and not delivered.
- **An event holds its own result only.** In interleaved mode the other half of a read is from another round.
- **A range without a distance is null**, never 255.
- **The light window is kept in lux** and written again in counts when the settings change.
- **Factories are the config shape.** `ConjuresVL6180X::i2c()` parameters are exactly a `circuits.vl6180x.configs.*` entry's keys. A new config key = a new factory parameter, and the reverse. Values are checked before the bus is touched.
- **Config** merges under `circuits.vl6180x`; publish tag `vl6180x-config` → `config/circuits/vl6180x.php`. The package default is `driver => 'none'`.
- **Exceptions** descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`.
- Enums FULLY UPPERCASE cases. No class constants. `is_null($x)` over comparing with null.

## Verification

```bash
vendor/bin/pest            # FakeVL6180X, FakeInterruptPin and FakeOutputPin; no hardware
```

Run it as `.okf/runbooks/testing.md` describes, in a fresh copy with every dependency from Packagist, on PHP 8.4, 8.5 and 8.6 before every commit; CI runs the same three on Ubuntu 24.04. Suites stay hardware-free; `.okf/runbooks/hardware-smoke.md` has the live check.

Hardware truth: a VL6180X at `0x29` on I2C bus 1 of the bench Raspberry Pi (`fnk`), GPIO1 on GPIO 20 and XSHUT on GPIO 21. A reading or an interrupt is proven only by that chip.
