@props(['active' => 'lowongan'])
{{-- Quick create buttons in the /lowongan and /tender header. The page's own kind is the primary button, the other one a
     secondary link. Companies go straight to the existing create routes (an unverified one is sent to its profile by the
     form, so the reason is shown here); guests get the login popup; talents and admins see nothing (they cannot create).
     The tender buttons exist only inside war_tender. Nothing here reads data: it is safe in the guest HTML. --}}
@php
    $me = auth()->user();
    $tenderOn = \App\Support\Package::has('war_tender');
    $isTender = $active === 'tender' && $tenderOn;
    $items = [
        'lowongan' => ['label' => 'Buat lowongan', 'href' => $me?->isCompany() ? route('jobs.posting.create') : null, 'reason' => 'Masuk sebagai perusahaan untuk membuat lowongan.', 'icon' => 'ph-briefcase'],
    ];
    if ($tenderOn) {
        $items['tender'] = ['label' => 'Buat Tender Proyek', 'href' => $me?->isCompany() ? route('company.tenders.create') : null, 'reason' => 'Masuk sebagai perusahaan untuk membuat Tender Proyek.', 'icon' => 'ph-stack'];
    }
    $primary = $isTender ? 'tender' : 'lowongan';
    $order = array_unique([$primary, ...array_keys($items)]);
    $show = ! $me || $me->isCompany();
    $unverified = $me?->isCompany() && ! $me->isVerifiedCompany();
@endphp
@if ($show)
<div class="board-create" role="group" aria-label="Buat baru">
    @foreach ($order as $key)
        @php($it = $items[$key])
        @php($cls = $key === $primary ? 'btn btn-accent' : 'btn btn-line')
        @if ($it['href'])
            <a class="{{ $cls }} board-create-btn" href="{{ $it['href'] }}" data-create="{{ $key }}"><i class="ph ph-plus" aria-hidden="true"></i> {{ $it['label'] }}</a>
        @else
            <button type="button" class="{{ $cls }} board-create-btn" data-create="{{ $key }}" @click="$store.auth.show({ tab: 'masuk', role: 'perusahaan', reason: @js($it['reason']) })"><i class="ph ph-plus" aria-hidden="true"></i> {{ $it['label'] }}</button>
        @endif
    @endforeach
    @guest
        <p class="demo-note board-create-hint">Masuk sebagai perusahaan untuk membuat {{ $isTender ? 'Tender Proyek' : 'lowongan' }}.</p>
    @elseif ($unverified)
        <p class="demo-note board-create-hint">Perusahaan Anda perlu diverifikasi admin dulu. Lengkapi profil perusahaan agar bisa memasang.</p>
    @endguest
</div>
@endif
