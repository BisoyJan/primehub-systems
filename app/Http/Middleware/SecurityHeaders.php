<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Add browser security headers to every response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ([
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => $this->buildContentSecurityPolicy($request),
        ] as $header => $value) {
            if (! $response->headers->has($header)) {
                $response->headers->set($header, $value);
            }
        }

        if (($request->isSecure() || $request->secure() || app()->environment('production'))
            && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    protected function buildContentSecurityPolicy(Request $request): string
    {
        // Nager.Date powers the dashboard holiday calendar (CalendarWithHolidays.tsx).
        $connectSources = "'self' https://date.nager.at";
        $scriptSources = "'self' 'unsafe-inline' 'unsafe-eval'";

        if (config('app.env') === 'local' || ! $request->isSecure()) {
            // Vite picks the next free port (5173+) when the default is taken.
            $viteHosts = collect(range(5173, 5180))
                ->flatMap(fn (int $port) => [
                    "http://localhost:{$port}",
                    "ws://localhost:{$port}",
                    "http://127.0.0.1:{$port}",
                    "ws://127.0.0.1:{$port}",
                ])
                ->implode(' ');

            $connectSources .= ' '.$viteHosts;
            $scriptSources .= ' '.$viteHosts;

            // Local Reverb daemon (Echo connects straight to it; in production
            // nginx proxies /app/* on the same origin so 'self' covers it).
            $connectSources .= ' '.$this->localReverbHosts();
        }

        $basePolicy = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "script-src {$scriptSources}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "img-src 'self' data: blob:",
            "font-src 'self' data: https://fonts.gstatic.com",
            "connect-src {$connectSources}",
            "media-src 'self'",
            "worker-src 'self' blob:",
        ]);

        if ($request->isSecure() || app()->environment('production')) {
            return $basePolicy.'; upgrade-insecure-requests';
        }

        return $basePolicy;
    }

    protected function localReverbHosts(): string
    {
        $options = (array) config('broadcasting.connections.reverb.options', []);
        $host = $options['host'] ?? 'localhost';
        $port = (int) ($options['port'] ?? 8080);
        $hosts = array_unique([$host, 'localhost', '127.0.0.1']);

        return collect($hosts)
            ->flatMap(fn (string $h) => ["ws://{$h}:{$port}", "wss://{$h}:{$port}"])
            ->implode(' ');
    }
}
