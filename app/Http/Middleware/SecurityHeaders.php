<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Attach defensive HTTP security headers to outgoing responses.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $contentType = (string) $response->headers->get('Content-Type', '');

        if (str_contains($contentType, 'text/html') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $imageOrigins = array_map(
            static fn (string $host): string => 'https://'.strtolower(trim($host)),
            (array) config('anime.external_url_hosts.image', ['cdn.myanimelist.net']),
        );

        $scriptSources = ["'self'"];
        $styleSources = ["'self'"];
        $connectSources = ["'self'"];
        $fontSources = ["'self'", 'data:'];

        if (app()->isLocal() && File::exists(public_path('hot'))) {
            $hotOrigin = trim(File::get(public_path('hot')));

            if ($hotOrigin !== '') {
                $wsOrigin = preg_replace('/^http/i', 'ws', $hotOrigin) ?? $hotOrigin;
                $scriptSources[] = $hotOrigin;
                $scriptSources[] = "'unsafe-inline'";
                $styleSources[] = $hotOrigin;
                $styleSources[] = "'unsafe-inline'";
                $connectSources[] = $hotOrigin;
                $connectSources[] = $wsOrigin;
                $fontSources[] = $hotOrigin;
            }
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', array_unique($scriptSources)),
            'style-src '.implode(' ', array_unique($styleSources)),
            'img-src '.implode(' ', array_unique(["'self'", 'data:', ...$imageOrigins])),
            'font-src '.implode(' ', array_unique($fontSources)),
            'connect-src '.implode(' ', array_unique($connectSources)),
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ]);
    }
}
