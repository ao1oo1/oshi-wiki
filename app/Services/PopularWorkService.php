<?php

namespace App\Services;

use App\Models\Work;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * トップページ「人気作品」エリア用の集計。
 *
 * - content_view_daily_stats（作品詳細の日別アクセス数）を直近 PERIOD_MONTHS ヶ月分合計
 * - 子作品（parent_work_id あり）のアクセスは親作品に合算
 * - 公開中・未削除の親作品のみ、アクセス数の多い順に ITEM_LIMIT 件
 * - 集計結果（作品IDの並び）は CACHE_SECONDS 秒キャッシュ
 */
class PopularWorkService
{
    public const PERIOD_MONTHS = 3;
    public const ITEM_LIMIT = 10;
    public const CACHE_KEY = 'public:popular-works:v1';
    public const CACHE_SECONDS = 3600;

    /**
     * 表示用：人気作品（順位順）。集計に失敗してもトップページを落とさず空を返す。
     */
    public function works(): Collection
    {
        try {
            $ids = Cache::remember(
                self::CACHE_KEY,
                self::CACHE_SECONDS,
                fn (): array => $this->rankedRootWorkIds()
            );

            if ($ids === []) {
                return new Collection();
            }

            // 公開状態はキャッシュ後に変わる可能性があるため、取得時にも再確認する
            $works = Work::query()
                ->where('status', 'published')
                ->whereNull('parent_work_id')
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            return new Collection(
                collect($ids)
                    ->map(fn (int $id) => $works->get($id))
                    ->filter()
                    ->values()
                    ->all()
            );
        } catch (Throwable $e) {
            report($e);

            return new Collection();
        }
    }

    /**
     * 集計本体（キャッシュなし・例外はそのまま投げる）。デプロイ時の動作確認にも使う。
     *
     * @return list<int>
     */
    public function rankedRootWorkIds(): array
    {
        $since = today()->subMonthsNoOverflow(self::PERIOD_MONTHS)->toDateString();
        $rootId = DB::raw('COALESCE(viewed.parent_work_id, viewed.id)');

        return DB::table('content_view_daily_stats as stats')
            ->join('works as viewed', 'viewed.id', '=', 'stats.viewable_id')
            ->join('works as root', 'root.id', '=', $rootId)
            ->where('stats.viewable_type', Work::class)
            ->where('stats.viewed_on', '>=', $since)
            ->where('root.status', 'published')
            ->whereNull('root.parent_work_id')
            ->whereNull('root.deleted_at')
            ->groupBy('root.id')
            ->select('root.id')
            ->selectRaw('SUM(stats.view_count) AS total_views')
            ->orderByDesc('total_views')
            ->orderBy('root.id')
            ->limit(self::ITEM_LIMIT)
            ->pluck('root.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
