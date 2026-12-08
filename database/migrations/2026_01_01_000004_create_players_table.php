<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('team_id');
            $table->string('nickname', 40);
            $table->string('full_name', 80)->nullable();
            $table->enum('role', ['TOP', 'JUNGLE', 'MID', 'ADC', 'SUPPORT']);
            $table->boolean('is_starter')->default(true);
            $table->string('photo_path', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['team_id', 'nickname'], 'uq_players_team_nick');
            $table->foreign('team_id', 'fk_players_team')->references('id')->on('teams')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
