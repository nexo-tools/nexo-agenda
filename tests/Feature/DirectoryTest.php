<?php

use App\Models\Booking;
use App\Models\Business;
use App\Models\Professional;
use App\Models\Service;

beforeEach(function () {
    $this->listed = Business::factory()->create([
        'name' => 'Barbería Visible',
        'slug' => 'barberia-visible',
        'category' => 'barberia',
        'city' => 'Buenos Aires',
        'in_directory' => true,
    ]);

    Business::factory()->create([
        'name' => 'Negocio Privado',
        'in_directory' => false,
    ]);
});

it('lists only opted-in businesses', function () {
    $this->get('/explorar')
        ->assertOk()
        ->assertSee('Barbería Visible')
        ->assertDontSee('Negocio Privado');
});

it('filters by category via the seo url', function () {
    Business::factory()->create([
        'name' => 'Spa Zen',
        'category' => 'spa',
        'in_directory' => true,
    ]);

    $this->get('/explorar/rubro/barberia')
        ->assertOk()
        ->assertSee('Barbería Visible')
        ->assertDontSee('Spa Zen');

    $this->get('/explorar/rubro/no-existe')->assertNotFound();
});

it('filters by city and name', function () {
    Business::factory()->create([
        'name' => 'Cortes Rosario',
        'category' => 'barberia',
        'city' => 'Rosario',
        'in_directory' => true,
    ]);

    $this->get('/explorar?ciudad=Rosario')
        ->assertSee('Cortes Rosario')
        ->assertDontSee('Barbería Visible');

    $this->get('/explorar?q=Visible')
        ->assertSee('Barbería Visible')
        ->assertDontSee('Cortes Rosario');
});

it('shows the average rating', function () {
    $service = Service::factory()->for($this->listed)->create();
    $professional = Professional::factory()->for($this->listed)->create();
    $booking = Booking::factory()->for($this->listed)->create([
        'professional_id' => $professional->id,
        'service_id' => $service->id,
        'status' => 'attended',
    ]);
    $this->listed->reviews()->create([
        'booking_id' => $booking->id,
        'rating' => 4,
        'client_name' => 'Juan',
    ]);

    $this->get('/explorar')->assertSee('4,0');
});

it('opts a business in from settings', function () {
    $business = Business::factory()->create(['in_directory' => false]);

    $this->actingAs($business->user)->put('/app/settings', [
        'name' => $business->name,
        'category' => $business->category,
        'city' => $business->city,
        'in_directory' => '1',
    ]);

    expect($business->refresh()->in_directory)->toBeTrue();
});

// H-nexoagenda-09 (usability audit 2026-11-24): the empty directory told a
// visitor who had set no filter that nothing matched "those filters".

it('says the directory is empty, not that the filters failed, when nobody is listed yet', function () {
    Business::query()->delete();

    $html = (string) $this->get('/explorar')->assertOk()->getContent();

    expect($html)->toContain('data-directory-empty="none"')
        ->and($html)->toContain(e(__('There are no businesses in the directory yet.')))
        ->and($html)->toContain('href="'.route('onboarding.create').'"')
        ->and($html)->not->toContain(e(__('We couldn\'t find businesses with those filters.')));
});

it('blames the filters only when there are filters, and offers to clear them', function () {
    $html = (string) $this->get('/explorar?q=NadaQueCoincida')->assertOk()->getContent();

    expect($html)->toContain('data-directory-empty="filters"')
        ->and($html)->toContain(e(__('We couldn\'t find businesses with those filters.')))
        ->and($html)->toContain(e(__('Clear the search')));
});

it('says a category is still empty on its own page', function () {
    $html = (string) $this->get('/explorar/rubro/spa')->assertOk()->getContent();

    expect($html)->toContain('data-directory-empty="category"')
        ->and($html)->toContain(e(__('There are no :category businesses in the directory yet.', ['category' => 'spa'])))
        ->and($html)->toContain('href="'.route('directory').'"');
});

it('links the landing to the directory only while somebody is listed', function () {
    $this->get('/')->assertOk()->assertSee('href="'.route('directory').'"', false);

    Business::query()->update(['in_directory' => false]);

    $this->get('/')->assertOk()->assertDontSee('href="'.route('directory').'"', false);
});
