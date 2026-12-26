<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intelligence_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scenario_uuid', 64)->unique();
            $table->string('scenario_type', 64);
            $table->string('title', 255);
            $table->date('baseline_from')->nullable();
            $table->date('baseline_to')->nullable();
            $table->unsignedInteger('horizon_weeks')->default(12);
            $table->json('variables_modified');
            $table->json('assumptions');
            $table->json('constraints')->nullable();
            $table->string('simulation_method', 40)->default('statistical_model');
            $table->json('baseline_metrics');
            $table->json('expected_outcomes');
            $table->json('uncertainty_bounds');
            $table->json('risks_and_tradeoffs')->nullable();
            $table->json('supporting_evidence')->nullable();
            $table->text('disclaimer');
            $table->timestamps();

            $table->index(['journal_id', 'scenario_type']);
            $table->index(['journal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_scenarios');
    }
};
