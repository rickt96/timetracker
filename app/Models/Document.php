<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SolutionForest\FilamentTree\Concern\ModelTree;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['workspace_id', 'parent_id', 'documentable_type', 'documentable_id', 'title', 'slug', 'content', 'created_by', 'sort_order', 'notion_id'])]
class Document extends Model implements HasMedia
{
    use InteractsWithMedia, ModelTree;

    public const string MEDIA_COLLECTION_ATTACHMENTS = 'attachments';

    /** Titolo delle pagine create dalla sidebar, prima che l'utente lo cambi. */
    public const string UNTITLED = 'Senza titolo';

    protected $casts = [
        'parent_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Document $document) {
            if (blank($document->slug)) {
                $document->slug = Str::slug($document->title) ?: 'documento';
            }
        });

        // Lo slug segue il titolo: le pagine nascono "Senza titolo" e il titolo
        // vero arriva col salvataggio automatico. I vecchi URL restano validi,
        // si risolvono solo per id (vedi resolveKeyFromUrlSegment()).
        static::updating(function (Document $document) {
            if ($document->isDirty('title')) {
                $document->slug = Str::slug($document->title) ?: 'documento';
            }
        });
    }

    public function determineOrderColumnName(): string
    {
        return 'sort_order';
    }

    public function registerMediaCollections(): void
    {
        // 'public' disk esplicito, coerente con Task/Invoice — vedi
        // ModelFolderPathGenerator per il path (documents/{media id}/...).
        $this->addMediaCollection(self::MEDIA_COLLECTION_ATTACHMENTS)
            ->useDisk('public');
    }

    /**
     * Copia completa: sotto-pagine (ricorsive) e allegati inclusi, autore =
     * chi duplica. La copia radice va subito dopo l'originale e prende il
     * suffisso "(Copia)"; le sotto-pagine mantengono titolo e ordine relativo.
     * notion_id non si copia, altrimenti il re-import Notion aggiornerebbe
     * la copia al posto dell'originale.
     */
    public function duplicate(int $authorId): self
    {
        return DB::transaction(function () use ($authorId): self {
            static::query()
                ->where('documentable_type', $this->documentable_type)
                ->where('documentable_id', $this->documentable_id)
                ->where('parent_id', $this->parent_id)
                ->where('sort_order', '>', $this->sort_order)
                ->increment('sort_order');

            return $this->copyInto($this->parent_id, $authorId, $this->title.' (Copia)', $this->sort_order + 1);
        });
    }

    private function copyInto(int $parentId, int $authorId, string $title, int $sortOrder): self
    {
        $copy = $this->replicate(['slug', 'notion_id']);
        $copy->fill([
            'parent_id' => $parentId,
            'title' => $title,
            'sort_order' => $sortOrder,
            'created_by' => $authorId,
        ])->save();

        foreach ($this->getMedia(self::MEDIA_COLLECTION_ATTACHMENTS) as $media) {
            $media->copy($copy, self::MEDIA_COLLECTION_ATTACHMENTS);
        }

        static::query()
            ->where('parent_id', $this->getKey())
            ->orderBy('sort_order')
            ->get()
            ->each(fn (Document $child) => $child->copyInto($copy->getKey(), $authorId, $child->title, $child->sort_order));

        return $copy;
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'parent_id');
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Segmento URL permalink: l'id resta l'unica chiave di risoluzione,
     * lo slug è solo decorativo (segue il titolo).
     */
    public function urlSegment(): string
    {
        return $this->getKey().($this->slug ? '-'.$this->slug : '');
    }

    public static function resolveKeyFromUrlSegment(string $segment): ?int
    {
        return preg_match('/^(\d+)/', $segment, $matches) ? (int) $matches[1] : null;
    }

    /**
     * @return MorphToMany<User, $this>
     */
    public function favoritedBy(): MorphToMany
    {
        return $this->morphToMany(User::class, 'favoritable', 'favorites')->withTimestamps();
    }
}
