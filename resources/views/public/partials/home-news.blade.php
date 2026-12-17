{{-- トップページ「NEWS」：検索窓の下に最新3件を表示 --}}
@if (($homeNews ?? collect())->isNotEmpty())
<section class="oshi-home-news" aria-labelledby="home-news-heading">
    <h2 id="home-news-heading" class="oshi-home-news-label">NEWS</h2>
    <ul class="oshi-home-news-list">
        @foreach ($homeNews as $newsItem)
            <li class="oshi-home-news-item">
                <time datetime="{{ $newsItem->display_date->format('Y-m-d') }}" class="oshi-home-news-date">{{ $newsItem->display_date->format('Y.m.d') }}</time>
                @if ($newsItem->link_url)
                    <a href="{{ $newsItem->link_url }}" class="oshi-home-news-body oshi-home-news-link"
                       @if ($newsItem->isExternalLink()) target="_blank" rel="noopener noreferrer" @endif>{{ $newsItem->body }}</a>
                @else
                    <span class="oshi-home-news-body">{{ $newsItem->body }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</section>
<style>
    .oshi-home-news {
        margin: 20px 0 0;
        padding: 14px 18px;
        border: 1px solid #FED7E2;
        border-radius: 16px;
        background: #FFFFFF;
        text-align: left;
    }
    .oshi-home-news-label {
        margin: 0 0 8px;
        font-size: 0.85rem;
        font-weight: 700;
        letter-spacing: 0.12em;
        color: #D95F82;
    }
    .oshi-home-news-list {
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .oshi-home-news-item {
        display: flex;
        gap: 4px 14px;
        padding: 6px 0;
        font-size: 0.92rem;
        line-height: 1.6;
    }
    .oshi-home-news-item + .oshi-home-news-item {
        border-top: 1px dashed #E2E8F0;
    }
    .oshi-home-news-date {
        flex-shrink: 0;
        color: #718096;
        font-variant-numeric: tabular-nums;
    }
    .oshi-home-news-body {
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .oshi-home-news-link {
        color: inherit;
        text-decoration: underline;
        text-decoration-color: #FED7E2;
        text-decoration-thickness: 2px;
        text-underline-offset: 4px;
    }
    .oshi-home-news-link:hover,
    .oshi-home-news-link:focus-visible {
        color: #D95F82;
    }
    @media (max-width: 480px) {
        .oshi-home-news-item { flex-direction: column; gap: 0; }
    }
</style>
@endif
