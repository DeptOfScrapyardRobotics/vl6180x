---
okf_version: "0.2"
---

# dept-of-scrapyard-robotics/vl6180x

VL6180X time-of-flight range and ambient light driver for `scrapyard-io/framework` 0.12. I2C, conjured from config, single shots or continuous, interrupts from GPIO1 by poll, wait or event loop.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - identity, requires, classes, boot, errors.
* [Measuring](measuring.md) - single shots, continuous and interleaved mode, how the chip starts and stops, limits, lux, live reference.
* [Interrupts](interrupts.md) - $tof->interrupts(): handlers, poll(), wait(), windows, GPIO1, the event loop and its mail, live reference.
* [Wiring config](wiring-config.md) - circuits.vl6180x keys, GPIO1 and XSHUT, the i2c() factory, provider merge, publish tag.

# Runbooks

* [Testing](runbooks/testing.md) - the suite from Packagist on PHP 8.4, 8.5 and 8.6, and the CI workflow.
* [Hardware smoke](runbooks/hardware-smoke.md) - the chip and its pins on fnk, through sketches in a bench app.

# Log

* [log.md](log.md)
