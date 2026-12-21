<x-app-layout>
    <div class="w-full">
        <main class="oshi-admin-main w-full max-w-none">
            @include('admin.partials.flash')

            <div class="mb-6">
                <p class="oshi-muted">{{ $work->title }}</p>
                <h1 class="oshi-admin-title">
                    章・編CSV取り込み・出力
                </h1>
            </div>

            @if (session('csv_errors'))
                <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800">
                    <p class="font-bold">
                        取り込めなかった行があります。
                    </p>
                    <ul class="mt-2 list-disc pl-5">
                        @foreach (session('csv_errors') as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid grid-cols-1 gap-5">
                @foreach ([
                    'sections' => [
                        '章・編CSV',
                        '章名、概要、累積設定、状態など',
                    ],
                    'events' => [
                        '物語詳細CSV',
                        '各章の出来事、場所、結果など',
                    ],
                    'characters' => [
                        '登場キャラクターCSV',
                        '章時点の年齢・学年・所属など',
                    ],
                ] as $type => [$label, $description])
                    <section class="oshi-card w-full max-w-none">
                        <h2 class="text-xl font-bold">
                            {{ $label }}
                        </h2>
                        <p class="mt-2 text-sm text-gray-600">
                            {{ $description }}
                        </p>

                        <div class="mt-5 flex flex-wrap gap-2">
                            <a
                                class="oshi-btn oshi-btn-sub"
                                href="{{ route(
                                    'admin.works.story-sections.csv.sample',
                                    $type
                                ) }}"
                            >
                                サンプルCSV
                            </a>

                            <a
                                class="oshi-btn oshi-btn-sub"
                                href="{{ route(
                                    'admin.works.story-sections.csv.export',
                                    [$work, $type]
                                ) }}"
                            >
                                エクスポート
                            </a>
                        </div>

                        <form
                            method="POST"
                            enctype="multipart/form-data"
                            action="{{ route(
                                'admin.works.story-sections.csv.import',
                                $work
                            ) }}"
                            class="mt-5 space-y-4"
                        >
                            @csrf
                            <input
                                type="hidden"
                                name="type"
                                value="{{ $type }}"
                            >

                            <div>
                                <label>CSVファイル</label>
                                <input
                                    type="file"
                                    name="csv_file"
                                    accept=".csv,.txt"
                                    required
                                >
                            </div>

                            @if ($type === 'sections')
                                <div>
                                    <label>状態が空欄の場合</label>
                                    <select name="default_status">
                                        <option value="draft">
                                            下書き
                                        </option>
                                        <option value="published">
                                            公開
                                        </option>
                                        <option value="private">
                                            非公開
                                        </option>
                                    </select>
                                </div>
                            @endif

                            <button class="oshi-btn" type="submit">
                                {{ $label }}を取り込む
                            </button>
                        </form>
                    </section>
                @endforeach
            </div>

            <section class="oshi-card mt-6 w-full max-w-none">
                <h2 class="text-xl font-bold">CSVの形式</h2>
                <p class="mt-2">
                    1行目はヘッダーです。以下の列名を使用してください。
                    エクスポートしたCSVを編集して、そのまま再インポートできます。
                </p>
                <div class="mt-4 rounded bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    <p>取り込み先は、この画面の作品（{{ $work->title }}）です。work_id・work_title列は出力時の参考用で、取り込みには使いません。</p>
                    <p>すべての列が空欄の行は読み飛ばします。エラーの行があっても、正常な行は登録されます。</p>
                    <p>ファイルは .csv または .txt、最大10MBです。</p>
                </div>

                @include('admin.partials.csv-format', [
                    'heading' => '章・編CSV',
                    'level' => 'h3',
                    'card' => false,
                    'intro' => '必須列：title。章・編は1作品につき最大'.\App\Services\WorkStorySectionService::MAX_SECTIONS_PER_WORK.'件までです。',
                    'rows' => [
                        ['story_section_id', 'この作品の既存の章・編IDと一致した場合は更新。空欄または一致しないIDは新規登録。', '任意'],
                        ['work_id / work_title', '作品ID・作品名（出力用の参考列。取り込みには使いません）', '任意'],
                        ['parent_section_id', '親の章・編のID（親にできるのは最上位の章・編のみ）', '任意'],
                        ['parent_section_title', '親の章・編の名前（完全一致）。parent_section_idがあればそちらを優先。', '任意'],
                        ['section_type', implode(' / ', array_map(fn ($k, $v) => $k.'＝'.$v, array_keys(\App\Models\WorkStorySection::TYPES), \App\Models\WorkStorySection::TYPES)).'。空欄は chapter。', '任意'],
                        ['section_number', '番号（整数）', '任意'],
                        ['title', '章・編の名前', '必須'],
                        ['title_kana', '読み仮名', '任意'],
                        ['short_label', '短い表記（例：1章）', '任意'],
                        ['synopsis', '概要', '任意'],
                        ['cumulative_settings', 'この章までに登場する設定', '任意'],
                        ['notes', '備考', '任意'],
                        ['spoiler_level', 'none＝なし / minor＝軽度 / major＝重大。空欄は none。', '任意'],
                        ['sort_order', '表示順（整数）。空欄は0。', '任意'],
                        ['status', 'published / draft / private。空欄の場合は画面の「状態が空欄の場合」の値。', '任意'],
                    ],
                ])

                @include('admin.partials.csv-format', [
                    'heading' => '物語詳細CSV',
                    'level' => 'h3',
                    'card' => false,
                    'intro' => '必須列：story_section_id、title（story_section_idの値は、section_titleで章を指定する場合は空欄可）。物語詳細は1章につき最大'.\App\Services\WorkStorySectionService::MAX_EVENTS_PER_SECTION.'件までです。',
                    'rows' => [
                        ['story_event_id', 'その章の既存の物語詳細IDと一致した場合は更新。空欄または一致しないIDは新規登録。', '任意'],
                        ['story_section_id', '登録先の章・編ID', '条件付き'],
                        ['work_id', '作品ID（出力用の参考列。取り込みには使いません）', '任意'],
                        ['section_title', '登録先の章・編の名前（完全一致・作品内で1件に決まること）。story_section_idが空欄または見つからない場合に使います。', '条件付き'],
                        ['event_number', '作中の出来事番号（整数）', '任意'],
                        ['title', '出来事の名称', '必須'],
                        ['timing', '時期・タイミング', '任意'],
                        ['summary', '出来事の詳しい内容', '任意'],
                        ['appearing_characters', '登場人物名（自由入力。例：監督生・グリム・エース）', '任意'],
                        ['location', '場所', '任意'],
                        ['outcome', '出来事の結果', '任意'],
                        ['spoiler_level', 'none＝なし / minor＝軽度 / major＝重大。空欄は none。', '任意'],
                        ['notes', '補足事項', '任意'],
                        ['sort_order', '表示順（整数）。空欄は0。', '任意'],
                    ],
                ])

                @include('admin.partials.csv-format', [
                    'heading' => '登場キャラクターCSV',
                    'level' => 'h3',
                    'card' => false,
                    'intro' => '必須列：story_section_id、character_id（値は、section_title・character_nameで指定する場合は空欄可）。同じ章・同じキャラクターの行は上書き更新されます。',
                    'rows' => [
                        ['story_section_character_id', '出力用の参考列（取り込みでは、章とキャラクターの組み合わせで更新・新規を判断します）', '任意'],
                        ['story_section_id', '登録先の章・編ID', '条件付き'],
                        ['work_id', '作品ID（出力用の参考列。取り込みには使いません）', '任意'],
                        ['section_title', '登録先の章・編の名前（完全一致・作品内で1件に決まること）。story_section_idが空欄または見つからない場合に使います。', '条件付き'],
                        ['character_id', 'キャラクターID（この作品に紐付いているキャラクターのみ）', '条件付き'],
                        ['character_name', 'キャラクター名（完全一致）。character_idが空欄または見つからない場合に使います。', '条件付き'],
                        ['appearance_type', 'main＝主要登場 / appears＝登場 / flashback＝回想 / name_only＝名前のみ / other＝その他。空欄は appears。', '任意'],
                        ['age_at_section', 'この章時点の年齢', '任意'],
                        ['school_grade_at_section', 'この章時点の学年', '任意'],
                        ['class_at_section', 'この章時点のクラス', '任意'],
                        ['affiliation_at_section', 'この章時点の所属', '任意'],
                        ['position_at_section', 'この章時点の役職・立場', '任意'],
                        ['character_state', 'この章時点の状態', '任意'],
                        ['first_appearance', '初登場なら 1（true / yes / はい も可）。それ以外は初登場でない扱い。', '任意'],
                        ['notes', '備考', '任意'],
                        ['sort_order', '表示順（整数）。空欄は0。', '任意'],
                    ],
                ])
            </section>

            <div class="mt-6">
                <a
                    class="oshi-btn oshi-btn-sub"
                    href="{{ route(
                        'admin.works.story-sections.index',
                        $work
                    ) }}"
                >
                    章・編一覧へ戻る
                </a>
            </div>
        </main>
    </div>
</x-app-layout>
