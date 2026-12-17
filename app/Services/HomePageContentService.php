<?php

namespace App\Services;

use App\Models\HomeFeaturedWork;
use App\Models\HomeNews;
use App\Models\Work;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * トップページCMS（人気作品・ピックアップ・NEWS）の表示データ。
 *
 * - 管理画面で登録した内容を、表示可・公開中の作品のみ並び順で返す
 * - 人気作品が1件も登録されていない間は、アクセス数の自動集計（PopularWorkService）で代替する
 * - 取得に失敗してもトップページを落とさず、空を返す
 */
class HomePageContentService
{
    public function __construct(
        private readonly PopularWorkService $popularWorkService,
    ) {
    }

    public function popularWorks(): Collection
    {
        $manual = $this->featuredWorks(HomeFeaturedWork::SECTION_POPULAR);

        return $manual->isNotEmpty() ? $manual : $this->popularWorkService->works();
    }

    public function pickupWorks(): Collection
    {
        return $this->featuredWorks(HomeFeaturedWork::SECTION_PICKUP);
    }

    public function news(): Collection
    {
        try {
            return HomeNews::query()
                ->where('is_visible', true)
                ->orderByDesc('display_date')
                ->orderByDesc('id')
                ->limit(HomeNews::DISPLAY_LIMIT)
                ->get();
        } catch (Throwable $e) {
            report($e);

            return new Collection();
        }
    }

    /**
     * 区分ごとの表示作品（公開中・未削除の親作品のみ）
     */
    public function featuredWorks(string $section): Collection
    {
        try {
            $ids = HomeFeaturedWork::query()
                ->where('section', $section)
                ->where('is_visible', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('work_id')
                ->all();

            if ($ids === []) {
                return new Collection();
            }

            $works = Work::query()
                ->where('status', 'published')
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            return new Collection(
                collect($ids)
                    ->map(fn ($id) => $works->get((int) $id))
                    ->filter()
                    ->take(HomeFeaturedWork::DISPLAY_LIMIT)
                    ->values()
                    ->all()
            );
        } catch (Throwable $e) {
            report($e);

            return new Collection();
        }
    }
}
