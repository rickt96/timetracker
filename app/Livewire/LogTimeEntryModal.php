<?php

namespace App\Livewire;

use App\Filament\Support\LogTimeEntryAction;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Hosts the "Registra ore" modal on every panel page (mounted through the
 * BODY_END render hook in AppPanelProvider), for callers that can't mount
 * an action themselves — the global search results: Filament's GlobalSearch
 * component doesn't implement HasActions, so its result actions only get
 * urls or events. They dispatch `log-time-entry` and this opens the modal.
 */
class LogTimeEntryModal extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('log-time-entry')]
    public function open(int $taskId): void
    {
        $this->mountAction('logTimeEntry', ['record' => $taskId]);
    }

    public function logTimeEntryAction(): Action
    {
        return LogTimeEntryAction::make();
    }

    public function render(): View
    {
        return view('livewire.log-time-entry-modal');
    }
}
