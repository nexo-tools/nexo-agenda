<?php

use App\Models\Business;
use App\Models\User;
use App\Support\NexoChrome;

// Agenda's own landing behaviour, next to the family skeleton that
// Nexo/LandingStandardTest guards.

/** The hero section's HTML. */
function landingHero(string $html): string
{
    $start = strpos($html, 'data-landing-section="hero"');
    $end = strpos($html, 'data-landing-section="producto"');

    return $start === false || $end === false ? '' : substr($html, $start, $end - $start);
}

// H-nexoagenda-12 (usability audit 2026-11-24): signed in, the hero still
// offered "Create your booking page" and "Sign in" next to the header's "Go to
// my schedule", and all three ended in the same place.

it('offers a visitor the page to create and the way to sign in', function () {
    $hero = landingHero((string) $this->get('/')->assertOk()->getContent());

    expect($hero)->toContain('href="'.route('register').'"')
        ->and($hero)->toContain(e(__('Create your booking page')))
        ->and($hero)->toContain('href="'.route('login').'"');
});

it('gives a signed-in owner a single way forward: the schedule', function () {
    $owner = Business::factory()->create()->user;

    $html = (string) $this->actingAs($owner)->get('/')->assertOk()->getContent();
    $hero = landingHero($html);

    expect($hero)->toContain('href="'.route('dashboard').'" data-landing-cta>'.e(__('Go to my schedule')).'</a>')
        ->and($hero)->not->toContain('href="'.route('login').'"')
        ->and($hero)->not->toContain('href="'.route('register').'"')
        ->and(substr_count($html, 'data-landing-cta'))->toBe(2);
});

it('tells a signed-in person without a business that the next step is creating it', function () {
    $hero = landingHero((string) $this->actingAs(User::factory()->create())->get('/')->getContent());

    expect($hero)->toContain('href="'.route('onboarding.create').'" data-landing-cta>'.e(__('Create your business')).'</a>')
        ->and($hero)->not->toContain('href="'.route('login').'"');
});

// H-nexoagenda-13: "A 48-character token; only its SHA-256 is stored" and
// "Booking grid" were the code talking, not a salon owner.

it('describes the product in the owner\'s words, in es, en and pt', function () {
    foreach (['es', 'en', 'pt'] as $locale) {
        $html = (string) $this->withUnencryptedCookie('nexo-lang', $locale)->get('/')->getContent();

        expect($html)->not->toContain('SHA-256')
            ->and($html)->not->toContain('48 caracteres')
            ->and($html)->not->toContain('48-character')
            ->and($html)->not->toContain('Grilla de turnos')
            ->and($html)->not->toContain('Grade de horários')
            ->and($html)->not->toContain('Booking grid');
    }

    $es = (string) $this->withUnencryptedCookie('nexo-lang', 'es')->get('/')->getContent();
    expect($es)->toContain('Tu cliente recibe un link privado para cancelar o cambiar el turno, sin crear cuenta');
});

// Chrome v2: a visitor's CTAs follow the auth mode, like the header. In sso
// (production) the local /register and /login are closed, so «Create your
// booking page» is the chrome's «Crear cuenta» (NexoChrome::signUpUrl(), v2.2):
// Nexo ID's sign-up through enter?signup=1, back to the schedule signed in;
// «Sign in» is the header's entry.
it('sends a visitor\'s CTAs through Nexo ID in sso mode, and to the local pages in local mode', function (string $mode, Closure $signUp, Closure $signIn) {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.auth_mode' => $mode,
        'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d'),
    ]);

    $hero = landingHero((string) $this->get('/')->assertOk()->getContent());

    expect($hero)->toContain('href="'.e($signUp()).'" data-landing-cta>'.e(__('Create your booking page')).'</a>')
        ->and($hero)->toContain('href="'.e($signIn()).'"');
})->with([
    'sso' => ['sso', fn () => route('nexo-sso.enter', ['to' => '/app', 'signup' => 1]), fn () => route('nexo-sso.enter')],
    'transition' => ['transition', fn () => route('nexo-sso.enter', ['to' => '/app', 'signup' => 1]), fn () => route('login')],
    'local' => ['local', fn () => route('register'), fn () => route('login')],
]);

it('never writes the issuer\'s sign-up by hand: both visitor CTAs are the chrome\'s «Crear cuenta»', function () {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.auth_mode' => 'sso',
    ]);

    $html = (string) $this->get('/')->assertOk()->getContent();
    $signUp = 'href="'.e(NexoChrome::signUpUrl()).'" data-landing-cta>';

    expect(substr_count($html, $signUp))->toBe(2)
        ->and($html)->not->toContain('https://nexoid.test/register');
});
