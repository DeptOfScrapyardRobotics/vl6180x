---
type: Runbook
title: Hardware smoke
description: The VL6180X, GPIO1 and XSHUT on fnk, through sketches in a bench app booted with the real providers.
tags: [hardware, smoke, raspberry-pi, i2c, interrupts]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-22T16:00:00Z }
sources:
  - id: base
    resource: src/VL6180X.php
    title: VL6180X
---

# Rule

The Pest suite stays hardware-free. The chip is proven by a sketch in a scratch or bench app, never committed here.

# Bench

| Board | Bus | GPIO1 | XSHUT | Driver |
|---|---|---|---|---|
| Raspberry Pi `fnk` | I2C bus 1, 0x29 | GPIO 20, digital device 0 | GPIO 21, digital device 0 | `native` (`microscrap/scrapyard-linux`) |

# The app

A Venusian app with the framework, `microscrap/scrapyard-linux` and this package, and the published `config/circuits/vl6180x.php` naming `native`, device 1 and both pins.

1. Conjure, then `measure()` a few times, timed; GPIO1 is high after each.
2. Every gain; range alone; light alone.
3. Each of range, light and both, running for a second through `interrupts()->wait()`: a result every period.
4. `stop()` while it runs: it returns in a few milliseconds, GPIO1 is high and nothing more is delivered.
5. `measure()` while running, and it runs on.
6. A second `VL6180X` with no pins over the same bus while the first one runs: it boots, measures and polls.
7. Windows around the results, then away from them: nothing, then an event; a change of gain with a light window kept.
8. `attach(app(Loop::class))` for two seconds: one mail of each a period, no timer.
9. A hand brought up to the sensor and taken away, with the window moved in the handler: near, then far.

Expected numbers: [measuring](/measuring.md#live-reference), [interrupts](/interrupts.md#live-reference).

# Related

* [measuring](/measuring.md) · [interrupts](/interrupts.md)
