<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Character\ImportCharacterCsvRequest;
use App\Models\Work;
use App\Services\CharacterCsvImportService;
use App\Support\CharacterCsvUpdateOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CharacterCsvImportController extends Controller
{
    public function create(): View
    {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'キャラクター管理のこの操作は最高管理者のみ可能です。');
        return view('admin.characters.csv-import', [
            'works' => Work::query()->latest()->get(),
        ]);
    }

    public function store(
        ImportCharacterCsvRequest $request,
        CharacterCsvImportService $importService
    ): RedirectResponse {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'キャラクター管理のこの操作は最高管理者のみ可能です。');
        $result = $importService->import(
            $request->file('csv_file')->getRealPath(),
            $request->filled('work_id') ? $request->integer('work_id') : null,
            $request->input('default_status', 'draft'),
            $this->optionsFrom($request)
        );

        return redirect()
            ->route('admin.characters.csv-import.create')
            ->with('success', self::summary($result))
            ->with('csv_errors', $result['errors']);
    }

    // ---------------------------------------------------------------
    // 進み具合を表示しながらの取り込み（画面のJavaScriptから呼ぶ）
    //   1. prepare：CSVを一時保存して行数を数える
    //   2. process：CHUNK_SIZE 行ずつ取り込む（を最後まで繰り返す）
    // ---------------------------------------------------------------

    public const CHUNK_SIZE = 50;
    private const UPLOAD_DIR = 'csv-imports';
    private const TOKEN_TTL_MINUTES = 120;

    public function prepare(Request $request, CharacterCsvImportService $importService): JsonResponse
    {
        if (! auth()->user()?->canManageAllAdminFeatures()) {
            return response()->json(['message' => 'キャラクター管理のこの操作は最高管理者のみ可能です。'], 403);
        }

        // この画面のエラーは常にJSONで返す（通常のフォーム送信と違い、リダイレクトさせない）
        $rules = new ImportCharacterCsvRequest();
        $validator = Validator::make($request->all(), $rules->rules(), [], $rules->attributes());
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $this->purgeOldUploads();

        $token = (string) Str::uuid();
        $path = $request->file('csv_file')->storeAs(self::UPLOAD_DIR, $token.'.csv', 'local');
        $fullPath = Storage::disk('local')->path($path);
        $total = $importService->countRows($fullPath);

        Cache::put($this->cacheKey($token), [
            'user_id' => auth()->id(),
            'path' => $path,
            'total' => $total,
            'work_id' => $request->filled('work_id') ? $request->integer('work_id') : null,
            'default_status' => $request->input('default_status', 'draft'),
            'options' => $this->optionsFrom($request)->toArray(),
        ], now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return response()->json([
            'token' => $token,
            'total' => $total,
            'chunk_size' => self::CHUNK_SIZE,
        ]);
    }

    public function process(Request $request, CharacterCsvImportService $importService): JsonResponse
    {
        if (! auth()->user()?->canManageAllAdminFeatures()) {
            return response()->json(['message' => 'キャラクター管理のこの操作は最高管理者のみ可能です。'], 403);
        }

        $validator = Validator::make($request->all(), [
            'token' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0'],
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }
        $data = $validator->validated();

        $job = Cache::get($this->cacheKey($data['token']));
        if (! is_array($job) || (int) $job['user_id'] !== (int) auth()->id() || ! Storage::disk('local')->exists($job['path'])) {
            return response()->json(['message' => '取り込みの情報が見つかりません。もう一度CSVを選んでやり直してください。'], 410);
        }

        $result = $importService->import(
            Storage::disk('local')->path($job['path']),
            $job['work_id'],
            $job['default_status'],
            CharacterCsvUpdateOptions::fromArray($job['options']),
            (int) $data['offset'],
            self::CHUNK_SIZE
        );

        // ヘッダーの不足など、最初の取り込みで全体が止まるエラー
        $fatal = $result['processed'] === 0 && $result['errors'] !== [] && (int) $data['offset'] === 0;
        $nextOffset = (int) $data['offset'] + $result['processed'];
        $done = $fatal || $result['processed'] === 0 || $nextOffset >= (int) $job['total'];

        if ($done) {
            Storage::disk('local')->delete($job['path']);
            Cache::forget($this->cacheKey($data['token']));
        }

        return response()->json([
            'processed' => $result['processed'],
            'created' => $result['created'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
            'ignored' => $result['ignored'],
            'errors' => $result['errors'],
            'next_offset' => $nextOffset,
            'done' => $done,
        ]);
    }

    public static function summary(array $result): string
    {
        $message = "CSVから{$result['created']}件のキャラクターを新規登録し、{$result['updated']}件を更新しました。";
        if (($result['ignored'] ?? 0) > 0) {
            $message .= " 更新方法の設定により{$result['ignored']}件は変更しませんでした。";
        }
        if (($result['skipped'] ?? 0) > 0) {
            $message .= " 空行{$result['skipped']}件をスキップしました。";
        }

        return $message;
    }

    private function optionsFrom(Request $request): CharacterCsvUpdateOptions
    {
        // 更新設定が送られてこない場合（旧画面・テスト等）は従来どおり
        return $request->hasAny(['update_mode', 'update_fields', 'blank_value_mode', 'tag_mode'])
            ? CharacterCsvUpdateOptions::fromRequest($request)
            : CharacterCsvUpdateOptions::legacyDefaults();
    }

    private function cacheKey(string $token): string
    {
        return 'character-csv-import:'.$token;
    }

    /** 途中で画面を閉じた場合などに残った一時ファイルを片付ける（1日以上前のもの） */
    private function purgeOldUploads(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::UPLOAD_DIR) as $file) {
            if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }

    public function sample(): Response
    {
        abort_unless(auth()->user()?->canManageAllAdminFeatures(), 403, 'キャラクター管理のこの操作は最高管理者のみ可能です。');
        $csv = $this->sampleCsv();

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="oshi-wiki-character-sample.csv"',
        ]);
    }

    private function sampleCsv(): string
    {
        // 列名 => 例。列と値がずれないよう、組で定義する
        $sample = [
            'character_id' => '',
            'work_id' => '',
            'primary_work_id' => '',
            'work_ids' => '',
            'primary_work_title' => '',
            'work_titles' => '',
            'name' => '苗字　名前',
            'name_kana' => 'みょうじ　なまえ',
            'real_name' => '',
            'aliases' => '愛称、別名',
            'name_english' => 'Firstname Lastname',
            'voice_actors' => "アニメ1期：声優A\n2期以降：声優B\nゲーム版：声優C",
            'gender' => '女性',
            'age' => '16歳',
            'birthday' => '9月3日',
            'height' => '160cm',
            'weight' => '非公開',
            'blood_type' => 'A型',
            'birthplace' => '東京都',
            'species' => '人間',
            'affiliation' => '〇〇学園',
            'school_grade_class' => '1年A組',
            'occupation_position' => '生徒',
            'family_structure' => '父、母、兄',
            'appearance' => '長い黒髪と青い瞳。',
            'personality' => '真面目で責任感が強い。',
            'first_person' => 'わたし',
            'second_person' => 'あなた',
            'basic_tone' => '丁寧な口調。',
            'catchphrases' => '「なるほど」が口癖。',
            'distinctive_speech' => '語尾に「ですね」を使う。',
            'tone_by_relationship' => '親しい相手には砕けた話し方になる。',
            'short_quote_examples' => '「はい、わかりました。」',
            'abilities' => '剣術を得意とする。',
            'background' => '幼い頃から〇〇で育った。',
            'story_activities' => '第1章で初登場し、事件解決に協力する。',
            'source_title' => '公式キャラクター紹介',
            'source_url' => 'https://example.com/character',
            'source_type' => 'official',
            'source_reliability' => 'high',
            'source_checked_at' => date('Y-m-d'),
            'spoiler_level' => 'none',
            'seo_title' => '',
            'seo_description' => '',
            'seo_keywords' => 'キャラ名 口調, キャラ名 一人称',
            'status' => 'draft',
            'display_order' => '1',
            'tag_ids' => '',
            'tag_names' => '主人公,学生',
        ];

        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_keys($sample), ',', '"', '');
        fputcsv($handle, array_values($sample), ',', '"', '');
        rewind($handle);

        return stream_get_contents($handle) ?: '';
    }
}
