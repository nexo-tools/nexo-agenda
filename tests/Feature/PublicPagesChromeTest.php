<?php

use App\Models\Booking;
use App\Models\Business;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;

// Which chrome each public surface of Nexo Agenda wears (chrome v2):
//
//   - D8, a business's own pages — the booking page /{slug}, its booking
//     funnel and the client's booking link /t/{token}: no tool header, only
//     <x-nexo-public-footer> (language, theme, «Hecho con Nexo Agenda») and, for
//     the owner with a session, the «Editar» chip to the page settings. Whoever
//     opens them is a client of that business, not a user of Nexo.
//   - Nexo's own pages — the directory (/explorar) and the contact form: the
//     tool header, like the help and the legal pages. They used to borrow the
//     storefront shell and lost the switcher, the theme and the account
//     (H-nexoagenda-08).

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-07-20 12:00:00'); // Monday 09:00 in Buenos Aires

    $this->business = Business::factory()->create(['slug' => 'barberia-test']);
    $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30]);
    $this->professional = Professional::factory()->for($this->business)->create(['name' => 'Ana']);
    $this->professional->scheduleBlocks()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** The business's own pages: name => url. */
function agendaStorefrontPages(Business $business, Service $service, Professional $professional): array
{
    return [
        'business' => "/{$business->slug}",
        'professional' => "/{$business->slug}/reservar/{$service->id}",
        'times' => "/{$business->slug}/reservar/{$service->id}/horarios?professional={$professional->id}&date=2026-07-27",
        'form' => "/{$business->slug}/reservar/{$service->id}/datos?professional={$professional->id}&start=2026-07-27+10:00",
    ];
}

it('serves a business\'s booking pages without the tool header, with the public footer (D8)', function () {
    foreach (agendaStorefrontPages($this->business, $this->service, $this->professional) as $page => $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('data-nexo-header', "[{$page}] carries the tool header.")
            ->and($html)->not->toContain('data-nexo-app-switcher', "[{$page}] carries the app switcher.")
            ->and($html)->toContain('data-nexo-public-footer')
            ->and($html)->toContain('data-nexo-theme-toggle')
            ->and($html)->toContain('data-nexo-locale-switcher')
            ->and($html)->toContain(e(__('nexo.public_footer.made_with', ['app' => 'Nexo Agenda'])))
            ->and(substr_count($html, 'href="'.route('legal.privacy').'"'))->toBe(1, "[{$page}] links the privacy policy once, in the public footer.")
            ->and(substr_count($html, 'href="'.route('legal.terms').'"'))->toBe(1, "[{$page}] links the terms once, in the public footer.")
            ->and($html)->not->toContain('data-nexo-edit-chip', "[{$page}] shows «Editar» to a visitor.");
    }
});

it('serves the client\'s booking link the same way (D8)', function () {
    ['token' => $token, 'hash' => $hash] = Booking::newManagementToken();
    Booking::factory()->for($this->business)->create([
        'service_id' => $this->service->id,
        'professional_id' => $this->professional->id,
        'management_token' => $hash,
    ]);

    $html = (string) $this->get("/t/{$token}")->assertOk()->getContent();

    expect($html)->not->toContain('data-nexo-header')
        ->and($html)->toContain('data-nexo-public-footer');
});

it('shows «Editar» to the owner with a session, to the page settings, and to nobody else', function () {
    $html = (string) $this->actingAs($this->business->user)->get('/barberia-test')->assertOk()->getContent();
    expect(preg_match('/<a[^>]*href="'.preg_quote(route('settings.edit'), '/').'"[^>]*data-nexo-edit-chip/s', $html))->toBe(1)
        ->and($html)->not->toContain('data-nexo-header');

    $other = Business::factory()->create()->user;
    expect((string) $this->actingAs($other)->get('/barberia-test')->getContent())->not->toContain('data-nexo-edit-chip');

    $signedInWithoutBusiness = User::factory()->create();
    expect((string) $this->actingAs($signedInWithoutBusiness)->get('/barberia-test')->getContent())->not->toContain('data-nexo-edit-chip');
});

it('still answers 404 for a draft and its whole funnel to everybody but the owner, who gets the chip', function () {
    $this->business->unpublish();

    foreach (agendaStorefrontPages($this->business, $this->service, $this->professional) as $page => $url) {
        $this->get($url)->assertNotFound();
    }

    $html = (string) $this->actingAs($this->business->user)->get('/barberia-test')->assertOk()->getContent();
    expect($html)->toContain('data-draft-preview')->and($html)->toContain('data-nexo-edit-chip');
});

it('does not count the storefront with the ecosystem beacon', function () {
    config(['nexo.beacon.enabled' => true]);

    expect((string) $this->get('/barberia-test')->getContent())->not->toContain('nexo:beacon-endpoint');
});

it('gives the directory and the contact form the tool header, with the account when signed in', function () {
    foreach ([route('directory'), route('contact')] as $url) {
        $guest = (string) $this->get($url)->assertOk()->getContent();
        expect($guest)->toContain('data-nexo-header')
            ->and($guest)->toContain('data-nexo-app-switcher')
            ->and($guest)->toContain('data-nexo-sign-in')
            ->and($guest)->not->toContain('data-nexo-public-footer');
    }

    $this->actingAs($this->business->user);
    foreach ([route('directory'), route('contact')] as $url) {
        expect((string) $this->get($url)->assertOk()->getContent())->toContain('data-nexo-account-menu');
    }
});

it('puts the schedule\'s own navigation in the header of every page for an owner with a business', function () {
    $this->actingAs($this->business->user);

    foreach (['/app', route('help'), route('legal.privacy'), route('directory'), '/'] as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('class="nexo-header__nav"')
            ->and($html)->toContain('data-nexo-sheet-nav')
            ->and($html)->toContain('href="'.route('services.index').'"');
    }

    // The 404 too: it renders inside `web` (Route::fallback), with the session.
    $html = (string) $this->get('/no-existe/en-ningun-lado')->assertNotFound()->getContent();
    expect($html)->toContain('class="nexo-header__nav"')
        ->and($html)->toContain('href="'.route('services.index').'"');

    // An owner still in the onboarding has nowhere to go but the first step.
    $this->actingAs(User::factory()->create());
    expect((string) $this->get(route('help'))->getContent())->not->toContain('data-nexo-sheet-nav');
});

it('names the panel «Tu agenda» in the account menu and sends it to the schedule', function () {
    app()->setLocale('es');
    $html = (string) $this->actingAs($this->business->user)->get(route('help'))->getContent();

    expect(preg_match('/<a href="'.preg_quote(route('dashboard'), '/').'"[^>]*data-nexo-account-panel>Tu agenda<\/a>/', $html))->toBe(1);
});

it('titles every panel page «Página — Nexo Agenda»', function () {
    app()->setLocale('es');
    $this->actingAs($this->business->user);

    foreach (['/app' => 'Agenda', '/app/services' => 'Servicios', '/app/professionals' => 'Equipo', '/app/clients' => 'Clientes',
        '/app/estadisticas' => 'Estadísticas', '/app/resenas' => 'Reseñas', '/app/settings' => 'Ajustes'] as $url => $page) {
        preg_match('/<title>(.*?)<\/title>/s', (string) $this->get($url)->assertOk()->getContent(), $m);
        expect(html_entity_decode($m[1] ?? ''))->toBe("{$page} — Nexo Agenda", $url);
    }
});
