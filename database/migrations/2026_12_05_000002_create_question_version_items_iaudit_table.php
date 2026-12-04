<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Week 3: the questions each version changed, with their state before and
     * after (QuestionVersionService::stateOf()). Only changed questions get a
     * row, so history grows with the changes, not with the size of the bank;
     * the first version holds every question. A question's state at any
     * version is its latest row up to that version.
     *
     * - old_values / new_values: null means the question was not in the bank
     *   (not created yet, or hidden by Delete).
     * - question_id has no foreign key: this is history, and must outlive any
     *   change to questions_iaudit.
     * - (question_id, version_id) serves "latest row per question up to a
     *   version"; it also covers lookups by question_id alone.
     */
    public function up(): void
    {
        Schema::create('question_version_items_iaudit', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('version_id')->constrained('question_versions_iaudit');
            $table->unsignedBigInteger('question_id');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();

            $table->index(['question_id', 'version_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('question_version_items_iaudit');
    }
};
