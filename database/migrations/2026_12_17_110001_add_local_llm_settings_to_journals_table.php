<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('journals', function (Blueprint $table): void {
            $table->boolean('local_llm_enabled')->default(false)->after('llm_access_key');
            $table->string('local_llm_provider', 32)->default('ollama')->after('local_llm_enabled');
            $table->string('local_llm_endpoint', 255)->nullable()->after('local_llm_provider');
            $table->string('local_llm_model', 120)->nullable()->after('local_llm_endpoint');
            $table->text('local_llm_api_key')->nullable()->after('local_llm_model');
            $table->unsignedSmallInteger('local_llm_timeout')->default(60)->after('local_llm_api_key');
        });
    }

    public function down(): void
    {
        Schema::table('journals', function (Blueprint $table): void {
            $table->dropColumn([
                'local_llm_enabled',
                'local_llm_provider',
                'local_llm_endpoint',
                'local_llm_model',
                'local_llm_api_key',
                'local_llm_timeout',
            ]);
        });
    }
};
