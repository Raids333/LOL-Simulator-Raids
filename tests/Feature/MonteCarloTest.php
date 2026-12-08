<?php

namespace Tests\Feature;

use App\Jobs\RunMonteCarloJob;
use App\Models\MonteCarloResult;
use App\Models\MonteCarloRun;
use App\Models\User;
use Database\Seeders\LolSimulatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonteCarloTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LolSimulatorSeeder::class);
    }

    public function test_post_monte_carlo_dispatches_queue_job_and_returns_status_endpoint(): void
    {
        Queue::fake();
        $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

        $res = $this->actingAs($admin)->post(route('statistics.monte-carlo'), [
            'label' => 'Test Batch 25',
            'runs' => 25,
            'base_seed' => 10000,
        ]);

        $run = MonteCarloRun::firstOrFail();
        $this->assertSame('Test Batch 25', $run->label);
        $this->assertSame(25, $run->num_simulations);
        $this->assertSame(0, $run->progress);
        $this->assertSame('pending', $run->status);

        $res->assertRedirect(route('statistics.index', ['run_id' => $run->id]));

        Queue::assertPushed(RunMonteCarloJob::class, function (RunMonteCarloJob $job) use ($run) {
            return $job->monteCarloRunId === $run->id;
        });

        $this->getJson(route('statistics.monte-carlo.status', $run->id))
            ->assertOk()
            ->assertJson([
                'id' => $run->id,
                'status' => 'pending',
                'progress' => 0,
                'num_simulations' => 25,
                'percent' => 0.0,
            ]);

        // Progress UI renders when pending/running
        $this->get(route('statistics.index', ['run_id' => $run->id]))
            ->assertOk()
            ->assertSee('mc-progress-box');
    }

    public function test_run_monte_carlo_job_stores_isolated_results_per_run(): void
    {
        $runA = MonteCarloRun::create([
            'label' => 'Run A',
            'num_simulations' => 5,
            'progress' => 0,
            'base_seed' => 1111,
            'status' => 'pending',
        ]);
        $runB = MonteCarloRun::create([
            'label' => 'Run B',
            'num_simulations' => 5,
            'progress' => 0,
            'base_seed' => 2222,
            'status' => 'pending',
        ]);

        app()->call([new RunMonteCarloJob($runA->id), 'handle']);
        app()->call([new RunMonteCarloJob($runB->id), 'handle']);

        $runA->refresh();
        $runB->refresh();

        $this->assertSame('finished', $runA->status);
        $this->assertSame(5, $runA->progress);
        $this->assertNotNull($runA->started_at);
        $this->assertNotNull($runA->finished_at);

        $this->assertSame('finished', $runB->status);
        $this->assertSame(5, $runB->progress);

        $worldsTitlesA = (int) MonteCarloResult::where('run_id', $runA->id)
            ->where('tournament', 'WORLDS')
            ->sum('titles');
        $worldsTitlesB = (int) MonteCarloResult::where('run_id', $runB->id)
            ->where('tournament', 'WORLDS')
            ->sum('titles');

        $this->assertSame(5, $worldsTitlesA);
        $this->assertSame(5, $worldsTitlesB);

        $this->get(route('statistics.index', ['run_id' => $runA->id]))
            ->assertOk()
            ->assertSee('Run A')
            ->assertDontSee('mc-progress-box');
    }

    public function test_cli_lol_simulate_monte_carlo_creates_run(): void
    {
        $this->artisan('lol:simulate', ['--monte-carlo' => 5, '--seed' => 3333])
            ->assertExitCode(0);

        $run = MonteCarloRun::latest('id')->firstOrFail();
        $this->assertSame('finished', $run->status);
        $this->assertSame(5, $run->progress);
        $this->assertSame(5, (int) MonteCarloResult::where('run_id', $run->id)->where('tournament', 'WORLDS')->sum('titles'));
    }
}
