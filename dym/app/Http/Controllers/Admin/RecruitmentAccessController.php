<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RecruitmentRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Recruitment\RecruitmentPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RecruitmentAccessController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->where('is_admin', false)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_admin', 'recruitment_role', 'recruitment_permissions'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->recruitment_role,
                'permissions' => $user->recruitment_permissions
                    ?? RecruitmentRole::tryFrom((string) $user->recruitment_role)?->defaultPermissions()
                    ?? [],
            ]);

        return Inertia::render('admin/recruitment/access', [
            'users' => $users,
            'roles' => RecruitmentRole::options(),
            'roleDefaults' => collect(RecruitmentRole::cases())
                ->mapWithKeys(fn (RecruitmentRole $role) => [$role->value => $role->defaultPermissions()]),
            'permissions' => RecruitmentPermissions::options(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if(! $request->user()->is_admin && $user->is_admin, 403);

        $availablePermissions = array_keys(RecruitmentPermissions::options());
        $validated = $request->validate([
            'role' => ['required', Rule::enum(RecruitmentRole::class)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in($availablePermissions)],
        ]);

        if ($user->is($request->user())
            && ! in_array('recruitment.permissions.manage', $validated['permissions'], true)) {
            return back()->withErrors([
                'permissions' => 'Vous ne pouvez pas retirer votre propre droit de gestion des permissions.',
            ]);
        }

        $user->forceFill([
            'recruitment_role' => $validated['role'],
            'recruitment_permissions' => array_values($validated['permissions']),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Permissions de recrutement enregistrées.']);

        return to_route('admin.recruitment.access.index');
    }
}
