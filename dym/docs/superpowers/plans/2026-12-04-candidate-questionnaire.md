# Candidate Questionnaire Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let recruiters select standard or custom questions, send a personal link, and read immutable candidate responses from the application file.

**Architecture:** Store one frozen questionnaire invitation per send in a dedicated model related to `JobApplication`. Reuse the existing recruitment notification, WhatsApp and Inertia patterns; expose a token-only public form whose server-side submission is single-use and expiry-aware.

**Tech Stack:** Laravel 13, Pest, Inertia 3, React 19, TypeScript, Tailwind CSS.

**Spec:** `docs/superpowers/specs/2026-12-04-candidate-questionnaire-design.md`

## Global Constraints

- Offer exactly the 18 non-optional, not-already-known questions extracted from the supplied DYM PDF.
- Every selected/custom question is required; at least one and at most 30 questions per questionnaire.
- Links expire 14 days after first send and a submitted questionnaire is read-only.
- Multiple questionnaire records may coexist for one application without overwriting history.
- Do not add a global question-template administration feature or automatic scoring/profile updates.

## Review Focus

- A draft or unknown token must return 404 from the public route.
- An expired questionnaire must render an expired state and reject submission.
- A completed questionnaire must reject a second submission without changing answers.
- Missing, unexpected, oversized or blank answers must fail validation.
- A failed e-mail delivery must leave `sent_at` and `expires_at` unset.

---

### Task 1: Questionnaire domain and storage

**Files:**
- Create: `database/migrations/2026_12_04_000001_create_candidate_questionnaires_table.php`
- Create: `app/Models/CandidateQuestionnaire.php`
- Create: `app/Recruitment/CandidateQuestionnaireCatalog.php`
- Modify: `app/Models/JobApplication.php`
- Test: `tests/Feature/CandidateQuestionnaireTest.php`

**Interfaces:**
- Produces: `CandidateQuestionnaireCatalog::questions(): list<array{id:string, section:string, text:string}>`.
- Produces: `CandidateQuestionnaire::status(): string`, `url(): string`, `newToken(): string`, and `complete(array $answers): bool`.
- Produces: `JobApplication::questionnaires(): HasMany`.

- [x] Write tests asserting the exact 18 catalog entries, status transitions, relation and immutable completion.
- [x] Run `php artisan test tests/Feature/CandidateQuestionnaireTest.php` and verify failure due to missing classes/table.
- [x] Add the migration, catalog, model and relation with JSON/date casts and a hidden token.
- [x] Run the focused test and verify it passes.

### Task 2: Admin preparation and delivery

**Files:**
- Create: `app/Http/Controllers/Admin/CandidateQuestionnaireController.php`
- Create: `app/Recruitment/CandidateQuestionnaireInvitation.php`
- Modify: `routes/admin.php`
- Modify: `app/Http/Controllers/Admin/JobApplicationController.php`
- Modify: `app/Enums/ApplicationEventType.php`
- Test: `tests/Feature/CandidateQuestionnaireTest.php`

**Interfaces:**
- Consumes: catalog and model from Task 1.
- Produces: admin `store` and `send` endpoints; application page props `questionnaireCatalog` and `application.questionnaires`.
- Produces: `CandidateQuestionnaireInvitation::text()` and `whatsappUrl()`.

- [x] Add failing tests for admin-only creation, selection/custom validation, multiple records, three delivery channels, failed mail, props and history events.
- [x] Run the focused test and verify the expected route/controller failures.
- [x] Implement validated draft creation and delivery, setting the 14-day dates only after successful delivery/copy preparation.
- [x] Run the focused test and verify it passes.

### Task 3: Public candidate form

**Files:**
- Create: `app/Http/Controllers/CandidateQuestionnaireController.php`
- Modify: `routes/web.php`
- Create: `resources/js/pages/questionnaire-candidat.tsx`
- Test: `tests/Feature/CandidateQuestionnaireTest.php`

**Interfaces:**
- Consumes: `CandidateQuestionnaire::status()` and `complete()`.
- Produces: named routes `candidate-questionnaire.show` and `candidate-questionnaire.submit`.

- [x] Add failing tests for public props, 404 draft/unknown token, expiry, strict answer validation, successful completion and rejected resubmission.
- [x] Run the focused test and verify failures due to missing public routes.
- [x] Implement token lookup, Inertia page, validation keyed by frozen question IDs and transactional completion.
- [x] Run the focused test and verify it passes.

### Task 4: Recruiter interface and full verification

**Files:**
- Create: `resources/js/components/admin/candidate-questionnaire-dialog.tsx`
- Create: `resources/js/components/admin/candidate-questionnaire-section.tsx`
- Modify: `resources/js/pages/admin/applications/show.tsx`

**Interfaces:**
- Consumes: `questionnaireCatalog`, `application.questionnaires`, and generated admin routes.
- Produces: question selector/custom-question dialog, send/copy/WhatsApp actions and response history display.

- [ ] Implement the selector with all catalog questions unchecked, custom question rows, minimum-one guard and draft submission.
- [ ] Implement status/actions/history cards and insert the section beside the other assessment sections.
- [ ] Run `npm run types:check` and fix all TypeScript errors.
- [ ] Run `npm run build` and verify the production bundle succeeds.
- [ ] Run `php artisan test tests/Feature/CandidateQuestionnaireTest.php`, then `composer test`, and report every unrelated pre-existing failure by name.

