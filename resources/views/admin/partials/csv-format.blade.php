{{--
    CSV取り込み画面の「CSVの形式」（列名・内容・必須の表）
    パラメータ：
      rows     … [['列名', '内容', '必須/任意/条件付き'], ...]
      notes    … 青枠に出す取り込みルール（文字列の配列）
      heading  … 見出し（既定：CSVの形式）
      intro    … 見出し下の説明文（省略時は既定文）
      level    … 見出しの階層 h2 / h3（同じ画面に複数の表を並べるときは h3）
      card     … true ならカードで囲む（既定 true）
--}}
@php
    $heading = $heading ?? 'CSVの形式';
    $intro = $intro ?? '1行目はヘッダーです。以下の列名を使用してください。エクスポートしたCSVを編集して、そのまま再インポートできます。';
    $notes = $notes ?? [];
    $level = ($level ?? 'h2') === 'h3' ? 'h3' : 'h2';
    $card = $card ?? true;
@endphp

<div class="{{ $card ? 'oshi-card mt-6' : 'mt-6' }}" data-csv-format>
    @if ($level === 'h3')
        <h3 class="mb-3 text-lg font-bold">{{ $heading }}</h3>
    @else
        <h2 class="mb-3 text-xl font-bold">{{ $heading }}</h2>
    @endif

    @if ($intro !== '')
        <p class="mb-3">{{ $intro }}</p>
    @endif

    @if (count($notes))
        <div class="mb-4 rounded bg-blue-50 px-4 py-3 text-sm text-blue-900">
            @foreach ($notes as $note)
                <p>{{ $note }}</p>
            @endforeach
        </div>
    @endif

    <div class="oshi-table-wrap">
        <table class="oshi-table">
            <thead>
                <tr>
                    <th>列名</th>
                    <th>内容</th>
                    <th>必須</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as [$column, $description, $required])
                    <tr>
                        <td>{{ $column }}</td>
                        <td>{{ $description }}</td>
                        <td>{{ $required }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
