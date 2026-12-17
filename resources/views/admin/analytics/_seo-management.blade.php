<section
    id="seo-management"
    class="rounded-3xl border-4 border-[#FED7E2] bg-white p-6 shadow-sm"
>
    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <h2 class="text-2xl font-bold text-[#2D3748]">SEO管理</h2>
            <p class="mt-2 text-sm font-bold leading-7 text-[#718096]">
                サイト共通の検索表示情報とインデックス状況を管理します。
                この機能は最高管理者のみ利用できます。
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a
                href="{{ $seoDiagnostics['sitemap_url'] }}"
                target="_blank"
                rel="noopener"
                class="oshi-btn oshi-btn-sub"
            >
                サイトマップを確認
            </a>
            <a
                href="{{ $seoDiagnostics['robots_url'] }}"
                target="_blank"
                rel="noopener"
                class="oshi-btn oshi-btn-sub"
            >
                robots.txtを確認
            </a>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['公開作品', $seoDiagnostics['published_works'], '件'],
            ['公開キャラクター', $seoDiagnostics['published_characters'], '件'],
            ['検索ワード未設定の作品', $seoDiagnostics['works_without_keywords'], '件'],
            ['検索ワード未設定のキャラ', $seoDiagnostics['characters_without_keywords'], '件'],
        ] as [$label, $value, $suffix])
            <article class="rounded-2xl bg-[#FFF7FA] p-4">
                <p class="text-sm font-bold text-[#718096]">
                    {{ $label }}
                </p>
                <p class="mt-2 text-3xl font-bold text-[#2D3748]">
                    {{ number_format($value) }}
                    <span class="text-sm">{{ $suffix }}</span>
                </p>
            </article>
        @endforeach
    </div>

    @isset($seoAudit)
        <div id="seo-coverage" class="mt-8">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h3 class="text-xl font-bold text-[#2D3748]">ページ別SEOの入力状況</h3>
                    <p class="mt-1 text-sm leading-7 text-[#718096]">
                        公開中の作品・キャラクターのSEOタイトル・SEO説明・SEOキーワードの未設定件数です。
                        空欄のページは作品・キャラクター情報から自動作成した内容で表示されます。
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.analytics.seo.export', ['only_issues' => 1]) }}" class="oshi-btn oshi-btn-sub">
                        要対応ページをCSV出力
                    </a>
                    <a href="{{ route('admin.analytics.seo.export') }}" class="oshi-btn oshi-btn-sub">
                        全ページをCSV出力
                    </a>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-[#E2E8F0] text-[#718096]">
                            <th class="py-2 pr-4">種類</th>
                            <th class="py-2 pr-4 text-right">公開数</th>
                            <th class="py-2 pr-4 text-right">SEOタイトル未設定</th>
                            <th class="py-2 pr-4 text-right">SEO説明未設定</th>
                            <th class="py-2 pr-4 text-right">SEOキーワード未設定</th>
                            <th class="py-2 pr-4 text-right">検索ワード未設定</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['works' => '作品', 'characters' => 'キャラクター'] as $key => $label)
                            @php($coverage = $seoAudit[$key])
                            <tr class="border-b border-[#EDF2F7] font-bold text-[#2D3748]">
                                <td class="py-3 pr-4">{{ $label }}</td>
                                <td class="py-3 pr-4 text-right">{{ number_format($coverage['published']) }}</td>
                                @foreach (['missing_title', 'missing_description', 'missing_keywords', 'missing_search_keywords'] as $metric)
                                    <td class="py-3 pr-4 text-right {{ $coverage[$metric] > 0 ? 'text-[#C53030]' : 'text-[#2F855A]' }}">
                                        {{ number_format($coverage[$metric]) }}
                                        @if ($coverage['published'] > 0)
                                            <span class="text-xs text-[#718096]">
                                                （{{ round(($coverage['published'] - $coverage[$metric]) / $coverage['published'] * 100) }}%入力済）
                                            </span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="mt-3 text-sm font-bold text-[#2D3748]">
                SEOタイトルの重複：{{ number_format($seoAudit['duplicate_titles']) }}種類
                <span class="font-normal text-[#718096]">（同じタイトルのページが複数あると、検索結果でどちらか一方しか表示されにくくなります）</span>
            </p>

            @if (($seoIssues ?? collect())->isNotEmpty())
                <details class="mt-4 rounded-2xl border border-[#E2E8F0] bg-white p-4" open>
                    <summary class="cursor-pointer font-bold text-[#2D3748]">
                        要対応ページ（上位{{ $seoIssues->count() }}件）
                    </summary>

                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[700px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-[#E2E8F0] text-[#718096]">
                                    <th class="py-2 pr-4">種類</th>
                                    <th class="py-2 pr-4">名前</th>
                                    <th class="py-2 pr-4">問題点</th>
                                    <th class="py-2 pr-4">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($seoIssues as $issue)
                                    <tr class="border-b border-[#EDF2F7] align-top">
                                        <td class="py-2 pr-4">{{ $issue['type_label'] }}</td>
                                        <td class="py-2 pr-4 font-bold">{{ $issue['name'] }}</td>
                                        <td class="py-2 pr-4">
                                            <div class="flex flex-wrap gap-1">
                                                @foreach ($issue['problems'] as $problem)
                                                    <span class="rounded-full bg-[#FFF5F5] px-2 py-0.5 text-xs font-bold text-[#C53030]">{{ $problem }}</span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="py-2 pr-4 whitespace-nowrap">
                                            <a href="{{ $issue['edit_url'] }}" class="font-bold text-blue-700 underline">編集</a>
                                            <a href="{{ $issue['public_url'] }}" target="_blank" rel="noopener" class="ml-2 text-blue-700 underline">公開ページ</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>
    @endisset

    <form
        method="POST"
        action="{{ route('admin.analytics.seo.update') }}"
        class="mt-7 space-y-6"
    >
        @csrf
        @method('PATCH')

        <div class="grid gap-6 lg:grid-cols-2">
            <label class="block">
                <span class="oshi-label">サイトSEOタイトル</span>
                <input
                    type="text"
                    name="site_title"
                    value="{{ old('site_title', $seoSetting->site_title) }}"
                    maxlength="255"
                    class="oshi-input"
                >
            </label>

            <label class="block">
                <span class="oshi-label">Googleサイト確認コード</span>
                <input
                    type="text"
                    name="google_site_verification"
                    value="{{ old(
                        'google_site_verification',
                        $seoSetting->google_site_verification
                    ) }}"
                    maxlength="255"
                    class="oshi-input"
                    placeholder="QqGXYg2yOCNg..."
                >
                <span class="mt-2 block text-xs leading-6 text-[#718096]">
                    google-site-verification= を除いたコードだけを入力します。
                </span>
            </label>
        </div>

        <label class="block">
            <span class="oshi-label">共通description</span>
            <textarea
                name="site_description"
                rows="4"
                maxlength="500"
                class="oshi-input"
            >{{ old('site_description', $seoSetting->site_description) }}</textarea>
        </label>

        <label class="block">
            <span class="oshi-label">共通SEOワード</span>
            <textarea
                name="site_keywords"
                rows="4"
                maxlength="2000"
                class="oshi-input"
                placeholder="アニメ, 漫画, ゲーム, キャラクター"
            >{{ old('site_keywords', $seoSetting->site_keywords) }}</textarea>
        </label>

        <label class="block">
            <span class="oshi-label">共通OG画像URL</span>
            <input
                type="url"
                name="default_og_image_url"
                value="{{ old(
                    'default_og_image_url',
                    $seoSetting->default_og_image_url
                ) }}"
                maxlength="2000"
                class="oshi-input"
            >
        </label>

        <label class="inline-flex items-center gap-3 font-bold text-[#2D3748]">
            <input
                type="checkbox"
                name="append_site_name_to_titles"
                value="1"
                @checked(old(
                    'append_site_name_to_titles',
                    $seoSetting->append_site_name_to_titles
                ))
            >
            個別ページタイトルの末尾にサイト名を付ける
        </label>

        <div class="rounded-2xl border border-[#E2E8F0] bg-[#F8FAFC] p-5">
            <h3 class="font-bold text-[#2D3748]">SEO運用のおすすめ</h3>
            <ul class="mt-3 list-disc space-y-2 pl-5 text-sm leading-7 text-[#718096]">
                <li>作品・キャラクターごとに略称、英語名、よく使われる呼び名を登録する</li>
                <li>無関係な人気語は登録せず、実際の表記揺れだけを設定する</li>
                <li>Search Consoleでサイトマップと主要ページを定期確認する</li>
                <li>descriptionはページ内容を正確に要約する</li>
                <li>SEOキーワードは「キャラ名 身長」のように登録すると、ページ内の「よくある質問」と構造化データ（FAQ）に反映されます。値が未登録の項目は表示されません</li>
                <li>CSVで一括登録した後は <code>php artisan sitemap:generate</code> でサイトマップを更新する</li>
            </ul>
        </div>

        <button type="submit" class="oshi-btn">
            SEO設定を保存
        </button>
    </form>
</section>
