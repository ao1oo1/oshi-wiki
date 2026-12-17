{{--
    作品・キャラクター編集フォーム：SEO設定（空欄のときは自動で作られた内容を使う）
    @param \App\Models\Work|\App\Models\Character|null $seoModel
    @param string $seoKind  'work' | 'character'
--}}
@php
    $seoModel = $seoModel ?? null;
    $autoTitle = null;
    $autoDescription = null;
    if ($seoModel && $seoModel->exists) {
        // 入力済みの値を外して、自動で作られる内容を表示する
        $plain = clone $seoModel;
        $plain->seo_title = null;
        $plain->seo_description = null;
        try {
            $builder = app(\App\Services\PublicSeoContentBuilder::class);
            $autoTitle = $seoKind === 'work' ? $builder->workTitle($plain) : $builder->characterTitle($plain);
            $autoDescription = $seoKind === 'work' ? $builder->workDescription($plain) : $builder->characterDescription($plain);
        } catch (\Throwable $e) {
            report($e);
        }
    }
    $label = $seoKind === 'work' ? '作品' : 'キャラクター';
@endphp

<section class="seo-fields" data-seo-fields>
    <h3 class="seo-fields__title">SEO設定（検索結果での表示）</h3>
    <p class="seo-fields__note">
        空欄の場合は、{{ $label }}の情報から自動で作った内容を使います。検索結果の見え方を調整したいときだけ入力してください。
    </p>

    <div class="seo-fields__item">
        <label for="seo_title" class="seo-fields__label">SEOタイトル</label>
        <input id="seo_title" name="seo_title" type="text" maxlength="255" class="seo-fields__input" data-seo-count="70"
               value="{{ old('seo_title', $seoModel?->seo_title) }}" placeholder="{{ $autoTitle ? '空欄の場合：'.$autoTitle : '空欄の場合は自動で作られます' }}">
        <div class="seo-fields__meta"><span data-seo-counter>0</span> 文字（目安：70文字以内。長い分は検索結果で省略されます）</div>
        @error('seo_title') <p class="seo-fields__error">{{ $message }}</p> @enderror
    </div>

    <div class="seo-fields__item">
        <label for="seo_description" class="seo-fields__label">SEO説明文（meta description）</label>
        <textarea id="seo_description" name="seo_description" rows="3" maxlength="320" class="seo-fields__input" data-seo-count="160"
                  placeholder="{{ $autoDescription ? '空欄の場合：'.$autoDescription : '空欄の場合は自動で作られます' }}">{{ old('seo_description', $seoModel?->seo_description) }}</textarea>
        <div class="seo-fields__meta"><span data-seo-counter>0</span> 文字（目安：160文字以内）</div>
        @error('seo_description') <p class="seo-fields__error">{{ $message }}</p> @enderror
    </div>

    <div class="seo-fields__item">
        <label for="seo_keywords" class="seo-fields__label">SEOキーワード</label>
        <textarea id="seo_keywords" name="seo_keywords" rows="2" maxlength="2000" class="seo-fields__input"
                  placeholder="例：{{ $seoKind === 'work' ? '作品名 略称, 作品名 夢小説, 作品名 キャラ 口調' : 'キャラ名 口調, キャラ名 一人称, キャラ名 夢小説' }}">{{ old('seo_keywords', $seoModel?->seo_keywords) }}</textarea>
        <div class="seo-fields__meta">カンマ・読点・改行で区切ります。名前やタグなどから作るキーワードより前に入ります。</div>
        @error('seo_keywords') <p class="seo-fields__error">{{ $message }}</p> @enderror
    </div>
</section>

@once
<style>
    .seo-fields { margin-top: 24px; padding: 18px 20px; border: 1px solid #BEE3F8; border-radius: 18px; background: #F7FBFF; }
    .seo-fields__title { margin: 0 0 4px; font-size: 1.05rem; font-weight: 700; color: #2D3748; }
    .seo-fields__note { margin: 0 0 14px; font-size: .85rem; line-height: 1.7; color: #718096; }
    .seo-fields__item { margin-bottom: 14px; }
    .seo-fields__label { display: block; margin-bottom: 4px; font-weight: 700; color: #4A5568; }
    .seo-fields__input { width: 100%; border: 1px solid #CBD5E0; border-radius: 12px; background: #fff; padding: 8px 12px; }
    .seo-fields__input::placeholder { color: #A0AEC0; }
    .seo-fields__meta { margin-top: 4px; font-size: .75rem; color: #A0AEC0; }
    .seo-fields__meta.is-over { color: #C05621; font-weight: 700; }
    .seo-fields__error { margin-top: 4px; font-size: .85rem; color: #C53030; }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-seo-fields] [data-seo-count]').forEach((field) => {
        const meta = field.parentElement.querySelector('.seo-fields__meta');
        const counter = meta && meta.querySelector('[data-seo-counter]');
        if (!counter) return;
        const limit = Number(field.dataset.seoCount);
        const update = () => {
            const n = [...field.value].length;
            counter.textContent = n;
            meta.classList.toggle('is-over', n > limit);
        };
        field.addEventListener('input', update);
        update();
    });
});
</script>
@endonce
