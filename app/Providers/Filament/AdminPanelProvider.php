<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\EnsureAdminPasswordIsChanged;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Task #17: "Forgot password" on the admin login page, and the
            // admin's own profile page (change own password, UC-3.0).
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            // Admin panel messages for finished / failed CSV imports (Task #30).
            ->databaseNotifications()
            ->brandName(fn (): string => __('app.name'))
            ->font('Instrument Sans')
            ->colors([
                'primary' => '#1a73db',
                'gray' => Color::Slate,
            ])
            // Topics and roles are managed in the explorer, which uses the same
            // policies for System Admins and everyone else. The panel is for the whole
            // system; everything inside the tree is in the app, so these links open the
            // app (Task #169), as "Admin panel" in the app's menu opens the panel.
            ->navigationItems([
                NavigationItem::make(fn (): string => __('admin.navigation.areas'))
                    ->url('/topics')
                    ->icon(Heroicon::OutlinedRectangleGroup)
                    ->group(fn (): string => __('admin.navigation.in_the_app'))
                    ->sort(1),
                NavigationItem::make(fn (): string => __('admin.navigation.area_roles'))
                    ->url('/topics/roles')
                    ->icon(Heroicon::OutlinedKey)
                    ->group(fn (): string => __('admin.navigation.in_the_app'))
                    ->sort(2),
                NavigationItem::make(fn (): string => __('admin.navigation.events'))
                    ->url('/events')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->group(fn (): string => __('admin.navigation.in_the_app'))
                    ->sort(3),
                NavigationItem::make(fn (): string => __('admin.navigation.leaderboards'))
                    ->url('/leaderboards?show=all')
                    ->icon(Heroicon::OutlinedTrophy)
                    ->group(fn (): string => __('admin.navigation.in_the_app'))
                    ->sort(4),
                NavigationItem::make(fn (): string => __('admin.navigation.categories'))
                    ->url('/categories')
                    ->icon(Heroicon::OutlinedSwatch)
                    ->group(fn (): string => __('admin.navigation.in_the_app'))
                    ->sort(5),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAdminPasswordIsChanged::class,
            ]);
    }
}
