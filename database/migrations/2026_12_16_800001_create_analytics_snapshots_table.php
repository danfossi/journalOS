<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->string('period_type', 24);
            $table->date('from_date');
            $table->date('to_date');
            $table->string('methodology_version', 32)->default('1.0.0');
            $table->string('input_hash', 64);
            $table->json('payload');
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->index(['journal_id', 'period_type', 'from_date', 'to_date'], 'idx_analytics_snapshots_lookup');
            $table->index('input_hash', 'idx_analytics_snapshots_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_snapshots');
    }
};
