<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$simId = $argv[1] ?? 85;

// LCS teams CP totals (sim 85), excluding Worlds teams LYON/TLAW/C9 (LCS1/2/3)
// world seeds for sim 85: LYON, TLAW, C9
$worldsLcs = [35, 36, 37]; // LYON TLAW C9
$rows = DB::table('championship_points as cp')
    ->join('teams as t','t.id','=','cp.team_id')
    ->where('cp.simulation_id', $simId)
    ->where('t.region_id', 4)
    ->select('cp.team_id','t.code', DB::raw('SUM(cp.points) as total'))
    ->groupBy('cp.team_id','t.code')->get();

echo "=== LCS CP totals ===\n";
foreach ($rows as $r) {
    $inWorlds = in_array($r->team_id, $worldsLcs) ? ' (Worlds)' : '';
    echo str_pad($r->code, 6) . " total=" . $r->total . $inWorlds . "\n";
}

echo "\n=== Split 3 placements LCS ===\n";
// compute like getSplit3Placements: playoffs stage 4013, then regular
$stages = DB::table('stages')->where('simulation_id',$simId)->where('tournament','SPLIT3')->where('region_id',4)->orderBy('stage_order','desc')->get();
$places = [];
foreach ($stages as $st) {
    if ($st->format === 'DOUBLE_ELIM') {
        // use stagePlacementOrder — but easier: order playoff teams by results
        // print matches of 4013 to determine placement
    }
}
$ms = DB::table('matches')->where('stage_id', 4013)->orderBy('id')->get();
foreach ($ms as $m) {
    $a = DB::table('teams')->where('id', $m->team_a_id)->first();
    $b = DB::table('teams')->where('id', $m->team_b_id)->first();
    $w = $m->winner_id ? DB::table('teams')->where('id', $m->winner_id)->first()->code : '-';
    echo "  [{$m->bracket_slot}] {$a->code} {$m->score_a}-{$m->score_b} {$b->code} (winner $w)\n";
}
