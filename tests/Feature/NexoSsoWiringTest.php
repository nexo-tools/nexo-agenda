<?php

use App\Mail\NexoIdLinked;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use App\Services\NexoSso\NexoSsoRevocations;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/NexoSso/NexoSsoTestSupport.php';

uses(RefreshDatabase::class);

// What Nexo Agenda wires around the nexo-sso-client v2.1 template, on its own
// routes: the template's suite (tests/Feature/NexoSso) drives the middleware on
// throwaway /nexo-sso-tests/* routes, so it stays green even if this app drops
// the silent middleware from `web`, stops excluding a business's booking pages,
// loses the «Nexo ID was linked» mail of its resolver or the daily prune.

beforeEach(function (): void {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.silent' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.client_id' => '11111111-2222-3333-4444-555555555555',
        'nexo-sso.auth_mode' => 'sso',
    ]);
});

/** A guest page navigation that presents this app's session cookie (eligible for the silent attempt). */
function agendaReturningGuest(TestCase $test): TestCase
{
    return $test->withCookie((string) config('session.cookie'), 'previously-issued')
        ->withHeader('Sec-Fetch-Mode', 'navigate');
}

it('tries the silent Nexo ID sign-in on the product\'s own pages', function (string $url) {
    agendaReturningGuest($this)->get($url)
        ->assertRedirect(route('nexo-sso.silent', ['to' => $url]));
})->with(['/', '/help', '/explorar', '/contacto', '/privacidad']);

it('never bounces a client on a business\'s pages, the booking links or the feeds', function () {
    $business = Business::factory()->create(['slug' => 'estudio-silent']);
    $service = Service::factory()->for($business)->create();
    $booking = Booking::factory()->for($business)->for($service)->create();
    ['token' => $token, 'hash' => $hash] = Booking::newManagementToken();
    $booking->forceFill(['management_token' => $hash])->save();

    // A client of the business who happens to have a Nexo ID session must not
    // be signed in to Agenda behind their back (an owner account would be
    // created for them) — nor sent on a round trip at every step (D8).
    foreach ([
        "/{$business->slug}" => 200,
        "/{$business->slug}/reservar/{$service->id}" => 200,
        "/t/{$token}" => 200,
        '/robots.txt' => 200,
        '/sitemap.xml' => 200,
        '/no-existe/en-ningun-lado' => 404,
    ] as $url => $status) {
        agendaReturningGuest($this)->get($url)->assertStatus($status);
    }
});

it('does not re-validate on a business\'s pages, but does on the product\'s own pages', function () {
    $business = Business::factory()->create(['slug' => 'estudio-recheck']);
    $owner = User::factory()->create();
    $session = nexoSsoSignedIn($this, $owner, checkedAgo: 3600);
    nexoSsoFakeProvider();

    $this->withSession($session)->withHeader('Sec-Fetch-Mode', 'navigate')
        ->get("/{$business->slug}")->assertOk();
    $this->withSession($session)->withHeader('Sec-Fetch-Mode', 'navigate')
        ->get('/help')->assertRedirect(route('nexo-sso.recheck', ['to' => '/help']));
});

it('tells the owner of an existing account that Nexo ID was linked to it', function () {
    Mail::fake();
    nexoSsoFakeProvider();
    $owner = User::factory()->create(['email' => 'user@example.com', 'nexo_id_sub' => null]);

    nexoSsoCallback($this)->assertRedirect('/app');

    expect($owner->fresh()->nexo_id_sub)->toBe('user-uuid-0001');
    Mail::assertQueued(NexoIdLinked::class, fn (NexoIdLinked $mail) => $mail->hasTo('user@example.com')
        && $mail->user->is($owner) && $mail->how === 'email');

    // In sso the password no longer opens the account, and the mail says so.
    $html = (new NexoIdLinked($owner->fresh(), 'email'))->render();
    expect($html)->toContain(e(__('From now on you sign in here with your Nexo ID — nothing else changed.')))
        ->not->toContain(e(__('From now on you can sign in here with your Nexo ID. Your password keeps working — nothing else changed.')));
});

it('tells the owner when their own «Unir mi cuenta» joined the account (local mode with SSO on)', function () {
    Mail::fake();
    config(['nexo-sso.auth_mode' => 'local']);
    nexoSsoFakeProvider(['access_token' => 'fake', 'token_type' => 'Bearer', 'id_token' => nexoSsoIdToken([
        'email' => 'owner@example.com', 'email_verified' => true,
    ])]);
    $owner = User::factory()->create(['email' => 'owner@example.com', 'nexo_id_sub' => null]);

    $this->actingAs($owner)->withSession(nexoSsoLinkFlowSession($owner, '/app'))
        ->get(route('nexo-sso.callback', ['code' => 'auth-code', 'state' => nexoSsoState()]))
        ->assertRedirect('/app');

    expect($owner->fresh()->nexo_id_sub)->toBe('user-uuid-0001');
    Mail::assertQueued(NexoIdLinked::class, fn (NexoIdLinked $mail) => $mail->hasTo('owner@example.com') && $mail->how === 'explicit');

    // Local mode: the password keeps working, and the mail says so.
    expect((new NexoIdLinked($owner->fresh(), 'explicit'))->render())
        ->toContain(e(__('From now on you can sign in here with your Nexo ID. Your password keeps working — nothing else changed.')));
});

// The mail's text is the sso-client README's reference (v2.2), as Nexo Short
// has it: no «identity provider» (it is Nexo ID), «unir» in Spanish like every
// screen, and the password lines by mode.
it('the «linked» mail says Nexo ID confirmed the address, with no «identity provider» jargon', function (string $mode, string $locale, string $expected) {
    config(['nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $owner = User::factory()->create(['email' => 'ana@example.com']);

    $html = html_entity_decode((new NexoIdLinked($owner, 'email'))->locale($locale)->render());

    expect($html)->toContain($expected)
        ->not->toMatch('/identity provider|proveedor de identidad|provedor de identidade/i');
})->with([
    'sso, es' => ['sso', 'es', 'Si no fuiste tú, escríbenos: Nexo ID confirmó que ese correo es tuyo, así que alguien con acceso a él unió la cuenta.'],
    'local, es' => ['local', 'es', 'Si no fuiste tú, cambia tu contraseña y escríbenos: Nexo ID confirmó que ese correo es tuyo'],
    'transition, en' => ['transition', 'en', 'If you did not do this, write to us: Nexo ID confirmed that this email address is yours'],
    'sso, pt' => ['sso', 'pt', 'Se não foi você, escreva para nós: o Nexo ID confirmou que esse e-mail é seu'],
]);

it('the «linked» mail never says the password keeps working outside local mode, and its last line follows how the account was joined', function (string $mode, string $how, string $body, string $footer) {
    config(['nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $owner = User::factory()->create(['email' => 'ana@example.com']);

    $html = html_entity_decode((new NexoIdLinked($owner, $how))->locale('es')->render());

    expect($html)->toContain($body)->toContain($footer);
    if ($mode !== 'local') {
        expect($html)->not->toContain('Tu contraseña sigue funcionando')->not->toContain('cambia tu contraseña');
    }
})->with([
    'local, by email' => ['local', 'email', 'Desde ahora puedes entrar aquí con tu Nexo ID. Tu contraseña sigue funcionando: no cambió nada más.',
        'Si no fuiste tú, cambia tu contraseña y escríbenos: Nexo ID confirmó que ese correo es tuyo, así que alguien con acceso a él unió la cuenta.'],
    'local, explicit' => ['local', 'explicit', 'Desde ahora puedes entrar aquí con tu Nexo ID. Tu contraseña sigue funcionando: no cambió nada más.',
        'Si no fuiste tú, cambia tu contraseña y escríbenos: alguien que conocía tu contraseña inició sesión aquí y unió la cuenta.'],
    'transition, explicit' => ['transition', 'explicit', 'Desde ahora entras aquí con tu Nexo ID: no cambió nada más.',
        'Si no fuiste tú, escríbenos: alguien que conocía tu contraseña inició sesión aquí y unió la cuenta.'],
    'sso, by email' => ['sso', 'email', 'Desde ahora entras aquí con tu Nexo ID: no cambió nada más.',
        'Si no fuiste tú, escríbenos: Nexo ID confirmó que ese correo es tuyo, así que alguien con acceso a él unió la cuenta.'],
]);

it('in Spanish the «linked» mail says «unir», as every screen does («Unir mi cuenta»), never «vincular»', function (string $mode, string $how) {
    config(['nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $owner = User::factory()->create(['email' => 'ana@example.com']);

    $mail = (new NexoIdLinked($owner, $how))->locale('es');
    $html = html_entity_decode($mail->render());

    $mail->assertHasSubject('Tu cuenta quedó unida a Nexo ID');
    expect($html)->toContain('Tu cuenta quedó unida a Nexo ID')->not->toMatch('/vincul/iu');
})->with([
    'local, by email' => ['local', 'email'],
    'transition, explicit' => ['transition', 'explicit'],
    'sso, by email' => ['sso', 'email'],
]);

it('sends no «linked» mail to an account that is created, nor to one that was already linked', function () {
    Mail::fake();
    nexoSsoFakeProvider();

    nexoSsoCallback($this)->assertRedirect('/app'); // a brand-new account
    auth()->logout();
    nexoSsoCallback($this)->assertRedirect('/app'); // the same person, back again

    Mail::assertNothingQueued();
});

it('prunes the expired back-channel revocations once a day', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'nexo-sso-prune');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *');

    app(NexoSsoRevocations::class)->revoke('old-sid', null);
    $this->travel(25)->hours();
    app(NexoSsoRevocations::class)->revoke('fresh-sid', null);

    $event->run(app());

    expect(DB::table('nexo_sso_revocations')->pluck('sid')->all())->toBe(['fresh-sid']);
});

it('says on the login card which Nexo ID a password sign-in will offer to join (transition)', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    nexoSsoFakeProvider();

    nexoSsoCallback($this)->assertRedirect(route('nexo-sso.new-account'));
    $this->get('/login')->assertOk()->assertDontSee('data-nexo-sso-link-notice', false);

    $this->post(route('nexo-sso.new-account.store'), ['choice' => 'existing'])->assertRedirect(route('login'));
    $this->get('/login')->assertOk()
        ->assertSee('data-nexo-sso-link-notice', false)
        ->assertSee('user@example.com');
});
