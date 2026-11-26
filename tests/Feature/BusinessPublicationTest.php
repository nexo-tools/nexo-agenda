<?php

use App\Enums\BookingStatus;
use App\Mail\BookingCancelled;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Professional;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

// H-nexoagenda-04 (usability audit 2026-11-24): creating the business published
// a page on the spot, at an address nobody had been shown, with no way to take
// it back. A business now starts as a draft, and its owner publishes,
// unpublishes and deletes it from Settings. Businesses that existed before keep
// being public.

function draftOwner(): User
{
    return Business::factory()->draft()->create(['name' => 'Estudio Borrador', 'slug' => 'estudio-borrador'])->user;
}

it('creates a new business as a draft, from onboarding and from registration', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.store'), [
        'business_name' => 'Estudio Nuevo',
        'category' => 'spa',
        'city' => 'Córdoba',
    ])->assertRedirect(route('dashboard'))
        ->assertSessionHas('status', __('Your business is created. Its page is a draft: add your services and team, then publish it.'));

    expect($user->fresh()->business->isPublished())->toBeFalse();

    auth()->logout();
    config(['nexo-sso.enabled' => false]);

    $this->post('/register', [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'business_name' => 'Peluquería Ana',
        'category' => 'peluqueria',
        'city' => 'Rosario',
    ])->assertRedirect(route('dashboard'));

    expect(User::where('email', 'ana@example.com')->sole()->business->isPublished())->toBeFalse();
});

it('keeps every business that existed before the migration published', function () {
    // Roll the column back and forward on rows that predate it.
    $migration = require database_path('migrations/2026_11_26_000001_add_published_at_to_businesses_table.php');
    $migration->down();
    expect(Schema::hasColumn('businesses', 'published_at'))->toBeFalse();

    $user = User::factory()->create();
    DB::table('businesses')->insert([
        'user_id' => $user->id, 'name' => 'Ya Existía', 'slug' => 'ya-existia', 'category' => 'spa',
        'city' => 'Salta', 'timezone' => 'America/Argentina/Buenos_Aires', 'in_directory' => true,
        'created_at' => '2026-08-01 12:00:00', 'updated_at' => '2026-08-01 12:00:00',
    ]);

    $migration->up();

    $business = Business::where('slug', 'ya-existia')->sole();
    expect($business->isPublished())->toBeTrue()
        ->and($business->published_at->toDateTimeString())->toBe('2026-08-01 12:00:00');

    $this->get('/ya-existia')->assertOk()->assertSee('Ya Existía');
});

it('answers 404 for a draft page and its whole booking funnel, to guests and to other owners', function () {
    $business = Business::factory()->draft()->create(['slug' => 'en-borrador']);
    $service = Service::factory()->for($business)->create();
    $other = Business::factory()->create()->user;

    foreach ([null, $other] as $viewer) {
        if ($viewer) {
            $this->actingAs($viewer);
        }

        $this->get('/en-borrador')->assertNotFound();
        $this->get("/en-borrador/reservar/{$service->id}")->assertNotFound();
        $this->get("/en-borrador/reservar/{$service->id}/horarios")->assertNotFound();
        $this->post("/en-borrador/reservar/{$service->id}", [])->assertNotFound();
        $this->post("/en-borrador/reservar/{$service->id}/espera", [])->assertNotFound();
    }

    expect(Booking::count())->toBe(0)
        ->and(WaitlistEntry::count())->toBe(0);
});

it('lets the owner preview the draft, marked as such, noindexed and without counting a visit', function () {
    $owner = draftOwner();

    $html = (string) $this->actingAs($owner)->get('/estudio-borrador')->assertOk()->getContent();

    // One block inside the flash row, so the message, the button and the link stack.
    expect($html)->toMatch('/data-draft-preview>\s*<div>/')
        ->and($html)->toContain('data-draft-preview')
        ->and($html)->toContain(e(__('Preview: your page is a draft.')))
        ->and($html)->toContain('action="'.route('settings.publish').'"')
        ->and($html)->toContain('noindex')
        ->and(DB::table('page_visits')->count())->toBe(0);
});

it('keeps drafts out of the directory, its city filter and the sitemap', function () {
    Business::factory()->create(['name' => 'Publicado Visible', 'slug' => 'publicado-visible', 'city' => 'Mendoza', 'in_directory' => true]);
    Business::factory()->draft()->create(['name' => 'Borrador Oculto', 'slug' => 'borrador-oculto', 'city' => 'Ushuaia', 'in_directory' => true]);

    $this->get('/explorar')->assertOk()
        ->assertSee('Publicado Visible')
        ->assertDontSee('Borrador Oculto')
        ->assertDontSee('Ushuaia');

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('/publicado-visible')
        ->assertDontSee('/borrador-oculto');
});

it('shows the draft state on the schedule and in Settings, and publishes from there', function () {
    $owner = draftOwner();

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSee('data-page-publication="draft"', false)
        ->assertSee(__('Publish page'));

    $this->actingAs($owner)->get(route('settings.edit'))->assertOk()
        ->assertSee('data-page-publication="draft"', false)
        ->assertSee(__('Draft'));

    $this->actingAs($owner)->from(route('settings.edit'))->post(route('settings.publish'))
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHas('status', __('Your booking page is published. Share the link with your clients.'));

    expect($owner->business->fresh()->isPublished())->toBeTrue();

    auth()->logout();
    $this->get('/estudio-borrador')->assertOk()->assertDontSee('data-draft-preview', false);

    // Once published, the schedule no longer carries the draft callout.
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-page-publication="draft"', false);
});

it('unpublishes from Settings: the page goes 404, the appointments already booked stay', function () {
    $business = Business::factory()->create(['slug' => 'a-pausar']);
    $service = Service::factory()->for($business)->create();
    $professional = Professional::factory()->for($business)->create();
    $booking = Booking::factory()->for($business)->create([
        'service_id' => $service->id,
        'professional_id' => $professional->id,
        'starts_at' => now()->addDays(3),
        'ends_at' => now()->addDays(3)->addMinutes(30),
    ]);

    $this->actingAs($business->user)->get(route('settings.edit'))
        ->assertSee('data-page-publication="published"', false)
        ->assertSee(__('Unpublish page'));

    $this->actingAs($business->user)->from(route('settings.edit'))->post(route('settings.unpublish'))
        ->assertRedirect(route('settings.edit'));

    expect($business->fresh()->isPublished())->toBeFalse()
        ->and($booking->fresh()->status)->toBe(BookingStatus::Confirmed);

    auth()->logout();
    $this->get('/a-pausar')->assertNotFound();
});

it('lets the owner change the page address only while it is a draft', function () {
    $owner = draftOwner();
    $business = $owner->business;

    $put = fn (array $data) => $this->actingAs($owner)->put(route('settings.update'), [
        'name' => $business->name, 'category' => $business->category, 'city' => $business->city, ...$data,
    ]);

    Business::factory()->create(['slug' => 'ocupada']);

    $put(['slug' => 'Con Espacios'])->assertSessionHasErrors('slug');
    $put(['slug' => 'explorar'])->assertSessionHasErrors('slug');
    $put(['slug' => 'ocupada'])->assertSessionHasErrors('slug');
    $put(['slug' => 'mi-estudio-2'])->assertSessionHasNoErrors();
    expect($business->fresh()->slug)->toBe('mi-estudio-2');

    $this->actingAs($owner)->get(route('settings.edit'))->assertSee('name="slug"', false);

    $business->publish();

    $put(['slug' => 'otra-direccion'])->assertSessionHasNoErrors();
    expect($business->fresh()->slug)->toBe('mi-estudio-2');

    $this->actingAs($owner)->get(route('settings.edit'))
        ->assertDontSee('name="slug"', false)
        ->assertSee(__('To change it, unpublish the page first: the links you already shared would stop working.'));
});

it('never publishes through the settings form', function () {
    $owner = draftOwner();

    $this->actingAs($owner)->put(route('settings.update'), [
        'name' => 'Estudio Borrador', 'category' => 'spa', 'city' => 'Salta', 'published_at' => now()->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    expect($owner->business->fresh()->isPublished())->toBeFalse();
});

it('deletes the business and all its data after typing its name, and the account stays', function () {
    Storage::fake('public');
    $business = Business::factory()->create(['name' => 'Barbería Final', 'slug' => 'barberia-final']);
    $logo = UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    $path = $logo->store('logos', 'public');
    $business->forceFill(['logo_path' => $path])->save();

    $service = Service::factory()->for($business)->create();
    $professional = Professional::factory()->for($business)->create();
    $past = Booking::factory()->for($business)->create([
        'service_id' => $service->id, 'professional_id' => $professional->id,
        'starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(10)->addMinutes(30), 'status' => 'attended',
    ]);
    $business->reviews()->create(['booking_id' => $past->id, 'rating' => 5, 'client_name' => 'Juan']);
    $owner = $business->user;

    $this->actingAs($owner)->get(route('settings.edit'))
        ->assertSee('data-delete-business', false)
        ->assertSee('name="confirm_name"', false);

    $this->actingAs($owner)->delete(route('settings.destroy'), ['confirm_name' => 'otro nombre'])
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHasErrors('confirm_name', null, 'delete');
    expect(Business::find($business->id))->not->toBeNull();

    $this->actingAs($owner)->delete(route('settings.destroy'), ['confirm_name' => '  barbería final '])
        ->assertRedirect(route('onboarding.create'))
        ->assertSessionHas('status', __('Your business was deleted, with its page and all its data.'));

    expect(Business::find($business->id))->toBeNull()
        ->and(Service::count())->toBe(0)
        ->and(Professional::count())->toBe(0)
        ->and(Booking::count())->toBe(0)
        ->and(Review::count())->toBe(0)
        ->and($owner->fresh())->not->toBeNull();
    Storage::disk('public')->assertMissing($path);

    // The flash reaches the onboarding screen the redirect lands on.
    $this->actingAs($owner->fresh())->get(route('onboarding.create'))->assertOk()
        ->assertSee(__('Your business was deleted, with its page and all its data.'));
    $this->get('/barberia-final')->assertNotFound();
});

it('refuses to delete while confirmed appointments are still ahead, and says how to get there', function () {
    Mail::fake();
    $business = Business::factory()->create(['name' => 'Con Turnos']);
    $service = Service::factory()->for($business)->create();
    $professional = Professional::factory()->for($business)->create();
    Booking::factory()->for($business)->create([
        'service_id' => $service->id, 'professional_id' => $professional->id,
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30),
    ]);

    $html = (string) $this->actingAs($business->user)->get(route('settings.edit'))->getContent();
    expect($html)->not->toContain('name="confirm_name"')
        ->and($html)->toContain(e(trans_choice('You have :count upcoming appointment. Cancel it from the schedule first (the client gets an email), or unpublish the page instead.|You have :count upcoming appointments. Cancel them from the schedule first (each client gets an email), or unpublish the page instead.', 1)));

    $this->actingAs($business->user)->delete(route('settings.destroy'), ['confirm_name' => 'Con Turnos'])
        ->assertRedirect(route('settings.edit'))
        ->assertSessionHasErrors('delete', null, 'delete');

    expect(Business::find($business->id))->not->toBeNull();
});

it('drops the booking-page link from the cancellation email of an unpublished business', function () {
    $business = Business::factory()->create(['slug' => 'sin-puerta']);
    $service = Service::factory()->for($business)->create();
    $professional = Professional::factory()->for($business)->create();
    $booking = Booking::factory()->for($business)->create(['service_id' => $service->id, 'professional_id' => $professional->id]);

    $published = (new BookingCancelled($booking))->render();
    $business->unpublish();
    $unpublished = (new BookingCancelled($booking->fresh()))->render();

    expect($published)->toContain(url('/sin-puerta'))
        ->and($unpublished)->not->toContain(url('/sin-puerta'));
});

it('shows on the onboarding form where the page will live, and that it starts as a draft', function () {
    $html = (string) $this->actingAs(User::factory()->create())->get(route('onboarding.create'))->assertOk()->getContent();

    expect($html)->toContain(e(__('Your booking page will be at')))
        ->and($html)->toContain(preg_replace('#^https?://#', '', url('/')).'/<span x-text="slug">negocio</span>')
        ->and($html)->toContain(e(__('It starts as a draft: nobody sees it until you publish it, and until then you can change its address in Settings.')))
        ->and($html)->toContain('x-data="slugPreview(')
        ->and($html)->toContain('aria-describedby="business_name-url"');
});
