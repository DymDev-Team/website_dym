<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApplicationAssignmentController extends Controller
{
    public function update(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'user_ids' => ['present', 'array', 'max:20'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $submittedIds = $validated['user_ids'];
        if (! is_array($submittedIds)) {
            abort(422, 'Invalid assignee list.');
        }

        $userIds = [];
        foreach ($submittedIds as $submittedId) {
            if (! is_int($submittedId) && ! is_string($submittedId)) {
                abort(422, 'Invalid assignee identifier.');
            }

            $userId = filter_var($submittedId, FILTER_VALIDATE_INT);
            if ($userId === false) {
                abort(422, 'Invalid assignee identifier.');
            }

            $userIds[] = $userId;
        }

        $eligibleUsers = User::query()
            ->whereIn('id', $userIds)
            ->where('is_admin', false)
            ->get()
            ->filter(fn (User $user) => $user->canAccessRecruitment())
            ->modelKeys();

        if (count($eligibleUsers) !== count(array_unique($userIds))) {
            return back()->withErrors([
                'user_ids' => 'Sélectionnez uniquement des comptes disposant d’un accès au recrutement.',
            ]);
        }

        $application->assignedUsers()->sync($eligibleUsers);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Affectations enregistrées.']);

        return back();
    }
}
