{{-- NEWS タブ：X（旧Twitter）連携の状態・設定・接続 --}}
<div class="oshi-card ahm-card-gap" id="x-connection">
    <div class="ahx-head">
        <h2 class="ahm-title">X（旧Twitter）連携</h2>
        @if ($x->isConnected())
            <span class="ahm-badge ahm-badge-on">接続中：{{ '@'.$x->x_username }}</span>
        @elseif ($x->isConfigured())
            <span class="ahm-badge ahm-badge-warn">未接続</span>
        @else
            <span class="ahm-badge">未設定</span>
        @endif
    </div>

    <p class="ahm-note">
        NEWSの内容をXに投稿できます。投稿方法は2つあります。<br>
        <strong>① 無料：Xの投稿画面を開く</strong> … 文章が入力された状態でXの投稿画面が開きます。ブラウザでXにログインしていれば、そのまま投稿できます（設定不要・料金なし）。<br>
        <strong>② API投稿（有料）</strong> … このボタンからそのまま投稿します。X APIは従量課金で、1投稿あたり
        <strong>URLなし 約${{ number_format(\App\Support\XText::COST_WITHOUT_URL, 3) }}</strong>／<strong>URLあり 約${{ number_format(\App\Support\XText::COST_WITH_URL, 2) }}</strong>
        かかります（X Developer Console で事前にクレジットの購入が必要）。
    </p>

    @if ($x->isConnected())
        <div class="ahx-status">
            <div>接続アカウント：<a href="https://x.com/{{ $x->x_username }}" target="_blank" rel="noopener" class="ahm-link">{{ '@'.$x->x_username }}</a></div>
            <div class="ahm-meta">
                接続日時：{{ $x->connected_at?->format('Y/m/d H:i') }} {{ $x->connector?->name }}
                ／ 今月のAPI投稿の推定料金：約${{ number_format($xMonthCost, 3) }}
            </div>
        </div>
        <div class="ahm-add-row">
            <a href="{{ route('admin.home.index', ['tab' => 'news', 'x' => 'new']) }}#x-compose" class="oshi-btn">Xに投稿する（自由入力）</a>
            <form method="POST" action="{{ route('admin.home.x.connect') }}">
                @csrf
                <button type="submit" class="oshi-btn oshi-btn-sub">接続し直す</button>
            </form>
            <form method="POST" action="{{ route('admin.home.x.disconnect') }}" onsubmit="return confirm('Xとの接続を解除します。よろしいですか？');">
                @csrf @method('DELETE')
                <button type="submit" class="oshi-btn oshi-btn-danger">接続を解除</button>
            </form>
        </div>
    @elseif ($x->isConfigured())
        <div class="ahm-add-row ahx-gap">
            <form method="POST" action="{{ route('admin.home.x.connect') }}">
                @csrf
                <button type="submit" class="oshi-btn">Xと接続する（Xのログイン画面へ）</button>
            </form>
            <a href="{{ route('admin.home.index', ['tab' => 'news', 'x' => 'new']) }}#x-compose" class="oshi-btn oshi-btn-sub">無料でXに投稿する（自由入力）</a>
        </div>
        <p class="ahm-meta">Xのログイン画面で @oshi_wiki にログインし、「アプリにアクセスを許可」を押すとこの画面に戻ります。</p>
    @else
        <div class="ahm-add-row ahx-gap">
            <a href="{{ route('admin.home.index', ['tab' => 'news', 'x' => 'new']) }}#x-compose" class="oshi-btn oshi-btn-sub">無料でXに投稿する（自由入力）</a>
        </div>
    @endif

    <details class="ahx-details" @if (! $x->isConfigured() || $errors->has('client_id')) open @endif>
        <summary>API投稿の設定（Client ID / Client Secret）</summary>
        <ol class="ahx-steps">
            <li><a href="https://console.x.com" target="_blank" rel="noopener" class="ahm-link">X Developer Console</a> に @oshi_wiki のアカウントでログインし、アプリを作成します。</li>
            <li>アプリの「User authentication settings」で、権限を <strong>Read and write</strong>、種類を <strong>Web App, Automated App or Bot</strong> にします。</li>
            <li>「Callback URI / Redirect URL」に次のURLを登録します：
                <div class="ahx-copy">
                    <input type="text" readonly value="{{ $xCallbackUrl }}" class="ahm-input" id="ahx-callback" onclick="this.select()">
                    <button type="button" class="oshi-btn oshi-btn-sub ahm-btn-sm" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('ahx-callback').value); this.textContent='コピーしました';">コピー</button>
                </div>
                「Website URL」には {{ rtrim(config('app.url'), '/') }} を入力します。
            </li>
            <li>表示された <strong>OAuth 2.0 の Client ID と Client Secret</strong> を下に貼り付けて保存します。</li>
            <li>投稿に使うクレジットを購入し、念のため「月の利用上限（Spend limit）」を設定しておくと安心です。</li>
        </ol>
        <form method="POST" action="{{ route('admin.home.x.settings') }}" class="ahx-settings">
            @csrf @method('PUT')
            <div class="ahm-field">
                <label for="ahx-client-id" class="ahm-label">Client ID</label>
                <input id="ahx-client-id" name="client_id" type="text" class="ahm-input" autocomplete="off"
                       value="{{ old('client_id', $x->client_id) }}" required>
            </div>
            <div class="ahm-field">
                <label for="ahx-client-secret" class="ahm-label">Client Secret</label>
                <input id="ahx-client-secret" name="client_secret" type="password" class="ahm-input" autocomplete="new-password"
                       placeholder="{{ $x->client_secret ? '保存済み（変更する場合のみ入力）' : '貼り付けてください' }}">
                @if ($x->client_secret)
                    <label class="ahm-check ahx-small">
                        <input type="checkbox" name="clear_secret" value="1">
                        <span>保存済みの Client Secret を削除する</span>
                    </label>
                @endif
                <div class="ahm-meta">暗号化して保存します。画面に表示されることはありません。</div>
            </div>
            <button type="submit" class="oshi-btn">設定を保存</button>
        </form>
    </details>

    @if ($xRecentPosts->isNotEmpty())
        <details class="ahx-details">
            <summary>最近のAPI投稿履歴</summary>
            <ul class="ahx-history">
                @foreach ($xRecentPosts as $xp)
                    <li>
                        <span class="ahm-badge {{ $xp->status === 'posted' ? 'ahm-badge-on' : 'ahm-badge-warn' }}">{{ $xp->status === 'posted' ? '投稿済み' : '失敗' }}</span>
                        {{ $xp->created_at->format('Y/m/d H:i') }}
                        @if ($xp->postUrl())
                            <a href="{{ $xp->postUrl() }}" target="_blank" rel="noopener" class="ahm-link">投稿を見る ↗</a>
                        @endif
                        <div class="ahm-meta">{{ \Illuminate\Support\Str::limit($xp->text, 80) }}</div>
                        @if ($xp->error_message)
                            <div class="ahm-meta">{{ \Illuminate\Support\Str::limit($xp->error_message, 200) }}</div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
