<?php

use App\Models\Business;

// H-nexoagenda-15 (usability audit 2026-11-24): after setting everything up,
// handing the link to clients is the owner's main job, and it was a line of
// text to select by hand on the schedule and in Settings.

beforeEach(function () {
    $this->business = Business::factory()->create(['name' => 'Estudio Compartido', 'slug' => 'estudio-compartido']);
});

it('puts copy, share and QR next to the link on the schedule and in Settings', function () {
    foreach (['dashboard', 'settings.edit'] as $route) {
        $html = (string) $this->actingAs($this->business->user)->get(route($route))->assertOk()->getContent();

        expect($html)->toContain('data-share-page')
            ->and($html)->toContain('x-data="sharePage(')
            ->and($html)->toContain(url('/estudio-compartido'))
            ->and($html)->toContain('data-share-copy')
            ->and($html)->toContain(e(__('Copy link')))
            // The native share sheet only where the browser offers it.
            ->and($html)->toMatch('/data-share-native|x-show="canShare"/')
            ->and($html)->toContain('href="'.route('settings.qr').'"');
    }
});

it('offers nothing to share while the page is a draft', function () {
    $draft = Business::factory()->draft()->create();

    $html = (string) $this->actingAs($draft->user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('data-share-page');
});

it('downloads the page QR as an SVG file named after the page', function () {
    $response = $this->actingAs($this->business->user)->get(route('settings.qr'))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('image/svg+xml')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="estudio-compartido-qr.svg"')
        ->and((string) $response->getContent())->toStartWith('<?xml')
        ->and((string) $response->getContent())->toContain('<svg');
});

it('keeps the QR download behind the owner login', function () {
    $this->get(route('settings.qr'))->assertRedirect();
});
