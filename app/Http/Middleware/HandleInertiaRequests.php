<?php

namespace App\Http\Middleware;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Services\CategoryList;
use App\Services\Powers;
use App\Services\TopicAccess;
use App\Support\SubjectAreaTree;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
        return [
            ...parent::share($request),
            // The logged-in user and their role, used by the layouts to show the
            // right menu (e.g. the Subject Area panel is for teachers only).
            'auth' => [
                'user' => fn () => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->getRoleNames()->first(),
                    // What the person does in the app (Sprint 5): the menu and the screens ask this,
                    // not the account type, so Task #171 only changes App\Services\Powers.
                    'powers' => app(Powers::class)->shared($request->user()),
                    'appearance' => $request->user()->appearance,
                    // Profile photo URL, or null to show initials
                    'avatar' => $request->user()->avatar
                        ? Storage::disk('public')->url($request->user()->avatar)
                        : null,
                ] : null,
            ],
            // The language of the page and the ones a person may choose (Sprint 5, U10). Each name is
            // written in its own language, so it is data rather than a text of the dictionary.
            'locale' => fn () => [
                'current' => app()->getLocale(),
                'available' => config('app.locales', []),
            ],
            // Menu flags for Topics: shown only to people who can open a topic, and
            // "Roles" only to those who may define or give roles somewhere.
            'topics' => fn () => $request->user() ? $this->topicMenu($request) : null,
            // The category list (Task #116): every screen shows a stored category with its name and
            // colour from here, so none of them keeps a list of its own. Pages without a login
            // (the login page, the hall screen) show no categories.
            'categories' => fn () => $request->user() ? app(CategoryList::class)->shared() : [],
            // Unread in-app notifications, shown as a badge in the menu (Task #53)
            'notifications' => fn () => $request->user()
                ? ['unread' => $request->user()->unreadNotifications()->count()]
                : null,
            // Subject Area panel in the sidebar: teachers only (UC-1.2)
            'subjectAreaTree' => fn () => $request->user()?->hasRole(UserRole::Teacher)
                ? SubjectAreaTree::for($request->user())
                : null,
            // One-time messages set with redirect(...)->with('success' | 'error', '...'),
            // e.g. "Your password has been changed." or
            // "You do not have permission to view this page."
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array{available: bool, roles: bool, categories: bool}
     */
    private function topicMenu(Request $request): array
    {
        $access = app(TopicAccess::class);
        $user = $request->user();

        return [
            'available' => $access->isSystemAdmin($user) || $access->grantedTopicIds($user) !== [],
            'roles' => $access->isSystemAdmin($user)
                || $access->canAnywhere($user, Capability::DefineRoles)
                || $access->canAnywhere($user, Capability::AccessAssign),
            // "Categories" for the people who may change the list (Task #116).
            'categories' => app(CategoryList::class)->canManage($user),
        ];
    }
}
