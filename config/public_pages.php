<?php

return [
    /*
    | 作品ページ（/works/{id}）の「章・編ごとの物語詳細」エリアを表示するか。
    | 非表示のときは、ページ上部のボタン・キャラクターページからのリンクも出さず、
    | データの読み込みも行わない。再表示する場合は .env に
    | PUBLIC_SHOW_WORK_STORY_SECTIONS=true を追加して設定キャッシュを作り直す。
    */
    'show_work_story_sections' => (bool) env('PUBLIC_SHOW_WORK_STORY_SECTIONS', false),
];
