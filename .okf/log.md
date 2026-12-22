# dept-of-scrapyard-robotics/vl6180x Update Log

## 2026-12-22
* **Update**: 0.12.0 on `gpio/*` ^0.12.0. [overview](/overview.md), [measuring](/measuring.md), [interrupts](/interrupts.md), [wiring config](/wiring-config.md) and both runbooks replace the 0.10 concepts.
* **Addition**: ambient light in lux, continuous and interleaved measuring, windows, and `$tof->interrupts()` in `adxl34x`'s shape, on GPIO1 and the event loop.
* **Change**: `measure()` and `VL6180XSettings` replace `readRange()`, the status helpers, `VL6180XConfiguration` and the magic properties. A range with no distance is null.
* **Change**: CI is PHP 8.4, 8.5 and 8.6 on Ubuntu 24.04, the reuse check inside each job.
* **Change**: `light` is `false` in the published config and in `i2c()`; the app turns it on.
* **Verified**: range follows a hand on fnk, 4 to 111 mm. The light side reads 0.02 lx uncovered in a lit room, with the gain and integration registers as ST's DT0030 gives them: unproven on this module.
* **Verified**: 63 passed on PHP 8.4, 8.5 and 8.6 on macOS, each in a fresh copy on `gpio/*`, `venusian-voyager/*` and Pest from Packagist. Live on fnk with GPIO1 and XSHUT wired, and with no pin. The light side was in the dark there, and no hand has been brought to the sensor yet.

## 2026-10-04
* **Update**: 0.10 port. [overview](/overview.md): 0.10 split requires, catalog slug, `notConnected`. [connecting](/connecting.md) rewritten for `conjure()` and `VL6180X::i2c()`. [configuration](/configuration.md): catalog, `boot_now`.
* **Update**: [ranging](/ranging.md): live reference on the FT232H with GPIO1 and XSHUT.
* **Removal**: the four 0.8 warning notes (fresh out of reset, GPIO1 polarity, range error first, wait-path fallback), folded into [overview](/overview.md), [connecting](/connecting.md) and [ranging](/ranging.md).

## 2026-09-16
* **Update**: [connecting](/connecting.md) FT232H pins GPIO1 → GPIOL1, XSHUT → GPIOL2; [ranging](/ranging.md) measured status-read counts per path.
* **Creation**: bundle seeded for 0.8.0 — [overview](/overview.md), [connecting](/connecting.md), [ranging](/ranging.md), [settings](/settings.md), [configuration](/configuration.md), four [traps](/traps/index.md).
