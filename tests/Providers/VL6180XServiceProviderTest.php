<?php

use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Providers\VL6180XServiceProvider;
use DeptOfScrapyardRobotics\Sensors\VL6180X\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Sensors\VL6180X\VL6180X;
use Voyager\Config\Repository;
use Voyager\NutsAndBolts\ServiceProvider;

it('registers the wiring config under the circuits tree, keeping what the app set', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository(['circuits' => ['vl6180x' => ['default_config' => 'bench']]]));

    (new VL6180XServiceProvider($app))->register();

    expect($app->make('config')->get('circuits.vl6180x.default_config'))->toBe('bench')
        ->and($app->make('config')->get('circuits.vl6180x.configs.i2c'))->toBe([
            'driver' => 'none', 'device' => '', 'slave' => 0x29,
            'gpio1' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0],
            'xshut' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 1],
            'range' => true, 'light' => false, 'period_ms' => 100, 'convergence_ms' => 30, 'averaging' => 48,
            'vhv_repeat_rate' => 255, 'gain' => 1, 'integration_ms' => 50, 'lux_per_count' => 0.32,
        ]);
});

it('publishes the config into config/circuits under the vl6180x-config tag', function (): void {
    $app = new ConfigPathVessel('/app/config');
    $app->registerInstance('config', new Repository);

    $provider = new VL6180XServiceProvider($app);
    $provider->register();
    $provider->boot();

    expect(ServiceProvider::pathsToPublish(VL6180XServiceProvider::class, 'vl6180x-config'))
        ->toBe([dirname(__DIR__, 2).'/config/vl6180x.php' => '/app/config/circuits/vl6180x.php']);
});

it('adds the chip to the circuit catalog when one is bound, and boots without one', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository);
    $app->registerInstance('circuit', $catalog = new CircuitRegistry);
    $bare = new ConfigPathVessel;
    $bare->registerInstance('config', new Repository);

    foreach ([$app, $bare] as $vessel) {
        $provider = new VL6180XServiceProvider($vessel);
        $provider->register();
        $provider->boot();
    }

    expect($catalog->listCircuits())->toBe(['vl6180x' => VL6180X::class])
        ->and($bare->isBound('circuit'))->toBeFalse();
});
