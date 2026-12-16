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
        Schema::table('module_physical_activity', function (Blueprint $table): void {
            $table->text('activity_types')->nullable()->after('activity_type');
            $table->text('duration_minutes')->nullable()->after('activity_intensity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('module_physical_activity', function (Blueprint $table): void {
            $table->dropColumn([
                'activity_types',
                'duration_minutes',
            ]);
        });
    }
};
