<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Week 4: the audit trail, who changed what. QuestionVersionService writes
     * it in the same transaction as each version, from the before and after
     * states it already has: one row per question a version changed, plus a
     * summary row for an import or a restore. AccessController adds a row for
     * each role change. It starts at deployment; there is no backfill.
     *
     * - user_id: no foreign key, as question_versions_iaudit.user_id. Null for
     *   the automatic first version ("System").
     * - record: the question code, file name, version or email the row is about.
     * - version_id: the version that made the change; null for a role change.
     * - detail is text, not a string: it can hold a question's wording (up to
     *   2,000 characters), and strict mode would otherwise roll back the save.
     * - changes: the before and after values, as QuestionVersionService::describe()
     *   gives them.
     */
    public function up(): void
    {
        Schema::create('audit_trail_iaudit', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('action', 20)->index();
            $table->string('record');
            $table->foreignId('version_id')->nullable()->constrained('question_versions_iaudit');
            $table->text('detail')->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_trail_iaudit');
    }
};
