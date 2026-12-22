---
type: Module
title: Package
description: VL6180X range and light driver for scrapyard-io/framework 0.12 — identity, requires, classes, boot, errors.
resource: src/
tags: [overview, sensor, i2c, vl6180x]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-22T16:00:00Z }
sources:
  - id: base
    resource: src/VL6180X.php
    title: VL6180X
  - id: settings
    resource: src/VL6180XSettings.php
    title: VL6180XSettings
  - id: exception
    resource: src/VL6180XException.php
    title: VL6180XException
---

# Identity

`dept-of-scrapyard-robotics/vl6180x` 0.12.0, namespace `DeptOfScrapyardRobotics\Sensors\VL6180X\`, catalog slug `vl6180x`. Requires `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts` ^0.12.0 and `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel` ^0.12.0. `gpio/digital` (the pins) and `venusian-voyager/io-pools` (the loop) are suggested.

# Classes

| Class | Role |
|---|---|
| `VL6180X` | `Bootable` + `Sensor`: `measure()`, `start()`, `stop()`, `running()`, `results()`, `configure()`, `watchRange()`, `watchLight()`, `unwatch()`, `rangeWindow()`, `lightWindow()`, `watched()`, `clearInterrupts()`, `interrupts()`[^base] |
| `VL6180XInterrupts` | the dispatcher: `on()`, `off()`, `poll()`, `wait()`, `attach()`, `detach()`; see [interrupts](/interrupts.md) |
| `VL6180XInterruptEvent` | one interrupt that fired, a `NamedSignal` with its result |
| `VL6180XSettings` | everything the chip is told, checked, and the times it works out to[^settings] |
| `VL6180XReading` | `range`, `light`, each null when not enabled, and the interrupt flags read with them |
| `VL6180XRange`, `VL6180XLight` | one result: millimetres or null and an error; counts, lux, saturated and an error |
| `Breakouts\*` | GPIO1 mode, interrupt config and status, range and light status |
| `VL6180XTransport` | register reads and writes as checked transactions; `interruptPin()`, `shutdownPin()`, `reset()` |

# Boot

1. XSHUT low, then high, and 2 ms for the MCU, when it is wired.
2. The model ID must be `0xB4`.
3. Fresh out of reset: ST's 30 private registers (AN4545), then the flag is cleared. Otherwise the chip is stopped, whatever an earlier program left it doing.
4. The settings, with one temperature recalibration, which the chip takes only while stopped.

13 ms on fnk with XSHUT wired.

# Errors

`VL6180XException` (→ `CircuitException`)[^exception]: `notConnected`, `refused`, `busCannotSend`, `wrongChip`, `notBooted`, `noResult`, `notStarted`, `stillMeasuring`, `nothingEnabled`, `notMeasuring`, `unsupported`, `periodTooShort`, `windowOutOfRange`.

# Related

* [measuring](/measuring.md) · [interrupts](/interrupts.md) · [wiring config](/wiring-config.md)

[^base]: VL6180X
[^settings]: VL6180XSettings
[^exception]: VL6180XException
