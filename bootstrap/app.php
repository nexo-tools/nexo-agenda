<?php

use App\Http\Middleware\NexoSsoSilentLogin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\OperatorAlerts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SetLocale::class,
            SecurityHeaders::class,
            // Silent SSO trigger (prompt=none) — pass-through unless NEXO_SSO_ENABLED.
            NexoSsoSilentLogin::class,
        ]);

        // Shared preference cookies (theme + language) are scoped to the parent
        // domain so they cross every ecosystem tool. Each tool has its own APP_KEY,
        // so they must stay UNencrypted to be readable across tools.
        $middleware->encryptCookies(except: ['nexo-lang', 'nexo-theme']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Something broke and nobody is watching: this ecosystem has no error
        // tracker by design (a third party observing users contradicts the
        // product), so the operator hears about it by mail. Deduped by
        // exception identity for 15 minutes, and a queued job only once it
        // gives up — never on an attempt that is retried and then works (a
        // booking mail whose SMTP hiccup the next attempt delivers is not
        // news). The queue half is wired in ->booted() below. See
        // templates/nexo-ops/README.md.
        $exceptions->report(fn (Throwable $e) => OperatorAlerts::report($e));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })
    // The other half of the operator alert: a queued job's attempts are
    // remembered and its final failure is the one that mails. Registered here,
    // not in the exception callback, so the listeners exist before the first
    // job runs whether or not the handler has been resolved yet.
    ->booted(fn (Application $app) => OperatorAlerts::listen($app['events']))
    ->create();
