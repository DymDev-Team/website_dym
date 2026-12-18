<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AnalysisQueueController;
use App\Http\Controllers\Admin\ApplicationAssignmentController;
use App\Http\Controllers\Admin\ApplicationEmailController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CandidateController;
use App\Http\Controllers\Admin\CandidateQuestionnaireController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DgReviewController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\HiringController;
use App\Http\Controllers\Admin\JobApplicationController;
use App\Http\Controllers\Admin\JobDescriptionController;
use App\Http\Controllers\Admin\JobOfferController;
use App\Http\Controllers\Admin\LegalPageController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OfferAssistantController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\PsychotestController;
use App\Http\Controllers\Admin\QuoteRequestController;
use App\Http\Controllers\Admin\RecruitmentAccessController;
use App\Http\Controllers\Admin\RecruitmentOptionController;
use App\Http\Controllers\Admin\RecruitmentSettingController;
use App\Http\Controllers\Admin\RecruitmentStageController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SiteTextController;
use App\Http\Controllers\Admin\SourcingController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VerdictController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', EnsureUserIsAdmin::class])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('activities', ActivityController::class)->except('show');
        Route::resource('projects', ProjectController::class)->except('show');
        Route::resource('posts', PostController::class)->except('show');
        Route::resource('equipment', EquipmentController::class)->except('show');
        Route::resource('partners', PartnerController::class)->except('show');
        Route::resource('brands', BrandController::class)->except('show');
        Route::resource('testimonials', TestimonialController::class)->except('show');

        Route::resource('candidates', CandidateController::class)->only(['destroy']);
        Route::put('applications/{application}/assignees', [ApplicationAssignmentController::class, 'update'])->name('applications.assignees.update');
        Route::delete('applications/{application}', [JobApplicationController::class, 'destroy'])->name('applications.destroy');

        Route::get('quotes/{quote}/attachment', [QuoteRequestController::class, 'attachment'])->name('quotes.attachment');
        Route::resource('quotes', QuoteRequestController::class)->only(['index', 'show', 'update', 'destroy']);

        Route::resource('legal-pages', LegalPageController::class)->only(['index', 'edit', 'update']);

        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::get('media/browse', [MediaController::class, 'browse'])->name('media.browse');
        Route::post('media', [MediaController::class, 'store'])->name('media.store');
        Route::delete('media', [MediaController::class, 'destroy'])->name('media.destroy');

        Route::get('texts', [SiteTextController::class, 'edit'])->name('texts.edit');
        Route::put('texts', [SiteTextController::class, 'update'])->name('texts.update');

        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    });

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', 'recruitment.user'])
    ->group(function () {
        Route::middleware('recruitment.permission:applications.view')->group(function () {
            Route::get('applications', [JobApplicationController::class, 'index'])->name('applications.index');
            Route::get('applications/{application}', [JobApplicationController::class, 'show'])->middleware('recruitment.permission:applications.view,application')->name('applications.show');
        });

        Route::get('applications/{application}/cv', [JobApplicationController::class, 'cv'])->middleware('recruitment.permission:candidates.cv,application')->name('applications.cv');
        Route::get('candidates', [CandidateController::class, 'index'])->middleware('recruitment.permission:candidates.view')->name('candidates.index');
        Route::put('candidates/{candidate}', [CandidateController::class, 'update'])->middleware('recruitment.permission:candidates.update,candidate')->name('candidates.update');
        Route::post('applications/contacts', [JobApplicationController::class, 'contacts'])->middleware('recruitment.permission:applications.manage')->name('applications.contacts');
        Route::middleware('recruitment.permission:applications.manage,application')->group(function () {
            Route::post('applications/{application}/analyze', [JobApplicationController::class, 'analyze'])->name('applications.analyze');
            Route::post('applications/{application}/notes', [JobApplicationController::class, 'note'])->name('applications.notes.store');
            Route::get('applications/{application}/email', [ApplicationEmailController::class, 'draft'])->name('applications.email.draft');
            Route::post('applications/{application}/email', [ApplicationEmailController::class, 'send'])->middleware('throttle:30,1')->name('applications.email.send');
            Route::patch('applications/{application}', [JobApplicationController::class, 'update'])->name('applications.update');
            // Retenu après l'entretien : note de recrutement puis pré-inscription au GRH.
            Route::get('applications/{application}/hiring/options', [HiringController::class, 'options'])->name('applications.hiring.options');
            Route::post('applications/{application}/hiring', [HiringController::class, 'store'])->name('applications.hiring.store');
            Route::post('applications/{application}/hiring/send', [HiringController::class, 'send'])->middleware('throttle:10,1')->name('applications.hiring.send');
            // Fiche de poste rédigée par l'IA, relue par l'équipe, exportée en PDF.
            Route::get('applications/{application}/job-description', [JobDescriptionController::class, 'show'])->name('applications.job-description.show');
            Route::post('applications/{application}/job-description', [JobDescriptionController::class, 'store'])->middleware('throttle:10,1')->name('applications.job-description.store');
            Route::put('applications/{application}/job-description', [JobDescriptionController::class, 'update'])->name('applications.job-description.update');
            Route::post('applications/{application}/job-description/send', [JobDescriptionController::class, 'send'])->middleware('throttle:10,1')->name('applications.job-description.send');
            Route::get('applications/{application}/job-description/pdf', [JobDescriptionController::class, 'pdf'])->name('applications.job-description.pdf');
            Route::post('applications', [JobApplicationController::class, 'store'])->name('applications.store');
        });

        // Questionnaire et test : préparés puis transmis au candidat, sans accès aux résultats.
        Route::middleware('recruitment.permission:applications.send_links,application')->group(function () {
            Route::post('applications/{application}/questionnaires', [CandidateQuestionnaireController::class, 'store'])->name('applications.questionnaires.store');
            Route::post('applications/{application}/psychotest', [PsychotestController::class, 'prepare'])->name('applications.psychotest.prepare');
            Route::put('applications/{application}/psychotest', [PsychotestController::class, 'update'])->name('applications.psychotest.update');
            Route::delete('applications/{application}/psychotest', [PsychotestController::class, 'destroy'])->name('applications.psychotest.destroy');
            Route::post('applications/{application}/questionnaires/{questionnaire}/send', [CandidateQuestionnaireController::class, 'send'])->name('applications.questionnaires.send');
            Route::post('applications/{application}/psychotest/send', [PsychotestController::class, 'send'])->name('applications.psychotest.send');
        });

        Route::get('applications/{application}/report', [JobApplicationController::class, 'report'])->middleware('recruitment.permission:applications.view_assessments,application')->name('applications.report');
        Route::middleware('recruitment.permission:applications.review_dg,application')->put('applications/{application}/dg-review', [DgReviewController::class, 'update'])->name('applications.dg-review.update');
        Route::middleware('recruitment.permission:applications.manage,application')->post('applications/{application}/verdict', [VerdictController::class, 'store'])->name('applications.verdict.store');

        Route::middleware('recruitment.permission:recruitment.offers')->group(function () {
            Route::post('job-offers/assistant/criteria', [OfferAssistantController::class, 'criteria'])->name('job-offers.assistant.criteria');
            Route::post('job-offers/assistant/draft', [OfferAssistantController::class, 'draft'])->name('job-offers.assistant.draft');
            Route::get('job-offers/{job_offer}/sourcing', [SourcingController::class, 'show'])->name('job-offers.sourcing.show');
            Route::post('job-offers/{job_offer}/sourcing', [SourcingController::class, 'start'])->name('job-offers.sourcing.start');
            Route::post('job-offers/{job_offer}/sourcing/next', [SourcingController::class, 'next'])->name('job-offers.sourcing.next');
            Route::post('job-offers/{job_offer}/sourcing/{candidate}', [SourcingController::class, 'add'])->name('job-offers.sourcing.add');
            Route::resource('job-offers', JobOfferController::class)->except('show');
        });

        Route::prefix('recruitment')->name('recruitment.')->group(function () {
            Route::middleware('recruitment.permission:recruitment.settings')->group(function () {
                Route::post('analyses/next', [AnalysisQueueController::class, 'next'])->name('analyses.next');
                Route::post('analyses/missing', [AnalysisQueueController::class, 'missing'])->name('analyses.missing');
                Route::get('settings', [RecruitmentSettingController::class, 'edit'])->name('settings.edit');
                Route::put('settings', [RecruitmentSettingController::class, 'update'])->name('settings.update');
                Route::put('settings/acknowledgment', [RecruitmentSettingController::class, 'updateAcknowledgment'])->name('settings.acknowledgment.update');
                Route::put('settings/process', [RecruitmentSettingController::class, 'updateProcess'])->name('settings.process.update');
                Route::post('settings/process/auto-advance', [RecruitmentSettingController::class, 'applyAutoAdvance'])->name('settings.process.apply');
                Route::post('settings/acknowledgment/test', [RecruitmentSettingController::class, 'testAcknowledgment'])->middleware('throttle:5,1')->name('settings.acknowledgment.test');
                Route::put('stages/order', [RecruitmentStageController::class, 'reorder'])->name('stages.reorder');
                Route::put('stages/{stage}/email', [RecruitmentStageController::class, 'updateEmail'])->name('stages.email.update');
                Route::resource('stages', RecruitmentStageController::class)->only(['store', 'update', 'destroy']);
                Route::resource('options', RecruitmentOptionController::class)->only(['store', 'update', 'destroy']);
            });
            Route::middleware('recruitment.permission:recruitment.questionnaire_catalog')->put('settings/questionnaire', [RecruitmentSettingController::class, 'updateQuestionnaireCatalog'])->name('settings.questionnaire.update');
            Route::middleware('recruitment.permission:recruitment.permissions.manage')->get('access', [RecruitmentAccessController::class, 'index'])->name('access.index');
            Route::middleware('recruitment.permission:recruitment.permissions.manage')->put('access/{user}', [RecruitmentAccessController::class, 'update'])->name('access.update');
        });
    });
