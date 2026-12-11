<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * In-web notifications: the bell in the site header and the toasts (site and admin panel). The page polls feed()
 * every ~30 s while it is visible; there is no websocket on shared hosting.
 */
class NotificationController extends Controller
{
    /** Notifications newer than ?setelah (ISO time), the unread count, and the server time for the next poll. */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();
        $since = rescue(fn () => Carbon::parse((string) $request->query('setelah')), now(), false);

        $items = $user->unreadNotifications()->where('created_at', '>', $since)->latest()->limit(5)->get()
            ->map(fn (DatabaseNotification $n) => self::present($n))->filter()->values();

        return response()->json([
            'now' => now()->toIso8601String(),
            'unread' => $user->unreadNotifications()->count(),
            'items' => $items,
        ]);
    }

    /** Opens one notification: marks it read, then goes to its link (or back). */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        $url = self::present($notification)['url'] ?? null;

        // Only links inside this site; a stored URL is never followed to another host.
        return $url && str_starts_with($url, url('/')) ? redirect($url) : back();
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back();
    }

    /**
     * Kabelota mails (format kabelota) and Filament bell entries (format filament) as one shape.
     *
     * @return array{id: string, title: string, body: string, url: ?string, open: string, at: string}|null
     */
    public static function present(DatabaseNotification $n): ?array
    {
        $d = $n->data;
        $url = match ($d['format'] ?? null) {
            'kabelota' => $d['url'] ?? null,
            'filament' => collect($d['actions'] ?? [])->first()['url'] ?? null,
            default => null,
        };
        if (! isset($d['title'])) {
            return null;
        }

        return [
            'id' => $n->id,
            // Plain text: the browser puts it in with textContent (site) or escapes it again (admin toast).
            'title' => html_entity_decode(strip_tags((string) $d['title']), ENT_QUOTES | ENT_HTML5),
            'body' => html_entity_decode(strip_tags((string) ($d['body'] ?? '')), ENT_QUOTES | ENT_HTML5),
            'url' => $url,
            'open' => route('notifications.open', $n->id),
            'at' => $n->created_at->diffForHumans(),
        ];
    }
}
