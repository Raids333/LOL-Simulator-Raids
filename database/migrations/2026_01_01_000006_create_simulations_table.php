<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulations', function (Blueprint $table) {
            $table->increments('id');
            $table->bigInteger('seed');
            $table->enum('status', ['pending', 'running', 'finished', 'failed'])->default('pending');
            $table->unsignedInteger('monte_carlo_run_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('monte_carlo_run_id', 'idx_sim_mc');
            $table->foreign('monte_carlo_run_id', 'fk_sim_mc')->references('id')->on('monte_carlo_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulations');
    }
};
