<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standings', function (Blueprint $table) {
            $table->unsignedInteger('stage_id');
            $table->unsignedInteger('team_id');
            $table->unsignedSmallInteger('wins')->default(0);
            $table->unsignedSmallInteger('losses')->default(0);
            $table->unsignedSmallInteger('game_wins')->default(0);
            $table->unsignedSmallInteger('game_losses')->default(0);
            $table->unsignedTinyInteger('rank_position')->nullable();

            $table->primary(['stage_id', 'team_id']);
            $table->index('team_id', 'idx_standings_team');
            $table->foreign('stage_id', 'fk_standings_stage')->references('id')->on('stages')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_standings_team')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standings');
    }
};
