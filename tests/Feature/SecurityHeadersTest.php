<?php

use App\Models\Business;

it('sends security headers on public pages', function () {
    $business = Business::factory()->create();

    $response = $this->get('/'.$business->slug);

    $response->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('sends a self-contained content-security-policy', function () {
    // Standalone: no SSO, so form-action stays same-origin.
    config()->set('nexo-sso.enabled', false);

    $response = $this->get('/');

    $csp = $response->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self';");

    // The only permitted external host is the configured beacon hub (opt-in
    // cookieless beacon in connect-src); no other external host leaks into the policy.
    expect($csp)->toContain("connect-src 'self' https://nexotools.alvarocdev.com");
    expect(str_replace('https://nexotools.alvarocdev.com', '', $csp))
        ->not->toContain('http://')
        ->not->toContain('https://');
});

it('takes connect-src from the configured beacon endpoint, never a fixed host', function () {
    config()->set('nexo.beacon.endpoint', 'http://hub.localhost:8270/beacon');

    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("connect-src 'self' http://hub.localhost:8270")
        ->not->toContain('nexotools.alvarocdev.com');

    // A relative endpoint (this app as its own hub) is just 'self'.
    config()->set('nexo.beacon.endpoint', '/beacon');
    preg_match('/(?:^|;)\s*connect-src ([^;]*)/', (string) $this->get('/')->headers->get('Content-Security-Policy'), $m);
    expect(trim($m[1] ?? ''))->toBe("'self'");
});

it('asks to upgrade insecure requests only over https', function () {
    // A plain-http origin (local, a self-host without TLS) would have every
    // asset rewritten to an https:// that doesn't answer (CONTRATO-F3 §0.1 item 8).
    expect($this->get('http://localhost/')->headers->get('Content-Security-Policy'))
        ->not->toContain('upgrade-insecure-requests')
        ->and($this->get('https://localhost/')->headers->get('Content-Security-Policy'))
        ->toEndWith('; upgrade-insecure-requests');
});

it('does not advertise HSTS over plain http', function () {
    $response = $this->get('/');

    expect($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('keeps the .htaccess CSP in sync with the middleware CSP', function () {
    // On LiteSpeed the web server strips the PHP-sent CSP (Force-HTTPS), so it is
    // re-asserted in public/.htaccess. The two must match or prod silently weakens.
    // Compared as production runs it: https, SSO on against the production
    // issuer, the default beacon hub.
    config()->set('nexo-sso.enabled', true);
    config()->set('nexo-sso.issuer', 'https://nexoid.alvarocdev.com');

    $middlewareCsp = $this->get('https://localhost/')->headers->get('Content-Security-Policy');

    $htaccess = file_get_contents(public_path('.htaccess'));
    preg_match('/Header always set Content-Security-Policy "([^"]*)"/', $htaccess, $m);

    expect($m[1] ?? null)->not->toBeNull()
        ->and($m[1])->toBe($middlewareCsp);
});
