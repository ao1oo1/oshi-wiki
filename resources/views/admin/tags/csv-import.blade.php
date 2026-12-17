<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">CSV取り込み</h2>
    </x-slot>

    <div class="p-6">
        @include('admin.partials.flash')

        @if (session('csv_errors') && count(session('csv_errors')))
            <div class="mb-4 rounded bg-red-50 px-4 py-3 text-red-800">
                <p class="font-bold">一部の行を登録できませんでした。</p>
                <ul class="mt-2 list-disc pl-5">
                    @foreach (session('csv_errors') as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="oshi-card">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">CSV取り込み</h1>
                    <p class="oshi-muted">CSVをアップロードしてタグをまとめて登録します。</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.tags.csv-import.sample') }}" class="oshi-btn">CSVサンプルをダウンロード</a>
                    <a href="{{ route('admin.tags.index') }}" class="oshi-btn oshi-btn-sub">タグ一覧へ戻る</a>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.tags.csv-import.store') }}" enctype="multipart/form-data">
                @csrf

                <div class="mb-5">
                    <label for="default_status" class="mb-1 block font-medium">初期状態</label>
                    <select id="default_status" name="default_status" class="w-full">
                        <option value="draft" @selected(old('default_status', 'draft') === 'draft')>下書き</option>
                        <option value="published" @selected(old('default_status') === 'published')>公開</option>
                        <option value="private" @selected(old('default_status') === 'private')>非公開</option>
                    </select>
                </div>

                <div class="mb-5">
                    <label for="csv_file" class="mb-1 block font-medium">CSVファイル</label>
                    <input id="csv_file" type="file" name="csv_file" accept=".csv,text/csv" class="w-full rounded border border-gray-300 p-3">
                </div>

                <button type="submit" class="oshi-btn">CSVから一括登録する</button>
            </form>
        </div>

        <div class="oshi-card mt-6">
            <h2 class="mb-3 text-xl font-bold">CSVの形式</h2>
            <p>列名：name,reading,aliases,type,subcategory,applies_to,summary,description,writing_notes,sort_order,status</p>
            <ul class="mt-3 list-disc pl-6 text-sm leading-7">
                <li><strong>name</strong>（タグ名）だけ必須です。ほかの列は省略できます（既存タグの更新で列を省くと、今の値のままになります）。</li>
                <li><strong>type</strong>（種類）：{{ implode(' / ', array_map(fn ($k, $v) => $k.'＝'.$v, array_keys(\App\Support\TagTaxonomy::TYPES), \App\Support\TagTaxonomy::TYPES)) }}。日本語の表示名でも取り込めます。空欄は other です。</li>
                <li><strong>subcategory</strong>（小分類）：種類ごとに決まった値です（例：character の speech＝口調・話し方）。日本語の表示名でも取り込めます。</li>
                <li><strong>applies_to</strong>（付けられる対象）：both / works / characters</li>
                <li><strong>aliases</strong>（別名）は「、」区切り、<strong>sort_order</strong>（表示順）は数字です。</li>
                <li>サンプルCSVをダウンロードすると、すべての列の書き方を確認できます。</li>
            </ul>
            <details class="mt-3 text-sm">
                <summary class="cursor-pointer font-bold">小分類の一覧</summary>
                <table class="mt-2 w-full text-left">
                    @foreach (\App\Support\TagTaxonomy::SUBCATEGORIES as $type => $subs)
                        @continue(empty($subs))
                        <tr class="border-t">
                            <th class="py-2 pr-4 align-top">{{ $type }}<br><span class="font-normal">{{ \App\Support\TagTaxonomy::typeLabel($type) }}</span></th>
                            <td class="py-2">@foreach ($subs as $k => $v)<span class="mr-3 inline-block">{{ $k }}＝{{ $v }}</span>@endforeach</td>
                        </tr>
                    @endforeach
                </table>
            </details>
        </div>
    </div>
</x-app-layout>
