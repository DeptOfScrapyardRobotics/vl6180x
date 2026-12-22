<?php

use DeptOfScrapyardRobotics\Sensors\VL6180X\Enums\VL6180XI2CAddress;

/*
| conjure('vl6180x') builds the sensor from default_config, or the config named.
| Each key is a parameter of VL6180X::i2c(). GPIO1 is the interrupt pin and XSHUT
| the reset; each is used only when enabled. light is off until turned on here: a
| board sold as a VL6180X can carry the range-only VL6180, which reads 0 lux, and
| measuring both slows range. period_ms is how often start()
| measures, 10 to 2550; convergence_ms, 1 to 63, is the longest a range looks for
| its target; averaging and vhv_repeat_rate are 0 to 255; gain is 1, 1.25, 1.67,
| 2.5, 5, 10, 20 or 40; integration_ms is 1 to 464; lux_per_count is 0.32 with no
| glass over the sensor.
*/
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'none',
            'device' => '',
            'slave' => VL6180XI2CAddress::DEFAULT->value,
            'gpio1' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0],
            'xshut' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 1],
            'range' => true,
            'light' => false,
            'period_ms' => 100,
            'convergence_ms' => 30,
            'averaging' => 48,
            'vhv_repeat_rate' => 255,
            'gain' => 1,
            'integration_ms' => 50,
            'lux_per_count' => 0.32,
        ],
    ],
];
