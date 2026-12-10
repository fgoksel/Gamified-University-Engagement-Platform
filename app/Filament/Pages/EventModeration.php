<?php

namespace App\Filament\Pages;

use App\Exceptions\EventActionRefused;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\PointTransaction;
use App\Services\EventModerator;
use App\Services\EventPointsHistory;
use App\Services\PointLedger;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Event moderation (Task #58, UC-3.5): every event in the system, whoever runs it. The system admin
 * finds one by title, area or organizer and puts it on hold, cancels it or removes it, each with a
 * reason. Removing reverses the points it gave (EventModerator). One student's points can also be
 * taken back on their own (Task #170), and every event opens in the app (Task #169).
 */
class EventModeration extends Page implements HasTable
{
    use InteractsWithTable;

    // In the address, as on a resource's list page, so the dashboard can open this list filtered.
    #[Url]
    public ?array $tableFilters = null;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static ?int $navigationSort = 1;

    /**
     * The admin panel's menu groups (Sprint 5, U29): System, Moderation and In the app.
     */
    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation.moderation');
    }

    protected string $view = 'filament.pages.event-moderation';

    public static function getNavigationLabel(): string
    {
        return __('admin.event_moderation.navigation');
    }

    public function getTitle(): string
    {
        return __('admin.event_moderation.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('admin.event_moderation.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Event::query()
                ->with(['owningTopic:id,title', 'creator:id,name', 'removedBy:id,name'])
                ->withCount(['applications as open_applications_count' => fn (Builder $query) => $query
                    ->whereIn('status', [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED])])
                // Credits less reversals: what the event gives students now.
                ->withSum('pointTransactions as points_given', 'points'))
            ->modelLabel(__('admin.models.event'))
            ->pluralModelLabel(__('admin.models.events'))
            ->defaultSort('event_starts_at', 'desc')
            ->searchPlaceholder(__('admin.event_moderation.search_placeholder'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('admin.event_moderation.event'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('owningTopic.title')
                    ->label(__('admin.event_moderation.area'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('creator.name')
                    ->label(__('admin.event_moderation.organizer'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('admin.event_moderation.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $this->statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        Event::STATUS_PUBLISHED => 'success',
                        Event::STATUS_ON_HOLD => 'warning',
                        Event::STATUS_CANCELLED, Event::STATUS_REMOVED => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('event_starts_at')
                    ->label(__('admin.event_moderation.starts'))
                    ->dateTime('j M Y, H:i')
                    ->sortable(),

                TextColumn::make('open_applications_count')
                    ->label(__('admin.event_moderation.applicants'))
                    ->numeric()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('points_given')
                    ->label(__('admin.event_moderation.points_given'))
                    ->state(fn (Event $record): int => (int) $record->points_given)
                    ->numeric()
                    ->sortable(),

                TextColumn::make('reason')
                    ->label(__('admin.event_moderation.reason'))
                    ->state(fn (Event $record): ?string => match ($record->status) {
                        Event::STATUS_REMOVED => $record->removal_reason,
                        Event::STATUS_CANCELLED => $record->cancellation_reason,
                        default => null,
                    })
                    ->description(fn (Event $record): ?string => $record->isRemoved() && $record->removed_at !== null
                        ? __('admin.event_moderation.removed_by_on', ['name' => $record->removedBy?->name ?? '—', 'date' => $record->removed_at->localFormat('j M Y')])
                        : null)
                    ->placeholder('—')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.event_moderation.status'))
                    ->options($this->statusLabels()),
                // Task #178: search all events by when they start ...
                Filter::make('starts')
                    ->form([
                        DatePicker::make('from')->label(__('admin.event_moderation.starts_from')),
                        DatePicker::make('until')->label(__('admin.event_moderation.starts_until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('event_starts_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('event_starts_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        ($data['from'] ?? null) ? __('admin.event_moderation.starts_from_date', ['date' => $data['from']]) : null,
                        ($data['until'] ?? null) ? __('admin.event_moderation.starts_until_date', ['date' => $data['until']]) : null,
                    ]))),
                // ... and those that gave points, to check or fix them.
                Filter::make('gave_points')
                    ->label(__('admin.event_moderation.gave_points'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereHas('pointTransactions', fn (Builder $q) => $q->where('type', PointTransaction::CREDIT))),
            ])
            // One menu for the actions: the table is wide, and a button each would push the last of
            // them out of sight.
            ->recordActions([
                ActionGroup::make([
                    // The event's own page in the app (Task #169): the system admin sees every event there.
                    Action::make('openInApp')
                        ->label(__('admin.event_moderation.open_in_app'))
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->color('gray')
                        ->visible(fn (Event $record): bool => ! $record->isRemoved())
                        ->url(fn (Event $record): string => route('events.show', $record)),

                    // Every award and take-back of the event, with who, how and why (Task #178).
                    Action::make('pointsHistory')
                        ->label(__('admin.event_moderation.points_history'))
                        ->icon(Heroicon::OutlinedListBullet)
                        ->color('gray')
                        ->visible(fn (Event $record): bool => $record->pointTransactions()->exists())
                        ->modalHeading(fn (Event $record): string => __('admin.event_moderation.points_history_heading', ['title' => $record->title]))
                        ->modalContent(fn (Event $record) => view('filament.pages.points-history', ['rows' => app(EventPointsHistory::class)->rows($record)]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('admin.event_moderation.close')),

                    // Take back what one student got from the event (Task #170, UC-3.5, N1): a wrong
                    // credit is fixed without removing the whole event.
                    Action::make('takeBackPoints')
                        ->label(__('admin.event_moderation.take_back_points'))
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->color('warning')
                        ->visible(fn (Event $record): bool => (int) $record->points_given > 0)
                        ->modalHeading(fn (Event $record): string => __('admin.event_moderation.take_back_heading', ['title' => $record->title]))
                        ->modalDescription(__('admin.event_moderation.take_back_help'))
                        ->modalSubmitActionLabel(__('admin.event_moderation.take_back'))
                        ->form(fn (Event $record): array => [
                            Select::make('credit')
                                ->label(__('admin.event_moderation.whose_points'))
                                ->options(fn (): array => $this->creditOptions($record))
                                ->searchable()
                                ->required(),
                            $this->reasonField(__('admin.event_moderation.take_back_reason_help')),
                        ])
                        ->action(function (Event $record, array $data): void {
                            $credit = app(PointLedger::class)->reversibleCredits($record)->firstWhere('id', (int) $data['credit']);

                            if ($credit === null) {
                                Notification::make()->title(__('admin.event_moderation.nothing_changed'))->danger()->body(__('ledger.this_credit_has_already_been'))->send();

                                return;
                            }

                            if ($this->attempt(fn () => app(PointLedger::class)->reverse($credit, Auth::user(), $data['reason'])) !== null) {
                                Notification::make()
                                    ->title(trans_choice('admin.event_moderation.points_taken_back', $credit->points, ['name' => $credit->student?->name ?? '—']))
                                    ->success()
                                    ->send();
                            }
                        }),

                    Action::make('holdEvent')
                        ->label(__('admin.event_moderation.hold'))
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('warning')
                        ->visible(fn (Event $record): bool => app(EventModerator::class)->canHold($record))
                        ->modalHeading(fn (Event $record): string => __('admin.event_moderation.hold_heading', ['title' => $record->title]))
                        ->modalDescription(__('admin.event_moderation.hold_help'))
                        ->modalSubmitActionLabel(__('admin.event_moderation.hold'))
                        ->form([$this->reasonField()])
                        ->action(function (Event $record, array $data): void {
                            if ($this->attempt(fn () => app(EventModerator::class)->hold($record, Auth::user(), $data['reason'])) !== null) {
                                Notification::make()->title(__('events.status.title_on_hold', ['title' => $record->title]))->success()->send();
                            }
                        }),

                    Action::make('cancelEvent')
                        ->label(__('admin.event_moderation.cancel'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('warning')
                        ->visible(fn (Event $record): bool => app(EventModerator::class)->canCancel($record))
                        ->modalHeading(fn (Event $record): string => __('admin.event_moderation.cancel_heading', ['title' => $record->title]))
                        ->modalDescription(__('admin.event_moderation.cancel_help'))
                        ->modalSubmitActionLabel(__('admin.event_moderation.cancel'))
                        ->form([$this->reasonField()])
                        ->action(function (Event $record, array $data): void {
                            if ($this->attempt(fn () => app(EventModerator::class)->cancel($record, Auth::user(), $data['reason'])) !== null) {
                                Notification::make()->title(__('events.status.title_cancelled', ['title' => $record->title]))->success()->send();
                            }
                        }),

                    Action::make('removeEvent')
                        ->label(__('admin.event_moderation.remove'))
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->visible(fn (Event $record): bool => app(EventModerator::class)->canRemove($record))
                        ->modalIcon(Heroicon::OutlinedTrash)
                        ->modalHeading(fn (Event $record): string => __('admin.event_moderation.remove_heading', ['title' => $record->title]))
                        ->modalDescription(fn (Event $record): string => $this->removalWarning($record))
                        ->modalSubmitActionLabel(__('admin.event_moderation.remove'))
                        ->form([$this->reasonField()])
                        ->action(function (Event $record, array $data): void {
                            $taken = $this->attempt(fn () => app(EventModerator::class)->remove($record, Auth::user(), $data['reason']));

                            if ($taken !== null) {
                                Notification::make()
                                    ->title(__('admin.event_moderation.title_removed', ['title' => $record->title]))
                                    ->body(trans_choice('admin.event_moderation.removed_credits', $taken['credits'], ['points' => $taken['points']]))
                                    ->success()
                                    ->send();
                            }
                        }),
                ]),
            ]);
    }

    /**
     * The reason is asked for every time. For hold, cancel and remove it is kept in the audit log and told
     * to the organizer; taking points back keeps it on the reversal instead ($help says so).
     */
    private function reasonField(?string $help = null): Textarea
    {
        return Textarea::make('reason')
            ->label(__('admin.event_moderation.reason'))
            ->helperText($help ?? __('admin.event_moderation.reason_help'))
            ->required()
            ->maxLength(EventModerator::MAX_REASON)
            ->rows(3);
    }

    /**
     * One line per credit: who got how many points, and when.
     *
     * @return array<int, string>
     */
    private function creditOptions(Event $event): array
    {
        return app(PointLedger::class)->reversibleCredits($event)
            ->mapWithKeys(fn (PointTransaction $credit): array => [$credit->id => trans_choice('admin.event_moderation.credit_option', $credit->points, [
                'name' => $credit->student?->name ?? '—',
                'neptun' => $credit->student?->neptun_code ?? '—',
                'date' => $credit->created_at->localFormat('j M Y'),
            ])])
            ->all();
    }

    /**
     * What removing does, with the numbers of this event, shown before the admin confirms.
     */
    private function removalWarning(Event $event): string
    {
        $impact = app(EventModerator::class)->impact($event);

        return __('admin.event_moderation.remove_warning', ['title' => $event->title])
            .' '.trans_choice('admin.event_moderation.remove_credits', $impact['credits'], ['points' => $impact['points']]);
    }

    /**
     * Runs a change, and tells the admin when a rule refused it (nothing is changed then).
     * Returns what the change returned, or null when it was refused.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult|null
     */
    private function attempt(Closure $change): mixed
    {
        try {
            return $change();
        } catch (EventActionRefused $refused) {
            Notification::make()->title(__('admin.event_moderation.nothing_changed'))->danger()->body($refused->getMessage())->send();

            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            Event::STATUS_DRAFT => __('event_status.draft'),
            Event::STATUS_PUBLISHED => __('event_status.published'),
            Event::STATUS_ON_HOLD => __('event_status.on_hold'),
            Event::STATUS_COMPLETED => __('event_status.completed'),
            Event::STATUS_CANCELLED => __('event_status.cancelled'),
            Event::STATUS_REMOVED => __('event_status.removed'),
        ];
    }
}
