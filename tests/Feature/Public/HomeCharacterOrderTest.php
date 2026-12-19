<?php

namespace Tests\Feature\Public;

use App\Models\Character;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeCharacterOrderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 名前順・表示順（sort_order）とは逆になるようにデータを作り、ID昇順で並ぶことを確認する
     */
    private function workWithCharacters(): Work
    {
        $work = Work::factory()->create(['title' => '並び順テスト作品', 'status' => 'published']);

        $names = ['ん最後の名前', 'か真ん中の名前', 'あ最初の名前'];
        foreach ($names as $i => $name) {
            $character = Character::factory()->create([
                'name' => $name,
                'work_id' => $work->id,
                'status' => 'published',
            ]);

            DB::table('character_work')->updateOrInsert(
                ['character_id' => $character->id, 'work_id' => $work->id],
                ['sort_order' => 100 - $i, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        return $work;
    }

    private function assertInIdOrder(string $html): void
    {
        $positions = array_map(
            fn (string $name) => mb_strpos($html, $name),
            ['ん最後の名前', 'か真ん中の名前', 'あ最初の名前']
        );

        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'キャラクターがID昇順で並んでいません');
    }

    public function test_home_lists_characters_in_id_order(): void
    {
        $this->workWithCharacters();

        $this->assertInIdOrder(
            $this->get(route('public.home'))->assertOk()->getContent()
        );
    }

    public function test_work_list_lists_characters_in_id_order(): void
    {
        $this->workWithCharacters();

        $this->assertInIdOrder(
            $this->get(route('public.works.index', ['keyword' => '並び順テスト作品']))->assertOk()->getContent()
        );
    }
}
