<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Recruitment\AiGuard;
use App\Recruitment\Exceptions\PermanentAnalysisError;
use App\Recruitment\Exceptions\TransientAnalysisError;
use App\Recruitment\Hiring;
use App\Recruitment\JobDescriptionPdf;
use App\Recruitment\JobDescriptionWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Job description of a retained candidate: drafted by the AI, then reviewed
 * and edited by the team, and exported as a PDF. Served as JSON to the
 * dialog that ends the hiring of a candidate, from the pipeline or the file.
 */
class JobDescriptionController extends Controller
{
    /**
     * The description, if any, and why the AI cannot write it.
     */
    public function show(JobApplication $application, AiGuard $guard): JsonResponse
    {
        return response()->json([
            ...$this->payload($application),
            'blocked' => $guard->blockedReason(),
        ]);
    }

    /**
     * Write the description with the AI (again, replacing any edits).
     */
    public function store(JobApplication $application, JobDescriptionWriter $writer): JsonResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit((int) config('recruitment.timeout') + 60);
        }

        $application->loadMissing(['jobOffer', 'latestCompletedAnalysis', 'questionnaires']);

        try {
            $description = $writer->write($application);
        } catch (PermanentAnalysisError|TransientAnalysisError $e) {
            return response()->json(['message' => 'Fiche de poste indisponible : '.$e->getMessage()], 422);
        }

        $application->update(['job_description' => $description, 'job_description_at' => now()]);

        return response()->json($this->payload($application));
    }

    /**
     * Save the description as reviewed by the team.
     */
    public function update(Request $request, JobApplication $application): JsonResponse
    {
        abort_if($application->job_description === null, 404);

        $application->update([
            'job_description' => JobDescriptionWriter::normalize($request->validate(JobDescriptionWriter::rules())),
            'job_description_at' => now(),
        ]);

        return response()->json($this->payload($application));
    }

    /**
     * Download the description as a PDF.
     */
    public function pdf(JobApplication $application): Response
    {
        abort_if($application->job_description === null, 404, 'Aucune fiche de poste à exporter.');

        return response(JobDescriptionPdf::render($application), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.JobDescriptionPdf::filename($application).'"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Send the description to the GRH, joined to the pre-registration.
     */
    public function send(Request $request, JobApplication $application, Hiring $hiring): JsonResponse
    {
        abort_if($application->job_description === null, 404);

        if ($application->hiring === null) {
            return response()->json(['message' => 'Remplissez d’abord la note de recrutement.'], 422);
        }

        $error = $hiring->sendJobDescription($application, $request->user());

        return $error === null
            ? response()->json($this->payload($application->refresh()))
            : response()->json(['message' => 'Envoi au GRH impossible : '.$error], 422);
    }

    /**
     * @return array{description: array<string, mixed>|null, updated_at: string|null, sent_at: string|null, can_send: bool}
     */
    private function payload(JobApplication $application): array
    {
        return [
            'description' => $application->job_description,
            'updated_at' => $application->job_description_at?->toIso8601String(),
            'sent_at' => $application->job_description_sent_at?->toIso8601String(),
            // Envoyée au GRH avec la pré-inscription, donc après la note de recrutement.
            'can_send' => $application->hiring !== null,
        ];
    }
}
