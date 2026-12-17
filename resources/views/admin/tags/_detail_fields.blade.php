{{-- タグの「二次創作で使うときのポイント」欄（説明の下に置く） --}}
@php($t = $tag ?? null)
<div>
    <label for="writing_notes-{{ $t?->id ?? 'new' }}" class="tag-fields-label">二次創作で使うときのポイント・注意</label>
    <textarea id="writing_notes-{{ $t?->id ?? 'new' }}" name="writing_notes" rows="4" class="tag-fields-input"
              placeholder="例：呼び方の変化（あだ名→名前呼び など）に注目すると関係性を表現しやすい">{{ old('writing_notes', $t?->writing_notes) }}</textarea>
</div>
