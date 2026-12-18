<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Recruitment\Exceptions\PermanentAnalysisError;
use App\Recruitment\Exceptions\TransientAnalysisError;
use App\Recruitment\JobDescriptionWriter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Job description of a retained candidate: drafted by the AI, then reviewed
 * and edited by the team, and exported as a PDF.
 */
class JobDescriptionController extends Controller
{
    /**
     * Write the description with the AI (again, replacing any edits).
     */
    public function store(JobApplication $application, JobDescriptionWriter $writer): RedirectResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit((int) config('recruitment.timeout') + 60);
        }

        $application->loadMissing(['jobOffer', 'latestCompletedAnalysis', 'questionnaires']);

        try {
            $description = $writer->write($application);
        } catch (PermanentAnalysisError|TransientAnalysisError $e) {
            return $this->toast('error', 'Fiche de poste indisponible : '.$e->getMessage());
        }

        $application->update(['job_description' => $description, 'job_description_at' => now()]);

        return $this->toast('success', 'Fiche de poste rédigée : relisez-la avant de la transmettre.');
    }

    /**
     * Save the description as reviewed by the team.
     */
    public function update(Request $request, JobApplication $application): RedirectResponse
    {
        abort_if($application->job_description === null, 404);

        $application->update([
            'job_description' => JobDescriptionWriter::normalize($request->validate(JobDescriptionWriter::rules())),
            'job_description_at' => now(),
        ]);

        return $this->toast('success', 'Fiche de poste enregistrée.');
    }

    /**
     * Download the description as a PDF.
     */
    public function pdf(JobApplication $application): Response
    {
        abort_if($application->job_description === null, 404, 'Aucune fiche de poste à exporter.');

        $application->loadMissing(['candidate', 'jobOffer:id,title']);

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.recruitment.job-description', [
            'application' => $application,
            'description' => $application->job_description,
        ])->render(), 'UTF-8');
        $pdf->setPaper('a4', 'portrait');
        $pdf->render();

        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(486, 814, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.42, 0.42, 0.42]);

        $name = Str::slug($application->candidate->display_name) ?: 'candidat';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="fiche-de-poste-'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
