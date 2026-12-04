<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AnalysisQueueController;
use App\Http\Controllers\Admin\ApplicationEmailController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CandidateController;
use App\Http\Controllers\Admin\CandidateQuestionnaireController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DgReviewController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\JobApplicationController;
use App\Http\Controllers\Admin\JobOfferController;
use App\Http\Controllers\Admin\LegalPageController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OfferAssistantController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\PsychotestController;
use App\Http\Controllers\Admin\QuoteRequestController;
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

        Route::post('job-offers/assistant/criteria', [OfferAssistantController::class, 'criteria'])->name('job-offers.assistant.criteria');
        Route::post('job-offers/assistant/draft', [OfferAssistantController::class, 'draft'])->name('job-offers.assistant.draft');
        Route::get('job-offers/{job_offer}/sourcing', [SourcingController::class, 'show'])->name('job-offers.sourcing.show');
        Route::post('job-offers/{job_offer}/sourcing', [SourcingController::class, 'start'])->name('job-offers.sourcing.start');
        Route::post('job-offers/{job_offer}/sourcing/next', [SourcingController::class, 'next'])->name('job-offers.sourcing.next');
        Route::post('job-offers/{job_offer}/sourcing/{candidate}', [SourcingController::class, 'add'])->name('job-offers.sourcing.add');
        Route::resource('job-offers', JobOfferController::class)->except('show');
        Route::post('applications/contacts', [JobApplicationController::class, 'contacts'])->name('applications.contacts');
        Route::get('applications/{application}/cv', [JobApplicationController::class, 'cv'])->name('applications.cv');
        Route::get('applications/{application}/report', [JobApplicationController::class, 'report'])->name('applications.report');
        Route::post('applications/{application}/analyze', [JobApplicationController::class, 'analyze'])->name('applications.analyze');
        Route::post('applications/{application}/notes', [JobApplicationController::class, 'note'])->name('applications.notes.store');
        Route::post('applications/{application}/questionnaires', [CandidateQuestionnaireController::class, 'store'])->name('applications.questionnaires.store');
        Route::post('applications/{application}/questionnaires/{questionnaire}/send', [CandidateQuestionnaireController::class, 'send'])->name('applications.questionnaires.send');
        Route::get('applications/{application}/email', [ApplicationEmailController::class, 'draft'])->name('applications.email.draft');
        Route::post('applications/{application}/email', [ApplicationEmailController::class, 'send'])->middleware('throttle:30,1')->name('applications.email.send');
        Route::post('applications/{application}/psychotest', [PsychotestController::class, 'prepare'])->name('applications.psychotest.prepare');
        Route::put('applications/{application}/psychotest', [PsychotestController::class, 'update'])->name('applications.psychotest.update');
        Route::post('applications/{application}/psychotest/send', [PsychotestController::class, 'send'])->name('applications.psychotest.send');
        Route::delete('applications/{application}/psychotest', [PsychotestController::class, 'destroy'])->name('applications.psychotest.destroy');
        Route::put('applications/{application}/dg-review', [DgReviewController::class, 'update'])->name('applications.dg-review.update');
        Route::post('applications/{application}/verdict', [VerdictController::class, 'store'])->name('applications.verdict.store');
        Route::resource('applications', JobApplicationController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::resource('candidates', CandidateController::class)->only(['index', 'update', 'destroy']);

        Route::prefix('recruitment')->name('recruitment.')->group(function () {
            Route::post('analyses/next', [AnalysisQueueController::class, 'next'])->name('analyses.next');
            Route::post('analyses/missing', [AnalysisQueueController::class, 'missing'])->name('analyses.missing');
            Route::get('settings', [RecruitmentSettingController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [RecruitmentSettingController::class, 'update'])->name('settings.update');
            Route::put('settings/questionnaire', [RecruitmentSettingController::class, 'updateQuestionnaireCatalog'])->name('settings.questionnaire.update');
            Route::put('settings/acknowledgment', [RecruitmentSettingController::class, 'updateAcknowledgment'])->name('settings.acknowledgment.update');
            Route::put('settings/process', [RecruitmentSettingController::class, 'updateProcess'])->name('settings.process.update');
            Route::post('settings/process/auto-advance', [RecruitmentSettingController::class, 'applyAutoAdvance'])->name('settings.process.apply');
            Route::post('settings/acknowledgment/test', [RecruitmentSettingController::class, 'testAcknowledgment'])->middleware('throttle:5,1')->name('settings.acknowledgment.test');
            Route::put('stages/order', [RecruitmentStageController::class, 'reorder'])->name('stages.reorder');
            Route::put('stages/{stage}/email', [RecruitmentStageController::class, 'updateEmail'])->name('stages.email.update');
            Route::resource('stages', RecruitmentStageController::class)->only(['store', 'update', 'destroy']);
            Route::resource('options', RecruitmentOptionController::class)->only(['store', 'update', 'destroy']);
        });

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
