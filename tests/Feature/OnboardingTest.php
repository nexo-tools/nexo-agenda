<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The integration blocker: a Nexo ID SSO sign-up creates a User but no Business
// (OIDC claims carry no category/city). Without a gate the whole /app 500s on
// $user->business->... — EnsureBusiness must redirect to onboarding instead.

test('an authenticated owner without a business is redirected from /app to onboarding', function (): void {
    $user = User::factory()->create(); // no business

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('onboarding.create'));

    // A business-requiring inner route is gated too.
    $this->actingAs($user)->get(route('clients.index'))
        ->assertRedirect(route('onboarding.create'));
});

test('onboarding creates the business and the app becomes reachable', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.store'), [
        'business_name' => 'Estudio Test',
        'category' => config('nexo.categories')[0],
        'city' => 'Buenos Aires',
    ])->assertRedirect(route('dashboard'));

    $business = $user->fresh()->business;
    expect($business)->not->toBeNull()
        ->and($business->name)->toBe('Estudio Test')
        ->and($business->slug)->not->toBeEmpty();

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
});

test('onboarding rejects an invalid category and a missing city', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.store'), [
        'business_name' => 'X',
        'category' => 'not-a-real-category',
    ])->assertSessionHasErrors(['category', 'city']);

    expect($user->fresh()->business)->toBeNull();
});

test('an owner who already has a business skips onboarding', function (): void {
    $user = User::factory()->has(Business::factory())->create();

    $this->actingAs($user)->get(route('onboarding.create'))
        ->assertRedirect(route('dashboard'));
});

// H-nexoagenda-05 (usability audit 2026-11-24): the first screen of a
// business-less owner was a dead end — no idea which account was signed in,
// "one last step" on the first screen they saw, and no way out but creating
// the business.

test('onboarding says who is signed in, that it is the first step, and offers a way out', function (): void {
    $user = User::factory()->create(['email' => 'nueva@example.com']);

    $html = (string) $this->actingAs($user)->get(route('onboarding.create'))->assertOk()->getContent();

    expect($html)->toContain(e(__('You are in Nexo Agenda as :email', ['email' => 'nueva@example.com'])))
        ->and($html)->toContain('Primer paso')
        ->and($html)->not->toContain('último paso')
        ->and($html)->toContain('data-onboarding-exit')
        ->and($html)->toContain('href="'.config('nexo-ecosystem.hub_url').'"')
        ->and($html)->toContain(e(__('Not now — back to Nexo Tools')));
});

test('a standalone instance sends the onboarding exit to its own home page', function (): void {
    config(['nexo-ecosystem.current' => null]);

    $html = (string) $this->actingAs(User::factory()->create())->get(route('onboarding.create'))->getContent();

    expect($html)->toContain('href="'.route('home').'"')
        ->and($html)->toContain(e(__('Not now — back to the home page')))
        ->and($html)->not->toContain(e(__('Not now — back to Nexo Tools')));
});

test('every /app route sends a business-less owner to the same explained first step', function (): void {
    $user = User::factory()->create();

    foreach (['dashboard', 'services.index', 'settings.edit', 'clients.index'] as $route) {
        $this->actingAs($user)->get(route($route))->assertRedirect(route('onboarding.create'));
    }

    $this->actingAs($user)->get(route('onboarding.create'))->assertOk()
        ->assertSee(__('First step: to use the schedule, create your business. It takes four fields and you can change them later.'));
});

// H-nexoagenda-14: the category came preselected ("Peluquería" unless you
// looked) and the city was free text the directory then split in two.

test('the category starts empty and must be chosen', function (): void {
    $user = User::factory()->create();

    $html = (string) $this->actingAs($user)->get(route('onboarding.create'))->getContent();
    preg_match('/<select\b[^>]*name="category"[^>]*>(.*?)<\/select>/s', $html, $select);

    expect($select[0] ?? '')->toContain('required')
        ->and($select[1] ?? '')->toMatch('/^\s*<option value="" disabled selected>'.preg_quote(e(__('Choose a category')), '/').'<\/option>/')
        ->and(substr_count($select[1] ?? '', ' selected>'))->toBe(1);

    $this->actingAs($user)->post(route('onboarding.store'), [
        'business_name' => 'Sin Rubro',
        'category' => '',
        'city' => 'Salta',
    ])->assertSessionHasErrors('category');

    expect($user->fresh()->business)->toBeNull();
});

test('the city field suggests the directory\'s own cities, never a draft\'s or an unlisted one\'s', function (): void {
    Business::factory()->create(['city' => 'Palermo, CABA', 'in_directory' => true]);
    Business::factory()->create(['city' => 'Rosario', 'in_directory' => true]);
    Business::factory()->create(['city' => 'Ciudad Privada', 'in_directory' => false]);
    Business::factory()->draft()->create(['city' => 'Ciudad Borrador', 'in_directory' => true]);

    $html = (string) $this->actingAs(User::factory()->create())->get(route('onboarding.create'))->getContent();

    expect($html)->toContain('list="city-options"')
        ->and($html)->toContain('<option value="Palermo, CABA"></option>')
        ->and($html)->toContain('<option value="Rosario"></option>')
        ->and($html)->not->toContain('Ciudad Privada')
        ->and($html)->not->toContain('Ciudad Borrador');
});
