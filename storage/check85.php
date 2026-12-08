<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$simId = $argv[1] ?? 85;

// Find stages of Split 2 for this sim
$stages = DB::table('stages')->where('simulation_id', $simId)->orderBy('id')->get();
foreach ($stages as $s) {
    echo "STAGE #{$s->id} [{$s->tournament}] {$s->name} ({$s->format})\n";
}

// Look at Split 2 stages specifically
$split2 = $stages->where('tournament', 'SPLIT3');
foreach ($split2 as $stage) {
    echo "\n=== STAGE #{$stage->id} [{$stage->tournament}] {$stage->name} ({$stage->format}) ===\n";
    $standings = DB::table('standings')->where('stage_id', $stage->id)->orderBy('rank_position')->get();
    foreach ($standings as $st) {
        $t = DB::table('teams')->where('id', $st->team_id)->first();
        $diff = $st->game_wins - $st->game_losses;
        echo str_pad($st->rank_position, 3) . ' ' . str_pad($t->code, 8)
            . ' W' . $st->wins . ' L' . $st->losses
            . ' GW' . $st->game_wins . ' GL' . $st->game_losses
            . ' diff=' . $diff . "\n";
    }
    // Show matches of this stage involving KT and BRO
    $kt = DB::table('teams')->where('code', 'KT')->first();
    $bro = DB::table('teams')->where('code', 'BRO')->first();
    if ($kt && $bro) {
        echo "\n-- Matches of KT in this stage --\n";
        $ms = DB::table('matches')->where('stage_id', $stage->id)
            ->where(function ($q) use ($kt) { $q->where('team_a_id', $kt->id)->orWhere('team_b_id', $kt->id); })
            ->orderBy('id')->get();
        foreach ($ms as $m) {
            $a = DB::table('teams')->where('id', $m->team_a_id)->first();
            $b = DB::table('teams')->where('id', $m->team_b_id)->first();
            echo "  [{$m->round_name}] {$a->code} {$m->score_a} - {$m->score_b} {$b->code} (winner: "
                . ($m->winner_id == $m->team_a_id ? $a->code : $b->code) . ")\n";
        }
        echo "\n-- Matches of BRO in this stage --\n";
        $ms = DB::table('matches')->where('stage_id', $stage->id)
            ->where(function ($q) use ($bro) { $q->where('team_a_id', $bro->id)->orWhere('team_b_id', $bro->id); })
            ->orderBy('id')->get();
        foreach ($ms as $m) {
            $a = DB::table('teams')->where('id', $m->team_a_id)->first();
            $b = DB::table('teams')->where('id', $m->team_b_id)->first();
            echo "  [{$m->round_name}] {$a->code} {$m->score_a} - {$m->score_b} {$b->code} (winner: "
                . ($m->winner_id == $m->team_a_id ? $a->code : $b->code) . ")\n";
        }
        echo "\n-- Head to head KT vs BRO --\n";
        $h2h = DB::table('matches')->where('stage_id', $stage->id)
            ->where(function ($q) use ($kt, $bro) {
                $q->where(function ($qq) use ($kt, $bro) { $qq->where('team_a_id', $kt->id)->where('team_b_id', $bro->id); })
                  ->orWhere(function ($qq) use ($kt, $bro) { $qq->where('team_a_id', $bro->id)->where('team_b_id', $kt->id); });
            })->get();
        if (count($h2h) === 0) {
            echo "  (khong co tran nao giua KT va BRO)\n";
        }
        foreach ($h2h as $m) {
            $a = DB::table('teams')->where('id', $m->team_a_id)->first();
            $b = DB::table('teams')->where('id', $m->team_b_id)->first();
            echo "  [{$m->round_name}] {$a->short_name} {$m->score_a} - {$m->score_b} {$b->short_name}\n";
        }
    }
}
