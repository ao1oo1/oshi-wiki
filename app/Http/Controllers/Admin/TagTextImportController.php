<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Tag\ImportTagTextRequest;
use App\Services\TagService;
use App\Services\TagTextParserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class TagTextImportController extends Controller
{
    public function create(): View
    {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'タグ管理のこの操作は最高管理者のみ可能です。');
        return view('admin.tags.import', [
            'sampleText' => $this->sampleText(),
        ]);
    }

    public function store(
        ImportTagTextRequest $request,
        TagTextParserService $parser,
        TagService $tagService
    ): RedirectResponse {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'タグ管理のこの操作は最高管理者のみ可能です。');
        $parsed = $parser->parse($request->string('raw_text')->toString());
        $parsed['status'] = $request->input('status', $parsed['status'] ?? 'draft');

        $parsed = TagService::prepareImportInput($parsed);

        $validator = Validator::make(
            $parsed,
            TagService::importRules($parsed['type']),
            TagService::importMessages(),
            ['name' => 'タグ名']
        );

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput()->with('parsed', $parsed);
        }

        $tag = $tagService->create($validator->validated());

        return redirect()
            ->route('admin.tags.edit', $tag)
            ->with('success', 'テキストからタグを登録しました。');
    }

    private function sampleText(): string
    {
        return <<<TEXT
■学園
タグ名: 学園
よみがな: がくえん
別名: 学校、スクール
種類: ジャンル・作品の特徴
小分類: 舞台・世界観
対象: 作品・キャラクターの両方
短い説明: 学校や学園が舞台の作品・キャラクター
説明:
学校や学園を舞台にした作品・キャラクターに使うタグです。
ポイント:
クラス・部活・委員会など、所属の情報もあわせて確認すると書きやすくなります。
TEXT;
    }
}
