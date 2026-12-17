{{-- キャラクターCSV取り込み：進み具合のバー（JavaScript が使えるときだけ動く。使えないときは通常の送信） --}}
<div class="csvp" id="csv-progress" hidden aria-live="polite">
    <div class="csvp-head">
        <strong id="csvp-title">取り込み中…</strong>
        <span id="csvp-count">0 / 0 件</span>
    </div>
    <div class="csvp-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="csvp-bar">
        <div class="csvp-fill" id="csvp-fill"></div>
    </div>
    <div class="csvp-meta">
        <span id="csvp-percent">0%</span>
        <span id="csvp-eta">残り時間を計算しています…</span>
    </div>
    <div class="csvp-stats" id="csvp-stats"></div>
    <p class="csvp-note" id="csvp-note">取り込みが終わるまで、この画面を閉じないでください。</p>
    <div class="csvp-errors" id="csvp-errors" hidden>
        <p class="font-bold">登録できなかった行</p>
        <ul id="csvp-error-list"></ul>
    </div>
    <div class="csvp-actions" id="csvp-actions" hidden>
        <a href="{{ route('admin.characters.csv-import.create') }}" class="oshi-btn">続けて取り込む</a>
        <a href="{{ route('admin.characters.index') }}" class="oshi-btn oshi-btn-sub">キャラクター一覧へ</a>
    </div>
</div>

<style>
    .csvp { margin-top: 20px; padding: 18px 20px; border: 2px solid #BEE3F8; border-radius: 18px; background: #F7FBFF; }
    .csvp-head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
    .csvp-track { height: 14px; border-radius: 999px; background: #E2E8F0; overflow: hidden; }
    .csvp-fill { height: 100%; width: 0; border-radius: 999px; background: linear-gradient(90deg, #F687B3, #D95F82); transition: width .3s ease; }
    .csvp.is-done .csvp-fill { background: #48BB78; }
    .csvp.is-error .csvp-fill { background: #E53E3E; }
    .csvp-meta { display: flex; justify-content: space-between; gap: 8px; margin-top: 6px; font-size: .85rem; color: #4A5568; font-variant-numeric: tabular-nums; }
    .csvp-stats { margin-top: 10px; font-size: .9rem; color: #2D3748; }
    .csvp-note { margin-top: 8px; font-size: .8rem; color: #718096; }
    .csvp-errors { margin-top: 12px; padding: 12px 16px; border-radius: 12px; background: #FFF5F5; color: #9B2C2C; font-size: .85rem; max-height: 260px; overflow: auto; }
    .csvp-errors ul { margin: 6px 0 0; padding-left: 1.2em; list-style: disc; }
    .csvp-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('character-csv-import-form');
    const panel = document.getElementById('csv-progress');
    if (!form || !panel || !window.fetch || !window.FormData) return;

    const $ = (id) => document.getElementById(id);
    const csrf = form.querySelector('input[name="_token"]').value;
    const prepareUrl = @json(route('admin.characters.csv-import.prepare'));
    const processUrl = @json(route('admin.characters.csv-import.process'));
    const totals = { created: 0, updated: 0, skipped: 0, ignored: 0, errors: 0 };

    const fmtTime = (sec) => {
        if (!isFinite(sec) || sec < 0) return '';
        if (sec < 60) return `残り 約${Math.max(1, Math.round(sec))}秒`;
        return `残り 約${Math.round(sec / 60)}分`;
    };
    const render = (done, total, startedAt) => {
        const pct = total > 0 ? Math.min(100, Math.floor(done / total * 100)) : 100;
        $('csvp-fill').style.width = pct + '%';
        $('csvp-bar').setAttribute('aria-valuenow', pct);
        $('csvp-percent').textContent = pct + '%';
        $('csvp-count').textContent = `${done.toLocaleString()} / ${total.toLocaleString()} 件`;
        if (done > 0 && done < total) {
            const perRow = (performance.now() - startedAt) / 1000 / done;
            $('csvp-eta').textContent = fmtTime(perRow * (total - done));
        }
        $('csvp-stats').textContent = `新規 ${totals.created}件・更新 ${totals.updated}件`
            + (totals.ignored ? `・変更なし ${totals.ignored}件` : '')
            + (totals.skipped ? `・空行 ${totals.skipped}件` : '')
            + (totals.errors ? `・エラー ${totals.errors}件` : '');
    };
    const addErrors = (list) => {
        if (!list || !list.length) return;
        totals.errors += list.length;
        $('csvp-errors').hidden = false;
        const ul = $('csvp-error-list');
        list.forEach((e) => { const li = document.createElement('li'); li.textContent = e; ul.appendChild(li); });
    };
    const fail = (message) => {
        panel.classList.add('is-error');
        $('csvp-title').textContent = '取り込みを中断しました';
        $('csvp-eta').textContent = '';
        $('csvp-note').textContent = message + '（ここまでに処理した行は登録・更新済みです）';
        $('csvp-actions').hidden = false;
    };
    const post = async (url, body) => {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body,
            credentials: 'same-origin',
        });
        const isJson = (res.headers.get('content-type') || '').includes('application/json');
        if (res.redirected || !isJson) {
            throw new Error(res.status === 419 ? '画面の有効期限が切れました。ページを再読み込みしてやり直してください'
                : 'ログインの有効期限が切れた可能性があります。ページを再読み込みしてやり直してください');
        }
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
            const first = json.errors ? Object.values(json.errors).flat()[0] : null;
            throw new Error(first || json.message || `通信エラー（${res.status}）`);
        }
        return json;
    };

    form.addEventListener('submit', async (event) => {
        if (!form.reportValidity()) return;
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        $('csvp-title').textContent = 'CSVを確認しています…';

        let prepared;
        try {
            prepared = await post(prepareUrl, new FormData(form));
        } catch (e) {
            button.disabled = false;
            return fail(e.message);
        }

        const total = prepared.total;
        const startedAt = performance.now();
        let offset = 0;
        $('csvp-title').textContent = '取り込み中…';
        render(0, total, startedAt);

        try {
            while (true) {
                const body = new FormData();
                body.append('token', prepared.token);
                body.append('offset', offset);
                const r = await post(processUrl, body);
                totals.created += r.created; totals.updated += r.updated;
                totals.skipped += r.skipped; totals.ignored += r.ignored;
                addErrors(r.errors);
                offset = r.next_offset;
                render(Math.min(offset, total), total, startedAt);
                if (r.done) break;
            }
        } catch (e) {
            return fail(e.message);
        }

        panel.classList.add('is-done');
        $('csvp-title').textContent = '取り込みが完了しました';
        $('csvp-eta').textContent = `${((performance.now() - startedAt) / 1000).toFixed(1)}秒`;
        $('csvp-note').textContent = totals.errors ? '登録できなかった行は、CSVを直してもう一度取り込んでください。' : '';
        $('csvp-actions').hidden = false;
    });
});
</script>
