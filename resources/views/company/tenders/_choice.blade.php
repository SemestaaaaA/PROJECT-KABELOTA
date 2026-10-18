{{--
    One dropdown with "Lainnya (isi sendiri)" inside a tender position row (inside Alpine x-for, `row` in scope).
    $field: title | education | skk_field | experience_years. $options: list<string>. $empty: label of the empty
    option (null = none). $otherLabel: label of the free text input. $number: free text is a number of years.
    $disabledWhen: optional Alpine expression that disables the select (Bidang SKK when jenjang is Non SKK).
--}}
@php
    use App\Support\TenderPositions;
    $other = TenderPositions::OTHER;
    $id = "tp-{$field}-";
    $suffix = $suffix ?? '';
@endphp
<div class="fld tp-{{ $cls }}">
    <label :for="'{{ $id }}' + row.uid">{{ $label }}</label>
    <select class="box" :id="'{{ $id }}' + row.uid" :name="name(row, '{{ $field }}')" x-model="row.{{ $field }}"
        @change="picked(row, '{{ $field }}')"
        @if (! empty($disabledWhen)) :disabled="{{ $disabledWhen }}" @endif
        :class="err(row, '{{ $field }}') && 'is-err'" :aria-invalid="err(row, '{{ $field }}') ? 'true' : null"
        :aria-describedby="err(row, '{{ $field }}') ? '{{ $id }}e-' + row.uid : null">
        @if ($empty !== null)<option value="">{{ $empty }}</option>@endif
        @foreach ($options as $option)<option value="{{ $option }}">{{ $option }}{{ $suffix }}</option>@endforeach
        <option value="{{ $other }}">Lainnya (isi sendiri)</option>
    </select>
    <span class="err" :id="'{{ $id }}e-' + row.uid" x-show="err(row, '{{ $field }}')" x-text="err(row, '{{ $field }}')"></span>
    <div class="tp-other" x-show="row.{{ $field }} === '{{ $other }}'" x-cloak>
        <label class="tp-other-l" :for="'{{ $id }}o-' + row.uid">{{ $otherLabel }}</label>
        @if (! empty($number))
            <input class="box" type="number" inputmode="numeric" min="0" max="{{ TenderPositions::CHOICES[$field] }}" required
        @else
            <input class="box" type="text" maxlength="{{ TenderPositions::CHOICES[$field] }}" required autocomplete="off"
        @endif
                :id="'{{ $id }}o-' + row.uid" :name="name(row, '{{ $field }}_other')" x-model="row.{{ $field }}_other"
                :disabled="row.{{ $field }} !== '{{ $other }}'{{ ! empty($disabledWhen) ? ' || '.$disabledWhen : '' }}" @input="clear(row, '{{ $field }}_other')"
                :class="err(row, '{{ $field }}_other') && 'is-err'" :aria-invalid="err(row, '{{ $field }}_other') ? 'true' : null"
                :aria-describedby="err(row, '{{ $field }}_other') ? '{{ $id }}oe-' + row.uid : null">
        <span class="err" :id="'{{ $id }}oe-' + row.uid" x-show="err(row, '{{ $field }}_other')" x-text="err(row, '{{ $field }}_other')"></span>
    </div>
</div>
