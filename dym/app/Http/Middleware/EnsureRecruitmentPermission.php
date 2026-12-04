<?php

namespace App\Http\Middleware;

use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRecruitmentPermission
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission, ?string $subject = null): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->hasRecruitmentPermission($permission), 403);

        if ($subject !== null && ! $user->is_admin) {
            $model = $request->route($subject);

            if ($model instanceof JobApplication) {
                abort_unless($user->canAccessApplication($model), 404);
            } elseif ($model instanceof Candidate) {
                abort_unless($user->canAccessCandidate($model), 404);
            }
        }

        return $next($request);
    }
}
