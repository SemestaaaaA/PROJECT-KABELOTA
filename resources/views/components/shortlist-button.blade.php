@props(['talent', 'on' => false, 'wide' => false])
{{-- Shortlist add-on: bookmark toggle (POST to save, DELETE to remove). aria-pressed tells the current state. --}}
@php($name = \Illuminate\Support\Str::before($talent->name, ','))
<form method="post" action="{{ $on ? route('shortlist.destroy', $talent) : route('shortlist.store', $talent) }}" @class(['sl-form', 'sl-wide' => $wide])>
    @csrf
    @if ($on) @method('delete') @endif
    <button type="submit" @class(['btn btn-sm sl-btn', 'btn-ink' => $on, 'btn-line' => ! $on]) aria-pressed="{{ $on ? 'true' : 'false' }}"
        aria-label="{{ $on ? 'Hapus '.$name.' dari Shortlist' : 'Simpan '.$name.' ke Shortlist' }}">
        <i class="ph {{ $on ? 'ph-check' : 'ph-bookmark-simple' }}" aria-hidden="true"></i> {{ $on ? 'Di Shortlist' : 'Shortlist' }}
    </button>
</form>
