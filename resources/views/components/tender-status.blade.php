@props(['tender'])
{{-- Status of a Tender Proyek: icon plus text, never colour alone. --}}
<span {{ $attributes->class(['badge tender-status', $tender->statusBadge()]) }} data-status="{{ $tender->status }}"><i class="ph {{ $tender->statusIcon() }}" aria-hidden="true"></i> {{ $tender->statusLabel() }}</span>
