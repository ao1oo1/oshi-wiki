{{-- トップページ「ピックアップ」：管理画面で選んだ作品をテキストリンクで表示 --}}
@include('public.partials.home-work-links', [
    'sectionId' => 'pickup-works',
    'heading' => 'ピックアップ',
    'items' => $pickupWorks ?? collect(),
])
