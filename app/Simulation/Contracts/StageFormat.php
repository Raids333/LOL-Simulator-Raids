<?php

namespace App\Simulation\Contracts;

use App\Models\Stage;
use App\Simulation\MatchEngine;

interface StageFormat
{
    /**
     * Execute the stage format, persisting matches, standings, and returning ordered results.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array;
}
