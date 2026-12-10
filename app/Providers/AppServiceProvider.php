<?php

namespace App\Providers;

use App\Models\Tender;
use App\Notifications\JobFailedAlert;
use App\Observers\TenderObserver;
use App\Support\AdminAlerts;
use App\Support\Package;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Behind Railway/Cloudflare the app sees plain HTTP; generate https:// links when APP_URL is https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        // Every generated link (pages, emails, signed URLs) is built on APP_URL, never on the Host or X-Forwarded-Host
        // of the request: a forged header must not put another site's address into a password reset link (K-13).
        if (filled(config('app.url'))) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
        }

        // Admin lists refresh themselves: new registrations, payments and messages appear without reloading the page.
        Table::configureUsing(fn (Table $table) => $table->poll('30s'));

        // @feature('cms') ... @else ... @endfeature: markup only for features in this client's package.
        Blade::if('feature', fn (string $feature): bool => Package::has($feature));

        // Admin bell when a tender enters the verification queue (Tender Proyek, war_tender).
        Tender::observe(TenderObserver::class);

        // Catch N+1 queries while developing.
        Model::preventLazyLoading(app()->environment('local'));

        // Brevo over HTTPS: Railway blocks outbound SMTP below the Pro plan.
        Mail::extend('brevo', fn () => (new BrevoTransportFactory)->create(
            new Dsn('brevo+api', 'default', config('services.brevo.key'))
        ));

        // Email the ops address when a job fails, at most once per job type per hour.
        Queue::failing(function (JobFailed $event) {
            $job = class_basename($event->job->resolveName());

            if (! app()->runningUnitTests() && Cache::add('job-failed-alert:'.$job, true, now()->addHour())) {
                rescue(fn () => Notification::route('mail', config('kabelota.ops_email'))
                    ->notifyNow(new JobFailedAlert($job, Str::limit($event->exception->getMessage(), 300))));
                rescue(fn () => AdminAlerts::send('job_failed', 'Job gagal: '.$job, Str::limit($event->exception->getMessage(), 160), url('/admin')));
            }
        });
    }
}
