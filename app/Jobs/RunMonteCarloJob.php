<?php

namespace App\Jobs;

use App\Models\MonteCarloRun;
use App\Simulation\MonteCarloRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunMonteCarloJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(
        public int $monteCarloRunId,
    ) {}

    public function handle(MonteCarloRunner $runner): void
    {
        $run = MonteCarloRun::find($this->monteCarloRunId);
        if (! $run || $run->status === 'finished') {
            return;
        }

        $runner->execute($run);
    }
}
