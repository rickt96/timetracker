<?php

namespace App\Filament\Resources\Documents\Pages;

use App\Filament\Concerns\TracksPageVisit;
use App\Filament\Resources\Documents\Schemas\SimpleDocumentForm;
use App\Models\Document;
use App\Models\PageVisit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Override;

/**
 * Pagina "Documenti" agganciabile a qualsiasi Resource il cui model possa
 * essere il documentable di un Document (Project, Client, ...): ogni risorsa
 * registra una sottoclasse concreta che si limita a impostare $resource,
 * tutta la logica vive qui. Il model di riferimento è sempre e solo
 * $this->getRecord() — non serve altra configurazione.
 *
 * Le azioni "importa"/"riordina" vivono negli headerActions del
 * DocumentTableWidget in aside, non qui.
 */
abstract class DocumentsPage extends ViewRecord
{
    use TracksPageVisit;

    protected Width|string|null $maxContentWidth = 'full';

    protected string $view = 'filament.resources.documents.pages.documents-page';

    protected static ?string $navigationLabel = 'Documenti';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return 'Documenti';
    }

    public ?int $selectedDocumentId = null;

    public array $documentData = [];

    /**
     * Elenco documenti (widget in aside) visibile o no. In sessione perché
     * ogni cambio documento è una nuova pagina (redirect con navigate).
     */
    #[Session]
    public bool $showDocumentList = true;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleDocumentList')
                ->label(fn (): string => $this->showDocumentList ? 'Nascondi elenco' : 'Mostra elenco')
                ->icon(fn (): Heroicon => $this->showDocumentList ? Heroicon::OutlinedChevronDoubleLeft : Heroicon::OutlinedChevronDoubleRight)
                ->color('gray')
                ->action(fn () => $this->showDocumentList = ! $this->showDocumentList),
        ];
    }

    public function mount(int|string $record, ?string $document = null): void
    {
        parent::mount($record);

        $documentId = $document ? Document::resolveKeyFromUrlSegment($document) : null;

        if ($documentId) {
            $this->selectedDocumentId = $documentId;
            $this->documentEditorForm->fill($this->getSelectedDocument()?->attributesToArray() ?? []);

            PageVisit::recordVisit($this->getSelectedDocument());
        }
    }

    /**
     * $documentId null = nessun documento aperto (es. dopo aver eliminato
     * quello corrente). Le modifiche in sospeso del documento aperto
     * arrivano con questa stessa richiesta, quindi si salvano prima di
     * cambiare pagina.
     */
    #[On('document-selected')]
    public function selectDocument(?int $documentId): void
    {
        $this->saveDocument();

        $document = $documentId ? Document::query()->findOrFail($documentId) : null;

        $this->redirect(
            static::getResource()::getUrl('documents', ['record' => $this->getRecord(), 'document' => $document?->urlSegment()], tenant: Filament::getTenant()),
            navigate: true,
        );
    }

    public function documentEditorForm(Schema $schema): Schema
    {
        return SimpleDocumentForm::configure($schema)
            ->model(fn () => $this->getSelectedDocument() ?? Document::class)
            ->statePath('documentData')
            ->operation('edit');
    }

    /**
     * Chiamato dal salvataggio automatico della vista (debounce lato client):
     * niente notifica, lo stato "Salvato" è mostrato accanto al titolo.
     */
    public function saveDocument(): void
    {
        $document = $this->getSelectedDocument();

        if (! $document) {
            return;
        }

        $document->update($this->documentEditorForm->getState());

        if ($document->wasChanged('title')) {
            $this->dispatch('document-renamed');
        }
    }

    /**
     * Progetto/cliente › antenati › documento aperto. L'ultima voce non ha url.
     *
     * @return array<int, array{label: string, url: ?string}>
     */
    public function getDocumentBreadcrumbs(): array
    {
        $document = $this->getSelectedDocument();

        if (! $document) {
            return [];
        }

        $urlFor = fn (?Document $document): string => static::getResource()::getUrl(
            'documents',
            ['record' => $this->getRecord(), 'document' => $document?->urlSegment()],
            tenant: Filament::getTenant(),
        );

        $crumbs = [['label' => $document->title, 'url' => null]];
        $parent = $document->parent;

        while ($parent) {
            array_unshift($crumbs, ['label' => $parent->title, 'url' => $urlFor($parent)]);
            $parent = $parent->parent;
        }

        $ownerTitle = $this->getRecordTitle();

        array_unshift($crumbs, [
            'label' => $ownerTitle instanceof Htmlable ? strip_tags($ownerTitle->toHtml()) : $ownerTitle,
            'url' => $urlFor(null),
        ]);

        return $crumbs;
    }

    protected function getSelectedDocument(): ?Document
    {
        if (! $this->selectedDocumentId) {
            return null;
        }

        return Document::query()->find($this->selectedDocumentId);
    }
}
