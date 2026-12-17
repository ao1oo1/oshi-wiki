<?php

namespace App\Services\Admin;

use App\Models\Character;
use App\Models\Work;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * 公開中の作品・キャラクターについて、SEO項目の入力状況を点検する。
 */
class SeoAuditService
{
    public const TITLE_RECOMMENDED_MAX = 60;

    public const DESCRIPTION_RECOMMENDED_MIN = 50;

    public const DESCRIPTION_RECOMMENDED_MAX = 160;

    public function summary(): array
    {
        return [
            'works' => $this->coverage(Work::query(), 'works'),
            'characters' => $this->coverage(Character::query(), 'characters'),
            'duplicate_titles' => $this->duplicateTitles()->count(),
        ];
    }

    /**
     * 要対応ページ（問題のあるものだけ）を返す。
     */
    public function issues(int $limit = 50): Collection
    {
        return $this->rows()
            ->filter(fn (array $row) => $row['problems'] !== [])
            ->sortByDesc(fn (array $row) => count($row['problems']))
            ->take($limit)
            ->values();
    }

    /**
     * 公開中の全作品・キャラクターの点検結果（CSV出力用）。
     */
    public function rows(): Collection
    {
        $duplicates = $this->duplicateTitles();
        $rows = collect();

        $works = Work::query()
            ->where('status', 'published')
            ->orderBy('id')
            ->get($this->selectColumns('works', ['id', 'title', 'slug']));

        foreach ($works as $work) {
            $rows->push($this->row(
                'work',
                $work,
                (string) $work->title,
                route('admin.works.edit', $work),
                route('public.works.show', $work),
                $duplicates
            ));
        }

        Character::query()
            ->where('status', 'published')
            ->orderBy('id')
            ->select($this->selectColumns('characters', ['id', 'name', 'slug', 'work_id']))
            ->chunk(1000, function ($characters) use (&$rows, $duplicates): void {
                foreach ($characters as $character) {
                    $rows->push($this->row(
                        'character',
                        $character,
                        (string) $character->name,
                        route('admin.characters.edit', $character),
                        route('public.characters.show', $character),
                        $duplicates
                    ));
                }
            });

        return $rows;
    }

    private function row(
        string $type,
        Work|Character $model,
        string $name,
        string $editUrl,
        string $publicUrl,
        Collection $duplicates
    ): array {
        $title = trim((string) ($model->seo_title ?? ''));
        $description = trim((string) ($model->seo_description ?? ''));
        $keywords = trim((string) ($model->seo_keywords ?? ''));
        $problems = [];

        if ($title === '') {
            $problems[] = 'SEOタイトル未設定';
        } elseif (mb_strlen($title) > self::TITLE_RECOMMENDED_MAX) {
            $problems[] = 'SEOタイトルが長い（' . mb_strlen($title) . '文字）';
        }

        if ($title !== '' && $duplicates->has($title)) {
            $problems[] = 'SEOタイトルが重複';
        }

        if ($description === '') {
            $problems[] = 'SEO説明未設定';
        } elseif (mb_strlen($description) < self::DESCRIPTION_RECOMMENDED_MIN) {
            $problems[] = 'SEO説明が短い';
        } elseif (mb_strlen($description) > self::DESCRIPTION_RECOMMENDED_MAX) {
            $problems[] = 'SEO説明が長い（' . mb_strlen($description) . '文字）';
        }

        if ($keywords === '' && Schema::hasColumn($type === 'work' ? 'works' : 'characters', 'seo_keywords')) {
            $problems[] = 'SEOキーワード未設定';
        }

        return [
            'type' => $type,
            'type_label' => $type === 'work' ? '作品' : 'キャラクター',
            'id' => $model->getKey(),
            'name' => $name,
            'seo_title' => $title,
            'seo_description' => $description,
            'seo_keywords' => $keywords,
            'problems' => $problems,
            'edit_url' => $editUrl,
            'public_url' => $publicUrl,
        ];
    }

    private function coverage(Builder $query, string $table): array
    {
        $published = (clone $query)->where('status', 'published');

        return [
            'published' => (clone $published)->count(),
            'missing_title' => $this->blankCount(clone $published, $table, 'seo_title'),
            'missing_description' => $this->blankCount(clone $published, $table, 'seo_description'),
            'missing_keywords' => $this->blankCount(clone $published, $table, 'seo_keywords'),
            'missing_search_keywords' => $this->blankCount(clone $published, $table, 'search_keywords'),
        ];
    }

    private function blankCount(Builder $query, string $table, string $column): int
    {
        if (! Schema::hasColumn($table, $column)) {
            return (clone $query)->count();
        }

        return $query
            ->where(function (Builder $blank) use ($column): void {
                $blank->whereNull($column)->orWhere($column, '');
            })
            ->count();
    }

    /**
     * 作品・キャラクターをまたいで、同じSEOタイトルを使っているもの。
     *
     * @return Collection<string, int>
     */
    private function duplicateTitles(): Collection
    {
        $titles = collect();

        foreach ([Work::query(), Character::query()] as $query) {
            $titles = $titles->merge(
                $query
                    ->where('status', 'published')
                    ->whereNotNull('seo_title')
                    ->where('seo_title', '!=', '')
                    ->pluck('seo_title')
                    ->map(fn ($title) => trim((string) $title))
            );
        }

        return $titles
            ->countBy()
            ->filter(fn (int $count) => $count > 1);
    }

    private function selectColumns(string $table, array $base): array
    {
        return array_values(array_filter(
            array_merge($base, ['status', 'seo_title', 'seo_description', 'seo_keywords']),
            fn (string $column) => Schema::hasColumn($table, $column)
        ));
    }
}
