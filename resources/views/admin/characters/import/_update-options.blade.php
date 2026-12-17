{{-- キャラクターCSV取り込み：既存キャラクターの更新設定（作品CSVの更新設定と同じ形） --}}
@php
    use App\Support\CharacterCsvUpdateOptions as Opt;
    $selectedFields = old('update_fields', Opt::defaultFields());
    $currentMode = old('update_mode', Opt::MODE_SELECTED);
@endphp

<section class="mt-6 rounded-2xl border border-[#E2E8F0] bg-white p-5" data-character-csv-update-options>
    <h2 class="text-lg font-bold">既存キャラクターの更新設定</h2>
    <p class="mt-2 text-sm leading-7 text-[#4A5568]">
        <code>character_id</code> が既存キャラクターと一致した行に、以下の設定が適用されます。
        新しいキャラクター（character_id が空欄・存在しない）は、CSVの内容で登録します。
    </p>

    <div class="mt-5 grid gap-6">
        <fieldset>
            <legend class="font-bold">更新方法</legend>
            <div class="mt-3 grid gap-2 md:grid-cols-2">
                @foreach (Opt::MODES as $value => $label)
                    <label class="flex items-center gap-2">
                        <input type="radio" name="update_mode" value="{{ $value }}" @checked($currentMode === $value) data-update-mode>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="rounded-xl border border-[#E2E8F0] p-4" data-update-fields>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <legend class="font-bold">更新する項目</legend>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="oshi-btn oshi-btn-sub" data-select-all>すべて選択</button>
                    <button type="button" class="oshi-btn oshi-btn-sub" data-clear-all>すべて解除</button>
                    <button type="button" class="oshi-btn oshi-btn-sub" data-only-tags>タグだけ更新</button>
                </div>
            </div>
            <p class="mt-2 text-sm text-[#718096]">
                チェックした項目だけを書き換えます（「更新する項目を選択」「既存キャラクターの更新のみ」のとき）。
                タグと作品の紐づけは、初期状態では変更しません。
            </p>

            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                @foreach (Opt::FIELD_GROUPS as $groupLabel => $fields)
                    <div class="rounded-xl bg-[#F7FAFC] p-4">
                        <h3 class="font-bold">{{ $groupLabel }}</h3>
                        <div class="mt-3 grid gap-2">
                            @foreach ($fields as $field => $label)
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" name="update_fields[]" value="{{ $field }}" @checked(in_array($field, $selectedFields, true))>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>

        <fieldset>
            <legend class="font-bold">CSVの空欄</legend>
            <div class="mt-3 grid gap-2">
                <label class="flex items-center gap-2">
                    <input type="radio" name="blank_value_mode" value="keep" @checked(old('blank_value_mode', 'keep') === 'keep')>
                    <span>今の値をそのまま残す（おすすめ）</span>
                </label>
                <label class="flex items-center gap-2">
                    <input type="radio" name="blank_value_mode" value="clear" @checked(old('blank_value_mode') === 'clear')>
                    <span>更新する項目を空欄にする</span>
                </label>
            </div>
        </fieldset>

        <fieldset class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <legend class="font-bold text-amber-900">タグ（tag_ids・tag_names）の更新方法</legend>
            <p class="mt-1 text-sm text-amber-900">「タグ」にチェックを入れたときに使います。タグごとの補足（note）は、外したタグ以外は残ります。</p>
            <div class="mt-3 grid gap-2">
                @foreach (Opt::TAG_MODES as $value => $label)
                    <label class="flex items-center gap-2">
                        <input type="radio" name="tag_mode" value="{{ $value }}" @checked(old('tag_mode', Opt::TAGS_REPLACE) === $value)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const box = document.querySelector('[data-character-csv-update-options]');
    if (!box) return;
    const checks = () => box.querySelectorAll('input[name="update_fields[]"]');
    box.querySelector('[data-select-all]').addEventListener('click', () => checks().forEach((c) => { c.checked = true; }));
    box.querySelector('[data-clear-all]').addEventListener('click', () => checks().forEach((c) => { c.checked = false; }));
    box.querySelector('[data-only-tags]').addEventListener('click', () => {
        checks().forEach((c) => { c.checked = c.value === 'tags'; });
        const selected = box.querySelector('input[name="update_mode"][value="selected"]');
        if (selected) selected.checked = true;
    });
    // 「すべて」「空欄以外」「新規のみ」では項目の選択を使わないので薄く表示
    const fields = box.querySelector('[data-update-fields]');
    const sync = () => {
        const mode = box.querySelector('input[name="update_mode"]:checked')?.value;
        fields.style.opacity = (mode === 'selected' || mode === 'update_only') ? '' : '.45';
    };
    box.querySelectorAll('[data-update-mode]').forEach((r) => r.addEventListener('change', sync));
    sync();
});
</script>
