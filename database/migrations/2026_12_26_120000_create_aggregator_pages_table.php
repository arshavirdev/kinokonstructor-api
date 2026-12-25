<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Pages the aggregator gave up on. It sends the whole list after each run.
        Schema::create('aggregator_pages', function (Blueprint $table) {
            $table->id();
            $table->string('source');
            $table->text('url');
            $table->text('title')->nullable();
            $table->text('reason');
            $table->timestamp('review_since')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregator_pages');
    }
};
