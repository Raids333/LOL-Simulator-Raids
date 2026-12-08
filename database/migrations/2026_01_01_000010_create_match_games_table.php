<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_games', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('match_id');
            $table->unsignedTinyInteger('game_no');
            $table->unsignedInteger('winner_id');

            $table->unique(['match_id', 'game_no'], 'uq_match_game');
            $table->index('winner_id', 'idx_games_winner');
            $table->foreign('match_id', 'fk_games_match')->references('id')->on('matches')->cascadeOnDelete();
            $table->foreign('winner_id', 'fk_games_winner')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_games');
    }
};
