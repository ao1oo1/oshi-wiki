<!DOCTYPE html>
<html lang="ja">
<head>
    @include('partials.favicon')
    @include('partials.google-adsense')
    @include('partials.google-analytics')
    @include('partials.seo-meta', [
        'pageSeoTitle' => ($isHome ?? false)
            ? 'Oshi-Wiki｜アニメ・漫画・ゲームの創作支援データベース'
            : '作品一覧｜Oshi-Wiki',
        'pageSeoDescription' => ($isHome ?? false)
            ? 'Oshi-Wikiは、アニメ・漫画・ゲーム・小説のキャラクター、人物関係、ストーリー、世界観、用語、年表を整理した創作支援データベースです。'
            : 'Oshi-Wikiに登録されたアニメ・漫画・ゲーム・小説作品を検索・閲覧できます。',
    ])


    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ ($isHome ?? false)
        ? 'Oshi-Wiki｜アニメ・漫画・ゲームの創作支援データベース'
        : '作品一覧｜Oshi-Wiki' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Zen+Maru+Gothic:wght@500;700&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($isHome ?? false)
        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => 'Oshi-Wiki',
                'alternateName' => ['推しウィキ', 'oshi-wiki'],
                'url' => route('public.home'),
                'description' => 'アニメ・漫画・ゲーム・小説のキャラクター、人物関係、ストーリー、世界観、用語、年表を整理した創作支援データベースです。',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>
    @endif
</head>
<body>


    @include('public.partials.header')

    @include(
        'public.partials.impression-ads',
        ['position' => 'page_top']
    )

    <div id="page-top"></div>

    @include(
        'partials.page-jump-navigation',
        ['position' => 'top']
    )

    <main class="oshi-container">
        <section class="oshi-hero">
            @if ($isHome ?? false)
                <h1 class="sr-only">
                    Oshi-Wiki｜アニメ・漫画・ゲームの創作支援データベース
                </h1>

                <div class="mb-8 overflow-hidden rounded-3xl">
                    <picture class="block w-full">
                        <source
                            media="(max-width: 767px)"
                            srcset="{{ asset('images/top-02.jpg') }}"
                        >
                        <img
                        src="{{ asset('images/top_img.jpg') }}"
                        alt="Oshi-Wiki アニメ・漫画・ゲームの創作支援データベース"
                        class="block h-auto w-full"
                    >
                    </picture>
                </div>
            @else
                <h1>作品一覧</h1>
            @endif
                <form
                    method="GET"
                    action="{{ route('public.works.index') }}"
                    class="oshi-search-box"
                >
                    <input
                        type="text"
                        name="keyword"
                        value="{{ $keyword ?? '' }}"
                        placeholder="例：作品名 キャラ名 タグ"
                        autocomplete="off"
                    >

                    @if (!empty($selectedTagId))
                        <input
                            type="hidden"
                            name="tag_id"
                            value="{{ $selectedTagId }}"
                        >
                    @endif

                    @if (!($isHome ?? false) && !empty($selectedOriginalMedia))
                        {{-- 作品一覧では、選んでいる原作媒体のまま検索する --}}
                        <input
                            type="hidden"
                            name="original_media"
                            value="{{ $selectedOriginalMedia }}"
                        >
                    @endif

                    <button type="submit">
                        検索
                    </button>
                </form>

                <p class="oshi-public-hero-search-note">
                    作品名・キャラクター名・タグ・説明文・章名・物語詳細をまとめて検索できます。
                    スペース区切りでAND検索できます。
                </p>

            @if ($isHome ?? false)
                @include('public.partials.home-news')
            @endif
        </section>

        <section class="oshi-writing-tool-cta" aria-labelledby="writing-tool-cta-title">
            <div class="oshi-writing-tool-cta-inner">
                <div class="oshi-writing-tool-cta-copy">
                    <span class="oshi-writing-tool-cta-label">創作をもっと便利に</span>
                    <h2 id="writing-tool-cta-title">小説執筆補助ツールのご利用はこちら</h2>
                    <p>
                        オリジナルキャラクターや関係性を登録し、
                        小説執筆用のプロンプトを作成・保存できます。
                    </p>
                </div>

                <div class="oshi-writing-tool-cta-actions">
                    <a href="{{ route('register') }}" class="oshi-writing-tool-cta-button">
                        無料で新規登録する
                        <span aria-hidden="true">→</span>
                    </a>

                    <a href="{{ route('public.writing-tool.show') }}" class="oshi-writing-tool-cta-detail-link">
                        小説執筆補助ツールとは？
                    </a>
                </div>
            </div>
        </section>

                @include('public.partials.hot-content')

        @if ($isHome ?? false)
<section class="oshi-section">
            <h2 class="oshi-section-title">媒体から探す</h2>
            @if (($originalMedia ?? collect())->count())
                <div class="oshi-card">
                    <div class="flex flex-wrap gap-2">
                        @foreach ($originalMedia as $media)
                            <a href="{{ route('public.works.index', ['original_media' => $media]) }}" class="oshi-chip">{{ $media }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
        @elseif (($originalMedia ?? collect())->count())
        <section class="oshi-section" id="works-media-filter">
            <h2 class="oshi-section-title">原作媒体で絞り込み</h2>
            <div class="oshi-card">
                <div class="flex flex-wrap gap-2">
                    <a
                        href="{{ route('public.works.index', array_filter(['keyword' => $keyword ?? '', 'tag_id' => $selectedTagId ?? ''])) }}"
                        class="oshi-chip"
                        @if (empty($selectedOriginalMedia)) style="background:#FED7E2;" aria-current="true" @endif
                    >
                        すべて
                    </a>
                    @foreach ($originalMedia as $media)
                        <a
                            href="{{ route('public.works.index', array_filter(['keyword' => $keyword ?? '', 'tag_id' => $selectedTagId ?? '', 'original_media' => $media])) }}"
                            class="oshi-chip"
                            @if (($selectedOriginalMedia ?? '') === $media) style="background:#FED7E2;" aria-current="true" @endif
                        >
                            {{ $media }}
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
        @endif

<section class="oshi-section" @if (!($isHome ?? false)) id="works-tag-filter" @endif>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="oshi-section-title">
                    タグから探す
                </h2>

                @if (($tagsCount ?? 0) > 18)
                    <a href="{{ route('public.tags.index') }}" class="oshi-btn oshi-btn-sub">
                        すべて見る
                    </a>
                @endif
            </div>

            @if (($tags ?? collect())->count())
                <div class="oshi-card">
                    <div class="flex flex-wrap gap-2">
                        <a
                            href="{{ route('public.works.index', ($isHome ?? false) ? ['keyword' => $keyword] : array_filter(['keyword' => $keyword ?? '', 'original_media' => $selectedOriginalMedia ?? ''])) }}"
                            class="oshi-chip"
                            @if (empty($selectedTagId)) style="background:#FED7E2;" @endif
                        >
                            全タグ
                        </a>

                        @foreach ($tags as $tag)
                            <a
                                href="{{ route('public.works.index', array_filter(['keyword' => $keyword, 'tag_id' => $tag->id] + (($isHome ?? false) ? [] : ['original_media' => $selectedOriginalMedia ?? '']))) }}"
                                class="oshi-chip"
                                @if (($selectedTagId ?? '') == $tag->id) style="background:#FED7E2;" @endif
                            >
                                {{ $tag->name }}
                                <span class="oshi-muted">
                                    {{ ($tag->works_count ?? 0) + ($tag->characters_count ?? 0) }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="oshi-card">
                    <p class="oshi-muted">
                        公開中のタグはまだありません。
                    </p>
                </div>
            @endif
        </section>

        @if ($isHome ?? false)
            @include('public.partials.popular-works')
            @include('public.partials.pickup-works')
        @endif

        <section class="oshi-section">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="oshi-section-title">
                    {{ ($isHome ?? false) ? '作品から探す' : '作品一覧' }}
                </h2>

                @if (($isHome ?? false) && ($worksCount ?? 0) > 9)
                    <a href="{{ route('public.works.index') }}" class="oshi-btn oshi-btn-sub">
                        作品をすべて見る
                    </a>
                @endif
            </div>

            @if ($works->count())
                <div class="oshi-card-grid">
                    @foreach ((($isHome ?? false) ? $works->take(9) : $works) as $work)
                        <a class="oshi-card" href="{{ route('public.works.show', $work) }}">
                            <h3>{{ $work->title }}</h3>

                            @if ($work->title_kana)
                                <div class="oshi-muted">
                                    {{ $work->title_kana }}
                                </div>
                            @endif

                            <div class="oshi-meta">
                                {{ $work->genre ?: 'ジャンル未設定' }}
                                @if ($work->original_media)
                                    / {{ $work->original_media }}
                                @endif
                            </div>

                            @php
                                // トップページ・作品一覧とも最大5つまで（同名タグは1つにまとめる）。すべてのタグは作品ページで表示
                                $cardTags = $work->tags->unique(fn ($tag) => mb_strtolower(trim($tag->name)))->values();
                                $cardTagLimit = 5;
                                $hiddenTagCount = max(0, $cardTags->count() - $cardTagLimit);
                            @endphp

                            @if ($cardTags->count())
                                <div style="margin-top:12px;">
                                    @foreach ($cardTags->take($cardTagLimit) as $tag)
                                        <span class="oshi-chip">
                                            {{ $tag->name }}
                                        </span>
                                    @endforeach
                                    @if ($hiddenTagCount > 0)
                                        <span class="oshi-chip oshi-chip-more" style="background:transparent;" aria-label="ほか{{ $hiddenTagCount }}件のタグ">
                                            他{{ $hiddenTagCount }}件
                                        </span>
                                    @endif
                                </div>
                            @endif

                            @php
                                $matchedCharacters = $work->characters
                                    ->where('status', 'published')
                                    ->take(4);
                            @endphp

                            @if ($matchedCharacters->count())
                                <div style="margin-top:14px;">
                                    <div class="oshi-muted">
                                        登録キャラクター
                                    </div>

                                    @foreach ($matchedCharacters as $character)
                                        <span class="oshi-badge">
                                            {{ $character->name }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </a>
                    @endforeach
                </div>

                @if (!($isHome ?? false) && method_exists($works, 'links'))
                    <div style="margin-top:24px;">
                        {{ $works->links() }}
                    </div>
                @endif
            @else
                <div class="oshi-card">
                    <p class="oshi-muted">
                        条件に一致する公開作品はありません。
                    </p>
                </div>
            @endif
        </section>

        @if ($isHome ?? false)
            <section class="oshi-section">
                <h2 class="oshi-section-title">
                    このサイトについて
                </h2>

                <div class="oshi-card">
                    <p>
                        Oshi-Wiki は、二次創作や創作活動のために、作品・キャラクター・関係性を整理する情報データベースです。
                        詳しくは
                        <a href="{{ route('public.about.show') }}" class="oshi-chip">Oshi-Wikiとは？</a>
                        をご確認ください。
                    </p>
                    <p>
                        公式情報・客観情報を中心に整理しています。
                    </p>
                    <p>
                        間違いの指摘や著作者による削除希望は
                        <a href="{{ route('public.contact.create') }}" class="oshi-chip">こちら</a>
                        にてお知らせください。
                    </p>
                    <p>
                        コントリビューター募集中。開発者コミュニティ
                        <a href="{{ route('public.contact.create', ['category' => 'discord']) }}" class="oshi-chip">Discord</a>
                        へのメンバーも募集しております。
                    </p>
                    <p>
                        最新情報は公式Xアカウント
                        <a href="https://x.com/Oshi_Wiki" class="oshi-chip" target="_blank" rel="noopener noreferrer">@Oshi_Wiki</a>
                        で発信しています。
                    </p>
                </div>
            </section>
        @endif
    </main>

    <div id="page-bottom"></div>

    @include(
        'partials.page-jump-navigation',
        ['position' => 'bottom']
    )
    @include(
        'public.partials.impression-ads',
        ['position' => 'page_middle']
    )

    @include(
        'public.partials.impression-ads',
        ['position' => 'page_bottom']
    )
@include('public.partials.legal-footer')

</body>
</html>
