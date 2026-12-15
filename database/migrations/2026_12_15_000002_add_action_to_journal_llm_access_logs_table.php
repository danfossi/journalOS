<?php

declare(strict_types=1);

use App\Enums\LlmAccessAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('journal_llm_access_logs', function (Blueprint $table): void {
            $table->string('action')
                ->default(LlmAccessAction::READ->value)
                ->after('journal_id');
            $table->unsignedSmallInteger('requested_year')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_llm_access_logs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('requested_year')->nullable(false)->change();
            $table->dropColumn('action');
        });
    }
};
