<?php

namespace App\Recruitment;

use App\Models\JobApplication;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Job description of a retained candidate as a PDF: downloaded by the team
 * and joined to the pre-registration sent to the GRH.
 */
class JobDescriptionPdf
{
    public static function render(JobApplication $application): string
    {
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

        return (string) $pdf->output();
    }

    public static function filename(JobApplication $application): string
    {
        $application->loadMissing('candidate');

        return 'fiche-de-poste-'.(Str::slug($application->candidate->display_name) ?: 'candidat').'.pdf';
    }
}
