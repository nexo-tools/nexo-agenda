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
