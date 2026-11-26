<?php

namespace App\Http\Middleware;

use App\Services\NexoSso\NexoSsoService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Attach security headers and a self-contained Content-Security-Policy to
     * every web response. The policy allows only same-origin resources (no CDNs,
     * no external fonts) — matching the project's zero-external-requests rule.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ($this->headers($request) as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /** @return array<string, string> */
    private function headers(Request $request): array
    {
        $headers = [
            'Content-Security-Policy' => $this->contentSecurityPolicy($request),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'X-XSS-Protection' => '0',
        ];

        // Instruct browsers to stay on HTTPS once the site is served securely.
        if ($request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $headers;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        // Alpine evaluates directive expressions at runtime, which needs
        // 'unsafe-eval'; inline styles power per-business theming and stat bars.
        // The only inline <script> is the FOUC-free theme-init (partials/theme-init);
        // it is allow-listed by its exact sha256 hash — no 'unsafe-inline' for scripts.
        // If you edit that snippet, recompute the hash (and mirror it in public/.htaccess).
        $script = "'self' 'unsafe-eval' 'sha256-QY4re+NFw+ChK0c8H/EaTpktoUisSWU0fL7V6J43umM='";
        $style = "'self' 'unsafe-inline'";
        $connect = "'self'";

        // The one permitted external host: the hub the opt-in cookieless
        // pageview beacon posts to (templates/nexo-ui/beacon). It only fires
        // when NEXO_BEACON_ENABLED renders the beacon metas on the tool chrome;
        // the permission is harmless otherwise. The origin comes from
        // NEXO_BEACON_ENDPOINT, never a fixed host, so a local or self-hosted
        // hub is not blocked (BeaconClientTest). Mirror in .htaccess, which
        // carries the production default (https://nexotools.alvarocdev.com).
        if (($hub = $this->beaconOrigin()) !== null) {
            $connect .= " {$hub}";
        }

        // Allow the Vite dev server (and its websocket) while running HMR locally.
        if ($dev = $this->viteDevServer()) {
            $script .= " {$dev}";
            $style .= " {$dev}";
            $connect .= " {$dev} ".preg_replace('#^http#', 'ws', $dev);
        }

        // Forms hand the browser to Nexo ID when SSO is on: «Cerrar sesión» is a
        // POST that redirects to its end_session, and Chrome applies
        // form-action to every redirect after a submit — with 'self' alone the
        // hop was dropped, nothing happened on screen and Nexo ID stayed signed
        // in (H-nexoagenda-01). Only the issuer's origin is added, only while
        // SSO is on. Mirror in .htaccess (CspFormActionTest).
        $formAction = "'self'";
        if (config('nexo-sso.enabled') && ($issuer = NexoSsoService::issuerOrigin()) !== null) {
            $formAction .= ' '.$issuer;
        }

        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action {$formAction}",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "img-src 'self' data:",
            "font-src 'self'",
            "script-src {$script}",
            "style-src {$style}",
            "connect-src {$connect}",
        ];

        // Only over HTTPS (CONTRATO-F3 §0.1 item 8): on a plain-http origin —
        // a local instance, a self-host behind no TLS — it would upgrade every
        // asset to an https:// that doesn't answer and the page loads bare.
        // Production is always https, so public/.htaccess carries it.
        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /** scheme://host[:port] of an absolute beacon endpoint on another origin, or null. */
    private function beaconOrigin(): ?string
    {
        $parts = parse_url((string) config('nexo.beacon.endpoint', ''));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $origin = strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');

        return $origin === rtrim(strtolower((string) url('/')), '/') ? null : $origin;
    }

    private function viteDevServer(): ?string
    {
        $hotFile = public_path('hot');

        if (! app()->environment('local') || ! is_file($hotFile)) {
            return null;
        }

        $url = trim((string) file_get_contents($hotFile));

        return $url === '' ? null : rtrim($url, '/');
    }
}
