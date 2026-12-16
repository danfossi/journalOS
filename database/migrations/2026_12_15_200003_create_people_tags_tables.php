<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('journal_people', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->unique(['journal_id', 'normalized_name']);
            $table->index(['journal_id', 'name']);
        });

        Schema::create('journal_entry_person', function (Blueprint $table): void {
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('journal_person_id');
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->onDelete('cascade');
            $table->foreign('journal_person_id')->references('id')->on('journal_people')->onDelete('cascade');
            $table->primary(['journal_entry_id', 'journal_person_id']);
            $table->index('journal_person_id');
        });

        Schema::create('journal_tags', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_id');
            $table->string('name', 100);
            $table->string('normalized_name', 100);
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->onDelete('cascade');
            $table->unique(['journal_id', 'normalized_name']);
            $table->index(['journal_id', 'name']);
        });

        Schema::create('journal_entry_tag', function (Blueprint $table): void {
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('journal_tag_id');
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->onDelete('cascade');
            $table->foreign('journal_tag_id')->references('id')->on('journal_tags')->onDelete('cascade');
            $table->primary(['journal_entry_id', 'journal_tag_id']);
            $table->index('journal_tag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entry_tag');
        Schema::dropIfExists('journal_tags');
        Schema::dropIfExists('journal_entry_person');
        Schema::dropIfExists('journal_people');
    }
};
