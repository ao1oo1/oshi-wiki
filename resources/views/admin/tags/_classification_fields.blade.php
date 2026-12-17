{{--
    タグの新規登録・編集で共通の入力欄（種類・小分類・付けられる対象・特徴の詳細）
    @param \App\Models\Tag|null $tag
--}}
@php
    use App\Support\TagTaxonomy;
    $t = $tag ?? null;
    $currentType = old('type', TagTaxonomy::resolveType($t?->type) ?? ($t ? TagTaxonomy::TYPE_OTHER : TagTaxonomy::TYPE_GENRE));
    $currentSub = old('subcategory', $t?->subcategory);
    $currentApplies = old('applies_to', $t?->applies_to ?? '');
    $uid = 'tagf'.($t?->id ?? 'new');
@endphp
<div class="tag-fields" id="{{ $uid }}">
    <div class="tag-fields-grid">
        <div>
            <label for="{{ $uid }}-reading" class="tag-fields-label">よみがな</label>
            <input id="{{ $uid }}-reading" type="text" name="reading" value="{{ old('reading', $t?->reading) }}" class="tag-fields-input" placeholder="例：おさななじみ">
            <p class="tag-fields-help">五十音順の並び替えと検索に使います。</p>
        </div>

        <div>
            <label for="{{ $uid }}-aliases" class="tag-fields-label">別名・表記ゆれ</label>
            <textarea id="{{ $uid }}-aliases" name="aliases" rows="2" class="tag-fields-input" placeholder="例：幼馴染、おさななじみ">{{ old('aliases', $t?->aliases) }}</textarea>
            <p class="tag-fields-help">改行または「、」で区切ります。検索で一致するようになります。</p>
        </div>

        <div>
            <label for="{{ $uid }}-type" class="tag-fields-label">種類 <span class="tag-fields-req">必須</span></label>
            <select id="{{ $uid }}-type" name="type" class="tag-fields-input" data-tag-type required>
                @foreach (TagTaxonomy::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected($currentType === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($t && $t->legacy_type !== null && $t->legacy_type !== $t->type)
                <p class="tag-fields-help">整理前の種類：{{ $t->legacy_type === '' ? '（空）' : $t->legacy_type }}</p>
            @endif
        </div>

        <div>
            <label for="{{ $uid }}-sub" class="tag-fields-label">小分類</label>
            <select id="{{ $uid }}-sub" name="subcategory" class="tag-fields-input" data-tag-sub>
                <option value="">（指定しない）</option>
                @foreach (TagTaxonomy::SUBCATEGORIES as $type => $subs)
                    @foreach ($subs as $value => $label)
                        <option value="{{ $value }}" data-for-type="{{ $type }}"
                            @selected($currentType === $type && $currentSub === $value)
                            @if ($currentType !== $type) hidden disabled @endif>{{ $label }}</option>
                    @endforeach
                @endforeach
            </select>
        </div>

        <div>
            <label for="{{ $uid }}-applies" class="tag-fields-label">付けられる対象</label>
            <select id="{{ $uid }}-applies" name="applies_to" class="tag-fields-input">
                <option value="" @selected($currentApplies === '' || $currentApplies === null)>種類に合わせて自動</option>
                @foreach (TagTaxonomy::APPLIES_TO as $value => $label)
                    <option value="{{ $value }}" @selected($currentApplies === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="tag-fields-help">作品・キャラクターの編集画面で、このタグを選べるかどうかに使います。</p>
        </div>

        <div>
            <label for="{{ $uid }}-sort" class="tag-fields-label">表示順</label>
            <input id="{{ $uid }}-sort" type="number" min="0" max="99999" name="sort_order" value="{{ old('sort_order', $t?->sort_order ?? 0) }}" class="tag-fields-input">
            <p class="tag-fields-help">小さいほど先に表示されます（同じ値は五十音順）。</p>
        </div>

        <div class="tag-fields-wide">
            <label for="{{ $uid }}-summary" class="tag-fields-label">短い説明（120文字以内）</label>
            <input id="{{ $uid }}-summary" type="text" name="summary" maxlength="120" value="{{ old('summary', $t?->summary) }}" class="tag-fields-input" placeholder="例：子どもの頃から近くで育った間柄">
            <p class="tag-fields-help">タグ一覧などで、タグ名と一緒に表示します。</p>
        </div>
    </div>
</div>

@once
<style>
    .tag-fields-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
    .tag-fields-wide { grid-column: 1 / -1; }
    .tag-fields-label { display: block; margin-bottom: 4px; font-weight: 700; color: #4A5568; }
    .tag-fields-input { width: 100%; border: 1px solid #CBD5E0; border-radius: 12px; background: #fff; padding: 8px 12px; }
    .tag-fields-help { margin-top: 4px; font-size: 0.75rem; color: #A0AEC0; }
    .tag-fields-req { margin-left: 4px; padding: 1px 8px; border-radius: 999px; background: #FED7E2; color: #97266D; font-size: 0.7rem; }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.tag-fields').forEach((box) => {
        const type = box.querySelector('[data-tag-type]');
        const sub = box.querySelector('[data-tag-sub]');
        if (!type || !sub) return;
        const sync = () => {
            let selectedOk = false;
            sub.querySelectorAll('option[data-for-type]').forEach((o) => {
                const show = o.dataset.forType === type.value;
                o.hidden = !show; o.disabled = !show;
                if (show && o.selected) selectedOk = true;
            });
            if (!selectedOk) sub.value = '';
            sub.closest('div').style.opacity = sub.querySelectorAll('option[data-for-type]:not([disabled])').length ? '' : '.5';
        };
        type.addEventListener('change', sync);
        sync();
    });
});
</script>
@endonce
