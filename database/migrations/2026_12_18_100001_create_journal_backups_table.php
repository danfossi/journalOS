<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('journal_backups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scope', 32); // journal_portable | journal_encrypted | database_sqlite
            $table->string('label', 255);
            $table->string('disk', 32)->default('local');
            $table->string('file_path', 512);
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->string('sha256_checksum', 64);
            $table->boolean('is_encrypted')->default(false);
            $table->string('encryption_cipher', 40)->nullable();
            $table->string('key_fingerprint', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'idx_journal_backups_user_time');
            $table->index(['journal_id', 'created_at'], 'idx_journal_backups_journal_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_backups');
    }
};
