<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('region_id');
            $table->string('code', 10)->unique('uq_teams_code');
            $table->string('name', 60);
            $table->integer('rating');
            $table->boolean('is_guest')->default(false);
            $table->string('logo_path', 255)->nullable();

            $table->index('region_id', 'idx_teams_region');
            $table->foreign('region_id', 'fk_teams_region')->references('id')->on('regions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
