<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\SiteText;
use App\Models\SiteTextColor;
use App\Models\User;
use App\Recruitment\RecruitmentPermissions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'recruitmentPermissions' => fn () => $user === null ? [] : array_values(array_filter(
                    array_keys(RecruitmentPermissions::options()),
                    fn (string $permission) => $user->hasRecruitmentPermission($permission),
                )),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
            // Textes du site public, modifiables dans /admin/texts.
            'texts' => fn () => SiteText::values(),
            'textColors' => fn () => SiteTextColor::values(),
            'siteSettings' => fn () => Setting::values(),
        ];
    }
}
