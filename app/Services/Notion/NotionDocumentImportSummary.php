<?php

namespace App\Services\Notion;

class NotionDocumentImportSummary
{
    public int $pagesFetched = 0;

    public int $pagesArchived = 0;

    public int $documentsCreated = 0;

    public int $documentsUpdated = 0;

    /** Pages with an empty title — nothing usable to name a Document with. */
    public int $documentsSkippedWithoutTitle = 0;

    /** Pages whose body couldn't be read: skipped rather than saved without content. */
    public int $bodiesFailed = 0;

    /**
     * @var array<int, string>
     */
    public array $warnings = [];

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }
}
