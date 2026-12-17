{{-- トップページ「人気作品」：管理画面で選んだ作品（未登録時はアクセス数上位）をテキストリンクで表示 --}}
@include('public.partials.home-work-links', [
    'sectionId' => 'popular-works',
    'heading' => '人気作品',
    'items' => $popularWorks ?? collect(),
])
