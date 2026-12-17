{{--
    作品・キャラクター編集画面のタグ選択（種類ごとに表示・タグごとの補足つき）
    @param \Illuminate\Support\Collection $tags        選べるタグ
    @param \Illuminate\Support\Collection|null $current 付いているタグ（pivot.note を含む）
    @param string $notePlaceholder
--}}
@php
    use App\Support\TagTaxonomy;
    $current = $current ?? collect();
    $selectedIds = array_map('intval', old('tag_ids', $current->pluck('id')->all()));
    $notes = old('tag_notes', $current->mapWithKeys(fn ($t) => [$t->id => $t->pivot?->note])->all());
    $groups = $tags->groupBy(fn ($t) => TagTaxonomy::isType($t->type) ? $t->type : TagTaxonomy::TYPE_OTHER);
@endphp
<div class="tag-picker">
    @foreach (TagTaxonomy::TYPES as $type => $typeLabel)
        @continue(! $groups->has($type))
        <div class="tag-picker-group">
            <div class="tag-picker-heading">{{ $typeLabel }}</div>
            <div class="tag-picker-items">
                @foreach ($groups[$type] as $tag)
                    @php($checked = in_array((int) $tag->id, $selectedIds, true))
                    <div class="tag-picker-item">
                        <label class="tag-picker-label" @if ($tag->summary) title="{{ $tag->summary }}" @endif>
                            <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" class="tag-picker-check work-tag-checkbox" @checked($checked)>
                            <span>{{ $tag->name }}</span>
                            @if ($tag->subcategory_label)
                                <span class="tag-picker-sub">{{ $tag->subcategory_label }}</span>
                            @endif
                        </label>
                        <input type="text" name="tag_notes[{{ $tag->id }}]" value="{{ $notes[$tag->id] ?? '' }}" maxlength="255"
                               class="tag-picker-note" placeholder="{{ $notePlaceholder ?? '補足（任意）' }}" aria-label="{{ $tag->name }}の補足">
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@once
<style>
    .tag-picker { display: grid; gap: 14px; width: 100%; }
    .tag-picker-heading { margin-bottom: 6px; font-size: 0.8rem; font-weight: 700; color: #718096; }
    .tag-picker-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 6px 14px; }
    .tag-picker-item { min-width: 0; }
    .tag-picker-label { display: flex; align-items: center; gap: 6px; cursor: pointer; }
    .tag-picker-sub { font-size: 0.7rem; color: #A0AEC0; }
    .tag-picker-note { display: none; width: 100%; margin: 4px 0 4px 22px; max-width: calc(100% - 22px); border: 1px solid #E2E8F0; border-radius: 10px; padding: 4px 10px; font-size: 0.8rem; background: #FFFDF7; }
    .tag-picker-item:has(.tag-picker-check:checked) .tag-picker-note,
    .tag-picker-item.is-checked .tag-picker-note { display: block; }
</style>
<script>
document.addEventListener('change', (e) => {
    if (!e.target.classList || !e.target.classList.contains('tag-picker-check')) return;
    e.target.closest('.tag-picker-item').classList.toggle('is-checked', e.target.checked);
});
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.tag-picker-check:checked').forEach((c) => c.closest('.tag-picker-item').classList.add('is-checked'));
});
</script>
@endonce
