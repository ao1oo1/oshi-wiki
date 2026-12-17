<!DOCTYPE html>
<html lang="ja">
<head>
    @include('partials.favicon')
    @include('partials.google-adsense')
    @include('partials.google-analytics')
    @include('partials.seo-meta')


    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>タグ一覧 | Oshi-Wiki</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Zen+Maru+Gothic:wght@500;700&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])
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
            <h1>
                タグ一覧
            </h1>

            <p class="oshi-lead">
                タグから作品やキャラクター情報を探せます。
            </p>
        </section>

        <section class="oshi-section">
            @if (($tagGroups ?? collect())->isNotEmpty())
                @foreach (\App\Support\TagTaxonomy::TYPES as $groupType => $groupLabel)
                    @continue(! $tagGroups->has($groupType))
                    <div class="oshi-card oshi-tag-group" id="tags-{{ $groupType }}">
                        <h2 class="oshi-tag-group-title">{{ $groupLabel }}</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($tagGroups[$groupType] as $tag)
                                <a
                                    href="{{ route('public.works.index', ['tag_id' => $tag->id]) }}"
                                    class="oshi-chip"
                                    @if ($tag->summary) title="{{ $tag->summary }}" @endif
                                >
                                    {{ $tag->name }}
                                    <span class="oshi-muted">
                                        {{ ($tag->works_count ?? 0) + ($tag->characters_count ?? 0) }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <style>
                    .oshi-tag-group + .oshi-tag-group { margin-top: 16px; }
                    .oshi-tag-group-title { margin: 0 0 12px; font-size: 1rem; font-weight: 700; }
                </style>

            @else
                <div class="oshi-card">
                    <p class="oshi-muted">
                        公開中のタグはまだありません。
                    </p>
                </div>
            @endif
        </section>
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
