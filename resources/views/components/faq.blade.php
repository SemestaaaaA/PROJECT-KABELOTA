@props(['items' => config('kabelota.faq')])
<div class="faq-list">
    @foreach ($items as $item)
        {{-- 'without' => [feature, answer]: the answer for a package without that feature. --}}
        @php($a = isset($item['without']) && ! \App\Support\Package::has($item['without'][0]) ? $item['without'][1] : $item[1])
        <details><summary>{{ $item[0] }}</summary><p>{{ $a }}</p></details>
    @endforeach
</div>
