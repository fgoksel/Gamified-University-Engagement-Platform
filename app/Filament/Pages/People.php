<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\AreaInvitations;
use App\Services\Powers;
use App\Services\SystemAdminService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * People (Task #174, "Accounts, roles and admins" of 11 November): every account in the system on one
 * page, with its status, what it does and the roles it holds in areas. It replaces Organizers and
 * Students. An account is used everywhere, not in one area (N1), so deactivating it, bringing it back
 * and sending a new setup link stay with the system admin here. Inviting is not here: people are
 * invited and imported on an area's Access tab in the app, by the system admin too.
 */
class People extends Page implements HasTable
{
    use InteractsWithTable;

    /** Roles named in the list before "and N more". */
    private const ROLES_SHOWN = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $slug = 'people';

    protected static ?int $navigationSort = 1;

    /**
     * The filters live in the address, so the dashboard's Organizers and Students figures open this
     * list already filtered (roles PDF step 7, "connect the dashboard").
     *
     * @var array<string, mixed> | null
     */
    #[Url]
    public ?array $tableFilters = null;

    /**
     * The admin panel's menu groups (Sprint 5, U29): System, Moderation and In the app.
     */
    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation.system');
    }

    protected string $view = 'filament.pages.people';

    public static function getNavigationLabel(): string
    {
        return __('admin.people.navigation');
    }

    public function getTitle(): string
    {
        return __('admin.people.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(User::query()->with([
                'roles:id,name',
                'roleAssignments' => fn ($assignments) => $assignments->active()->with(['role:id,name', 'topic:id,title'])->orderBy('id'),
            ]))
            ->defaultSort('name')
            ->modelLabel(__('admin.people.person'))
            ->pluralModelLabel(__('admin.people.people'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.people.name'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),

                TextColumn::make('neptun_code')
                    ->label(__('admin.people.neptun_code'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('does')
                    ->label(__('admin.people.does'))
                    ->badge()
                    ->state(fn (User $record): array => $this->powersOf($record))
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->label(__('admin.people.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => __('admin.status.active'),
                        'invited' => __('admin.status.invited'),
                        'inactive' => __('admin.status.inactive'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'invited' => 'warning',
                        'inactive' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('areas')
                    ->label(__('admin.people.roles_in_areas'))
                    ->state(fn (User $record): string => $this->rolesSummary($record))
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('admin.people.added'))
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.people.status'))
                    ->options([
                        'active' => __('admin.status.active'),
                        'invited' => __('admin.status.invited'),
                        'inactive' => __('admin.status.inactive'),
                    ]),
                SelectFilter::make('does')
                    ->label(__('admin.people.does'))
                    ->options([
                        'earns_points' => __('admin.people.earns_points'),
                        'organises' => __('admin.people.organises'),
                        'system_admin' => __('admin.people.system_admin'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'earns_points' => $query->earningPoints(),
                        'organises' => $query->organising(),
                        'system_admin' => $query->role(UserRole::Admin),
                        default => $query,
                    }),
            ])
            // One menu per row: the table is wide, and a button each would push the last out of sight.
            ->recordActions([
                ActionGroup::make([
                    $this->editAction(),
                    $this->resendAction(),
                    $this->deactivateAction(),
                    $this->activateAction(),
                ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Inviting lives in the app, on each area's Access tab (Task #174).
            Action::make('inviteInTheApp')
                ->label(__('admin.people.invite_in_the_app'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url('/topics'),
        ];
    }

    /**
     * What the person does in the app, from the same place the app asks (App\Services\Powers).
     *
     * @return list<string>
     */
    private function powersOf(User $record): array
    {
        $powers = app(Powers::class);

        return array_values(array_filter([
            $powers->isSystemAdmin($record) || $record->hasRole(UserRole::Admin) ? __('admin.people.system_admin') : null,
            $powers->earnsPoints($record) ? __('admin.people.earns_points') : null,
            $powers->organises($record) ? __('admin.people.organises') : null,
        ]));
    }

    /**
     * "Student in Databases, Organiser in Web Development and 2 more".
     */
    private function rolesSummary(User $record): string
    {
        $assignments = $record->roleAssignments;

        if ($assignments->isEmpty()) {
            return __('admin.people.no_role_yet');
        }

        $named = $assignments->take(self::ROLES_SHOWN)
            ->map(fn (RoleAssignment $assignment): string => __('admin.people.role_in_area', [
                'role' => $assignment->role?->name ?? '—',
                'area' => $assignment->topic?->title ?? '—',
            ]))
            ->implode(', ');

        $more = $assignments->count() - self::ROLES_SHOWN;

        return $more > 0 ? trans_choice('admin.people.and_more', $more, ['roles' => $named]) : $named;
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('admin.people.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (User $record): string => __('admin.people.edit_heading', ['name' => $record->name]))
            ->modalSubmitActionLabel(__('admin.people.save'))
            ->fillForm(fn (User $record): array => [
                'name' => $record->name,
                'email' => $record->email,
                'neptun_code' => $record->neptun_code,
            ])
            ->form([
                TextInput::make('name')
                    ->label(__('admin.people.full_name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label(__('admin.people.email'))
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(table: User::class, column: 'email', ignoreRecord: true)
                    ->validationMessages(['unique' => __('admin.people.email_taken')]),
                TextInput::make('neptun_code')
                    ->label(__('admin.people.neptun_code'))
                    ->helperText(__('admin.people.neptun_code_help'))
                    ->nullable()
                    ->regex('/^[A-Za-z0-9]{6}$/')
                    ->unique(table: User::class, column: 'neptun_code', ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.people.neptun_code_taken'),
                        'regex' => __('admin.people.neptun_code_format'),
                    ]),
            ])
            ->action(function (User $record, array $data): void {
                $record->update([
                    'name' => $data['name'],
                    'email' => Str::lower(trim($data['email'])),
                    'neptun_code' => filled($data['neptun_code'] ?? null) ? Str::upper(trim($data['neptun_code'])) : null,
                ]);

                Notification::make()->title(__('admin.people.saved'))->success()
                    ->body(__('admin.people.saved_body', ['name' => $record->name]))->send();
            });
    }

    private function resendAction(): Action
    {
        return Action::make('resendInvitation')
            ->label(__('admin.people.resend'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading(__('admin.people.resend_heading'))
            ->modalDescription(fn (User $record): string => __('admin.people.resend_description', ['email' => $record->email]))
            ->modalSubmitActionLabel(__('admin.people.resend_confirm'))
            ->visible(fn (User $record): bool => $record->status === 'invited')
            ->action(function (User $record): void {
                app(AreaInvitations::class)->resend($record);

                Notification::make()->title(__('admin.people.resent'))->success()
                    ->body(__('admin.people.resent_body', ['email' => $record->email]))->send();
            });
    }

    private function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label(__('admin.people.deactivate'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => __('admin.people.deactivate_heading', ['name' => $record->name]))
            ->modalDescription(fn (User $record): string => $this->deactivateDescription($record))
            ->modalSubmitActionLabel(__('admin.people.deactivate_confirm'))
            ->visible(fn (User $record): bool => $record->status === 'active')
            ->disabled(fn (User $record): bool => ! auth()->user()?->can('deactivate', $record))
            ->tooltip(fn (User $record): ?string => auth()->user()?->can('deactivate', $record) ? null : $this->whyNot($record))
            ->action(function (User $record): void {
                // One locked transaction: sessions end and the last-active-admin rule holds even when
                // two requests arrive at the same time. Roles in areas are kept.
                try {
                    app(SystemAdminService::class)->deactivate(auth()->user(), $record);
                } catch (AuthorizationException $exception) {
                    Notification::make()->title(__('admin.people.not_allowed'))->danger()->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->title(__('admin.people.deactivated'))->warning()
                    ->body(__('admin.people.deactivated_body', ['name' => $record->name]))->send();
            });
    }

    private function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('admin.people.activate'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => __('admin.people.activate_heading', ['name' => $record->name]))
            ->modalDescription(fn (User $record): string => $this->neverSetUp($record)
                ? __('admin.people.activate_not_set_up', ['email' => $record->email])
                : __('admin.people.activate_set_up'))
            ->modalSubmitActionLabel(__('admin.people.activate_confirm'))
            ->visible(fn (User $record): bool => $record->status === 'inactive')
            ->action(function (User $record): void {
                // Never set up: invited again, with a new link. Otherwise active at once, which also
                // brings them into the general areas (UserObserver, Task #133).
                if ($this->neverSetUp($record)) {
                    $record->update(['status' => 'invited']);
                    app(AreaInvitations::class)->resend($record);

                    Notification::make()->title(__('admin.people.activated'))->success()
                        ->body(__('admin.people.activated_invited_body', ['name' => $record->name, 'email' => $record->email]))->send();

                    return;
                }

                $record->update(['status' => 'active']);

                Notification::make()->title(__('admin.people.activated'))->success()
                    ->body(__('admin.people.activated_body', ['name' => $record->name]))->send();
            });
    }

    private function neverSetUp(User $record): bool
    {
        return $record->email_verified_at === null || $record->must_change_password;
    }

    private function deactivateDescription(User $record): string
    {
        $count = app(SystemAdminService::class)->activeAssignmentCount($record);
        $text = __('admin.people.deactivate_description');

        return $count === 0 ? $text : $text.' '.trans_choice('admin.people.they_hold_roles', $count);
    }

    private function whyNot(User $record): string
    {
        return $record->is(auth()->user())
            ? __('admin.people.not_your_own')
            : __('admin.people.not_the_last_system_admin');
    }
}
