<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Absente des bases où la migration de la fiche a tourné dans sa
        // première version (production) ; présente là où elle l'avait déjà.
        if (Schema::hasColumn('job_applications', 'job_description_sent_at')) {
            return;
        }

        Schema::table('job_applications', function (Blueprint $table) {
            // Dernier envoi de la fiche au GRH, jointe à la pré-inscription.
            $table->timestamp('job_description_sent_at')->nullable()->after('job_description_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('job_applications', 'job_description_sent_at')) {
            Schema::table('job_applications', function (Blueprint $table) {
                $table->dropColumn('job_description_sent_at');
            });
        }
    }
};
