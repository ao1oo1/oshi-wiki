<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Tag;
use App\Models\Work;
use App\Services\HomePageContentService;
use App\Support\PublicEntitySeo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkController extends Controller
{
    /** トップページ「作品から探す」に表示する件数 */
    public const HOME_WORK_LIMIT = 9;

    /** 作品カードに表示するキャラクター数（public/works/index.blade.php と合わせる） */
    public const CARD_CHARACTER_LIMIT = 4;

    // 「タグから探す」に出すタグの最大数
    public const TAG_LIST_LIMIT = 18;

    /**
     * 作品カード（トップ・作品一覧）で使う作品の列。
     * 作品・キャラクターには長文の列が多く、全列＋全キャラクター＋キャラクターのタグを
     * 読み込むとデータ増加でメモリ上限（128MB）を超え、トップページが500になったため、
     * カードに表示する分だけを読み込む。
     *
     * @return list<string>
     */
    /**
     * 「タグから探す」に出すタグ。
     * 公開中の作品・キャラクターの登録件数（合計）が多い順に最大 TAG_LIST_LIMIT 件。
     * 登録件数が0件のタグは出さない。
     */
    private function listedTags(): Collection
    {
        $published = fn ($query) => $query->where('status', 'published');

        return Tag::query()
            ->where('status', 'published')
            ->where(function ($query) use ($published): void {
                $query->whereHas('works', $published)
                    ->orWhereHas('characters', $published);
            })
            ->withCount([
                'works' => $published,
                'characters' => $published,
            ])
            ->orderByRaw('(works_count + characters_count) desc')
            ->orderBy('name')
            ->limit(self::TAG_LIST_LIMIT)
            ->get();
    }

    private function workCardColumns(): array
    {
        return [
            'works.id',
            'works.title',
            'works.title_kana',
            'works.genre',
            'works.original_media',
            'works.status',
            'works.parent_work_id',
            'works.created_at',
            'works.updated_at',
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function workCardRelations(): array
    {
        return ['tags:tags.id,tags.name'];
    }

    /**
     * 各作品カードの「登録キャラクター」（公開中・表示順→ID順・最大 CARD_CHARACTER_LIMIT 件）を
     * 名前だけの軽いモデルで characters リレーションに入れる。
     */
    private function attachCardCharacters(Collection $works): void
    {
        if ($works->isEmpty()) {
            return;
        }

        $rows = DB::table('character_work')
            ->join('characters', 'characters.id', '=', 'character_work.character_id')
            ->whereIn('character_work.work_id', $works->modelKeys())
            ->where('characters.status', 'published')
            ->whereNull('characters.deleted_at')
            ->orderBy('character_work.work_id')
            // 表示順（任意）が入っているキャラクターを小さい順に先頭へ。未入力はその後にID順
            ->orderByRaw('characters.display_order IS NULL')
            ->orderBy('characters.display_order')
            ->orderBy('characters.id')
            ->select([
                'character_work.work_id',
                'characters.id',
                'characters.name',
                'characters.status',
            ])
            ->cursor();

        $byWork = [];
        foreach ($rows as $row) {
            $workId = (int) $row->work_id;
            $byWork[$workId] ??= [];
            if (count($byWork[$workId]) >= self::CARD_CHARACTER_LIMIT || isset($byWork[$workId][$row->id])) {
                continue;
            }
            $byWork[$workId][$row->id] = (new Character())->forceFill([
                'id' => (int) $row->id,
                'name' => $row->name,
                'status' => $row->status,
            ]);
        }

        $works->each(function (Work $work) use ($byWork): void {
            $work->setRelation(
                'characters',
                new Collection(array_values($byWork[$work->id] ?? []))
            );
        });
    }

    public function home(HomePageContentService $homePageContent): View
    {
        $keyword = trim((string) request('keyword', ''));
        $tagId = request('tag_id');

        if ($keyword !== '' || $tagId) {
            return $this->index();
        }

        $works = Work::query()
            ->select($this->workCardColumns())
            ->with($this->workCardRelations())
            ->where('status', 'published')
            ->whereNull('parent_work_id')
            ->latest()
            ->limit(self::HOME_WORK_LIMIT)
            ->get();

        $worksCount = Work::query()
            ->where('status', 'published')
            ->whereNull('parent_work_id')
            ->count();

        $tags = $this->listedTags();

        $tagsCount = Tag::query()
            ->where('status', 'published')
            ->count();

        $this->attachCardCharacters($works);

        $originalMedia = Work::query()
            ->where('status', 'published')
            ->whereNull('parent_work_id')
            ->whereNotNull('original_media')
            ->where('original_media', '!=', '')
            ->distinct()
            ->orderBy('original_media')
            ->pluck('original_media');

        return view('public.works.index', [
            'works' => $works,
            'tags' => $tags,
            'originalMedia' => $originalMedia,
            'keyword' => $keyword,
            'selectedTagId' => $tagId,
            'selectedOriginalMedia' => null,
            'isHome' => true,
            'worksCount' => $worksCount,
            'tagsCount' => $tagsCount,
            'popularWorks' => $homePageContent->popularWorks(),
            'pickupWorks' => $homePageContent->pickupWorks(),
            'homeNews' => $homePageContent->news(),
        ]);
    }

    public function index(): View
    {
        $keyword = trim((string) request('keyword', ''));
        $tagId = request('tag_id');
        $originalMediaFilter = trim((string) request('original_media', ''));

        $keywords = collect(preg_split('/[\s　]+/u', $keyword))
            ->filter()
            ->values();

        $works = Work::query()
            ->select($this->workCardColumns())
            ->with($this->workCardRelations())
            ->where('status', 'published')
            ->whereNull('parent_work_id')
            ->when($originalMediaFilter !== '', fn ($query) => $query->where('original_media', $originalMediaFilter))
            ->when($tagId, function ($query) use ($tagId) {
                $query->where(function ($query) use ($tagId): void {
                    $query
                        ->whereHas(
                            'tags',
                            fn ($tagQuery) =>
                                $tagQuery->where(
                                    'tags.id',
                                    $tagId
                                )
                        )
                        ->orWhereHas(
                            'publishedChildWorks.tags',
                            fn ($tagQuery) =>
                                $tagQuery->where(
                                    'tags.id',
                                    $tagId
                                )
                        );
                });
            })
            ->when(
                $keywords->count(),
                function ($query) use ($keywords): void {
                    foreach ($keywords as $word) {
                        $query->where(
                            function ($query) use ($word): void {
                                $like = '%' . $word . '%';

                                $this->applyWorkSearchMatch(
                                    $query,
                                    $like
                                );

                                $query->orWhereHas(
                                    'publishedChildWorks',
                                    function ($childQuery) use ($like): void {
                                        $this->applyWorkSearchMatch(
                                            $childQuery,
                                            $like
                                        );
                                    }
                                );
                            }
                        );
                    }
                }
            )
            ->latest()
            ->get();

        $originalMedia = Work::query()
            ->where('status', 'published')
            ->whereNull('parent_work_id')
            ->whereNotNull('original_media')
            ->where('original_media', '!=', '')
            ->distinct()
            ->orderBy('original_media')
            ->pluck('original_media');

        $tags = $this->listedTags();

        // 選んでいるタグが18件の外にあっても、タグ欄に表示して選択中とわかるようにする
        if ($tagId && ! $tags->contains('id', (int) $tagId)) {
            $selectedTag = Tag::query()
                ->where('status', 'published')
                ->withCount([
                    'works' => fn ($query) => $query->where('status', 'published'),
                    'characters' => fn ($query) => $query->where('status', 'published'),
                ])
                ->find($tagId);

            if ($selectedTag) {
                $tags->push($selectedTag);
            }
        }

        $tagsCount = Tag::query()
            ->where('status', 'published')
            ->count();

        $this->attachCardCharacters($works);

        return view('public.works.index', [
            'works' => $works,
            'tags' => $tags,
            'originalMedia' => $originalMedia,
            'keyword' => $keyword,
            'selectedTagId' => $tagId,
            'selectedOriginalMedia' => $originalMediaFilter,
            'isHome' => false,
            'worksCount' => null,
            'tagsCount' => $tagsCount,
        ]);
    }

    private function applyWorkSearchMatch(
        $query,
        string $like
    ): void {
        $query
            ->where('title', 'like', $like)
            ->orWhere('title_kana', 'like', $like)
            ->orWhere('search_keywords', 'like', $like)
            ->orWhere('genre', 'like', $like)
            ->orWhere('original_media', 'like', $like)
            ->orWhere('description', 'like', $like)
            ->orWhereHas(
                'tags',
                function ($tagQuery) use ($like): void {
                    $tagQuery
                        ->where('tags.name', 'like', $like)
                        ->orWhere('tags.reading', 'like', $like)
                        ->orWhere('tags.aliases', 'like', $like)
                        ->orWhere('tags.type', 'like', $like)
                        ->orWhere(
                            'tags.description',
                            'like',
                            $like
                        );
                }
            )
            ->orWhereHas(
                'allPublishedStorySections',
                function ($sectionQuery) use ($like): void {
                    $sectionQuery
                        ->where('work_story_sections.title', 'like', $like)
                        ->orWhere('work_story_sections.title_kana', 'like', $like)
                        ->orWhere('work_story_sections.short_label', 'like', $like)
                        ->orWhere('work_story_sections.synopsis', 'like', $like)
                        ->orWhere('work_story_sections.cumulative_settings', 'like', $like)
                        ->orWhere('work_story_sections.notes', 'like', $like)
                        ->orWhereHas('events', function ($eventQuery) use ($like): void {
                            $eventQuery
                                ->where('work_story_section_events.title', 'like', $like)
                                ->orWhere('work_story_section_events.timing', 'like', $like)
                                ->orWhere('work_story_section_events.summary', 'like', $like)
                                ->orWhere('work_story_section_events.location', 'like', $like)
                                ->orWhere('work_story_section_events.outcome', 'like', $like)
                                ->orWhere('work_story_section_events.notes', 'like', $like);
                        })
                        ->orWhereHas('characters', function ($characterQuery) use ($like): void {
                            $characterQuery
                                ->where('characters.status', 'published')
                                ->where(function ($characterQuery) use ($like): void {
                                    $characterQuery
                                        ->where('characters.name', 'like', $like)
                                        ->orWhere('characters.name_kana', 'like', $like)
                                        ->orWhere('character_work_story_section.age_at_section', 'like', $like)
                                        ->orWhere('character_work_story_section.school_grade_at_section', 'like', $like)
                                        ->orWhere('character_work_story_section.class_at_section', 'like', $like)
                                        ->orWhere('character_work_story_section.affiliation_at_section', 'like', $like)
                                        ->orWhere('character_work_story_section.position_at_section', 'like', $like)
                                        ->orWhere('character_work_story_section.character_state', 'like', $like)
                                        ->orWhere('character_work_story_section.notes', 'like', $like);
                                });
                        });
                }
            )
            ->orWhereHas(
                'linkedCharacters',
                function ($characterQuery) use ($like): void {
                    $characterQuery
                        ->where(
                            'characters.status',
                            'published'
                        )
                        ->where(
                            function ($characterQuery) use ($like): void {
                                $characterQuery
                                    ->where(
                                        'characters.name',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.name_kana',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.real_name',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.aliases',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.name_english',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.search_keywords',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.gender',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.age',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.birthday',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.height',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.weight',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.blood_type',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.birthplace',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.voice_actors',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.species',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.affiliation',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.school_grade_class',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.occupation_position',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.family_structure',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.first_person',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.second_person',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.basic_tone',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.catchphrases',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.distinctive_speech',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.tone_by_relationship',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.short_quote_examples',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.personality',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.appearance',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.abilities',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.background',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.story_activities',
                                        'like',
                                        $like
                                    )
                                    ->orWhere(
                                        'characters.source_title',
                                        'like',
                                        $like
                                    )
                                    ->orWhereHas(
                                        'tags',
                                        function ($tagQuery) use ($like): void {
                                            $tagQuery
                                                ->where(
                                                    'tags.name',
                                                    'like',
                                                    $like
                                                )
                                                ->orWhere('tags.reading', 'like', $like)
                                                ->orWhere('tags.aliases', 'like', $like)
                                                ->orWhere(
                                                    'tags.type',
                                                    'like',
                                                    $like
                                                )
                                                ->orWhere(
                                                    'tags.description',
                                                    'like',
                                                    $like
                                                );
                                        }
                                    );
                            }
                        );
                }
            );
    }

    public function show(Work $work): View {
        $work->loadMissing([
            'parentWork',
            'publishedChildWorks',
        ]);

        if (
            $work->parentWork
            && ! $work->parentWork->isPublished()
        ) {
            abort(404);
        }


        abort_unless($work->status === 'published', 404);

        $work->load([
            'tags' => fn ($query) => $query->orderedForDisplay(),
            'linkedCharacters' => function ($query) {
                $query->where('characters.status', 'published')
                    ->with(['tags' => fn ($tagQuery) => $tagQuery->orderedForDisplay()])
                    ->reorder()
                    ->orderBy('characters.id');
            },
            'characterRelationships' => function ($query) {
                $query->where('status', 'published')
                    ->with(['fromCharacter', 'toCharacter'])
                    ->latest();
            },
        ]);

        // 「章・編ごとの物語詳細」を表示するときだけ読み込む（config/public_pages.php）
        if (config('public_pages.show_work_story_sections', false)) {
            $work->load(['publishedStorySections' => function ($query) {
                $query->with([
                    'events',
                    'characters' => function ($characterQuery) {
                        $characterQuery
                            ->where('characters.status', 'published')
                            ->orderByPivot('sort_order');
                    },
                    'childSections' => function ($childQuery) {
                        $childQuery
                            ->whereIn(
                                'status',
                                ['draft', 'published']
                            )
                            ->with([
                                'events',
                                'characters' => function ($characterQuery) {
                                    $characterQuery
                                        ->where('characters.status', 'published')
                                        ->orderByPivot('sort_order');
                                },
                            ]);
                    },
                ]);
            }]);
        }

        $work->setRelation(
            'characters',
            $work->linkedCharacters
        );

        return view('public.works.show', [
            'work' => $work,
            'entitySeo' => PublicEntitySeo::forWork($work),
        ]);
    }
}
