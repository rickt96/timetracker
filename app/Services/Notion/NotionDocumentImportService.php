<?php

namespace App\Services\Notion;

use App\Models\Document;
use App\Models\Project;
use App\Services\DocumentImportService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use League\CommonMark\CommonMarkConverter;
use Throwable;

/**
 * Twin of NotionTaskImportService, for a Notion database of pages rather than
 * of tasks. Every page becomes a Document filed under one given local
 * Project — there's no per-page project mapping here, the caller already
 * picked the Project the whole database belongs to.
 *
 * Unlike the Task import, the page body is always read: a Document without
 * its content is pointless, so a page whose body can't be fetched is skipped
 * entirely rather than saved title-only.
 *
 * The database is arbitrary (its id is an input, not a hardcoded constant),
 * so the title property is found by its Notion type ("title") rather than by
 * an assumed local name — a fresh database may not call it "Titolo".
 *
 * Re-running is safe: pages are matched on the Notion page uuid stored in
 * Document.notion_id, so an already-imported Document is updated in place.
 * ponytail: title/content are fully overwritten on every run — no
 * delimited-block preservation like the Task import's description, since
 * nothing here asks for merging manual edits back in. Add that if a Document
 * ever needs to survive being hand-edited between two imports.
 */
class NotionDocumentImportService
{
    private readonly NotionPageBodyRenderer $bodyRenderer;

    public function __construct(
        private readonly NotionClient $client,
        private readonly DocumentImportService $documentImportService,
        private readonly CommonMarkConverter $markdown,
    ) {
        // The image resolver lives here rather than on NotionPageBodyRenderer
        // itself: downloading and storing is document-import domain, the
        // renderer only knows text. Task import builds the renderer with no
        // resolver, so its "- Image: url" bullets are untouched.
        $this->bodyRenderer = new NotionPageBodyRenderer($client, $this->downloadImage(...));
    }

    public function import(
        string $databaseId,
        int $projectId,
        bool $dryRun,
        ?Closure $onProgress = null,
    ): NotionDocumentImportSummary {
        $summary = new NotionDocumentImportSummary;
        $report = fn (string $message) => $onProgress ? $onProgress($message) : null;

        $project = Project::findOrFail($projectId);

        $report('Recupero pagine dal database Notion...');
        $pages = $this->client->queryDatabase($databaseId);
        $summary->pagesFetched = $pages->count();
        $report("{$summary->pagesFetched} pagine ricevute. Lettura del corpo di ogni pagina in corso...");

        DB::beginTransaction();

        try {
            foreach ($pages as $index => $page) {
                $this->importPage($page, $project, $summary);

                if (($index + 1) % 25 === 0) {
                    $report(sprintf('%d/%d pagine elaborate...', $index + 1, $summary->pagesFetched));
                }
            }
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        if ($dryRun) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function importPage(array $page, Project $project, NotionDocumentImportSummary $summary): void
    {
        $pageId = $this->normalizeId((string) ($page['id'] ?? ''));

        if (($page['is_archived'] ?? $page['archived'] ?? false) === true) {
            $summary->pagesArchived++;

            return;
        }

        $title = $this->title($page);

        if (blank($title)) {
            $summary->documentsSkippedWithoutTitle++;
            $summary->warn("Pagina [{$pageId}]: titolo vuoto, saltata.");

            return;
        }

        try {
            $content = (string) $this->markdown->convert($this->bodyRenderer->render($pageId));
        } catch (NotionApiException $exception) {
            $summary->bodiesFailed++;
            $summary->warn(sprintf('"%s": corpo della pagina non recuperato, saltata — %s', Str::limit($title, 60), $exception->getMessage()));

            return;
        }

        $attributes = [
            'workspace_id' => $project->workspace_id,
            'documentable_type' => Project::class,
            'documentable_id' => $project->getKey(),
            'title' => $title,
            'content' => $content,
            'notion_id' => $pageId,
        ];

        $existing = Document::where('notion_id', $pageId)->first();

        if ($existing !== null) {
            $existing->update($attributes);
            $summary->documentsUpdated++;

            return;
        }

        Document::create($attributes);
        $summary->documentsCreated++;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function title(array $page): string
    {
        $properties = $page['properties'] ?? [];
        $properties = is_array($properties) ? $properties : [];

        $titleProperty = null;

        foreach ($properties as $property) {
            if (is_array($property) && ($property['type'] ?? null) === 'title') {
                $titleProperty = $property;

                break;
            }
        }

        if ($titleProperty === null) {
            return '';
        }

        $text = '';

        foreach ((array) ($titleProperty['title'] ?? []) as $fragment) {
            $plainText = is_array($fragment) ? ($fragment['plain_text'] ?? null) : null;

            if (is_string($plainText)) {
                $text .= $plainText;
            }
        }

        return trim($text);
    }

    /**
     * Notion serves page images from a short-lived signed S3 url (the
     * X-Amz-Expires in it is 3600s) — it has to be fetched during this same
     * run, so the content ends up with the same locally-stored, permanent
     * `<img>` src that uploading through the AdvancedRichEditor would give it,
     * via DocumentImportService::storeImage(). Null (not an exception) on any
     * failure: NotionPageBodyRenderer falls back to the plain "- Image: url"
     * line rather than losing the whole page over one broken image.
     */
    private function downloadImage(string $url): ?string
    {
        $response = Http::timeout(30)->get($url);

        if ($response->failed()) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $extension = is_string($path) ? pathinfo($path, PATHINFO_EXTENSION) : '';

        return $this->documentImportService->storeImage($response->body(), $extension);
    }

    /**
     * Notion hands out uuids dashed in payloads but dashless in urls; see
     * NotionTaskImportService::normalizeId.
     */
    private function normalizeId(string $id): string
    {
        return Str::lower(str_replace('-', '', $id));
    }
}
