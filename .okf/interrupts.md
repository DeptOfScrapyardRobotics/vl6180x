---
type: Guide
title: Interrupts
description: Results and windows through $tof->interrupts() — handlers, poll(), wait(), GPIO1, and the event loop, where a wired pin wakes it, a sampled or unwired one gets a timer, and every event is mailed.
resource: src/VL6180XInterrupts.php
tags: [interrupts, gpio1, range, light, event-loop, mail]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-22T16:00:00Z }
sources:
  - id: interrupts
    resource: src/VL6180XInterrupts.php
    title: VL6180XInterrupts
  - id: event
    resource: src/VL6180XInterruptEvent.php
    title: VL6180XInterruptEvent
  - id: function
    resource: src/Enums/VL6180XInterruptFunction.php
    title: VL6180XInterruptFunction
  - id: datasheet
    resource: https://www.st.com/resource/en/datasheet/vl6180x.pdf
    title: VL6180X datasheet, DocID026171 Rev 6
---

# What fires

While the chip runs, each enabled side interrupts for every result, or with `watchRange($low, $high)` in millimetres or `watchLight($low, $high)` in lux, for results outside the window. `FAULT` is a laser safety or PLL fault.[^function] `unwatch()` drops the windows. `watched()` lists what can fire, and is empty while the chip is stopped.

A range with no target reads 255 inside the chip: outside `(0, 120)`, inside `(100, 255)`.

Windows are written under the chip's grouped parameter hold, so a running chip takes the thresholds and the mode together, at its next measurement.[^datasheet]

# One check

One read of the results tells what fired and gives the result. Everything it reports is cleared, then each becomes an event, then runs its handlers.[^interrupts] The clear names only what was read: one that fires between the read and the clear keeps the pin low and gives no new edge, so while a wired pin is still low it reads again, at most eight times. A flag of a mode no longer in force, from the measurement under way when a window was set or dropped, is cleared and not delivered. A handler that stops the chip ends the check.

An event's reading holds only the side it is about: in interleaved mode the other is from another round.[^event]

| Call | Waits | Reads the chip |
|---|---|---|
| `poll()` | never | when a wired pin fell or sits low, or always with no pin; never while the chip is stopped |
| `wait($timeout_ms)` | until something fires or the timeout | with the pin wired it waits in the pin's `listen()`; otherwise every `$poll_interval_us` (1 ms) |

# On the event loop

`attach($loop, $interval_s = 0.01)` puts the dispatcher on the loop under its name, as a `Wakeable` and `Pumpable` resource. A pin whose transport `WakesOnEdges` wakes the loop itself. While the chip runs with a pin that cannot, or none, a timer named `<name>.sampler` checks every `$interval_s`; `start()`, `stop()` and `configure()` add or remove it (`rerouted()`). Every event is mailed as `<name>.range`, `<name>.light` or `<name>.fault`. `detach()` takes both off, and `close()` calls it.

# Live reference

The chip on fnk, 2026-12-22, GPIO1 on GPIO 20.

| | |
|---|---|
| On the loop, both, 100 ms, 2 s | 21 `range` and 21 `light` mailed, one wake, no timer |
| Pin edge to the handler | at most 1.2 ms |
| Windows around both results | nothing in 500 ms, pin high |
| Range outside `(200, 255)` | `range` at 29 mm |
| Light below its window | `light` |
| Gain 1 to 10 with a light window around the result | nothing in 400 ms |
| No pin | `wait()` found each result by polling |

# Related

* [measuring](/measuring.md) · [wiring config](/wiring-config.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^interrupts]: VL6180XInterrupts
[^event]: VL6180XInterruptEvent
[^function]: VL6180XInterruptFunction
[^datasheet]: VL6180X datasheet
