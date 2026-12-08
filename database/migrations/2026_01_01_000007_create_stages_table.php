<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stages', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('simulation_id');
            $table->enum('tournament', ['SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'SPLIT3', 'WORLDS', 'DCGI', 'EWC', 'LI']);
            $table->unsignedInteger('region_id')->nullable();
            $table->string('name', 80);
            $table->string('format', 40);
            $table->integer('stage_order')->default(0);

            $table->index('simulation_id', 'idx_stages_sim');
            $table->index('region_id', 'idx_stages_region');
            $table->foreign('simulation_id', 'fk_stages_sim')->references('id')->on('simulations')->cascadeOnDelete();
            $table->foreign('region_id', 'fk_stages_region')->references('id')->on('regions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stages');
    }
};
