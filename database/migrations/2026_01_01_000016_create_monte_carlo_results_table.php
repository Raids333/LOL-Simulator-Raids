<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monte_carlo_results', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('run_id');
            $table->unsignedInteger('team_id');
            $table->enum('tournament', ['SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'SPLIT3', 'WORLDS', 'DCGI', 'EWC', 'LI']);
            $table->unsignedInteger('appearances')->default(0);
            $table->unsignedInteger('advanced_count')->default(0);
            $table->unsignedInteger('finals_count')->default(0);
            $table->unsignedInteger('titles')->default(0);
            $table->unsignedBigInteger('placement_sum')->default(0);

            $table->unique(['run_id', 'team_id', 'tournament'], 'uq_mc_result');
            $table->index('team_id', 'idx_mc_team');
            $table->foreign('run_id', 'fk_mcres_run')->references('id')->on('monte_carlo_runs')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_mcres_team')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monte_carlo_results');
    }
};
