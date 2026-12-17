<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">トップページ管理</h2>
    </x-slot>

    <div class="p-6">
        @include('admin.partials.flash')

        <div class="mb-5 flex flex-wrap gap-3">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.home.index', ['tab' => $key]) }}"
                   class="oshi-btn {{ $tab === $key ? '' : 'oshi-btn-sub' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('public.home') }}" target="_blank" rel="noopener" class="oshi-btn oshi-btn-sub">トップページを確認 ↗</a>
        </div>

        @if (session('x_posted_url'))
            <div class="ahx-flash">
                Xに投稿しました。<a href="{{ session('x_posted_url') }}" target="_blank" rel="noopener" class="ahm-link">投稿を見る ↗</a>
            </div>
        @endif
        @if (session('x_suggest_news_id'))
            <div class="ahx-flash">
                このNEWSをXにも投稿しますか？
                <a href="{{ route('admin.home.index', ['tab' => 'news', 'x' => session('x_suggest_news_id')]) }}#x-compose" class="ahm-link">Xに投稿する →</a>
            </div>
        @endif

        @if ($errors->any())
            <div class="ahm-errors">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($tab !== 'news')
            {{-- ===== 人気作品・ピックアップ ===== --}}
            <div class="oshi-card">
                <h1 class="ahm-title">{{ $tabs[$tab] }}</h1>
                <p class="ahm-note">
                    @if ($tab === 'popular')
                        トップページ「タグから探す」の下に、ここで登録した作品を上から順にテキストリンクで表示します（最大{{ $displayLimit }}件）。<br>
                        1件も登録されていない間は、直近3ヶ月のアクセス数上位の作品が自動で表示されます。
                    @else
                        トップページ「人気作品」の下に、ここで登録した作品を上から順にテキストリンクで表示します（最大{{ $displayLimit }}件）。<br>
                        1件も登録されていない場合、ピックアップのエリアは表示されません。
                    @endif
                    非公開・削除済みの作品は、登録されていても表示されません。
                </p>

                <form method="POST" action="{{ route('admin.home.works.store') }}" class="ahm-add">
                    @csrf
                    <input type="hidden" name="section" value="{{ $tab }}">
                    <label for="ahm-work" class="ahm-label">作品を追加</label>
                    <div class="ahm-add-row">
                        <input id="ahm-work" name="work" type="text" list="ahm-work-options" value="{{ old('work') }}"
                               class="ahm-input" placeholder="作品名を入力して候補から選択" autocomplete="off" required>
                        <button type="submit" class="oshi-btn">追加</button>
                    </div>
                    <datalist id="ahm-work-options">
                        @foreach ($workOptions as $option)
                            <option value="{{ $option->title }} [#{{ $option->id }}]"></option>
                        @endforeach
                    </datalist>
                </form>

                @if ($items->isEmpty())
                    <p class="ahm-empty">まだ登録されていません。</p>
                @else
                    <table class="ahm-table">
                        <thead>
                            <tr>
                                <th class="ahm-col-no">順番</th>
                                <th>作品</th>
                                <th class="ahm-col-state">表示</th>
                                <th class="ahm-col-actions">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                @php
                                    $isPublic = $item->work && $item->work->status === 'published';
                                @endphp
                                <tr class="{{ $item->is_visible && $isPublic ? '' : 'ahm-row-muted' }}">
                                    <td class="ahm-col-no">{{ $loop->iteration }}</td>
                                    <td>
                                        @if ($item->work)
                                            <a href="{{ route('admin.works.edit', $item->work) }}" class="ahm-link">{{ $item->work->title }}</a>
                                            @unless ($isPublic)
                                                <span class="ahm-badge ahm-badge-warn">作品が非公開</span>
                                            @endunless
                                        @else
                                            <span class="ahm-badge ahm-badge-warn">作品が見つかりません</span>
                                        @endif
                                        @if ($loop->iteration > $displayLimit)
                                            <span class="ahm-badge">{{ $displayLimit }}件を超えた分は表示されません</span>
                                        @endif
                                        <div class="ahm-meta">更新：{{ $item->updated_at?->format('Y/m/d H:i') }} {{ $item->updater?->name }}</div>
                                    </td>
                                    <td class="ahm-col-state">
                                        <span class="ahm-badge {{ $item->is_visible ? 'ahm-badge-on' : '' }}">{{ $item->is_visible ? '表示' : '非表示' }}</span>
                                    </td>
                                    <td class="ahm-col-actions">
                                        <div class="ahm-actions">
                                            <form method="POST" action="{{ route('admin.home.works.move', $item) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm" @disabled($loop->first) aria-label="上へ">↑</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.home.works.move', $item) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm" @disabled($loop->last) aria-label="下へ">↓</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.home.works.toggle', $item) }}">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm">{{ $item->is_visible ? '非表示にする' : '表示にする' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.home.works.destroy', $item) }}"
                                                  onsubmit="return confirm('この作品を一覧から外します。よろしいですか？');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="oshi-btn oshi-btn-danger ahm-btn-sm">外す</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @else
            {{-- ===== NEWS ===== --}}
            @php
                $form = $editingNews;
            @endphp
            @if ($xCompose)
                @include('admin.home.partials.x-compose')
            @endif
            <div class="oshi-card">
                <h1 class="ahm-title">{{ $form ? 'NEWSを編集' : 'NEWSを追加' }}</h1>
                <p class="ahm-note">
                    トップページの検索窓の下に、「表示」のものを日付の新しい順に3件表示します。文字はそのまま表示されます（HTMLは使えません）。
                </p>

                <form method="POST"
                      action="{{ $form ? route('admin.home.news.update', $form) : route('admin.home.news.store') }}"
                      class="ahm-news-form">
                    @csrf
                    @if ($form) @method('PUT') @endif

                    <div class="ahm-field">
                        <label for="ahm-date" class="ahm-label">日付</label>
                        <input id="ahm-date" name="display_date" type="date" class="ahm-input ahm-input-date"
                               value="{{ old('display_date', $form?->display_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required>
                    </div>

                    <div class="ahm-field">
                        <label for="ahm-body" class="ahm-label">本文（{{ \App\Models\HomeNews::BODY_MAX }}文字以内）</label>
                        <textarea id="ahm-body" name="body" rows="2" maxlength="{{ \App\Models\HomeNews::BODY_MAX }}" class="ahm-input"
                                  placeholder="例：『〇〇』のキャラクター情報を追加しました" required>{{ old('body', $form?->body) }}</textarea>
                    </div>

                    <div class="ahm-field">
                        <label for="ahm-link" class="ahm-label">リンク先（任意）</label>
                        <input id="ahm-link" name="link_url" type="text" class="ahm-input"
                               value="{{ old('link_url', $form?->link_url) }}"
                               placeholder="https://〜 または /works/〇〇 のようなサイト内のパス">
                        <div class="ahm-meta">入力すると本文がリンクになります。外部サイトは新しいタブで開きます。</div>
                    </div>

                    <label class="ahm-check">
                        <input type="hidden" name="is_visible" value="0">
                        <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $form ? $form->is_visible : true))>
                        <span>トップページに表示する</span>
                    </label>

                    <div class="ahm-add-row">
                        <button type="submit" class="oshi-btn">{{ $form ? '更新する' : '追加する' }}</button>
                        @if ($form)
                            <a href="{{ route('admin.home.index', ['tab' => 'news']) }}" class="oshi-btn oshi-btn-sub">編集をやめる</a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="oshi-card ahm-card-gap">
                <h2 class="ahm-title">登録済みのNEWS</h2>
                @if ($newsItems->isEmpty())
                    <p class="ahm-empty">まだ登録されていません。</p>
                @else
                    @php
                        $shownIds = $newsItems->where('is_visible', true)->take(\App\Models\HomeNews::DISPLAY_LIMIT)->pluck('id');
                    @endphp
                    <table class="ahm-table">
                        <thead>
                            <tr>
                                <th class="ahm-col-date">日付</th>
                                <th>本文</th>
                                <th class="ahm-col-state">表示</th>
                                <th class="ahm-col-actions">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($newsItems as $newsItem)
                                <tr class="{{ $newsItem->is_visible ? '' : 'ahm-row-muted' }}">
                                    <td class="ahm-col-date">{{ $newsItem->display_date->format('Y.m.d') }}</td>
                                    <td>
                                        {{ $newsItem->body }}
                                        @if ($newsItem->link_url)
                                            <div class="ahm-meta">リンク：{{ $newsItem->link_url }}</div>
                                        @endif
                                        @if ($shownIds->contains($newsItem->id))
                                            <span class="ahm-badge ahm-badge-on">トップに表示中</span>
                                        @endif
                                        @if ($xLatestPosts->has($newsItem->id))
                                            <a href="{{ $xLatestPosts[$newsItem->id]->postUrl() }}" target="_blank" rel="noopener" class="ahm-badge ahx-badge-x">X投稿済み {{ $xLatestPosts[$newsItem->id]->created_at->format('m/d') }} ↗</a>
                                        @endif
                                        <div class="ahm-meta">更新：{{ $newsItem->updated_at?->format('Y/m/d H:i') }} {{ $newsItem->updater?->name }}</div>
                                    </td>
                                    <td class="ahm-col-state">
                                        <span class="ahm-badge {{ $newsItem->is_visible ? 'ahm-badge-on' : '' }}">{{ $newsItem->is_visible ? '表示' : '非表示' }}</span>
                                    </td>
                                    <td class="ahm-col-actions">
                                        <div class="ahm-actions">
                                            <a href="{{ route('admin.home.index', ['tab' => 'news', 'edit' => $newsItem->id]) }}" class="oshi-btn oshi-btn-sub ahm-btn-sm">編集</a>
                                            <a href="{{ route('admin.home.index', ['tab' => 'news', 'x' => $newsItem->id]) }}#x-compose" class="oshi-btn oshi-btn-sub ahm-btn-sm">Xに投稿</a>
                                            <form method="POST" action="{{ route('admin.home.news.toggle', $newsItem) }}">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm">{{ $newsItem->is_visible ? '非表示にする' : '表示にする' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.home.news.destroy', $newsItem) }}"
                                                  onsubmit="return confirm('このNEWSを削除します。よろしいですか？');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="oshi-btn oshi-btn-danger ahm-btn-sm">削除</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            @include('admin.home.partials.x-connection')
            @include('admin.home.partials.x-tags')
        @endif
    </div>

    <style>
        .ahm-title { font-size: 1.35rem; font-weight: 700; color: #2D3748; }
        .ahm-note { margin-top: 8px; font-size: 0.875rem; line-height: 1.8; color: #718096; }
        .ahm-errors { margin-bottom: 16px; padding: 14px 18px; border: 1px solid #FEB2B2; border-radius: 16px; background: #FFF5F5; color: #C53030; font-size: 0.875rem; }
        .ahm-errors ul { margin: 0; padding-left: 1.2em; list-style: disc; }
        .ahm-add, .ahm-news-form { margin-top: 20px; }
        .ahm-label { display: block; margin-bottom: 6px; font-size: 0.875rem; font-weight: 700; color: #4A5568; }
        .ahm-add-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .ahm-input { width: 100%; max-width: 640px; border: 1px solid #CBD5E0; border-radius: 14px; background: #fff; padding: 10px 14px; }
        .ahm-add-row .ahm-input { flex: 1 1 320px; }
        .ahm-input-date { max-width: 220px; }
        .ahm-field { margin-bottom: 16px; }
        .ahm-check { display: flex; gap: 8px; align-items: center; margin: 4px 0 16px; font-weight: 700; color: #2D3748; }
        .ahm-empty { margin-top: 20px; color: #718096; }
        .ahm-card-gap { margin-top: 20px; }
        .ahm-table { width: 100%; margin-top: 20px; border-collapse: collapse; font-size: 0.9rem; }
        .ahm-table th { padding: 8px 10px; border-bottom: 2px solid #E2E8F0; text-align: left; font-size: 0.8rem; color: #718096; white-space: nowrap; }
        .ahm-table td { padding: 10px; border-bottom: 1px solid #EDF2F7; vertical-align: middle; }
        .ahm-col-no { width: 4em; text-align: center; }
        .ahm-col-date { width: 7em; white-space: nowrap; }
        .ahm-col-state { width: 6em; text-align: center; }
        .ahm-col-actions { width: 1%; white-space: nowrap; }
        .ahm-actions { display: flex; gap: 6px; flex-wrap: nowrap; justify-content: flex-end; }
        .ahm-actions form { margin: 0; }
        .ahm-btn-sm { padding: 6px 12px !important; font-size: 0.8rem !important; }
        .ahm-btn-sm:disabled { opacity: .35; cursor: not-allowed; }
        .ahm-row-muted td { background: #F7FAFC; color: #A0AEC0; }
        .ahm-link { font-weight: 700; color: #2D3748; text-decoration: underline; text-decoration-color: #FED7E2; text-underline-offset: 3px; }
        .ahm-meta { margin-top: 4px; font-size: 0.75rem; color: #A0AEC0; }
        .ahm-badge { display: inline-block; margin-left: 4px; padding: 2px 10px; border-radius: 999px; background: #EDF2F7; color: #4A5568; font-size: 0.75rem; font-weight: 700; }
        .ahm-badge-on { background: #FED7E2; color: #97266D; }
        .ahm-badge-warn { background: #FEFCBF; color: #975A16; }
        .ahx-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .ahx-gap { margin-top: 16px; }
        .ahx-status { margin: 16px 0 12px; }
        .ahx-flash { margin-bottom: 16px; padding: 12px 18px; border: 1px solid #BEE3F8; border-radius: 16px; background: #EBF8FF; color: #2C5282; font-size: 0.9rem; }
        .ahx-details { margin-top: 20px; border-top: 1px dashed #E2E8F0; padding-top: 14px; }
        .ahx-details summary { cursor: pointer; font-weight: 700; color: #4A5568; }
        .ahx-steps { margin: 12px 0 16px; padding-left: 1.4em; list-style: decimal; font-size: 0.875rem; line-height: 1.9; color: #4A5568; }
        .ahx-copy { display: flex; gap: 8px; align-items: center; margin: 4px 0; }
        .ahx-copy .ahm-input { max-width: 520px; font-size: 0.85rem; }
        .ahx-copy .oshi-btn { white-space: nowrap; flex-shrink: 0; }
        .ahx-small { font-weight: 400; font-size: 0.85rem; margin: 8px 0; }
        .ahx-history { margin-top: 10px; padding: 0; list-style: none; font-size: 0.85rem; }
        .ahx-history li { padding: 8px 0; border-bottom: 1px solid #EDF2F7; }
        .ahx-compose { border: 2px solid #BEE3F8; }
        .ahx-counter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 6px 0 10px; font-size: 0.85rem; font-weight: 700; }
        .ahx-methods { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-top: 8px; }
        .ahx-method { padding: 14px 16px; border: 1px solid #E2E8F0; border-radius: 16px; background: #F7FAFC; }
        .ahx-method-title { font-weight: 700; color: #2D3748; margin-bottom: 4px; }
        .ahx-method .oshi-btn { margin-top: 8px; }
        .ahx-cancel { margin-top: 12px; font-size: 0.85rem; }
        .ahx-tag-picker { margin-bottom: 12px; padding: 12px 14px; border: 1px dashed #CBD5E0; border-radius: 14px; background: #FFFDF7; }
        .ahx-tag-picker-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: baseline; justify-content: space-between; }
        .ahx-tag-picker .ahm-label { margin-bottom: 4px; }
        .ahx-tag-options { display: flex; flex-wrap: wrap; gap: 8px; }
        .ahx-tag-option { display: inline-flex; gap: 6px; align-items: center; padding: 6px 12px; border: 1px solid #E2E8F0; border-radius: 999px; background: #fff; font-size: 0.85rem; cursor: pointer; }
        .ahx-tag-option:has(input:checked) { border-color: #D95F82; background: #FFF5F7; color: #97266D; font-weight: 700; }
        .ahx-tag-option--head span::before { content: "見出し "; font-size: 0.7rem; color: #A0AEC0; font-weight: 400; }
        .ahx-subhead { margin-top: 26px; font-size: 0.9rem; font-weight: 700; color: #4A5568; }
        .ahx-tag-table { margin-top: 6px; }
        .ahx-tag-text { font-weight: 700; color: #2D3748; overflow-wrap: anywhere; }
        .ahx-radios { display: flex; flex-wrap: wrap; gap: 4px 20px; }
        .ahx-tag-form { margin-top: 16px; }
        .ahx-badge-x { background: #1A202C; color: #fff; text-decoration: none; }
        @media (max-width: 767px) {
            .ahm-table thead { display: none; }
            .ahm-table tr { display: block; padding: 10px 0; border-bottom: 1px solid #EDF2F7; }
            .ahm-table td { display: block; border: 0; padding: 4px 0; text-align: left; width: auto; }
            .ahm-actions { flex-wrap: wrap; justify-content: flex-start; }
        }
    </style>
</x-app-layout>
