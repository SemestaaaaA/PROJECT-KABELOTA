<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminFileController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\CmsController;
use App\Http\Controllers\CompanyCreditController;
use App\Http\Controllers\CompanyDashboardController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\CompanyTeamController;
use App\Http\Controllers\CompareTalentsController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobPostingController;
use App\Http\Controllers\JobPostingFlowController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileListingController;
use App\Http\Controllers\QuickLoginController;
use App\Http\Controllers\RecruitmentOfferController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ShortlistController;
use App\Http\Controllers\SkkBarcodeController;
use App\Http\Controllers\SkkCatalogController;
use App\Http\Controllers\TalentController;
use App\Http\Controllers\TalentDashboardController;
use App\Http\Controllers\TalentInboxController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\TenderBoardController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\TenderInfoController;
use App\Http\Controllers\TestimonialController;
use Illuminate\Support\Facades\Route;

// Public. Talent, job and tender details are for signed-in users: guests get the list page with the login popup (members).
Route::get('/', HomeController::class)->name('home');
Route::get('/data/skk-jabatan.json', SkkCatalogController::class)->middleware('throttle:60,1')->name('skk.catalog');
// Papan Info Tender: public information from SIRUP LKPP (Sulawesi Tengah), no applying or paying.
Route::get('/info-tender', [TenderInfoController::class, 'index'])->name('info-tender.index');
Route::view('/tentang', 'about')->name('about');
// Testimoni: public, guests included. Writing one needs a talent or company account (checked in the controller).
Route::get('/testimoni', [TestimonialController::class, 'index'])->middleware('feature:testimonials')->name('testimonials');
Route::middleware(['auth', 'verified', 'feature:testimonials'])->group(function () {
    Route::get('/testimoni/tulis', [TestimonialController::class, 'write'])->name('testimonials.write');
    Route::post('/testimoni/tulis', [TestimonialController::class, 'store'])->middleware('throttle:6,1,testimonial')->name('testimonials.store');
});
Route::view('/untuk-perusahaan', 'companies')->name('companies');
Route::view('/untuk-talenta', 'for-talents')->name('for-talents');
Route::get('/kontak', [ContactController::class, 'show'])->name('contact');
Route::post('/kontak', [ContactController::class, 'store'])->middleware(['auth', 'throttle:5,1'])->name('contact.store');
Route::get('/talenta', [TalentController::class, 'index'])->name('talents.index');
// Talent account pages live under /talenta too: those words are never a profile slug (slugs end in -xxxx).
Route::get('/talenta/{talent}', [TalentController::class, 'show'])->where('talent', '(?!(?:dasbor|perusahaan|tayang)$)[^/]+')->middleware('members:talents.index,Masuk untuk melihat profil lengkap talenta.')->name('talents.show');
Route::get('/lowongan', [JobPostingController::class, 'index'])->name('jobs.index');
Route::get('/lowongan/{job}', [JobPostingController::class, 'show'])->whereNumber('job')->middleware('members:jobs.index,Masuk untuk melihat detail lowongan.')->name('jobs.show');
// Tender Proyek (war_tender) for talents and guests: 404 outside the package.
Route::middleware('feature:war_tender')->group(function () {
    Route::get('/tender', [TenderBoardController::class, 'index'])->name('tenders.index');
    Route::get('/tender/{tender}', [TenderBoardController::class, 'show'])->whereNumber('tender')->middleware('members:tenders.index,Masuk untuk melihat detail tender.')->name('tenders.show');
});
Route::get('/mitra/{company}', [JobPostingController::class, 'company'])->name('companies.show');
Route::view('/kebijakan-privasi', 'legal.privacy')->name('privacy');
Route::view('/syarat-penggunaan', 'legal.terms')->name('terms');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

// Mode CMS: admins edit marketing copy on the public pages. Others get 403 (no login redirect); 404 outside the package.
Route::middleware(['feature:cms', 'admin'])->prefix('cms')->name('cms.')->group(function () {
    Route::post('/mode', [CmsController::class, 'mode'])->name('mode');
    Route::put('/{key}', [CmsController::class, 'update'])->middleware('throttle:30,1')->name('update');
    Route::get('/{key}/riwayat', [CmsController::class, 'history'])->name('history');
    Route::post('/{key}/pulihkan', [CmsController::class, 'restore'])->middleware('throttle:30,1')->name('restore');
});

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->name('login.store');
    Route::post('/masuk-cepat', [QuickLoginController::class, 'store'])->middleware('throttle:20,1')->name('quick.login');
    // A shared or typed /daftar link opens the sign-up tab instead of a bare 405 page.
    Route::get('/daftar', fn () => redirect()->route('home')->with('open_auth', 'daftar'))->name('register.show');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register');
    Route::get('/lupa-sandi', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/lupa-sandi', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-sandi/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-sandi', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});
// Works signed in or not: the email is often opened on another device than the one used to sign up.
Route::get('/email/verifikasi/{id}/{hash}', [VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->whereNumber('id')->name('verification.verify');
Route::middleware('auth')->group(function () {
    Route::post('/keluar', [AuthController::class, 'logout'])->name('logout');
    Route::get('/notifikasi/baru', [NotificationController::class, 'feed'])->middleware('throttle:20,1')->name('notifications.feed');
    Route::get('/notifikasi/{id}', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('/email/verifikasi', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verifikasi/status', [VerificationController::class, 'status'])->middleware('throttle:30,1')->name('verification.status');
    Route::post('/email/verifikasi/kirim-ulang', [VerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
    Route::get('/akun', [AccountController::class, 'show'])->name('account');
    Route::post('/akun/sandi', [AccountController::class, 'password'])->middleware('throttle:6,1')->name('account.password');
    Route::post('/akun/email', [AccountController::class, 'email'])->middleware('throttle:6,1')->name('account.email');
    Route::get('/akun/data', [AccountController::class, 'export'])->middleware('throttle:6,1')->name('account.export');
    Route::post('/akun/visibilitas', [AccountController::class, 'visibility'])->middleware('role:talenta')->name('account.visibility');
    Route::delete('/akun', [AccountController::class, 'destroy'])->middleware('throttle:6,1')->name('account.destroy');
    Route::get('/talenta/{talent}/dokumen/{type}', [TalentController::class, 'document'])->name('talents.document');
    Route::get('/admin-file/{type}/{id}', AdminFileController::class)->whereNumber('id')->name('admin.file');
    // Ungated like other invoices; anyone but the owning talent gets 404 (companies included).
    Route::get('/talenta/tayang/{purchase}/invoice', [InvoiceController::class, 'listing'])->whereNumber('purchase')->middleware('throttle:30,1')->name('talent.listing.invoice');
    // SKK barcode image: admin, the owner, and companies in the two cases of SkkBarcode::canView. 404 otherwise.
    Route::get('/skk-barcode/{certification}', SkkBarcodeController::class)->whereNumber('certification')->middleware('throttle:60,1,skk-barcode')->name('skk.barcode');
});

// Talenta
Route::middleware(['auth', 'verified', 'role:talenta'])->group(function () {
    Route::get('/talenta/dasbor', [TalentDashboardController::class, 'dashboard'])->name('talent.dashboard');
    Route::get('/talenta/perusahaan', [TalentDashboardController::class, 'companies'])->name('talent.companies');
    // Tayang profil berbayar (paid_listing): 404 outside the package and while the admin switch is off.
    Route::middleware('feature:paid_listing')->group(function () {
        Route::get('/talenta/tayang', [ProfileListingController::class, 'show'])->name('talent.listing');
        Route::post('/talenta/tayang/beli', [ProfileListingController::class, 'buy'])->middleware('throttle:10,1,listing-buy')->name('talent.listing.buy');
        Route::post('/talenta/tayang/aktifkan', [ProfileListingController::class, 'activate'])->middleware('throttle:10,1,listing')->name('talent.listing.activate');
    });
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profil', [ProfileController::class, 'store'])->middleware('throttle:20,1')->name('profile.store');
    Route::post('/profil/status', [ProfileController::class, 'updateStatus'])->middleware('throttle:20,1')->name('profile.status');
    Route::post('/profil/ketersediaan', [ProfileController::class, 'updateAvailability'])->middleware('throttle:30,1,availability')->name('profile.availability');
    Route::get('/profil/pdf', [ProfileController::class, 'pdf'])->middleware('throttle:10,1,profile-pdf')->name('profile.pdf');
    Route::get('/tawaran', [TalentInboxController::class, 'offers'])->name('talent.offers');
    Route::post('/tawaran/{offer}/jawab', [TalentInboxController::class, 'respond'])->middleware('throttle:20,1')->name('talent.offers.respond');
    Route::post('/tawaran-kerja/{type}/{id}/ambil', [TalentInboxController::class, 'acceptJob'])->whereIn('type', ['rekrut', 'lamaran'])->whereNumber('id')->middleware('throttle:20,1')->name('talent.job-offer.accept');
    Route::post('/tawaran-kerja/{type}/{id}/tolak', [TalentInboxController::class, 'declineJob'])->whereIn('type', ['rekrut', 'lamaran'])->whereNumber('id')->middleware('throttle:20,1')->name('talent.job-offer.decline');
    Route::get('/lamaran', [TalentInboxController::class, 'applications'])->name('talent.applications');
    Route::post('/lowongan/{job}/lamar', [TalentInboxController::class, 'apply'])->middleware('throttle:20,1')->name('jobs.apply');
});

// Tambahkan ke pengalaman (hire_to_experience, standard): outside the package the route is a 404 for everyone,
// guests included. No 'auth' here on purpose: Laravel sorts 'auth' ahead of any custom middleware, which would
// send guests to the login page first. role:talenta does the same job (guests go to login, other roles home).
// Apply to one tender position. Same reason as below for leaving out 'auth': guests get the 404 first.
Route::post('/tender/{tender}/posisi/{position}/lamar', [TalentInboxController::class, 'applyTender'])
    ->whereNumber(['tender', 'position'])
    ->middleware(['feature:war_tender', 'role:talenta', 'verified', 'throttle:20,1,tender-apply'])->name('tenders.apply');

Route::post('/talenta/perusahaan/{type}/{id}/pengalaman', [TalentDashboardController::class, 'addExperience'])
    ->whereIn('type', ['rekrut', 'lamaran'])->whereNumber('id')
    ->middleware(['feature:hire_to_experience', 'role:talenta', 'verified', 'throttle:20,1'])->name('talent.companies.experience');

// Perusahaan
Route::middleware(['auth', 'verified', 'role:perusahaan', 'company'])->group(function () {
    Route::get('/perusahaan', [CompanyDashboardController::class, 'dashboard'])->name('company.dashboard');
    Route::get('/perusahaan/profil', [CompanyProfileController::class, 'edit'])->middleware('company:owner')->name('company.profile');
    Route::post('/perusahaan/profil', [CompanyProfileController::class, 'update'])->middleware(['company:owner', 'throttle:10,1'])->name('company.profile.update');
    Route::post('/talenta/{talent}/tawaran', [RecruitmentOfferController::class, 'store'])->middleware('throttle:10,1')->name('offers.store');
    Route::get('/lowongan/pasang', [JobPostingFlowController::class, 'create'])->name('jobs.posting.create');
    Route::post('/lowongan/pasang', [JobPostingFlowController::class, 'store'])->middleware('throttle:10,1')->name('jobs.posting.store');
    Route::get('/lowongan/pasang/{job}', [JobPostingFlowController::class, 'status'])->name('jobs.posting.status');
    Route::get('/lowongan/pasang/{job}/perbaiki', [JobPostingFlowController::class, 'revise'])->name('jobs.posting.revise');
    Route::post('/lowongan/pasang/{job}/perbaiki', [JobPostingFlowController::class, 'resubmit'])->middleware('throttle:10,1')->name('jobs.posting.resubmit');
    Route::get('/lowongan/pasang/{job}/invoice', [InvoiceController::class, 'job'])->middleware('throttle:30,1')->name('jobs.posting.invoice');
    // Ungated like other invoices: a company keeps access to the invoices of bundles it bought.
    Route::get('/perusahaan/kredit/{purchase}/invoice', [InvoiceController::class, 'purchase'])->middleware('throttle:30,1')->name('company.credits.invoice');
    Route::get('/perusahaan/tawaran', [CompanyDashboardController::class, 'offers'])->name('company.offers');
    Route::get('/perusahaan/talenta-direkrut', [CompanyDashboardController::class, 'hired'])->name('company.hired');
    Route::get('/perusahaan/lowongan', [CompanyDashboardController::class, 'jobs'])->name('company.jobs');
    Route::post('/perusahaan/lowongan/{job}/tutup', [CompanyDashboardController::class, 'closeJob'])->name('company.jobs.close');
    Route::get('/perusahaan/lowongan/{job}/pelamar', [CompanyDashboardController::class, 'applicants'])->whereNumber('job')->name('company.applicants');
    Route::post('/perusahaan/lamaran/{application}/status', [CompanyDashboardController::class, 'updateApplication'])->middleware('throttle:60,1')->name('company.applications.update');
    // Bundel lowongan prabayar (job_bundle, pro): 404 outside the package.
    Route::get('/perusahaan/kredit', [CompanyCreditController::class, 'show'])->middleware(['feature:job_bundle', 'company:owner'])->name('company.credits');
    Route::post('/perusahaan/kredit', [CompanyCreditController::class, 'store'])->middleware(['feature:job_bundle', 'company:owner', 'throttle:10,1'])->name('company.credits.store');
    Route::post('/perusahaan/{type}/{id}/tawarkan-kerja', [CompanyDashboardController::class, 'offerJob'])->whereIn('type', ['rekrut', 'lamaran'])->whereNumber('id')->middleware('throttle:30,1')->name('company.job-offer.store');
});

// War Tender (war_tender): Tender Saya for companies. Outside the package every route is a 404, guests included;
// no 'auth' for the same reason as the experience route above (role:perusahaan sends guests to the login page).
// Throttles carry their own prefix: without one Laravel counts every throttled route of a user in one bucket.
Route::middleware(['feature:war_tender', 'role:perusahaan', 'verified', 'company'])->prefix('perusahaan/tender')->name('company.tenders.')->whereNumber('tender')->group(function () {
    Route::get('/', [TenderController::class, 'index'])->name('index');
    Route::get('/buat', [TenderController::class, 'create'])->name('create');
    Route::post('/', [TenderController::class, 'store'])->middleware('throttle:20,1,tender')->name('store');
    Route::get('/{tender}', [TenderController::class, 'show'])->name('show');
    Route::get('/{tender}/ubah', [TenderController::class, 'edit'])->name('edit');
    Route::put('/{tender}', [TenderController::class, 'update'])->middleware('throttle:20,1,tender')->name('update');
    Route::post('/{tender}/kirim', [TenderController::class, 'submit'])->middleware('throttle:6,1,tender-submit')->name('submit');
    Route::post('/{tender}/batalkan', [TenderController::class, 'cancel'])->middleware('throttle:10,1,tender')->name('cancel');
    Route::post('/{tender}/tutup', [TenderController::class, 'close'])->middleware('throttle:10,1,tender')->name('close');
    Route::get('/{tender}/posisi/{position}/pelamar', [CompanyDashboardController::class, 'tenderApplicants'])->whereNumber('position')->name('applicants');
    Route::get('/{tender}/dokumen', [TenderController::class, 'document'])->middleware('throttle:30,1,tender-file')->name('document');
    Route::get('/{tender}/laporan', [TenderController::class, 'report'])->middleware('throttle:30,1,tender-file')->name('report');
    Route::get('/{tender}/invoice', [InvoiceController::class, 'tender'])->middleware('throttle:30,1,tender-file')->name('invoice');
});

// Add-on perusahaan (dijual per klien, lihat KABELOTA_ADDONS). Outside the package/add-on list every route is a 404,
// guests included (no 'auth' for the same reason as the tender group above). 'company' resolves the owner or member.
Route::middleware(['feature:shortlist', 'role:perusahaan', 'verified', 'company'])->group(function () {
    Route::get('/perusahaan/shortlist', [ShortlistController::class, 'index'])->name('company.shortlist');
    Route::post('/talenta/{talent}/shortlist', [ShortlistController::class, 'store'])->middleware('throttle:60,1,shortlist')->name('shortlist.store');
    Route::delete('/talenta/{talent}/shortlist', [ShortlistController::class, 'destroy'])->middleware('throttle:60,1,shortlist')->name('shortlist.destroy');
    Route::patch('/perusahaan/shortlist/{shortlist}', [ShortlistController::class, 'note'])->whereNumber('shortlist')->middleware('throttle:60,1,shortlist')->name('company.shortlist.note');
});
Route::get('/perusahaan/bandingkan', CompareTalentsController::class)->middleware(['feature:compare_talents', 'role:perusahaan', 'verified', 'company'])->name('company.compare');
Route::middleware(['feature:saved_searches', 'role:perusahaan', 'verified', 'company'])->prefix('perusahaan/pencarian-tersimpan')->name('company.searches.')->whereNumber('search')->group(function () {
    Route::get('/', [SavedSearchController::class, 'index'])->name('index');
    Route::post('/', [SavedSearchController::class, 'store'])->middleware('throttle:20,1,saved-search')->name('store');
    Route::get('/{search}/jalankan', [SavedSearchController::class, 'run'])->name('run');
    Route::patch('/{search}', [SavedSearchController::class, 'update'])->middleware('throttle:30,1,saved-search')->name('update');
    Route::delete('/{search}', [SavedSearchController::class, 'destroy'])->middleware('throttle:30,1,saved-search')->name('destroy');
});
Route::middleware(['feature:company_members', 'role:perusahaan', 'verified', 'company:owner'])->prefix('perusahaan/tim')->name('company.team.')->group(function () {
    Route::get('/', [CompanyTeamController::class, 'index'])->name('index');
    Route::post('/', [CompanyTeamController::class, 'invite'])->middleware('throttle:10,1,team')->name('invite');
    Route::delete('/{member}', [CompanyTeamController::class, 'destroy'])->whereNumber('member')->middleware('throttle:30,1,team')->name('destroy');
});
// Invitation link from the email: signed (7 days) plus a one-time token; works with or without an account.
Route::middleware(['feature:company_members', 'signed', 'throttle:20,1,team-invite'])->group(function () {
    Route::get('/undangan-tim/{member}/{token}', [TeamInvitationController::class, 'show'])->whereNumber('member')->name('team.invitation');
    Route::post('/undangan-tim/{member}/{token}', [TeamInvitationController::class, 'accept'])->whereNumber('member')->name('team.invitation.accept');
});
