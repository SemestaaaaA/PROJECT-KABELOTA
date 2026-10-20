<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PaymentInfoSettings;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\JobCreditPurchases\JobCreditPurchaseResource;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\ProfileListingPurchases\ProfileListingPurchaseResource;
use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Resources\Tenders\TenderResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Models\Certification;
use App\Models\Company;
use App\Models\ContactMessage;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\Testimonial;
use App\Support\Package;
use App\Support\PaymentInfo;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the admin has to act on today: queues with something waiting, longest-waiting first. */
class ActionQueue extends Widget
{
    protected static ?int $sort = 1;

    protected string $view = 'filament.widgets.action-queue';

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    // Rendered with the page: these are the first things the admin needs to see.
    protected static bool $isLazy = false;

    /**
     * Every queue the package has: label, count, oldest item and link. Queues the admin cannot open are left out.
     *
     * @return Collection<int, array{label: string, count: int, oldest: ?Carbon, url: string, age: ?string}>
     */
    public function queues(): Collection
    {
        $status = fn (string $resource, string $value) => $resource::getUrl('index', ['filters' => ['status' => ['value' => $value]]]);

        $defs = [
            ['Verifikasi perusahaan', Company::where('status', 'menunggu'), $status(CompanyResource::class, 'menunggu')],
            ['Bukti transfer lowongan', JobPosting::where('status', 'menunggu_verifikasi'), $status(JobPostingResource::class, 'menunggu_verifikasi')],
            JobCreditPurchaseResource::canAccess()
                ? ['Bukti transfer bundel kredit', JobCreditPurchase::where('status', 'menunggu'), $status(JobCreditPurchaseResource::class, 'menunggu')] : null,
            ProfileListingPurchaseResource::canAccess()
                ? ['Bukti transfer tayang profil', ProfileListingPurchase::where('status', 'menunggu'), $status(ProfileListingPurchaseResource::class, 'menunggu')] : null,
            TenderResource::canAccess()
                ? ['Tender menunggu verifikasi', Tender::where('status', 'menunggu'), $status(TenderResource::class, 'menunggu')] : null,
            // Counted on the SKK rows (one per talent), so the age is when the SKK was filled in.
            Package::has('skk_verification')
                ? ['SKK perlu dicek', Certification::whereIn('talent_id', Talent::skkQueue()->select('id')), TalentResource::getUrl('index', ['tab' => 'skk'])] : null,
            TestimonialResource::canAccess()
                ? ['Testimoni menunggu', Testimonial::where('status', 'menunggu'), $status(TestimonialResource::class, 'menunggu')] : null,
            ['Pesan kontak 7 hari', ContactMessage::where('created_at', '>=', now()->subWeek()), ContactMessageResource::getUrl('index')],
        ];

        return collect($defs)->filter()->map(function (array $d) {
            [$label, $query, $url] = $d;
            $count = (clone $query)->count();
            $oldest = $count ? Carbon::parse((clone $query)->oldest()->value('created_at')) : null;

            return ['label' => $label, 'count' => $count, 'oldest' => $oldest, 'url' => $url, 'age' => $oldest?->diffForHumans()];
        })->values();
    }

    protected function getViewData(): array
    {
        $all = $this->queues();

        return [
            // Longest waiting first, so the top row is always the one to open.
            'waiting' => $all->where('count', '>', 0)->sortBy(fn (array $q) => $q['oldest']->getTimestamp())->values(),
            'empty' => $all->where('count', 0)->pluck('label'),
            // A set-up task rather than a queue: only until the payers have a real account to pay to.
            'paymentSetupUrl' => PaymentInfo::needsSetup() ? PaymentInfoSettings::getUrl() : null,
        ];
    }
}
