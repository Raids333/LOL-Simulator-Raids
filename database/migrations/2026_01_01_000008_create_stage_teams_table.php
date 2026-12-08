<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_teams', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('stage_id');
            $table->unsignedInteger('team_id');
            $table->unsignedTinyInteger('seed')->nullable();
            $table->string('group_name', 30)->nullable();
            $table->string('source', 80)->nullable();

            $table->unique(['stage_id', 'team_id'], 'uq_stage_team');
            $table->index('team_id', 'idx_stage_teams_team');
            $table->foreign('stage_id', 'fk_stage_teams_stage')->references('id')->on('stages')->cascadeOnDelete();
            $table->foreign('team_id', 'fk_stage_teams_team')->references('id')->on('teams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_teams');
    }
};
