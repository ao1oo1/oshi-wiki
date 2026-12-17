{{-- NEWS タブ：X 投稿文の作成 --}}
<div class="oshi-card ahm-card-gap ahx-compose" id="x-compose">
    <h2 class="ahm-title">Xに投稿</h2>
    @if ($xComposeNews)
        <p class="ahm-note">NEWS「{{ \Illuminate\Support\Str::limit($xComposeNews->body, 60) }}」から投稿文を作成しました。自由に編集できます。</p>
    @endif

    <form method="POST" action="{{ route('admin.home.x.post') }}" id="ahx-form">
        @csrf
        @if ($xComposeNews)
            <input type="hidden" name="home_news_id" value="{{ $xComposeNews->id }}">
        @endif
        <div class="ahx-tag-picker" id="ahx-tag-picker" data-has-old="{{ old('text') !== null ? '1' : '0' }}">
            <div class="ahx-tag-picker-head">
                <span class="ahm-label">定型タグ</span>
                <a href="#x-tags" class="ahm-meta">定型タグを登録・編集する ↓</a>
            </div>
            @if ($xTagTemplates->isEmpty())
                <p class="ahm-meta">まだ登録されていません。下の「X投稿の定型タグ」から登録できます。</p>
            @else
                <div class="ahx-tag-options">
                    @foreach ($xTagTemplates as $tag)
                        <label class="ahx-tag-option ahx-tag-option--{{ $tag->position }}">
                            <input type="checkbox" class="ahx-tag-check"
                                   data-position="{{ $tag->position }}"
                                   data-text="{{ $tag->text }}"
                                   data-default="{{ $tag->is_default ? '1' : '0' }}">
                            <span>{{ $tag->text }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="ahm-field">
            <textarea name="text" id="ahx-text" rows="6" class="ahm-input" required>{{ $xComposeText }}</textarea>
            <div class="ahx-counter">
                <span id="ahx-count">0</span> / 280
                <span class="ahm-meta">（全角は2、URLは23として数えます）</span>
                <span id="ahx-cost" class="ahm-badge"></span>
            </div>
            <button type="button" class="oshi-btn oshi-btn-sub ahm-btn-sm" id="ahx-strip-url">URLを外す（API料金を抑える）</button>
        </div>

        <div class="ahx-methods">
            <div class="ahx-method">
                <div class="ahx-method-title">① 無料：Xの投稿画面を開く</div>
                <p class="ahm-meta">新しいタブでXが開きます。内容を確認して「ポストする」を押してください。</p>
                <a href="#" id="ahx-intent" target="_blank" rel="noopener" class="oshi-btn">Xの投稿画面を開く ↗</a>
            </div>

            <div class="ahx-method">
                <div class="ahx-method-title">② API投稿（有料）</div>
                @if ($x->isConnected())
                    <p class="ahm-meta">{{ '@'.$x->x_username }} として、このまま投稿します。</p>
                    <label class="ahm-check ahx-small">
                        <input type="checkbox" name="confirm_cost" value="1" required>
                        <span>料金（<span id="ahx-cost-inline">約$0.015</span>）がかかることを確認しました</span>
                    </label>
                    <button type="submit" class="oshi-btn" onclick="return confirm('Xに投稿します。よろしいですか？');">APIで投稿する</button>
                @else
                    <p class="ahm-meta">API投稿を使うには、上の「X（旧Twitter）連携」で接続してください。</p>
                @endif
            </div>
        </div>
    </form>
    <div class="ahx-cancel">
        <a href="{{ route('admin.home.index', ['tab' => 'news']) }}" class="ahm-link">閉じる</a>
    </div>
</div>

<script>
(() => {
    const text = document.getElementById('ahx-text');
    const count = document.getElementById('ahx-count');
    const cost = document.getElementById('ahx-cost');
    const costInline = document.getElementById('ahx-cost-inline');
    const intent = document.getElementById('ahx-intent');
    const strip = document.getElementById('ahx-strip-url');
    const URL_RE = /https?:\/\/[^\s<>"　]+|(?<![\w@.])(?:[a-z0-9-]+\.)+(?:com|net|org|jp|io|co|me|info|dev|app)(?:\/[^\s<>"　]*)?/giu;
    const light = (c) => (c <= 0x10FF) || (c >= 0x2000 && c <= 0x200D) || (c >= 0x2010 && c <= 0x201F) || (c >= 0x2032 && c <= 0x2037);
    const weighted = (s) => {
        s = s.normalize('NFC');
        let n = 0;
        const rest = s.replace(URL_RE, () => { n += 23; return ''; });
        for (const ch of rest) n += light(ch.codePointAt(0)) ? 1 : 2;
        return n;
    };
    const update = () => {
        const v = text.value.replace(/\r\n/g, '\n').trim();
        const n = weighted(v);
        count.textContent = n;
        count.style.color = n > 280 ? '#C53030' : '';
        URL_RE.lastIndex = 0;
        const hasUrl = URL_RE.test(v);
        URL_RE.lastIndex = 0;
        const label = hasUrl ? 'API料金：約$0.20（URLあり）' : 'API料金：約$0.015（URLなし）';
        cost.textContent = label;
        if (costInline) costInline.textContent = hasUrl ? '約$0.20' : '約$0.015';
        intent.href = 'https://x.com/intent/post?text=' + encodeURIComponent(v);
    };
    // ---------- 定型タグ ----------
    const HEAD_RUN = /^(?:【[^】\n]*】)*/u;
    const HASHTAG_LINE = /^[#＃][^\s#＃]+(?:[ \u3000]+[#＃][^\s#＃]+)*$/u;
    const tokensOf = (t) => t.split(/[\s\u3000]+/u).filter(Boolean);
    const checks = Array.from(document.querySelectorAll('.ahx-tag-check'));

    const splitLines = () => text.value.replace(/\r\n/g, '\n').replace(/\s+$/u, '').split('\n');
    const tailIndex = (lines) => {
        const i = lines.length - 1;
        return i > 0 && HASHTAG_LINE.test(lines[i].trim()) ? i : -1;
    };
    const headHas = (t) => (text.value.split('\n')[0] || '').includes(t);
    const tailHasAll = (t) => {
        const lines = splitLines(); const i = tailIndex(lines);
        if (i < 0) return false;
        const have = tokensOf(lines[i]);
        return tokensOf(t).every((tok) => have.includes(tok));
    };
    const addHead = (t) => {
        if (headHas(t)) return;
        const lines = text.value.split('\n');
        const first = lines[0] || '';
        const at = (first.match(HEAD_RUN) || [''])[0].length;
        lines[0] = first.slice(0, at) + t + first.slice(at);
        text.value = lines.join('\n');
    };
    const removeHead = (t) => {
        const lines = text.value.split('\n');
        lines[0] = (lines[0] || '').replace(t, '');
        text.value = lines.join('\n');
    };
    const addTail = (t) => {
        const lines = splitLines(); const i = tailIndex(lines);
        if (i >= 0) {
            const have = tokensOf(lines[i]);
            tokensOf(t).forEach((tok) => { if (!have.includes(tok)) have.push(tok); });
            lines[i] = have.join(' ');
            text.value = lines.join('\n');
        } else {
            text.value = lines.join('\n') + (lines.join('').trim() === '' ? '' : '\n\n') + tokensOf(t).join(' ');
        }
    };
    const removeTail = (t, self) => {
        const keep = new Set();
        checks.filter((c) => c !== self && c.checked && c.dataset.position === 'tail')
              .forEach((c) => tokensOf(c.dataset.text).forEach((tok) => keep.add(tok)));
        const lines = splitLines(); const i = tailIndex(lines);
        if (i < 0) return;
        const drop = new Set(tokensOf(t).filter((tok) => !keep.has(tok)));
        const rest = tokensOf(lines[i]).filter((tok) => !drop.has(tok));
        if (rest.length) {
            lines[i] = rest.join(' ');
        } else {
            lines.splice(i, 1);
            while (lines.length && lines[lines.length - 1].trim() === '') lines.pop();
        }
        text.value = lines.join('\n');
    };
    const apply = (c, on) => {
        const t = c.dataset.text;
        if (c.dataset.position === 'head') { on ? addHead(t) : removeHead(t); }
        else { on ? addTail(t) : removeTail(t, c); }
    };
    const picker = document.getElementById('ahx-tag-picker');
    const hasOld = picker && picker.dataset.hasOld === '1';
    // 初期状態：本文にすでに入っているタグはチェック済みに。未入力時は「最初からチェック」のタグを入れる
    checks.forEach((c) => {
        const present = c.dataset.position === 'head' ? headHas(c.dataset.text) : tailHasAll(c.dataset.text);
        if (present) { c.checked = true; return; }
        if (!hasOld && c.dataset.default === '1') { apply(c, true); c.checked = true; }
    });
    checks.forEach((c) => c.addEventListener('change', () => { apply(c, c.checked); update(); }));
    // 本文を手で編集したら、チェック状態を本文に合わせる
    text.addEventListener('input', () => checks.forEach((c) => {
        c.checked = c.dataset.position === 'head' ? headHas(c.dataset.text) : tailHasAll(c.dataset.text);
    }));

    text.addEventListener('input', update);
    if (strip) strip.addEventListener('click', () => {
        text.value = text.value.replace(URL_RE, '').replace(/[ \t]+\n/g, '\n').replace(/\n{2,}/g, '\n').trim();
        update();
    });
    update();
})();
</script>
