<?php

namespace Tests\Unit;

use App\Models\Team;
use App\Simulation\MatchEngine;
use PHPUnit\Framework\TestCase;

class MatchEngineTest extends TestCase
{
    public function test_elo_win_probability(): void
    {
        $engine = new MatchEngine(12345);

        $this->assertEqualsWithDelta(0.5, $engine->winProbability(1400, 1400), 1e-9);
        $this->assertGreaterThan(0.5, $engine->winProbability(1600, 1400));
        $this->assertEqualsWithDelta(
            1.0,
            $engine->winProbability(1610, 1611) + $engine->winProbability(1611, 1610),
            1e-9
        );
    }

    public function test_seeded_match_is_reproducible_and_valid_scores(): void
    {
        $teamA = new Team(['id' => 1, 'rating' => 1600]);
        $teamA->id = 1;
        $teamB = new Team(['id' => 2, 'rating' => 1400]);
        $teamB->id = 2;

        $e1 = new MatchEngine(999);
        $e2 = new MatchEngine(999);

        for ($i = 0; $i < 20; $i++) {
            $r1 = $e1->simulateMatch($teamA, $teamB, 5);
            $r2 = $e2->simulateMatch($teamA, $teamB, 5);

            $this->assertSame($r1, $r2);
            $this->assertSame(3, max($r1['score_a'], $r1['score_b']));
            $this->assertLessThanOrEqual(2, min($r1['score_a'], $r1['score_b']));
        }
    }

    public function test_series_probabilities_sum_to_one_and_are_symmetric(): void
    {
        $ab = MatchEngine::seriesProbabilities(1610, 1451);
        $ba = MatchEngine::seriesProbabilities(1451, 1610);

        foreach (['bo1', 'bo3', 'bo5'] as $fmt) {
            $this->assertEqualsWithDelta(1.0, array_sum($ab[$fmt]['scores']), 1e-9);
            $this->assertEqualsWithDelta(1.0, $ab[$fmt]['a'] + $ab[$fmt]['b'], 1e-9);
            $this->assertEqualsWithDelta(1.0, $ab[$fmt]['a'] + $ba[$fmt]['a'], 1e-9);
        }
    }
}
