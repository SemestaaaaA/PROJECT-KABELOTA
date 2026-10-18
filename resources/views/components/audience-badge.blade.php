@props(['job'])
{{-- Who may apply to the posting (job_postings.audience). --}}
<span {{ $attributes->class(['badge b-plain']) }} data-audience="{{ $job->audience }}"><i class="ph {{ $job->audienceIcon() }}" aria-hidden="true"></i> {{ $job->audienceLabel() }}</span>
