{{--
    トップページ：作品テキストリンク一覧（人気作品・ピックアップ共通）
    @param string $sectionId  例: popular-works
    @param string $heading    例: 人気作品
    @param \Illuminate\Support\Collection $items  Work のコレクション
--}}
@if (($items ?? collect())->isNotEmpty())
<section class="oshi-section oshi-popular-works oshi-home-links oshi-home-links--{{ $sectionId }}" aria-labelledby="{{ $sectionId }}-heading">
    <div class="oshi-card oshi-popular-works-card">
        <h2 id="{{ $sectionId }}-heading" class="oshi-popular-works-label">{{ $heading }}</h2>
        <ul class="oshi-popular-works-list">
            @foreach ($items as $linkedWork)
                <li>
                    <a href="{{ route('public.works.show', $linkedWork) }}" class="oshi-popular-works-link">{{ $linkedWork->title }}</a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@once
<style>
    .oshi-popular-works-card {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 6px 16px;
    }
    .oshi-popular-works-label {
        flex-shrink: 0;
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .oshi-popular-works-label::before {
        content: "";
        display: inline-block;
        width: 8px;
        height: 8px;
        margin-right: 8px;
        border-radius: 50%;
        background: var(--oshi-main, #FED7E2);
        vertical-align: middle;
    }
    .oshi-home-links--pickup-works .oshi-popular-works-label::before {
        background: #BEE3F8;
    }
    .oshi-popular-works-list {
        flex: 1 1 280px;
        min-width: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 4px 16px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .oshi-popular-works-link {
        color: inherit;
        text-decoration: underline;
        text-decoration-color: var(--oshi-main, #FED7E2);
        text-decoration-thickness: 2px;
        text-underline-offset: 4px;
    }
    .oshi-popular-works-link:hover,
    .oshi-popular-works-link:focus-visible {
        color: #D95F82;
        text-decoration-color: currentColor;
    }
</style>
@endonce
@endif
