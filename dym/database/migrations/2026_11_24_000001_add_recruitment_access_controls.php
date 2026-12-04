<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('recruitment_role')->nullable()->after('is_admin');
            $table->json('recruitment_permissions')->nullable()->after('recruitment_role');
        });

        Schema::create('job_application_user', function (Blueprint $table) {
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['job_application_id', 'user_id']);
            $table->index(['user_id', 'job_application_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_application_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['recruitment_role', 'recruitment_permissions']);
        });
    }
};
