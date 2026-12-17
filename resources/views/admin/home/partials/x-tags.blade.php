{{-- NEWS タブ：X 投稿用の定型タグの管理 --}}
@php
    $tagForm = $xEditingTag;
@endphp
<div class="oshi-card ahm-card-gap" id="x-tags">
    <h2 class="ahm-title">X投稿の定型タグ</h2>
    <p class="ahm-note">
        「Xに投稿」の画面でチェックを入れると、投稿文に自動で入ります（チェックを外すと消えます）。<br>
        <strong>見出しタグ</strong>（例：【作品情報】）は先頭の【お知らせ】の後ろに、<strong>ハッシュタグ</strong>（例：#夢女子 #二次創作）は最後の行にまとめて入ります。
    </p>

    <form method="POST" action="{{ $tagForm ? route('admin.home.x.tags.update', $tagForm) : route('admin.home.x.tags.store') }}" class="ahx-tag-form">
        @csrf
        @if ($tagForm) @method('PUT') @endif
        <div class="ahm-field">
            <span class="ahm-label">種類</span>
            <div class="ahx-radios">
                @foreach (\App\Models\XTagTemplate::POSITIONS as $value => $label)
                    <label class="ahm-check ahx-small">
                        <input type="radio" name="position" value="{{ $value }}"
                               @checked(old('position', $tagForm?->position ?? 'tail') === $value)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="ahm-field">
            <label for="ahx-tag-text" class="ahm-label">タグ</label>
            <input id="ahx-tag-text" name="text" type="text" class="ahm-input" maxlength="200" required
                   value="{{ old('text', $tagForm?->text) }}" placeholder="例：#夢女子 #二次創作 #夢女子さんと繋がりたい　／　【作品情報】">
            <div class="ahm-meta">ハッシュタグは空白で区切って複数まとめて登録できます（「#」が無い場合は自動で付けます）。</div>
        </div>
        <label class="ahm-check ahx-small">
            <input type="hidden" name="is_default" value="0">
            <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $tagForm?->is_default ?? false))>
            <span>投稿画面を開いたとき、最初からチェックを入れておく</span>
        </label>
        <div class="ahm-add-row">
            <button type="submit" class="oshi-btn">{{ $tagForm ? '更新する' : '追加する' }}</button>
            @if ($tagForm)
                <a href="{{ route('admin.home.index', ['tab' => 'news']) }}#x-tags" class="oshi-btn oshi-btn-sub">編集をやめる</a>
            @endif
        </div>
    </form>

    @if ($xTagTemplates->isEmpty())
        <p class="ahm-empty">まだ登録されていません。</p>
    @else
        @foreach (['head' => '見出しタグ', 'tail' => 'ハッシュタグ'] as $position => $heading)
            @php
                $group = $xTagTemplates->where('position', $position)->values();
            @endphp
            @continue($group->isEmpty())
            <h3 class="ahx-subhead">{{ $heading }}</h3>
            <table class="ahm-table ahx-tag-table">
                <tbody>
                    @foreach ($group as $tag)
                        <tr>
                            <td>
                                <span class="ahx-tag-text">{{ $tag->text }}</span>
                                @if ($tag->is_default)
                                    <span class="ahm-badge ahm-badge-on">最初からチェック</span>
                                @endif
                            </td>
                            <td class="ahm-col-actions">
                                <div class="ahm-actions">
                                    <form method="POST" action="{{ route('admin.home.x.tags.move', $tag) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm" @disabled($loop->first) aria-label="上へ">↑</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.home.x.tags.move', $tag) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" class="oshi-btn oshi-btn-sub ahm-btn-sm" @disabled($loop->last) aria-label="下へ">↓</button>
                                    </form>
                                    <a href="{{ route('admin.home.index', ['tab' => 'news', 'tag_edit' => $tag->id]) }}#x-tags" class="oshi-btn oshi-btn-sub ahm-btn-sm">編集</a>
                                    <form method="POST" action="{{ route('admin.home.x.tags.destroy', $tag) }}" onsubmit="return confirm('この定型タグを削除します。よろしいですか？');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="oshi-btn oshi-btn-danger ahm-btn-sm">削除</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif
</div>
