<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Tag\ImportTagCsvRequest;
use App\Services\TagCsvImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class TagCsvImportController extends Controller
{
    public function create(): View
    {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'タグ管理のこの操作は最高管理者のみ可能です。');
        return view('admin.tags.csv-import');
    }

    public function store(
        ImportTagCsvRequest $request,
        TagCsvImportService $importService
    ): RedirectResponse {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'タグ管理のこの操作は最高管理者のみ可能です。');
        $result = $importService->import(
            $request->file('csv_file')->getRealPath(),
            $request->input('default_status', 'draft')
        );

        return redirect()
            ->route('admin.tags.csv-import.create')
            ->with('success', "CSVから{$result['imported']}件のタグを登録しました。")
            ->with('csv_errors', $result['errors']);
    }

    public function sample(): Response
    {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'タグ管理のこの操作は最高管理者のみ可能です。');
        $rows = [
            ['name', 'reading', 'aliases', 'type', 'subcategory', 'applies_to', 'summary', 'description', 'writing_notes', 'sort_order', 'status'],
            ['学園', 'がくえん', '学校、スクール', 'genre', 'setting', 'both',
                '学校や学園が舞台の作品・キャラクター', '学校や学園を舞台にした作品・キャラクター用タグ',
                'クラス・部活・委員会などの所属もあわせて確認すると書きやすくなります。', '0', 'published'],
            ['忍者', 'にんじゃ', '忍び、ニンジャ', 'genre', 'theme', 'both',
                '忍者・忍術が登場する', '忍者・忍術に関するタグ', '', '0', 'published'],
            ['幼なじみ', 'おさななじみ', '幼馴染', 'relationship', 'friendship', 'characters',
                '子どもの頃から近くで育った間柄', '幼い頃からの付き合いがあるキャラクター同士に付けるタグ',
                '呼び方の変化（あだ名→名前呼び など）に注目すると関係性を表現しやすくなります。', '0', 'published'],
            ['敬語キャラ', 'けいごきゃら', '丁寧語、ですます口調', 'character', 'speech', 'characters',
                '基本的に敬語で話す', '誰に対しても敬語・丁寧語で話すキャラクター用タグ',
                '敬語が崩れる相手・場面があるかを補足（note）に書いておくと便利です。', '0', 'published'],
            ['一人称あり', 'いちにんしょうあり', '', 'meta', 'data_status', 'characters',
                '一人称が登録済み', '一人称情報が登録されているキャラクター用タグ', '', '0', 'draft'],
        ];

        return response($this->toCsv($rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="oshi-wiki-tag-sample.csv"',
        ]);
    }

    private function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+b');

        // Excel文字化け対策
        fwrite($handle, "\xEF\xBB\xBF");

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);

        return stream_get_contents($handle) ?: '';
    }
}
