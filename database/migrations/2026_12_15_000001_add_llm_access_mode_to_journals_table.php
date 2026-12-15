<?php

declare(strict_types=1);

use App\Enums\LlmAccessMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('journals', function (Blueprint $table): void {
            $table->string('llm_access_mode')
                ->default(LlmAccessMode::NONE->value)
                ->after('has_llm_access');
        });

        DB::table('journals')
            ->where('has_llm_access', true)
            ->update([
                'llm_access_mode' => LlmAccessMode::READ->value,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journals', function (Blueprint $table): void {
            $table->dropColumn('llm_access_mode');
        });
    }
};
