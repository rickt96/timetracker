<?php

namespace App\Filament\Resources\Documents\Widgets;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentImportService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Throwable;

use function Filament\Support\generate_icon_html;

/**
 * @property-read array<int> $favoriteDocumentIds
 */
class DocumentTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    private const string COLLAPSED_SESSION_KEY = 'documents.tree.collapsed';

    public ?Model $record = null;

    /** Documento aperto nella pagina: evidenziato e con i genitori sempre espansi. */
    public ?int $selectedDocumentId = null;

    /**
     * Id dei documenti con i figli chiusi. Vive in sessione (ids globali,
     * quindi una sola chiave basta per tutti i progetti/clienti).
     *
     * @var array<int>
     */
    public array $collapsed = [];

    public function mount(): void
    {
        $this->collapsed = session(self::COLLAPSED_SESSION_KEY, []);

        // Il documento aperto deve essere visibile: riapre la sua catena di genitori.
        $parentId = Document::query()->whereKey($this->selectedDocumentId)->value('parent_id');

        while ($parentId && $parentId !== Document::defaultParentKey()) {
            $this->collapsed = array_values(array_diff($this->collapsed, [$parentId]));
            $parentId = Document::query()->whereKey($parentId)->value('parent_id');
        }

        session()->put(self::COLLAPSED_SESSION_KEY, $this->collapsed);
    }

    public function toggleCollapsed(int $documentId): void
    {
        $this->collapsed = in_array($documentId, $this->collapsed, true)
            ? array_values(array_diff($this->collapsed, [$documentId]))
            : [...$this->collapsed, $documentId];

        session()->put(self::COLLAPSED_SESSION_KEY, $this->collapsed);
    }

    /** Il titolo è cambiato dall'editor: basta ri-renderizzare l'albero. */
    #[On('document-renamed')]
    public function refreshTree(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->heading('')
            ->hiddenFilterIndicators()
            ->records(fn (?string $search): Collection => $this->getOrderedDocuments($search))
            ->paginated(false)
            ->recordAction('open')
            ->recordClasses(fn (Document $record): ?string => $record->getKey() === $this->selectedDocumentId
                ? 'bg-primary-50 dark:bg-primary-500/10'
                : null)
            ->columns([
                TextColumn::make('title')
                    ->label('')
                    ->searchable()
                    ->formatStateUsing(function (Document $record): HtmlString {
                        $indent = str_repeat('<span class="inline-block w-4 shrink-0"></span>', (int) ($record->getAttribute('depth') ?? 0));
                        $title = e(Str::words($record->title, 8));
                        $snippet = '';

                        if (filled($search = $this->getTableSearch())) {
                            $highlight = fn (string $escaped): string => preg_replace(
                                '/('.preg_quote(e($search), '/').')/iu',
                                '<mark class="rounded-sm bg-warning-200 px-0.5 dark:bg-warning-500/40">$1</mark>',
                                $escaped,
                            );

                            $title = $highlight($title);

                            if (filled($record->getAttribute('search_snippet'))) {
                                $snippet = '<span class="block truncate text-xs font-normal text-gray-500 dark:text-gray-400">'.$highlight(e($record->getAttribute('search_snippet'))).'</span>';
                            }
                        }

                        // La cella è già un <button> (recordAction): il toggle è uno
                        // <span> con .stop, così il click non apre anche il documento.
                        $toggle = '<span class="inline-block w-5 shrink-0"></span>';

                        if ($record->getAttribute('has_children') && blank($this->getTableSearch())) {
                            $isCollapsed = in_array($record->getKey(), $this->collapsed, true);

                            $label = $isCollapsed ? 'Espandi' : 'Comprimi';

                            $toggle = sprintf(
                                '<span role="button" aria-label="%s" title="%s" wire:click.stop.prevent="toggleCollapsed(%d)" class="inline-flex shrink-0 rounded p-0.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/10 dark:hover:text-gray-200 %s">%s</span>',
                                $label,
                                $label,
                                $record->getKey(),
                                $isCollapsed ? '' : 'rotate-90',
                                generate_icon_html(Heroicon::ChevronRight, size: IconSize::Small)?->toHtml(),
                            );
                        }

                        return new HtmlString('<span class="flex items-center gap-1">'.$indent.$toggle.'<span class="min-w-0">'.$title.$snippet.'</span></span>');
                    }),
            ])
            ->recordActions([
                Action::make('open')
                    ->hiddenLabel()
                    ->icon(false) // icona e label spenti per nascondere dall'ui l'action, ma lasciarla richiamare da recordAction()
                    ->action(fn (Document $record) => $this->dispatch('document-selected', documentId: $record->getKey())),

                Action::make('toggleFavorite')
                    ->hiddenLabel()
                    ->iconSize(IconSize::Small)
                    ->icon(fn (Document $record): string => $this->isFavorite($record) ? 'heroicon-s-star' : 'heroicon-o-star')
                    ->color('warning')
                    ->tooltip(fn (Document $record): string => $this->isFavorite($record) ? 'Rimuovi dai preferiti' : 'Aggiungi ai preferiti')
                    ->action(function (Document $record): void {
                        self::currentUser()->favoriteDocuments()->toggle($record);
                        unset($this->favoriteDocumentIds);
                    }),

                Action::make('addSubpage')
                    ->hiddenLabel()
                    ->iconSize(IconSize::Small)
                    ->icon(Heroicon::Plus)
                    ->tooltip('Nuova pagina secondaria')
                    ->action(fn (Document $record) => $this->createAndOpen($record->getKey())),

                ActionGroup::make([
                    Action::make('rename')
                        ->hiddenLabel()
                        ->iconSize(IconSize::Small)
                        ->icon(Heroicon::Pencil)
                        ->label('Rinomina')
                        ->modalHeading('Rinomina pagina')
                        ->modalWidth(Width::Large)
                        ->schema([
                            TextInput::make('title')
                                ->label('Titolo')
                                ->hiddenLabel()
                                ->required(),
                        ])
                        ->fillForm(fn (Document $record): array => [
                            'title' => $record->title,
                        ])
                        ->action(function (array $data, Document $record) {
                            Document::find($record->id)->update($data);
                            $this->resetTable();
                        }),

                    Action::make('clone')
                        ->hiddenLabel()
                        ->iconSize(IconSize::Small)
                        ->icon(Heroicon::OutlinedDocumentDuplicate)
                        ->label('Duplica')
                        ->action(function (Document $record): void {
                            // Ricaricato: il record della tabella ha attributi extra
                            // (depth, has_children, …) che replicate() salverebbe.
                            Document::query()->whereKey($record->getKey())->firstOrFail()->duplicate((int) Auth::id());

                            Notification::make()->title('Documento duplicato')->success()->send();
                        }),

                    Action::make('delete')
                        ->hiddenLabel()
                        ->iconSize(IconSize::Small)
                        ->icon('heroicon-o-trash')
                        ->label('Elimina')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Sei sicuro di voler cancellare il documento e tutti i suoi child?')
                        ->action(function (Document $record): void {
                            $record->delete();
                            unset($this->favoriteDocumentIds);

                            // Se è sparito il documento aperto (lui o un suo antenato,
                            // i figli vengono eliminati a cascata) si va al padre di
                            // quello eliminato, o alla pagina vuota se era una radice.
                            if ($this->selectedDocumentId && ! Document::query()->whereKey($this->selectedDocumentId)->exists()) {
                                $parentId = $record->parent_id !== Document::defaultParentKey() ? $record->parent_id : null;

                                $this->dispatch('document-selected', documentId: $parentId);
                            }
                        }),
                ])
                    ->icon(Heroicon::EllipsisHorizontal)
                    ->iconSize(IconSize::Small),
            ])
            ->headerActions([
                Action::make('addRootPage')
                    ->tooltip('Nuova pagina')
                    ->hiddenLabel()
                    ->link()
                    ->icon(Heroicon::Plus)
                    ->action(fn () => $this->createAndOpen()),

                Action::make('importDocuments')
                    ->tooltip('Importa documenti')
                    ->hiddenLabel()
                    ->link()
                    ->icon(Heroicon::ArrowDownTray)
                    ->modalHeading('Importa documenti')
                    ->modalDescription('Ogni file selezionato diventa un documento a sé stante.')
                    ->modalSubmitActionLabel('Importa')
                    ->schema([
                        Select::make('parent_id')
                            ->label('Documento padre')
                            ->placeholder('Nessuno (radice)')
                            ->options(fn (): array => $this->getOrderedDocuments()
                                ->mapWithKeys(fn (Document $document): array => [
                                    $document->getKey() => str_repeat('— ', (int) ($document->getAttribute('depth') ?? 0)).$document->title,
                                ])
                                ->all())
                            ->searchable(),
                        FileUpload::make('files')
                            ->label('File')
                            ->multiple()
                            ->preserveFilenames()
                            ->acceptedFileTypes([
                                'text/plain',
                                'text/markdown',
                                'text/x-markdown',
                                'text/html',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                'application/vnd.oasis.opendocument.text',
                            ])
                            ->disk('local')
                            ->directory('document-imports')
                            ->required()
                            ->helperText('Formati supportati: .txt, .md, .html, .docx, .odt'),
                    ])
                    ->action(fn (array $data) => $this->importDocuments($data['files'] ?? [], $data['parent_id'] ?? null)),

                Action::make('reorderDocuments')
                    ->tooltip('Riordina documenti')
                    ->hiddenLabel()
                    ->link()
                    ->icon(Heroicon::ArrowsUpDown)
                    ->modalHeading('Riordina documenti')
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Chiudi')
                    ->modalContent(fn () => view('filament.resources.documents.pages.partials.document-tree-reorder-modal', [
                        'record' => $this->record,
                    ])),
            ]);
    }

    /**
     * Come in ClickUp: niente modale, la pagina nasce "Senza titolo" e si apre
     * subito con il titolo selezionato (vedi SimpleDocumentForm).
     */
    private function createAndOpen(?int $parentId = null): void
    {
        $document = Document::create([
            'workspace_id' => Filament::getTenant()->id,
            'documentable_type' => $this->record?->getMorphClass(),
            'documentable_id' => $this->record?->getKey(),
            'parent_id' => $parentId,
            'title' => Document::UNTITLED,
            'created_by' => Auth::id(),
        ]);

        $this->dispatch('document-selected', documentId: $document->getKey());
    }

    /**
     * @param  array<string>  $paths
     */
    private function importDocuments(array $paths, ?int $parentId = null): void
    {
        $disk = Storage::disk('local');
        $service = app(DocumentImportService::class);
        $imported = 0;
        $failed = [];

        foreach ($paths as $path) {
            $originalName = basename($path);

            try {
                $parsed = $service->parse($disk->path($path), $originalName);

                Document::create([
                    'workspace_id' => Filament::getTenant()->id,
                    'documentable_type' => $this->record?->getMorphClass(),
                    'documentable_id' => $this->record?->getKey(),
                    'parent_id' => $parentId,
                    'title' => $parsed['title'],
                    'content' => $parsed['content'],
                    'created_by' => Auth::id(),
                ]);

                $imported++;
            } catch (Throwable $exception) {
                $failed[] = "{$originalName}: {$exception->getMessage()}";
            } finally {
                $disk->delete($path);
            }
        }

        $this->resetTable();

        if ($imported > 0) {
            Notification::make()
                ->title($imported === 1 ? '1 documento importato' : "{$imported} documenti importati")
                ->success()
                ->send();
        }

        if ($failed !== []) {
            Notification::make()
                ->title('Alcuni file non sono stati importati')
                ->body(implode("\n", $failed))
                ->danger()
                ->send();
        }
    }

    /**
     * Bypassa la query di default della table: carica tutti i documenti del
     * progetto in una sola query e li riordina in profondità (DFS) rispettando
     * parent_id/sort_order, in modo che ogni figlio segua subito il suo padre.
     *
     * Con una ricerca attiva l'albero resta lo stesso, ma si restringe ai soli
     * documenti che matchano (nel titolo o nel testo) e alla catena dei loro
     * genitori — così un risultato annidato si vede sempre nel suo contesto,
     * non isolato dalla gerarchia.
     *
     * @return Collection<int, Document>
     */
    protected function getOrderedDocuments(?string $search = null): Collection
    {
        $all = Document::query()
            ->where('documentable_type', $this->record?->getMorphClass())
            ->where('documentable_id', $this->record?->getKey())
            ->orderBy('sort_order')
            ->get()
            ->keyBy(fn (Document $document): int => $document->getKey());

        $includeIds = null;

        if (filled($search)) {
            $includeIds = collect();

            foreach ($all as $document) {
                if (mb_stripos($document->title, $search) === false) {
                    $snippet = self::contentSnippet($document->content, $search);

                    if ($snippet === null) {
                        continue;
                    }

                    $document->setAttribute('search_snippet', $snippet);
                }

                // Risale la catena dei genitori per tenere il risultato nel
                // suo contesto gerarchico invece che isolato in un elenco piatto.
                $current = $document;

                while ($current && ! $includeIds->contains($current->getKey())) {
                    $includeIds->push($current->getKey());
                    $current = $all->get($current->parent_id);
                }
            }
        }

        $documentsByParent = ($includeIds !== null ? $all->only($includeIds->all()) : $all)
            ->groupBy('parent_id');

        $ordered = collect();

        // Con una ricerca attiva i rami chiusi si ignorano: i risultati devono vedersi.
        $collapsed = $includeIds === null ? $this->collapsed : [];

        $walk = function (int $parentId, int $depth) use (&$walk, &$ordered, $documentsByParent, $collapsed): void {
            foreach ($documentsByParent->get($parentId, collect()) as $document) {
                $document->setAttribute('depth', $depth);
                $document->setAttribute('has_children', $documentsByParent->has($document->getKey()));
                $ordered->push($document);

                if (! in_array($document->getKey(), $collapsed, true)) {
                    $walk($document->getKey(), $depth + 1);
                }
            }
        };

        $walk(Document::defaultParentKey(), 0);

        return $ordered;
    }

    /**
     * Estratto di testo semplice attorno alla prima occorrenza nel contenuto
     * HTML, o null se non c'è. È testo grezzo: va escapato prima di mostrarlo.
     */
    private static function contentSnippet(?string $html, string $search): ?string
    {
        $text = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html))));
        $position = mb_stripos($text, $search);

        if ($position === false) {
            return null;
        }

        $start = max(0, $position - 30);

        return ($start > 0 ? '…' : '').mb_substr($text, $start, 80).'…';
    }

    /**
     * Preferiti dell'utente tra i documenti di questo progetto/cliente: una
     * query per render invece di due per riga (icona + tooltip della stella).
     *
     * @return array<int>
     */
    #[Computed]
    public function favoriteDocumentIds(): array
    {
        return self::currentUser()->favoriteDocuments()
            ->where('documentable_type', $this->record?->getMorphClass())
            ->where('documentable_id', $this->record?->getKey())
            ->pluck('documents.id')
            ->all();
    }

    private function isFavorite(Document $record): bool
    {
        return in_array($record->getKey(), $this->favoriteDocumentIds);
    }

    private static function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
