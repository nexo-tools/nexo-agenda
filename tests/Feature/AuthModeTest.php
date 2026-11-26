<?php

use App\Models\Business;
use App\Models\User;
use App\Notifications\ResetPasswordQueued;
use App\Services\NexoSso\NexoSsoFlows;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/NexoSso/NexoSsoTestSupport.php';

uses(RefreshDatabase::class);

// The three auth modes of nexo-sso-client v2.1 on Nexo Agenda's own routes
// (CONTRATO-F3 §2.7). Production runs `sso` (D2: 4 local accounts, none
// verified); local stays the self-host default, and transition is tested so a
// self-hoster can use it. The template's own suite (tests/Feature/NexoSso)
// covers the mode logic; this file pins what lives outside it: the login, the
// registration (which here also creates the business), the reset, the guest
// redirect of a deep link and the onboarding of a new account from Nexo ID.

beforeEach(function (): void {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.client_id' => '11111111-2222-3333-4444-555555555555',
    ]);
});

function agendaTransition(): void
{
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
}

it('sso: the login page only offers Nexo ID, and the local POST is closed', function () {
    config(['nexo-sso.auth_mode' => 'sso']);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    $this->get('/login')->assertOk()
        ->assertSee(__('nexo.auth.continue'))
        ->assertDontSee('name="password"', false);

    $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])->assertNotFound();
    $this->assertGuest();
});

it('sso: the local registration and the password reset answer 404', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-password-1',
        'password_confirmation' => 'secret-password-1', 'business_name' => 'Ana Studio',
        'category' => 'peluqueria', 'city' => 'Córdoba',
    ])->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'ana@example.com'])->assertNotFound();
    $this->get('/reset-password/some-token')->assertNotFound();
    $this->post('/reset-password', ['token' => 't', 'email' => 'ana@example.com'])->assertNotFound();

    expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse()
        ->and(Business::query()->count())->toBe(0);
});

it('sso: a guest deep link goes through Nexo ID and back to itself, never /login', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    $this->get('/app/clients?q=ana')
        ->assertRedirect(route('nexo-sso.enter', ['to' => '/app/clients?q=ana']));
});

it('sso: closes a password session Nexo ID does not govern and re-enters through Nexo ID', function () {
    config(['nexo-sso.auth_mode' => 'sso']);
    $owner = Business::factory()->create()->user;

    $this->actingAs($owner)->get('/app/settings')
        ->assertRedirect(route('nexo-sso.enter', ['to' => '/app/settings']));
    $this->assertGuest();
});

it('local: a guest deep link still goes to /login, and the password form keeps «Recordarme»', function () {
    config(['nexo-sso.auth_mode' => 'local']);
    $owner = Business::factory()->create()->user;
    $owner->forceFill(['password' => Hash::make('secret-password')])->save();

    $this->get('/app')->assertRedirect(route('login'));

    $this->get('/login')->assertOk()->assertSee('name="remember"', false);

    $response = $this->post('/login', ['email' => $owner->email, 'password' => 'secret-password', 'remember' => 'on']);
    $response->assertRedirect(route('dashboard'));
    $remember = collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    expect($remember->all())->not->toBe([]);
});

it('transition: Nexo ID first, the password form folded and no «Recordarme»', function () {
    agendaTransition();

    $html = (string) $this->get('/login')->assertOk()->getContent();

    expect(strpos($html, route('nexo-sso.redirect')))->toBeLessThan(strpos($html, 'name="password"'))
        ->and($html)->toContain('<details')
        ->toContain(__('nexo.auth.use_password'))
        ->not->toContain('name="remember"');
});

it('transition: refuses the password of an account already linked to Nexo ID', function () {
    agendaTransition();
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->forceFill(['nexo_id_sub' => 'linked-sub'])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])
        ->assertSessionHasErrors(['email' => __('This account already signs in with Nexo ID.')]);
    $this->assertGuest();
});

it('transition: lets an unlinked account in with its password, never remembered, and offers to link it', function () {
    agendaTransition();
    $owner = Business::factory()->create()->user;
    $owner->forceFill(['password' => Hash::make('secret-password')])->save();

    $response = $this->post('/login', ['email' => $owner->email, 'password' => 'secret-password', 'remember' => 'on']);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($owner);
    $remember = collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    expect($remember->all())->toBe([]);

    $this->get('/app')->assertOk()
        ->assertSee('data-nexo-sso-transition-banner', false)
        ->assertSee(__('Link my account'));
});

it('transition: GET /register goes to the Nexo ID sign-up that comes back here, and the POST is closed', function () {
    agendaTransition();

    // An old «Crear cuenta» bookmark goes through enter?signup=1 (sso-client
    // v2.2): Nexo ID's sign-up, then back to the schedule, not stuck there.
    $this->get('/register')->assertRedirect(route('nexo-sso.enter', ['to' => '/app', 'signup' => 1]));
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com'])->assertNotFound();
});

it('transition: after «Ya tengo una cuenta con otro email» the login opens its password fold', function () {
    agendaTransition();
    $fold = fn (): string => (string) str((string) $this->get('/login')->assertOk()->getContent())
        ->match('/<details[^>]*data-nexo-password-fold[^>]*>/');

    expect($fold())->not->toMatch('/\sopen\b/'); // nothing waiting: folded

    nexoSsoFakeProvider(['access_token' => 'fake', 'token_type' => 'Bearer', 'id_token' => nexoSsoIdToken([
        'sub' => 'new-sub', 'sid' => 'new-sid', 'email' => 'nexo-person@example.com',
        'email_verified' => true, 'name' => 'Nexo Person',
    ])]);
    nexoSsoCallback($this, mode: NexoSsoFlows::INTERACTIVE, return: '/app')
        ->assertRedirect(route('nexo-sso.new-account'));
    expect($fold())->not->toMatch('/\sopen\b/'); // «¿Primera vez?» not answered yet

    $this->post(route('nexo-sso.new-account.store'), ['choice' => 'existing'])->assertRedirect('/login');
    expect($fold())->toMatch('/\sopen\b/');
});

it('transition: sends no local reset link to a linked account, with the same answer', function () {
    agendaTransition();
    Notification::fake();
    $linked = User::factory()->create();
    $linked->forceFill(['nexo_id_sub' => 'linked-sub'])->save();
    $unlinked = User::factory()->create();

    $answer = __('If the email exists, we\'ve sent a link to reset the password.');
    $this->post('/forgot-password', ['email' => $linked->email])->assertSessionHas('status', $answer);
    $this->post('/forgot-password', ['email' => $unlinked->email])->assertSessionHas('status', $answer);

    Notification::assertNotSentTo($linked, ResetPasswordQueued::class);
    Notification::assertSentTo($unlinked, ResetPasswordQueued::class);
});

it('a new account that comes in through Nexo ID lands on the onboarding and creates its business', function () {
    config(['nexo-sso.auth_mode' => 'sso']);
    nexoSsoFakeProvider();

    // The callback signs the new owner in and sends them to the panel (home =
    // /app), which takes a business-less owner to the first step.
    nexoSsoCallback($this)->assertRedirect('/app');
    $owner = User::query()->where('email', 'user@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($owner);
    expect($owner->nexo_id_sub)->toBe('user-uuid-0001');

    $this->get('/app')->assertRedirect(route('onboarding.create'));
    $this->get(route('onboarding.create'))->assertOk()
        ->assertSee(__('You are in Nexo Agenda as :email', ['email' => 'user@example.com']));

    $this->post(route('onboarding.store'), [
        'business_name' => 'Estudio Ana', 'category' => 'estetica', 'city' => 'Rosario',
    ])->assertRedirect();

    expect($owner->fresh()->business?->name)->toBe('Estudio Ana');
    // A fresh model: the test client keeps the guard's user (and its loaded,
    // empty `business` relation) between requests, a real browser does not.
    $this->actingAs($owner->fresh())->get('/app')->assertOk();
});

it('a deep link of a new account survives the round trip and the onboarding still comes first', function () {
    config(['nexo-sso.auth_mode' => 'sso']);
    nexoSsoFakeProvider();

    nexoSsoCallback($this, mode: NexoSsoFlows::INTERACTIVE, return: '/app/services')->assertRedirect('/app/services');
    $this->get('/app/services')->assertRedirect(route('onboarding.create'));
});

it('standalone: with SSO off the local credential routes are the way in, whatever the mode says', function () {
    // The routes of the session v2 are absent with SSO off (the template's
    // NexoSsoConfigTest, AC-CFG-1); here, the effective mode is local, so an
    // instance can never lock itself out by turning SSO off.
    config(['nexo-sso.enabled' => false, 'nexo-sso.auth_mode' => 'sso']);

    $this->get('/login')->assertOk()->assertSee('name="password"', false)->assertSee('name="remember"', false);
    $this->get('/register')->assertOk();
    $this->get('/forgot-password')->assertOk();
    $this->get('/app')->assertRedirect(route('login'));

    expect(Route::has('fallback'))->toBeTrue();
});
