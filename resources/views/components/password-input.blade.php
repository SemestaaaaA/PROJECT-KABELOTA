{{-- Password field with a show/hide toggle. Pass id, name, autocomplete and the rest as on a normal input; :invalid adds is-err. --}}
@props(['invalid' => false])
<span class="pw-field" x-data="{ show: false }">
    <input {{ $attributes->class(['box', 'is-err' => $invalid]) }} type="password" :type="show ? 'text' : 'password'">
    <button type="button" class="pw-peek" aria-controls="{{ $attributes->get('id') }}" aria-pressed="false" aria-label="Tampilkan kata sandi"
        :aria-pressed="show.toString()" :aria-label="show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
        @mousedown.prevent @click="show = ! show"><i class="ph ph-eye" :class="{ 'ph-eye': ! show, 'ph-eye-slash': show }" aria-hidden="true"></i></button>
</span>
