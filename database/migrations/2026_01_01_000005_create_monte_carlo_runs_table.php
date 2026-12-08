<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monte_carlo_runs', function (Blueprint $table) {
            $table->increments('id');
            $table->string('label', 80)->nullable();
            $table->unsignedInteger('num_simulations');
            $table->unsignedInteger('progress')->default(0);
            $table->bigInteger('base_seed');
            $table->enum('status', ['pending', 'running', 'finished', 'failed'])->default('pending');
            $table->json('config')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monte_carlo_runs');
    }
};
