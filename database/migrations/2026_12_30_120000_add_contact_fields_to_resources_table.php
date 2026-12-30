<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->string('website')->nullable();
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            // Filled in only for the cards collected from other sites.
            $table->text('source_url')->nullable();
            $table->string('source_key', 40)->nullable()->unique();
            // Values last read from the source: a field that differs from them was edited by hand.
            $table->jsonb('source_data')->nullable();
        });

        // Collected cards deleted by hand, so that the monthly run does not bring them back.
        Schema::create('deleted_resource_sources', function (Blueprint $table) {
            $table->string('source_key', 40)->primary();
            $table->timestamp('created_at')->useCurrent();
        });

        $this->renameCategory('Трюковые Съемки', 'Трюковые съемки');
    }

    public function down()
    {
        $this->renameCategory('Трюковые съемки', 'Трюковые Съемки');

        Schema::dropIfExists('deleted_resource_sources');
        Schema::table('resources', function (Blueprint $table) {
            $table->dropColumn(['website', 'address', 'phone', 'source_url', 'source_key', 'source_data']);
        });
    }

    private function renameCategory(string $from, string $to): void
    {
        foreach (DB::table('resources')->whereJsonContains('category', $from)->get(['id', 'category']) as $row) {
            $categories = array_map(fn ($name) => $name === $from ? $to : $name, json_decode($row->category, true));
            DB::table('resources')->where('id', $row->id)
                ->update(['category' => json_encode($categories, JSON_UNESCAPED_UNICODE)]);
        }
    }
};
