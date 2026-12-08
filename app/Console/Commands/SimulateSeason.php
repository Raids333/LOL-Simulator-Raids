<?php

namespace App\Console\Commands;

use App\Models\GameMatch;
use App\Models\MonteCarloResult;
use App\Models\MonteCarloRun;
use App\Simulation\MonteCarloRunner;
use App\Simulation\SeasonOrchestrator;
use Illuminate\Console\Command;

class SimulateSeason extends Command
{
    protected $signature = 'lol:simulate
                            {--seed= : Seed cho bo sinh ngau nhien}
                            {--monte-carlo=1 : So lan chay mo phong de thong ke xac suat vo dich}
                            {--persist : Luu chi tiet tung tran vao DB khi chay Monte Carlo}';

    protected $description = 'Mo phong mua giai LMHT 2026 (Split 1 -> First Stand -> Split 2 -> MSI -> EWC -> Split 3 -> Worlds + DCGI)';

    public function handle(SeasonOrchestrator $orchestrator, MonteCarloRunner $mcRunner): int
    {
        $runs = max(1, (int) $this->option('monte-carlo'));
        $baseSeed = $this->option('seed') !== null ? (int) $this->option('seed') : null;

        if ($runs === 1) {
            $sim = $orchestrator->runFullSeason($baseSeed);
            $this->info("Hoan thanh mo phong #{$sim->id} (seed={$sim->seed})");

            $worldsStage = $sim->stages()->where('tournament', 'WORLDS')->where('format', 'SINGLE_ELIM')->first();
            $finalMatch = $worldsStage?->matches()->where('bracket_slot', 'FINAL')->first();
            if ($finalMatch && $finalMatch->winner) {
                $this->info("Nha vo dich Worlds 2026: {$finalMatch->winner->name} ({$finalMatch->winner->code})");
            }

            $dcgiStage = $sim->stages()->where('tournament', 'DCGI')->where('format', 'SINGLE_ELIM')->first();
            $dcgiFinal = $dcgiStage?->matches()->where('bracket_slot', 'FINAL')->first();
            if ($dcgiFinal && $dcgiFinal->winner) {
                $this->info("Nha vo dich DCGI 2026: {$dcgiFinal->winner->name} ({$dcgiFinal->winner->code})");
            }

            $ewcStage = $sim->stages()->where('tournament', 'EWC')->where('format', 'SINGLE_ELIM')->first();
            $ewcFinal = $ewcStage?->matches()->where('bracket_slot', 'FINAL')->first();
            if ($ewcFinal && $ewcFinal->winner) {
                $this->info("Nha vo dich EWC 2026: {$ewcFinal->winner->name} ({$ewcFinal->winner->code})");
            }
            $this->info('Tong so tran dau: '.GameMatch::whereIn('stage_id', $sim->stages()->pluck('id'))->count());

            return self::SUCCESS;
        }

        $seed = $baseSeed ?? random_int(1, 1_999_999_000);
        $persist = (bool) $this->option('persist');
        $this->info("Dang chay Monte Carlo {$runs} mua giai (base_seed={$seed})...");

        $run = MonteCarloRun::create([
            'label' => "CLI Monte Carlo {$runs} mua",
            'num_simulations' => $runs,
            'progress' => 0,
            'base_seed' => $seed,
            'status' => 'pending',
            'config' => ['persist_simulations' => $persist],
        ]);

        $t0 = microtime(true);
        $mcRunner->execute($run);
        $elapsed = round(microtime(true) - $t0, 3);

        $this->info("Hoan thanh Run #{$run->id} trong {$elapsed}s.");
        $this->newLine();

        $results = MonteCarloResult::with('team')
            ->where('run_id', $run->id)
            ->where('tournament', 'WORLDS')
            ->where('titles', '>', 0)
            ->orderByDesc('titles')
            ->get();

        $rows = [];
        foreach ($results as $r) {
            $t = $r->team;
            $pct = round(($r->titles / $runs) * 100, 2);
            $avgPlace = $r->appearances > 0 ? round($r->placement_sum / $r->appearances, 2) : '-';
            $rows[] = [$t->code, $t->name, $t->rating, $r->titles, "{$pct}%", $avgPlace];
        }

        $this->table(['Ma', 'Doi', 'Rating', 'So lan vo dich', 'Ty le', 'Hang TB'], $rows);

        return self::SUCCESS;
    }
}
