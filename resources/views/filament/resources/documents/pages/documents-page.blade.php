<x-filament-panels::page>
    {{--
        Ctrl+K: mostra l'elenco se nascosto (azione "Mostra elenco" in testata)
        e porta il cursore nella ricerca documenti.
    --}}
    <div
        x-data="{
            focusSearch() {
                const focus = () => document.querySelector('.fi-ta-search-field input')?.focus()
                this.$wire.showDocumentList ? focus() : this.$wire.set('showDocumentList', true).then(() => this.$nextTick(focus))
            },
        }"
        x-on:keydown.ctrl.k.window.prevent="focusSearch()"
        class="flex items-start gap-6"
    >
        @if ($this->showDocumentList)
            <aside class="w-[28rem] shrink-0 grow-0 self-start">
                @livewire(\App\Filament\Resources\Documents\Widgets\DocumentTableWidget::class, [
                    'record' => $this->getRecord(),
                    'selectedDocumentId' => $this->selectedDocumentId,
                ])
            </aside>
        @endif

        <div class="min-w-0 flex-1">
            <div class="mx-auto max-w-4xl">
                <div class="mb-3 flex min-w-0 items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    <nav aria-label="Percorso documento" class="flex min-w-0 items-center gap-1">
                        @foreach ($this->getDocumentBreadcrumbs() as $crumb)
                            @if (! $loop->first)
                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 shrink-0 text-gray-400" />
                            @endif

                            @if ($crumb['url'])
                                <a href="{{ $crumb['url'] }}" wire:navigate class="truncate hover:text-gray-700 hover:underline dark:hover:text-gray-200">{{ $crumb['label'] }}</a>
                            @else
                                <span class="truncate font-medium text-gray-700 dark:text-gray-200" aria-current="page">{{ $crumb['label'] }}</span>
                            @endif
                        @endforeach
                    </nav>
                </div>

                @if ($this->selectedDocumentId)
                    {{--
                        Salvataggio automatico: $wire.$watch è profondo, quindi scatta a ogni
                        modifica di titolo, contenuto o allegati; dopo 1s di pausa salva.
                        "dirty" copre la finestra del debounce: chiudere la scheda chiede
                        conferma, una navigazione SPA salva al volo. Cambiare documento dalla
                        sidebar salva lato server (selectDocument), non serve altro.
                    --}}
                    <form
                        wire:submit="saveDocument"
                        x-data="{
                            dirty: false,
                            save: null,
                            init() {
                                this.save = Alpine.debounce(() => { this.dirty = false; this.$wire.saveDocument() }, 1000)
                                this.$wire.$watch('documentData', () => { this.dirty = true; this.save() })
                            },
                        }"
                        x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }"
                        x-on:livewire:navigate.window="if (dirty) { dirty = false; $wire.saveDocument() }"
                        x-on:keydown.ctrl.s.prevent="dirty = false; $wire.saveDocument()"
                        class="fi-section rounded-xl border border-gray-200 bg-white p-6 dark:border-white/10 dark:bg-gray-900"
                    >
                        <div class="-mt-3 mb-1 flex justify-end text-xs text-gray-400 dark:text-gray-500">
                            <span wire:loading wire:target="saveDocument">Salvataggio…</span>
                            <span wire:loading.remove wire:target="saveDocument" x-text="dirty ? 'Modifiche non salvate' : 'Salvato'"></span>
                        </div>

                        {{ $this->documentEditorForm }}
                    </form>
                @else
                    <div class="fi-section flex flex-col items-center justify-center gap-1 rounded-xl border border-gray-200 bg-white p-12 text-sm text-gray-500 dark:border-white/10 dark:bg-gray-900 dark:text-gray-400">
                        <span class="pt-12">Seleziona un documento.</span>
                        <span class="pb-12 text-xs">Ctrl+K per cercare</span>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
