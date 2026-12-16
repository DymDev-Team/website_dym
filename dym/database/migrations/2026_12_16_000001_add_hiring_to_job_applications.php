<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hiring note filled when a candidate is retained, and the trace of the
 * pre-registration sent to the HR application (GRH).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->json('hiring')->nullable()->after('verdict_at');
            $table->unsignedBigInteger('grh_id')->nullable()->after('hiring');
            $table->timestamp('grh_sent_at')->nullable()->after('grh_id');
            $table->string('grh_error', 500)->nullable()->after('grh_sent_at');
        });

        // L'étape « Entretien » d'origine devient celle dont on ne sort que retenu ou refusé.
        if (DB::table('recruitment_stages')->where('role', 'interview')->doesntExist()) {
            $interview = DB::table('recruitment_stages')
                ->where('name', 'Entretien')
                ->where('kind', 'open')
                ->whereNull('role')
                ->value('id');

            if ($interview !== null) {
                DB::table('recruitment_stages')->where('id', $interview)->update(['role' => 'interview']);
            }
        }
    }

    public function down(): void
    {
        DB::table('recruitment_stages')->where('role', 'interview')->update(['role' => null]);

        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn(['hiring', 'grh_id', 'grh_sent_at', 'grh_error']);
        });
    }
};
