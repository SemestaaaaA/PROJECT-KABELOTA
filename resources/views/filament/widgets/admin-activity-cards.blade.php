<x-filament-widgets::widget>
    <x-filament::section heading="Aktivitas admin" description="Satu kartu per akun admin: siapa terakhir aktif dan apa yang baru dikerjakan.">
        <div class="kb-admins">
            @foreach ($cards as $c)
                <article class="kb-admin" wire:key="admin-{{ $c['id'] }}" aria-labelledby="admin-{{ $c['id'] }}-name">
                    <header>
                        <h3 id="admin-{{ $c['id'] }}-name">{{ $c['label'] }}@if ($c['is_you']) <span class="kb-you">Anda</span>@endif</h3>
                        <p class="kb-row-sub">{{ $c['email'] }}</p>
                        <p class="kb-row-sub">{{ $c['last_seen'] ? 'Terakhir aktif '.$c['last_seen']->diffForHumans() : 'Belum pernah aktif' }}</p>
                    </header>
                    <dl class="kb-admin-counts">
                        <div><dt>Hari ini</dt><dd class="kb-num">{{ $c['today'] }}</dd></div>
                        <div><dt>7 hari</dt><dd class="kb-num">{{ $c['week'] }}</dd></div>
                    </dl>
                    @if ($c['recent']->isEmpty())
                        <p class="kb-quiet">Belum ada tindakan tercatat. Setiap persetujuan atau penolakan akan muncul di sini.</p>
                    @else
                        <ul class="kb-admin-log">
                            @foreach ($c['recent'] as $a)
                                <li>
                                    <span class="kb-row-title">{{ \App\Models\AdminActivity::ACTIONS[$a->action] ?? $a->action }}</span>
                                    <span class="kb-row-sub">{{ \Illuminate\Support\Str::limit($a->description, 70) }}</span>
                                    <span class="kb-row-sub kb-mono">{{ $a->created_at->diffForHumans() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <x-filament::link :href="$c['url']" size="sm" icon="heroicon-m-arrow-right" icon-position="after">Lihat semua</x-filament::link>
                </article>
            @endforeach

            @if ($missingHmts)
                <article class="kb-admin is-placeholder" aria-labelledby="admin-hmts-name">
                    <header>
                        <h3 id="admin-hmts-name">Admin HMTS belum terdaftar</h3>
                        <p class="kb-row-sub">Kartunya muncul otomatis setelah akunnya menjadi admin.</p>
                    </header>
                    <p class="kb-quiet">Minta orang HMTS mendaftar dulu, lalu jalankan:</p>
                    <code class="kb-code">php artisan kabelota:make-admin email</code>
                    <p class="kb-quiet">Isi KABELOTA_ADMIN_HMTS_EMAIL di .env agar kartu memakai nama HMTS.</p>
                </article>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
