<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Base for all Kabelota emails: queued, Indonesian footer. Talents and companies also get the same notice in the
 * web (database channel): the bell and the toast read it. Admins already have Filament's own bell.
 * Subclasses implement message().
 */
abstract class KabelotaMail extends Notification implements ShouldQueue
{
    use Queueable;

    // Retry when the mail server is briefly unavailable (Gmail rate limits, network blips).
    public int $tries = 3;

    // A queued mail for a record that was deleted meanwhile is dropped instead of failing.
    public bool $deleteWhenMissingModels = true;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && ! $notifiable->isAdmin() ? ['mail', 'database'] : ['mail'];
    }

    /**
     * The in-web copy: subject, first line and the button link of the email.
     *
     * @return array{format: string, title: string, body: string, url: ?string}
     */
    public function toArray(object $notifiable): array
    {
        $mail = $this->message($notifiable);

        return [
            'format' => 'kabelota',
            'title' => (string) $mail->subject,
            // Mail lines are markdown (escaped user text, **bold**): show them as plain text.
            'body' => Str::limit(trim(str_replace(['**', '\\'], '', (string) ($mail->introLines[0] ?? ''))), 220),
            'url' => $mail->actionUrl,
        ];
    }

    /** User-written text inside a mail line: escape markdown so it cannot create links or formatting. */
    protected static function plain(?string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]~])/', '\\\\$1', (string) $text);
    }

    /**
     * Summary card shown under the intro lines (position, start date, deadline...). Values are escaped in the view,
     * so they are plain text, not markdown. Empty values are left out.
     *
     * @param  array<string, ?string>  $facts
     */
    protected static function facts(MailMessage $message, array $facts): MailMessage
    {
        $message->viewData['facts'] = array_filter($facts, fn ($value) => filled($value));

        return $message;
    }

    abstract protected function message(object $notifiable): MailMessage;

    public function toMail(object $notifiable): MailMessage
    {
        // An invitation goes to a bare email address (no account, so no name yet).
        $name = $notifiable->name ?? null;

        return $this->message($notifiable)
            ->greeting(filled($name) ? 'Halo, '.Str::before($name, ',').'.' : 'Halo.')
            ->salutation('Salam, Tim Kabelota');
    }
}
