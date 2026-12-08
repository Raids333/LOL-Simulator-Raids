<?php

namespace App\Simulation;

use App\Models\Team;
use Random\Engine\Mt19937;
use Random\Randomizer;

class MatchEngine
{
    private Randomizer $randomizer;

    public function __construct(int $seed)
    {
        $this->randomizer = new Randomizer(new Mt19937($seed));
    }

    /**
     * Calculate Elo win probability for Team A winning 1 game against Team B.
     */
    public function winProbability(int $ratingA, int $ratingB): float
    {
        return 1.0 / (1.0 + pow(10.0, ($ratingB - $ratingA) / 400.0));
    }

    /**
     * Calculate exact series and score probabilities for Bo1, Bo3, and Bo5 (Section 6.5).
     *
     * @return array<string, mixed>
     */
    public static function seriesProbabilities(int $ratingA, int $ratingB): array
    {
        $p = 1.0 / (1.0 + pow(10.0, ($ratingB - $ratingA) / 400.0));
        $q = 1.0 - $p;

        $bo3A20 = $p ** 2;
        $bo3A21 = 2.0 * ($p ** 2) * $q;
        $bo3B20 = $q ** 2;
        $bo3B21 = 2.0 * ($q ** 2) * $p;

        $bo5A30 = $p ** 3;
        $bo5A31 = 3.0 * ($p ** 3) * $q;
        $bo5A32 = 6.0 * ($p ** 3) * ($q ** 2);
        $bo5B30 = $q ** 3;
        $bo5B31 = 3.0 * ($q ** 3) * $p;
        $bo5B32 = 6.0 * ($q ** 3) * ($p ** 2);

        return [
            'game_a' => $p,
            'game_b' => $q,
            'bo1' => [
                'a' => $p,
                'b' => $q,
                'scores' => ['1-0' => $p, '0-1' => $q],
            ],
            'bo3' => [
                'a' => $bo3A20 + $bo3A21,
                'b' => $bo3B20 + $bo3B21,
                'scores' => [
                    '2-0' => $bo3A20,
                    '2-1' => $bo3A21,
                    '1-2' => $bo3B21,
                    '0-2' => $bo3B20,
                ],
            ],
            'bo5' => [
                'a' => $bo5A30 + $bo5A31 + $bo5A32,
                'b' => $bo5B30 + $bo5B31 + $bo5B32,
                'scores' => [
                    '3-0' => $bo5A30,
                    '3-1' => $bo5A31,
                    '3-2' => $bo5A32,
                    '2-3' => $bo5B32,
                    '1-3' => $bo5B31,
                    '0-3' => $bo5B30,
                ],
            ],
        ];
    }

    /**
     * Simulate a Bo1, Bo3, or Bo5 match game-by-game.
     *
     * @return array{score_a: int, score_b: int, winner_id: int, loser_id: int}
     */
    public function simulateMatch(Team $teamA, Team $teamB, int $bestOf = 3): array
    {
        return $this->simulateMatchByIds(
            (int) $teamA->id,
            (int) $teamA->rating,
            (int) $teamB->id,
            (int) $teamB->rating,
            $bestOf
        );
    }

    /**
     * Fast-path match simulation using scalar IDs and ratings (avoids Eloquent magic getters).
     *
     * @return array{score_a: int, score_b: int, winner_id: int, loser_id: int}
     */
    public function simulateMatchByIds(int $idA, int $ratingA, int $idB, int $ratingB, int $bestOf = 3): array
    {
        $targetWins = intdiv($bestOf, 2) + 1;
        $pA = 1.0 / (1.0 + pow(10.0, ($ratingB - $ratingA) / 400.0));

        $scoreA = 0;
        $scoreB = 0;

        while ($scoreA < $targetWins && $scoreB < $targetWins) {
            if ($this->randomizer->getFloat(0.0, 1.0) < $pA) {
                $scoreA++;
            } else {
                $scoreB++;
            }
        }

        $winnerId = $scoreA === $targetWins ? $idA : $idB;
        $loserId = $scoreA === $targetWins ? $idB : $idA;

        return [
            'score_a' => $scoreA,
            'score_b' => $scoreB,
            'winner_id' => $winnerId,
            'loser_id' => $loserId,
        ];
    }

    /**
     * Deterministically shuffle an array using the simulation's seeded RNG.
     *
     * @template T
     *
     * @param  array<int, T>  $items
     * @return array<int, T>
     */
    public function shuffle(array $items): array
    {
        return $this->randomizer->shuffleArray(array_values($items));
    }

    public function getInt(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }
}
