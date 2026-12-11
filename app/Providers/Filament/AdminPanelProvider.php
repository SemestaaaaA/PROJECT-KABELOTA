<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\InitialsAvatarProvider;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            // Shimmer on lazy widget placeholders so the dashboard reads as "loading", not empty.
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => <<<'HTML'
                <style>
                    .fi-loading-section { position: relative; overflow: hidden; }
                    .fi-loading-section::after {
                        content: ""; position: absolute; inset: 0; transform: translateX(-100%);
                        background: linear-gradient(90deg, transparent, rgba(245, 184, 0, .10), transparent);
                        animation: kb-shimmer 1.2s ease-in-out infinite;
                    }
                    @keyframes kb-shimmer { to { transform: translateX(100%); } }
                    @media (prefers-reduced-motion: reduce) { .fi-loading-section::after { animation: none; } }
                </style>
                HTML)
            // Messages button next to the bell on every admin page except the dashboard, which carries both in its header.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => auth()->user()?->isAdmin() && ! request()->routeIs('filament.admin.pages.dashboard')
                ? Blade::render('<div class="kb-topbar-quick">@livewire(\\App\\Filament\\Widgets\\InboxWidget::class)</div>')
                : '')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // New bell entries also pop up as a toast (Filament's own), polled like the bell; no websocket on shared hosting.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => auth()->check() ? self::notificationToastScript() : '')
            ->profile(EditProfile::class, isSimple: false)
            // The bell: AdminAlerts writes Filament database notifications; poll so new ones show up.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            // Authenticator-app 2FA; required for admins everywhere except local development and tests.
            ->multiFactorAuthentication(
                AppAuthentication::make()->recoverable()->brandName('Kabelota'),
                isRequired: fn () => ! app()->environment(['local', 'testing']),
            )
            // Sidebar: groups named by job, collapsible to an icon rail on desktop (state is remembered by Filament); a drawer on mobile.
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make('Pengguna'),
                NavigationGroup::make('Rekrutmen'),
                NavigationGroup::make('Pembayaran'),
                NavigationGroup::make('Konten dan pesan'),
                NavigationGroup::make('Pengaturan'),
            ])
            // Back to the public site: bottom of the sidebar (icon only with a tooltip when folded) and the user menu.
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => Blade::render(<<<'BLADE'
                <div class="kb-sidebar-site">
                    <a href="{{ url('/') }}" class="kb-site-link" x-data x-tooltip="{ content: 'Lihat situs', theme: $store.theme, placement: 'right', disabled: $store.sidebar.isOpen }">
                        <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="h-5 w-5" />
                        <span x-show="$store.sidebar.isOpen">Lihat situs</span>
                        <span class="sr-only" x-show="! $store.sidebar.isOpen">Lihat situs Kabelota</span>
                    </a>
                </div>
                BLADE))
            ->userMenuItems([
                'site' => Action::make('site')->label('Kembali ke Kabelota')->icon('heroicon-o-arrow-uturn-left')->url(fn (): string => url('/')),
            ])
            // The logo and title in the sidebar lead back to the admin dashboard.
            ->homeUrl(fn (): string => url('/admin'))
            ->brandName('Kabelota Admin')
            ->brandLogo(asset('images/brand/kabelota-hitam.webp'))
            ->darkModeBrandLogo(asset('images/brand/kabelota-putih.webp'))
            ->brandLogoHeight('1.8rem')
            ->favicon(asset('favicon-32.png'))
            ->colors([
                'primary' => Color::hex('#F5B800'),
                'gray' => Color::Zinc,
            ])
            // Barlow is self-hosted by Vite (laravel-vite-plugin fonts); CSP only allows same-origin fonts.
            ->font('Barlow', provider: LocalFontProvider::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => Blade::render('@fonts'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private static function notificationToastScript(): string
    {
        $feed = json_encode(route('notifications.feed'));
        $since = json_encode(now()->toIso8601String());

        return <<<HTML
            <script>
            (() => {
                let since = {$since}, busy = false;
                // Filament renders title/body as HTML: escape the plain text from the feed.
                const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
                const poll = async () => {
                    if (busy || document.hidden || !window.FilamentNotification) return;
                    busy = true;
                    try {
                        const res = await fetch({$feed} + '?setelah=' + encodeURIComponent(since), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (!res.ok) return;
                        const data = await res.json();
                        since = data.now;
                        data.items.slice().reverse().forEach((n) => {
                            const note = new FilamentNotification().title(esc(n.title)).icon('heroicon-o-bell-alert').iconColor('warning').duration(8000)
                                .actions([new FilamentNotificationAction('buka').label('Buka').url(n.open).button()]);
                            if (n.body) note.body(esc(n.body));
                            note.send();
                        });
                        if (data.items.length) window.Livewire?.dispatch('databaseNotificationsSent');
                    } catch (e) { /* try again next round */ } finally { busy = false; }
                };
                setInterval(poll, 30000);
                document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
            })();
            </script>
            HTML;
    }
}
