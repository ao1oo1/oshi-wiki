<?php

namespace App\Services;

use App\Models\Tag;
use App\Repositories\TagRepository;
use App\Support\TagTaxonomy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class TagService
{
    public function __construct(
        private readonly TagRepository $repository
    ) {
    }

    public function paginate(int $perPage = 20, ?string $keyword = null): LengthAwarePaginator
    {
        return $this->repository->paginate($perPage, $keyword);
    }

    public function all(): Collection
    {
        return $this->repository->all();
    }

    public function create(array $data): Tag
    {
        $data['slug'] = $this->makeSlug($data['name']);
        $data = $this->normalizeClassification($data);
        $data = $this->applyReviewRule($data, false);
        $data['status'] = $data['status'] ?? 'draft';

        return $this->repository->create($data);
    }

    public function update(Tag $tag, array $data): bool
    {
        $data['slug'] = $tag->name === $data['name'] ? $tag->slug : $this->makeSlug($data['name']);
        $data = $this->normalizeClassification($data, $tag);
        $data = $this->applyReviewRule($data, true);
        $data['status'] = $data['status'] ?? $tag->status;

        return $this->repository->update($tag, $data);
    }

    public function delete(Tag $tag): bool
    {
        return $this->repository->delete($tag);
    }

    /**
     * 取り込み（CSV・テキスト）用：入力値を固定値にそろえる。判別できない値はそのまま残し、検証でエラーにする
     */
    public static function prepareImportInput(array $raw): array
    {
        $typeInput = $raw['type'] ?? null;
        $type = filled($typeInput) ? (TagTaxonomy::resolveType($typeInput) ?? $typeInput) : TagTaxonomy::TYPE_OTHER;

        $sub = $raw['subcategory'] ?? null;
        $subcategory = filled($sub) ? (TagTaxonomy::resolveSubcategory((string) $type, $sub) ?? $sub) : null;

        $applies = $raw['applies_to'] ?? null;

        return array_merge($raw, [
            'type' => $type,
            'subcategory' => $subcategory,
            'applies_to' => filled($applies) ? (TagTaxonomy::resolveAppliesTo($applies) ?? $applies) : null,
            'aliases' => filled($raw['aliases'] ?? null) ? implode("\n", TagTaxonomy::splitAliases($raw['aliases'])) : null,
            'sort_order' => filled($raw['sort_order'] ?? null) ? $raw['sort_order'] : 0,
        ]);
    }

    /** 取り込み（CSV・テキスト）用の検証ルール */
    public static function importRules(?string $type): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'reading' => ['nullable', 'string', 'max:255'],
            'aliases' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', \Illuminate\Validation\Rule::in(TagTaxonomy::typeKeys())],
            'subcategory' => ['nullable', \Illuminate\Validation\Rule::in(TagTaxonomy::subcategoryKeys((string) $type))],
            'applies_to' => ['nullable', \Illuminate\Validation\Rule::in(TagTaxonomy::appliesToKeys())],
            'summary' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'writing_notes' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'status' => ['required', 'in:draft,published,private'],
        ];
    }

    public static function importMessages(): array
    {
        return [
            'type.in' => '種類「:input」は使えません（使える値：'.implode(' / ', TagTaxonomy::typeKeys()).' または '.implode('・', TagTaxonomy::TYPES).'）。',
            'subcategory.in' => '小分類「:input」はこの種類では使えません。',
            'applies_to.in' => '付けられる対象「:input」は使えません（both / works / characters）。',
        ];
    }

    /**
     * 種別・小分類・付けられる対象を固定値にそろえる
     * （種別が分からない値は other、種別に合わない小分類は外す）
     */
    private function normalizeClassification(array $data, ?Tag $current = null): array
    {
        $type = TagTaxonomy::resolveType($data['type'] ?? null)
            ?? ($current ? TagTaxonomy::resolveTypeOrOther($current->type) : TagTaxonomy::TYPE_OTHER);
        $data['type'] = $type;

        if (array_key_exists('subcategory', $data) || ($current && $current->type !== $type)) {
            $data['subcategory'] = TagTaxonomy::resolveSubcategory($type, $data['subcategory'] ?? null);
        }

        $applies = TagTaxonomy::resolveAppliesTo($data['applies_to'] ?? null);
        $data['applies_to'] = $applies ?? ($current?->applies_to ?: TagTaxonomy::defaultAppliesTo($type));

        return $data;
    }

    private function makeSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'tag-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6));
        }

        $slug = $base;
        $count = 2;

        while ($this->repository->findBySlug($slug)) {
            $slug = $base . '-' . $count;
            $count++;
        }

        return $slug;
    }
    private function applyReviewRule(array $data, bool $isUpdate = false): array
    {
        if (auth()->check() && auth()->user()?->isSuperAdmin()) {
            return $data;
        }

        unset($data['status']);

        $data['status'] = 'draft';
        $data['review_status'] = 'pending';

        return $data;
    }


}
