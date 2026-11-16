<?php

namespace App\Filament\Support;

use App\Actions\TimeEntry\CreateTimeEntryAction;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\FusedGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Quick time logging on a Task, as a modal: date + from/to + description.
 * Project, work package and rate are all derived from the task by
 * CreateTimeEntryAction, so the modal asks for nothing else.
 *
 * The task id travels as the `record` argument (mountAction), because the
 * hosts aren't tables with a bound row record: the kanban card (see
 * TasksKanbanBoard) and the global search result (see LogTimeEntryModal).
 */
class LogTimeEntryAction
{
    public static function make(): Action
    {
        return Action::make('logTimeEntry')
            ->label('Registra ore')
            ->icon(Heroicon::OutlinedClock)
            ->modalHeading(fn (array $arguments): string => self::task($arguments)->name ?? 'Registra ore')
            ->modalSubmitActionLabel('Registra')
            ->schema([
                DatePicker::make('date')
                    ->label('Data')
                    ->required()
                    ->default(now()),
                FusedGroup::make([
                    TimePicker::make('started_at')
                        ->hiddenLabel()
                        ->seconds(false)
                        ->default(now()->format('H:i'))
                        ->required(),
                    TimePicker::make('ended_at')
                        ->hiddenLabel()
                        ->seconds(false)
                        ->default(now()->addHour()->format('H:i'))
                        ->required(),
                ])
                    ->label('Dalle / alle'),
                Textarea::make('description')
                    ->label('Descrizione')
                    ->maxLength(1000),
            ])
            ->action(function (array $data, array $arguments): void {
                $task = self::task($arguments);

                if ($task === null) {
                    Notification::make()->danger()->title('Task non trovato')->send();

                    return;
                }

                try {
                    app(CreateTimeEntryAction::class)->handle(Auth::user(), [
                        'project_id' => $task->workPackage->project_id,
                        'task_id' => $task->getKey(),
                        'date' => $data['date'],
                        'started_at' => $data['started_at'],
                        'ended_at' => $data['ended_at'],
                        'description' => $data['description'] ?? null,
                    ]);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Registrazione non riuscita')
                        ->body(collect($exception->errors())->flatten()->implode("\n"))
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Ore registrate')
                    ->body("« {$task->name} »")
                    ->send();
            });
    }

    /**
     * Tenant-scoped lookup: the id comes from the browser, so it must go
     * through TaskResource's query, never a bare Task::find().
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function task(array $arguments): ?Task
    {
        /** @var Task|null */
        return TaskResource::getEloquentQuery()->find($arguments['record'] ?? null);
    }
}
