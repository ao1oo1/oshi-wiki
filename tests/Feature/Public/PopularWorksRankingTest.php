<?php

namespace Tests\Feature\Public;

use App\Models\ContentViewDailyStat;
use App\Models\Work;
use App\Services\PopularWorkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PopularWorksRankingTest extends TestCase
{
    use RefreshDatabase;

    private function views(Work $work, int $count, string $date): void
    {
        ContentViewDailyStat::query()->create([
            'viewable_type' => Work::class,
            'viewable_id' => $work->id,
            'viewed_on' => $date,
            'view_count' => $count,
        ]);
    }

    public function test_ranks_published_root_works_by_views_in_last_three_months(): void
    {
        $a = Work::factory()->create(['title' => '人気A', 'status' => 'published']);
        $b = Work::factory()->create(['title' => '人気B', 'status' => 'published']);
        $old = Work::factory()->create(['title' => '古いアクセス', 'status' => 'published']);
        $draft = Work::factory()->create(['title' => '下書き作品', 'status' => 'draft']);
        $child = Work::factory()->create([
            'title' => 'Bの子作品', 'status' => 'published', 'parent_work_id' => $b->id,
        ]);

        $this->views($a, 50, today()->toDateString());
        $this->views($b, 30, today()->subDays(10)->toDateString());
        $this->views($child, 40, today()->subMonth()->toDateString()); // B に合算 → 70
        $this->views($old, 999, today()->subMonths(4)->toDateString()); // 期間外
        $this->views($draft, 500, today()->toDateString()); // 非公開

        $ids = app(PopularWorkService::class)->rankedRootWorkIds();

        $this->assertSame([$b->id, $a->id], $ids);
    }

    public function test_limits_to_ten_works(): void
    {
        foreach (range(1, 12) as $i) {
            $work = Work::factory()->create(['status' => 'published']);
            $this->views($work, $i, today()->toDateString());
        }

        $this->assertCount(
            PopularWorkService::ITEM_LIMIT,
            app(PopularWorkService::class)->works()
        );
    }

    public function test_home_shows_popular_works_as_text_links_below_tags(): void
    {
        $work = Work::factory()->create(['title' => '人気のテスト作品', 'status' => 'published']);
        $this->views($work, 5, today()->toDateString());

        $html = $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('人気作品')
            ->assertSee(route('public.works.show', $work), false)
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'popular-works-heading'),
            strpos($html, 'タグから探す')
        );
    }

    public function test_home_hides_section_when_no_views(): void
    {
        Work::factory()->create(['status' => 'published']);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertDontSee('popular-works-heading', false);
    }
}
