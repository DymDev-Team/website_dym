<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            // Fiche de poste du candidat retenu : rédigée par l'IA, relue par l'équipe.
            $table->json('job_description')->nullable()->after('hiring');
            $table->timestamp('job_description_at')->nullable()->after('job_description');
            // Dernier envoi de la fiche au GRH, jointe à la pré-inscription.
            $table->timestamp('job_description_sent_at')->nullable()->after('job_description_at');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn(['job_description', 'job_description_at', 'job_description_sent_at']);
        });
    }
};
