<?php

use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\AppBookingController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BookingManagementController;
use App\Http\Controllers\BusinessPublicationController;
use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FrontDeskController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfessionalController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\WaitlistController;
use App\Http\Middleware\EnsureBusiness;
use App\Http\Middleware\EnsureBusinessIsPublished;
use App\Http\Middleware\EnsureLocalAuth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware('guest')->group(function () {
    // The login page stays reachable in every auth mode (it hosts «Continuar
    // con Nexo ID»); the local credential surfaces follow NEXO_AUTH_MODE
    // (nexo-sso-client EnsureLocalAuth): sso closes them all (404), transition
    // sends a GET /register to Nexo ID's sign-up and keeps the password ones for
    // accounts not linked yet. Standalone (SSO off) they are all open.
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware([EnsureLocalAuth::class, 'throttle:20,1']);

    Route::middleware(EnsureLocalAuth::class.':register')->group(function () {
        Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
        Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');
    });

    Route::middleware(EnsureLocalAuth::class.':password')->group(function () {
        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:5,1')->name('password.email');

        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
        Route::post('reset-password', [NewPasswordController::class, 'store'])
            ->middleware('throttle:5,1')->name('password.store');
    });
});

// Email verification. Not middleware on the dashboard on purpose (see the
// controller): what it buys is the way back into an account whose address had a
// typo, which until 2026-08-02 was simply lost.
Route::middleware('auth')->group(function () {
    Route::get('verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('verify-email/send', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});

Route::get('explorar', [DirectoryController::class, 'index'])->name('directory');
Route::get('explorar/rubro/{category}', [DirectoryController::class, 'index'])->name('directory.category');

Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');

// The help center answers at /help like the other five tools. The path used to
// be Spanish, which the routes-snippet allowed and nobody else took: same route
// name, different URL, so cross-tool links and the copied guardian both went to
// the one place that had moved (audit 2026-08-02, decision U1). The old path
// keeps working — it is in sitemaps, in inboxes and in people's history.
Route::get('help', HelpController::class)->name('help');
Route::redirect('ayuda', '/help', 301);

// Legal pages. Not optional here: besides the business account, this tool stores
// the name, email/phone and note of whoever books an appointment — third-party
// data the visitor never agreed to with us. Paths are Spanish (the ecosystem is
// Spanish-first); the route NAMES are what the footer, the sitemap and
// StaticPagesTest reference, so they stay stable across tools. Guests must be
// able to read them, so they live outside every auth group.
Route::get('privacidad', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('terminos', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('contacto', [FeedbackController::class, 'create'])->name('contact');
Route::post('contacto', [FeedbackController::class, 'store'])
    ->middleware('throttle:5,1')->name('contact.store');

Route::get('feeds/{token}.ics', [FeedController::class, 'professional'])
    ->middleware('throttle:60,1')->name('feeds.professional');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('t/{token}', [BookingManagementController::class, 'show'])->name('booking.manage');
    Route::get('t/{token}/reprogramar', [BookingManagementController::class, 'reschedule'])->name('booking.reschedule');
});
Route::post('t/{token}/resena', [ReviewController::class, 'store'])
    ->middleware('throttle:10,1')->name('booking.review');
Route::post('t/{token}/cancelar', [BookingManagementController::class, 'cancel'])
    ->middleware('throttle:10,1')->name('booking.cancel');
Route::post('t/{token}/reprogramar', [BookingManagementController::class, 'update'])
    ->middleware('throttle:10,1')->name('booking.reschedule.update');

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Onboarding: an authenticated owner without a business (e.g. after a Nexo ID
    // SSO sign-up, whose claims carry no category/city) creates it here. Kept
    // outside EnsureBusiness so there is no redirect loop.
    Route::get('app/crear-negocio', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('app/crear-negocio', [OnboardingController::class, 'store'])->name('onboarding.store');

    Route::prefix('app')->middleware(EnsureBusiness::class)->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('mostrador', FrontDeskController::class)->name('frontdesk');
        Route::get('checkin/{token}', [CheckInController::class, 'show'])->name('checkin');
        Route::post('checkin/{token}', [CheckInController::class, 'store'])->name('checkin.store');
        Route::get('estadisticas', StatsController::class)->name('stats');
        Route::get('resenas', [ReviewController::class, 'index'])->name('reviews.index');
        Route::patch('resenas/{review}', [ReviewController::class, 'toggle'])->name('reviews.toggle');
        Route::get('bookings/create', [AppBookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [AppBookingController::class, 'store'])->name('bookings.store');
        Route::patch('bookings/{booking}/status', [AppBookingController::class, 'updateStatus'])->name('bookings.status');
        Route::get('settings', [BusinessSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [BusinessSettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/publish', [BusinessPublicationController::class, 'publish'])->name('settings.publish');
        Route::post('settings/unpublish', [BusinessPublicationController::class, 'unpublish'])->name('settings.unpublish');
        Route::delete('settings', [BusinessPublicationController::class, 'destroy'])->name('settings.destroy');
        Route::get('settings/qr.svg', [BusinessPublicationController::class, 'qr'])->name('settings.qr');
        Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
        Route::get('clients/detail', [ClientController::class, 'show'])->name('clients.show');
        Route::get('clients/export.csv', [ClientController::class, 'exportClients'])->name('clients.export');
        Route::get('bookings/export.csv', [ClientController::class, 'exportBookings'])->name('bookings.export');
        Route::resource('services', ServiceController::class)->except(['show']);
        Route::resource('professionals', ProfessionalController::class)->except(['show', 'create']);
        Route::post('professionals/{professional}/absences', [AbsenceController::class, 'store'])
            ->name('professionals.absences.store');
        Route::delete('absences/{absence}', [AbsenceController::class, 'destroy'])->name('absences.destroy');
        Route::post('professionals/{professional}/feed-token', [FeedController::class, 'regenerate'])
            ->name('professionals.feed-token');
    });
});

// Nexo ID SSO client routes (no-op unless NEXO_SSO_ENABLED). Required before the
// slug catch-all so /auth/nexo/* can never be shadowed.
require __DIR__.'/nexo-sso.php';

// Public booking pages — the slug catch-all must stay at the very end. A draft
// business answers 404 here to everybody but its owner (EnsureBusinessIsPublished).
Route::scopeBindings()->middleware(EnsureBusinessIsPublished::class)->group(function () {
    Route::get('{business:slug}/reservar/{service}', [PublicBookingController::class, 'professional'])->name('public.professional');
    Route::get('{business:slug}/reservar/{service}/horarios', [PublicBookingController::class, 'times'])->name('public.times');
    Route::get('{business:slug}/reservar/{service}/datos', [PublicBookingController::class, 'form'])->name('public.form');
    Route::post('{business:slug}/reservar/{service}', [PublicBookingController::class, 'store'])
        ->middleware('throttle:15,1')->name('public.store');
    Route::post('{business:slug}/reservar/{service}/espera', [WaitlistController::class, 'store'])
        ->middleware('throttle:10,1')->name('public.waitlist');
    Route::get('{business:slug}', [PublicBookingController::class, 'business'])->name('public.business');
});

// The very last route (nexo-ui chrome v2): an unknown URL is a 404 rendered
// inside the `web` group, so it knows who is signed in and shows the account in
// the header. Excluded from the silent SSO attempt and the re-validation (a
// missing file fetched with the session cookie must not spend either). A POST
// to an unknown URL still answers the generic 405, on purpose.
Route::fallback(fn () => abort(404))->name('fallback');
