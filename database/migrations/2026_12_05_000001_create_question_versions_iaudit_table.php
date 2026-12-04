<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Week 3 of the database management module: every save and every import
     * of the question bank is kept as a version that can be compared with the
     * live questions and restored (QuestionVersionService). One row per
     * version; the questions it changed are in question_version_items_iaudit.
     *
     * - number: the "v12" shown on screen. Handed out one at a time under a
     *   row lock, so it has no gaps (an auto-increment id can skip numbers).
     * - user_id: who made the change. No foreign key: users belongs to the
     *   shared legacy database (int unsigned id), and a user removed there
     *   must not block or rewrite history. Null for the automatic v1.
     * - InnoDB is set explicitly: the version and the question writes must
     *   roll back together, and some production tables were MyISAM.
     */
    public function up(): void
    {
        Schema::create('question_versions_iaudit', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->string('action', 20);
            $table->string('note');
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->unsignedInteger('restored_from')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('question_count');
            $table->unsignedInteger('active_count');
            $table->unsignedInteger('change_count');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('question_versions_iaudit');
    }
};
