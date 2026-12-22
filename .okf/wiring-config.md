---
type: Module
title: Wiring config
description: circuits.vl6180x keys, GPIO1 and XSHUT, the i2c() factory, provider merge, publish tag.
resource: config/
tags: [config, conjure, catalog]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-22T16:00:00Z }
sources:
  - id: factory
    resource: src/Concerns/ConjuresVL6180X.php
    title: ConjuresVL6180X
  - id: provider
    resource: src/Providers/VL6180XServiceProvider.php
    title: VL6180XServiceProvider
---

# Keys

`config/vl6180x.php` has `default_config` and `configs.i2c`, whose keys are exactly `i2c()`'s parameters[^factory]:

| Key | Default | Takes |
|---|---|---|
| `driver`, `device` | `'none'`, `''` | the I2C driver and bus |
| `slave` | `0x29` | the address the chip answers at after every reset |
| `gpio1`, `xshut` | `['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0 or 1]` | the digital driver, its device and the pin; used only when enabled |
| `range`, `light` | `true`, `false` | what is measured; at least one. Light is off until the app turns it on |
| `period_ms` | `100` | 10 to 2550, rounded up to a step of 10 |
| `convergence_ms` | `30` | 1 to 63 |
| `averaging` | `48` | 0 to 255 |
| `vhv_repeat_rate` | `255` | 0 to 255 |
| `gain` | `1` | 1, 1.25, 1.67, 2.5, 5, 10, 20, 40 |
| `integration_ms` | `50` | 1 to 464 |
| `lux_per_count` | `0.32` | above 0 |
| `boot_now` | `true` (not in the file) | whether conjuring boots it |

A value the chip cannot take, or a period too short for its measurements, throws before the bus is touched.

# Provider

`register()` merges the file under `circuits.vl6180x`. `boot()` publishes it under the `vl6180x-config` tag to `config/circuits/vl6180x.php`, and, when `circuit` is bound, catalogs `vl6180x`.[^provider]

# Factory

`i2c()` resolves `gpio.i2c` from the container, shares a bus the app already connected, or connects it. It then does the same with `gpio.digital` for GPIO1, with `LineBias::PULL_UP`, and XSHUT. The bus comes first, so pins on an FT232H ride its context. On a Raspberry Pi 5 the header's pins are on device 0 (`pinctrl-rp1`).

# Related

* [overview](/overview.md) · [interrupts](/interrupts.md)

[^factory]: ConjuresVL6180X
[^provider]: VL6180XServiceProvider
