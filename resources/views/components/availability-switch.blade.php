@props(['talent', 'id' => 'avs'])
{{-- Quick availability switch for the talent herself: picking an option saves it at once (small POST, toast). --}}
<form method="post" action="{{ route('profile.availability') }}" x-data {{ $attributes->class('avail-form') }}>
    @csrf
    <fieldset class="avail-switch">
        <legend id="{{ $id }}-l">Ketersediaan</legend>
        <div class="avail-seg">
            @foreach (\App\Enums\Availability::cases() as $a)
                <label><input type="radio" name="availability" value="{{ $a->value }}" @checked($talent->availability === $a) @change="$el.form.requestSubmit()"><span class="dot" aria-hidden="true"></span>{{ $a->label() }}</label>
            @endforeach
        </div>
        <p class="demo-note">{{ $talent->availability->acceptsOffers() ? 'Perusahaan bisa mengirim tawaran.' : 'Perusahaan belum bisa mengirim tawaran baru.' }}</p>
        <noscript><button class="btn btn-line btn-sm" type="submit">Simpan ketersediaan</button></noscript>
    </fieldset>
</form>
