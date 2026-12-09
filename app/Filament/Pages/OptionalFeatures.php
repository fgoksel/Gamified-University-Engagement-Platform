<?php

namespace App\Filament\Pages;

use App\Enums\Feature;
use App\Models\Setting;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Optional features (Task #179): the Sprint 5 features that wait for the professor's answer (P2 to
 * P6) are built and stay off until the system admin turns them on here, once the professor says yes. Turning one
 * off again hides it; nothing is lost.
 */
class OptionalFeatures extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 5;

    /**
     * The admin panel's menu groups (Sprint 5, U29): System, Moderation and In the app.
     */
    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation.system');
    }

    protected static ?string $slug = 'optional-features';

    protected string $view = 'filament.pages.optional-features';

    public static function getNavigationLabel(): string
    {
        return __('features.page.navigation');
    }

    public function getTitle(): string
    {
        return __('features.page.title');
    }

    public function getSubheading(): ?string
    {
        return __('features.page.subheading');
    }

    public function toggle(string $key): void
    {
        $feature = Feature::tryFrom($key);
        abort_if($feature === null, 404);

        $on = ! Setting::isOn($feature);
        Setting::turn($feature, $on);

        Notification::make()
            ->title($on
                ? __('features.page.turned_on', ['feature' => $feature->label()])
                : __('features.page.turned_off', ['feature' => $feature->label()]))
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'features' => collect(Feature::cases())->map(fn (Feature $feature) => [
                'key' => $feature->value,
                'question' => $feature->question(),
                'label' => $feature->label(),
                'description' => $feature->description(),
                'on' => Setting::isOn($feature),
            ])->all(),
        ];
    }
}
