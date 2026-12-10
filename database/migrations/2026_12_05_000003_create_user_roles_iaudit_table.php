<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Week 4 of the database management module: each user's iAudit role
     * (Administrator, Director or IPM Consultant; the keys are in
     * config/database-management.php). One row per user.
     *
     * - A table of iAudit's own: the shared roles and model_has_roles tables
     *   belong to another system, which has no Director and may reset a user's
     *   roles when it saves one. iAudit only reads those (shared_roles config).
     * - user_id: no foreign key, as question_versions_iaudit.user_id: users is
     *   the shared legacy table (int unsigned id).
     * - InnoDB is set explicitly: a role change and its audit trail row are
     *   written in one transaction.
     */
    public function up(): void
    {
        Schema::create('user_roles_iaudit', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('role', 20);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_roles_iaudit');
    }
};
