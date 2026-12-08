<?php

namespace App\Filament\Pages;

use App\Models\Semester;
use App\Services\SemesterCalendar;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Semesters (Task #177, UC-3.3): the one calendar of the whole university. The system admin prepares
 * the next semester, starts it when it begins (which closes the one before), corrects names and dates,
 * and deletes an upcoming semester that nothing belongs to yet (App\Services\SemesterCalendar).
 */
class Semesters extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $slug = 'semesters';

    protected static ?int $navigationSort = 3;

    /**
     * The admin panel's menu groups (Sprint 5, U29): System, Moderation and In the app.
     */
    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation.system');
    }

    protected string $view = 'filament.pages.semesters';

    public static function getNavigationLabel(): string
    {
        return __('admin.semesters.navigation');
    }

    public function getTitle(): string
    {
        return __('admin.semesters.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Semester::query()->withCount(['events']))
            ->defaultSort('starts_at', 'desc')
            ->modelLabel(__('admin.semesters.semester'))
            ->pluralModelLabel(__('admin.semesters.semesters'))
            ->columns([
                TextColumn::make('name')->label(__('admin.semesters.name'))->searchable()->sortable(),
                TextColumn::make('starts_at')->label(__('admin.semesters.starts'))->date()->sortable(),
                TextColumn::make('ends_at')->label(__('admin.semesters.ends'))->date()->sortable(),
                TextColumn::make('status')
                    ->label(__('admin.semesters.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        SemesterCalendar::ACTIVE => __('admin.semesters.status_active'),
                        SemesterCalendar::UPCOMING => __('admin.semesters.status_upcoming'),
                        default => __('admin.semesters.status_closed'),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        SemesterCalendar::ACTIVE => 'success',
                        SemesterCalendar::UPCOMING => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('events_count')->label(__('admin.semesters.events'))->numeric()->sortable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->startAction(),
                    $this->editAction(),
                    $this->deleteAction(),
                ]),
            ])
            ->emptyStateHeading(__('admin.semesters.none_yet'))
            ->emptyStateDescription(__('admin.semesters.none_yet_help'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label(__('admin.semesters.new'))
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading(__('admin.semesters.new'))
                ->modalDescription(fn (): string => app(SemesterCalendar::class)->active() === null
                    ? __('admin.semesters.new_first_help')
                    : __('admin.semesters.new_help'))
                ->modalSubmitActionLabel(__('admin.semesters.save'))
                ->form($this->fields())
                ->action(function (array $data): void {
                    $semester = $this->attempt(fn () => app(SemesterCalendar::class)->create($data));

                    if ($semester !== null) {
                        Notification::make()->title(__('admin.semesters.created', ['name' => $semester->name]))->success()->send();
                    }
                }),
        ];
    }

    /**
     * @return list<mixed>
     */
    private function fields(): array
    {
        return [
            TextInput::make('name')->label(__('admin.semesters.name'))->placeholder(__('admin.semesters.name_example'))->required()->maxLength(100),
            DatePicker::make('starts_at')->label(__('admin.semesters.starts'))->required(),
            DatePicker::make('ends_at')->label(__('admin.semesters.ends'))->required()->after('starts_at'),
        ];
    }

    private function startAction(): Action
    {
        return Action::make('start')
            ->label(__('admin.semesters.start'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->visible(fn (Semester $record): bool => $record->status === SemesterCalendar::UPCOMING)
            ->requiresConfirmation()
            ->modalHeading(fn (Semester $record): string => __('admin.semesters.start_heading', ['name' => $record->name]))
            ->modalDescription(fn (Semester $record): string => ($current = app(SemesterCalendar::class)->active()) === null
                ? __('admin.semesters.start_help_first', ['name' => $record->name])
                : __('admin.semesters.start_help', ['name' => $record->name, 'current' => $current->name]))
            ->modalSubmitActionLabel(__('admin.semesters.start'))
            ->action(function (Semester $record): void {
                if ($this->attempt(fn () => app(SemesterCalendar::class)->activate($record)) !== null) {
                    Notification::make()->title(__('admin.semesters.started', ['name' => $record->name]))->success()->send();
                }
            });
    }

    private function editAction(): Action
    {
        return Action::make('edit')
            ->label(__('admin.semesters.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (Semester $record): bool => $record->status !== SemesterCalendar::CLOSED)
            ->modalHeading(fn (Semester $record): string => __('admin.semesters.edit_heading', ['name' => $record->name]))
            ->modalSubmitActionLabel(__('admin.semesters.save'))
            ->fillForm(fn (Semester $record): array => [
                'name' => $record->name,
                'starts_at' => $record->starts_at?->toDateString(),
                'ends_at' => $record->ends_at?->toDateString(),
            ])
            ->form($this->fields())
            ->action(function (Semester $record, array $data): void {
                if ($this->attempt(fn () => app(SemesterCalendar::class)->update($record, $data)) !== null) {
                    Notification::make()->title(__('admin.semesters.saved'))->success()->send();
                }
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('delete')
            ->label(__('admin.semesters.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Semester $record): bool => $record->status === SemesterCalendar::UPCOMING && ! app(SemesterCalendar::class)->isUsed($record))
            ->requiresConfirmation()
            ->modalHeading(fn (Semester $record): string => __('admin.semesters.delete_heading', ['name' => $record->name]))
            ->action(function (Semester $record): void {
                if ($this->attempt(function () use ($record) {
                    app(SemesterCalendar::class)->delete($record);

                    return true;
                }) !== null) {
                    Notification::make()->title(__('admin.semesters.deleted'))->success()->send();
                }
            });
    }

    /**
     * Run a change; a refusal shows as a message instead of an error page.
     */
    private function attempt(callable $change): mixed
    {
        try {
            return $change();
        } catch (ValidationException $e) {
            Notification::make()->title(__('admin.semesters.nothing_changed'))->danger()
                ->body(collect($e->errors())->flatten()->first())->send();

            return null;
        }
    }
}
