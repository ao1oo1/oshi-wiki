<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomeFeaturedWork;
use App\Models\HomeNews;
use App\Models\Work;
use App\Models\XIntegration;
use App\Models\XPost;
use App\Models\XTagTemplate;
use App\Services\X\XApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 管理画面「トップページ管理」：人気作品・ピックアップ・NEWS の編集（最高管理者のみ）
 */
class HomeContentController extends Controller
{
    public const TABS = [
        'popular' => '人気作品',
        'pickup' => 'ピックアップ',
        'news' => 'NEWS',
    ];

    public function index(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'popular';

        $data = ['tab' => $tab, 'tabs' => self::TABS];

        if ($tab === 'news') {
            $data['newsItems'] = HomeNews::query()
                ->with('updater')
                ->orderByDesc('display_date')
                ->orderByDesc('id')
                ->get();
            $data['editingNews'] = $request->filled('edit')
                ? HomeNews::query()->find((int) $request->query('edit'))
                : null;

            // X（旧Twitter）連携
            $data['x'] = XIntegration::current();
            $data['xCallbackUrl'] = XApiClient::callbackUrl();
            $data['xLatestPosts'] = XPost::query()
                ->where('status', XPost::STATUS_POSTED)
                ->whereIn('home_news_id', $data['newsItems']->pluck('id'))
                ->orderByDesc('id')
                ->get()
                ->unique('home_news_id')
                ->keyBy('home_news_id');
            $data['xRecentPosts'] = XPost::query()->with('poster')->orderByDesc('id')->limit(5)->get();
            $data['xMonthCost'] = (float) XPost::query()
                ->where('status', XPost::STATUS_POSTED)
                ->where('created_at', '>=', now()->startOfMonth())
                ->sum('estimated_cost_usd');

            $composeKey = $request->query('x');
            $data['xComposeNews'] = null;
            $data['xCompose'] = false;
            if ($composeKey === 'new') {
                $data['xCompose'] = true;
            } elseif (filled($composeKey) && ($composeNews = HomeNews::query()->find((int) $composeKey))) {
                $data['xCompose'] = true;
                $data['xComposeNews'] = $composeNews;
            }
            $data['xComposeText'] = old('text', XIntegrationController::defaultTextFor($data['xComposeNews']));
            $data['xTagTemplates'] = XTagTemplate::query()->ordered()->get();
            $data['xEditingTag'] = $request->filled('tag_edit')
                ? $data['xTagTemplates']->firstWhere('id', (int) $request->query('tag_edit'))
                : null;
        } else {
            $data['items'] = HomeFeaturedWork::query()
                ->with(['work', 'updater'])
                ->where('section', $tab)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            $data['workOptions'] = Work::query()
                ->where('status', 'published')
                ->whereNull('parent_work_id')
                ->whereNotIn('id', $data['items']->pluck('work_id'))
                ->orderBy('title')
                ->get(['id', 'title']);
            $data['displayLimit'] = HomeFeaturedWork::DISPLAY_LIMIT;
        }

        return view('admin.home.index', $data);
    }

    // ---------------------------------------------------------------
    // 人気作品・ピックアップ
    // ---------------------------------------------------------------

    public function storeWork(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $request->validate([
            'section' => ['required', Rule::in(array_keys(HomeFeaturedWork::SECTIONS))],
            'work' => ['required', 'string', 'max:300'],
        ], [
            'work.required' => '作品を選択してください。',
        ]);

        $section = $request->input('section');
        $work = $this->resolveWork((string) $request->input('work'));

        if (! $work) {
            return $this->backToTab($section)
                ->withErrors(['work' => '作品が見つかりません。候補から選択してください。'])
                ->withInput();
        }

        $exists = HomeFeaturedWork::query()
            ->where('section', $section)
            ->where('work_id', $work->id)
            ->exists();

        if ($exists) {
            return $this->backToTab($section)
                ->withErrors(['work' => '「'.$work->title.'」はすでに登録されています。']);
        }

        HomeFeaturedWork::query()->create([
            'section' => $section,
            'work_id' => $work->id,
            'sort_order' => (int) HomeFeaturedWork::query()->where('section', $section)->max('sort_order') + 1,
            'is_visible' => true,
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTab($section)->with('success', '「'.$work->title.'」を追加しました。');
    }

    public function moveWork(Request $request, HomeFeaturedWork $featured): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        DB::transaction(function () use ($featured, $request): void {
            $items = HomeFeaturedWork::query()
                ->where('section', $featured->section)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $items->search(fn ($item) => $item->id === $featured->id);
            $target = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $items->count()) {
                return;
            }

            $ordered = $items->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

            foreach (array_values($ordered) as $position => $item) {
                if ($item->sort_order !== $position + 1) {
                    $item->forceFill(['sort_order' => $position + 1])->save();
                }
            }

            $featured->forceFill(['updated_by' => $request->user()->id])->save();
        });

        return $this->backToTab($featured->section);
    }

    public function toggleWork(Request $request, HomeFeaturedWork $featured): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $featured->update([
            'is_visible' => ! $featured->is_visible,
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTab($featured->section)
            ->with('success', $featured->is_visible ? '表示にしました。' : '非表示にしました。');
    }

    public function destroyWork(Request $request, HomeFeaturedWork $featured): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $section = $featured->section;
        $title = $featured->work?->title ?? '作品';
        $featured->delete();

        return $this->backToTab($section)->with('success', '「'.$title.'」を一覧から外しました。');
    }

    // ---------------------------------------------------------------
    // NEWS
    // ---------------------------------------------------------------

    public function storeNews(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $news = HomeNews::query()->create($this->validatedNews($request) + [
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTab('news')
            ->with('success', 'NEWSを追加しました。')
            ->with('x_suggest_news_id', $news->id);
    }

    public function updateNews(Request $request, HomeNews $news): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $news->update($this->validatedNews($request) + [
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTab('news')->with('success', 'NEWSを更新しました。');
    }

    public function toggleNews(Request $request, HomeNews $news): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $news->update([
            'is_visible' => ! $news->is_visible,
            'updated_by' => $request->user()->id,
        ]);

        return $this->backToTab('news')
            ->with('success', $news->is_visible ? '表示にしました。' : '非表示にしました。');
    }

    public function destroyNews(Request $request, HomeNews $news): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $news->delete();

        return $this->backToTab('news')->with('success', 'NEWSを削除しました。');
    }

    // ---------------------------------------------------------------

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }

    private function backToTab(string $tab): RedirectResponse
    {
        return redirect()->route('admin.home.index', ['tab' => $tab]);
    }

    /**
     * 「作品名 [#123]」形式（候補から選択）または作品名の完全一致で作品を特定する
     */
    private function resolveWork(string $input): ?Work
    {
        $query = Work::query()->where('status', 'published')->whereNull('parent_work_id');

        if (preg_match('/\[#(\d+)\]\s*$/u', $input, $m)) {
            return (clone $query)->whereKey((int) $m[1])->first();
        }

        $matches = (clone $query)->where('title', trim($input))->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @return array{display_date:string, body:string, link_url:?string, is_visible:bool}
     */
    private function validatedNews(Request $request): array
    {
        $data = $request->validate([
            'display_date' => ['required', 'date'],
            'body' => ['required', 'string', 'max:'.HomeNews::BODY_MAX],
            'link_url' => [
                'nullable',
                'string',
                'max:2000',
                // https:// で始まるURL、またはサイト内パス（/ で始まり // ではないもの）のみ
                'regex:#^(https://[^\s<>"]+|/(?!/)[^\s<>"]*)$#u',
            ],
        ], [
            'display_date.required' => '日付を入力してください。',
            'body.required' => '本文を入力してください。',
            'body.max' => '本文は'.HomeNews::BODY_MAX.'文字以内で入力してください。',
            'link_url.regex' => 'リンク先は https:// で始まるURL、または / で始まるサイト内のパスを入力してください。',
        ]);

        return [
            'display_date' => $data['display_date'],
            'body' => trim(preg_replace('/\s+/u', ' ', $data['body'])),
            'link_url' => filled($data['link_url'] ?? null) ? trim($data['link_url']) : null,
            'is_visible' => $request->boolean('is_visible'),
        ];
    }
}
