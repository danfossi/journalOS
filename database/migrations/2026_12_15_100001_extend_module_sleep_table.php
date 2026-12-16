<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('module_sleep', function (Blueprint $table): void {
            $table->text('sleep_quality')->nullable()->after('sleep_duration_in_minutes');
            $table->text('awakenings')->nullable()->after('sleep_quality');
            $table->text('nap_minutes')->nullable()->after('awakenings');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('module_sleep', function (Blueprint $table): void {
            $table->dropColumn([
                'sleep_quality',
                'awakenings',
                'nap_minutes',
            ]);
        });
    }
};
