---
type: Guide
title: Measuring
description: Single shots, continuous and interleaved mode, how the chip starts and stops, the period limits, lux, and what the chip on fnk did.
resource: src/VL6180X.php
tags: [range, light, lux, continuous, interleaved]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-22T16:00:00Z }
sources:
  - id: base
    resource: src/VL6180X.php
    title: VL6180X
  - id: settings
    resource: src/VL6180XSettings.php
    title: VL6180XSettings
  - id: datasheet
    resource: https://www.st.com/resource/en/datasheet/vl6180x.pdf
    title: VL6180X datasheet, DocID026171 Rev 6
---

# Single shots

`measure()` writes the start bit for light, waits for its new-sample flag, then does the same for range: the chip does one measurement at a time.[^base] The results are read as one block, `RESULT__RANGE_STATUS` (0x04D) to `RESULT__RANGE_VAL` (0x062), 22 bytes. On a running chip it stops, measures and starts again.

# Continuous

`start()` writes 3 to a start register. With range and light both enabled that is interleaved mode (0x2A3 = 1), started from the light side: light, range straight after, again every light period.[^datasheet] The driver writes one `period_ms` to both period registers.

Status bit 0 of a side is "ready for a command". A running chip is never ready on the side it was started from, measuring or not.

# Starting and stopping, as seen on the chip

| Written | What followed |
|---|---|
| 3, then status | reads as ready for up to 1 ms, until the chip takes the start |
| 1 to the running side | ready within a millisecond, no flag after |
| 0, the datasheet's way | one more measurement first, up to 926 ms later at a period of 1000 |

So `start()` waits until the side reads busy, and `stop()` writes the start bit. For a chip an earlier program left running, boot picks the side that is not ready, light when both are.

# Limits

The period must hold the measurements: `(convergence + 5) + 1.1 × integration ≤ 0.9 × period`, without the half that is off (datasheet 2.4.4).[^settings] The defaults, 30, 50 and 100 ms, are the datasheet's own example and meet it exactly. Range alone runs at 40 ms, light alone at 70.

# Range

0 to about 200 mm. A result with an error code has no distance: the register then reads 255, or 0 for an underflow, and the driver gives null.

# Lux

`counts × lux_per_count / gain × 100 / integration_ms`, with the gains ST measured (table 14: 10 is 10.32).[^datasheet] 0.32 lux a count is for a sensor with no glass over it.

# Live reference

The chip on fnk, 2026-12-22, a hand moved over it, the sensor uncovered in a lit room.

| | |
|---|---|
| `measure()`, both, defaults | 80 to 82 ms; 28 to 37 mm |
| `measure()`, range alone | 31 ms |
| Running, range, 40 ms | a result every 36.7 to 39.8 ms |
| Running, light or both, 100 ms | a result of each every 95 ms; range 94 to 97 |
| `stop()` while running | about 2 ms, no flag after |
| Range, a hand brought down and taken away | 4 to 111 mm following it, no distance when clear |
| Light, gain 1 and 10, 100 ms | 0 counts |
| Light, gain 40, 100 and 400 ms | 3 and 12 counts, 0.02 lx, no error: this module's light side does not see the room, so lux is unproven |

The chip's clock is about 5 percent fast against the period it is given.

# Related

* [interrupts](/interrupts.md) · [wiring config](/wiring-config.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^base]: VL6180X
[^settings]: VL6180XSettings
[^datasheet]: VL6180X datasheet
