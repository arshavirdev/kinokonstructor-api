<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('aggregator_runs', function (Blueprint $table) {
            $table->id();
            // Set by the aggregator, so that a repeated report updates the same row.
            $table->string('external_id')->unique();
            $table->string('source')->index();
            $table->string('status', 20);
            $table->timestamp('started_at')->index();
            $table->timestamp('finished_at')->nullable();
            foreach (['found', 'known', 'processed', 'skipped', 'pending', 'failed', 'tokens_in', 'tokens_out'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->decimal('cost_rub', 12, 6)->default(0);
            $table->string('model')->nullable();
            $table->boolean('is_test')->default(false);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_runs');
    }
};
