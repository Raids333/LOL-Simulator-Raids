<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$simId = $argv[1] ?? 85;

// Verify final Split 3 placement order as recorded by the system
echo "=== simulation_results structure ===\n";
print_r(array_map(fn($c) => $c->Field, DB::select('SHOW COLUMNS FROM simulation_results')));

echo "\n=== LCK Split 3 final placement (v_match_history or simulation_results) ===\n";
$cols = array_map(fn($c) => $c->Field, DB::select('SHOW COLUMNS FROM simulation_results'));
print_r($cols);
