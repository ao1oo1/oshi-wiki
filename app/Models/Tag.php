<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Support\TagTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tag extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'reading',
        'aliases',
        'slug',
        'type',
        'legacy_type',
        'subcategory',
        'applies_to',
        'summary',
        'description',
        'writing_notes',
        'sort_order',
        'status',
        'review_status',
        'reviewed_at',
        'reviewed_by',
        'created_by'
    ];

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class)
            ->withPivot('note')
            ->withTimestamps();
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class)
            ->withPivot('note')
            ->withTimestamps();
    }
    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function getTypeLabelAttribute(): string
    {
        return TagTaxonomy::typeLabel($this->type);
    }

    public function getSubcategoryLabelAttribute(): ?string
    {
        return TagTaxonomy::subcategoryLabel($this->type, $this->subcategory);
    }

    public function getAppliesToLabelAttribute(): string
    {
        return TagTaxonomy::appliesToLabel($this->applies_to);
    }

    /** 種別（・小分類）の表示用：例「キャラクターの特徴 › 性格・内面」 */
    public function getClassificationLabelAttribute(): string
    {
        return $this->subcategory_label
            ? $this->type_label.' › '.$this->subcategory_label
            : $this->type_label;
    }

    /** @return list<string> */
    public function aliasList(): array
    {
        return TagTaxonomy::splitAliases($this->aliases);
    }

    /** 作品に付けられるタグ */
    public function scopeForWorks(Builder $query): Builder
    {
        return $query->whereIn('applies_to', [TagTaxonomy::APPLIES_WORKS, TagTaxonomy::APPLIES_BOTH]);
    }

    /** キャラクターに付けられるタグ */
    public function scopeForCharacters(Builder $query): Builder
    {
        return $query->whereIn('applies_to', [TagTaxonomy::APPLIES_CHARACTERS, TagTaxonomy::APPLIES_BOTH]);
    }

    /** 種別の決まった順 → 小分類 → 表示順 → よみがな → 名前 */
    public function scopeOrderedForDisplay(Builder $query): Builder
    {
        $cases = collect(TagTaxonomy::typeKeys())
            ->map(fn ($type, $i) => "WHEN '{$type}' THEN {$i}")
            ->implode(' ');

        return $query
            ->orderByRaw("CASE tags.type {$cases} ELSE 99 END")
            ->orderBy('tags.sort_order')
            ->orderByRaw('COALESCE(NULLIF(tags.reading, \'\'), tags.name)')
            ->orderBy('tags.name');
    }

    protected static function booted(): void
    {
        // OWNER_CREATED_BY_AUTO_SET
        static::creating(function ($model): void {
            if (auth()->check() && empty($model->created_by)) {
                $model->created_by = auth()->id();
            }
        });
        // /OWNER_CREATED_BY_AUTO_SET
    }

}
