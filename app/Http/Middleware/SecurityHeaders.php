<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class SecurityHeaders
{
    public function __construct(private ExceptionHandler $handler) {}

    public function handle(Request $request, Closure $next): Response
    {
        Inertia::flushShared();

        $nonce = $this->nonce();
        $request->attributes->set('csp_nonce', $nonce);
        app()->instance('csp-nonce', $nonce);
        Vite::useCspNonce($nonce);
        View::share('cspNonce', $nonce);

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->handler->report($exception);
            $response = $this->handler->render($request, $exception);
        }

        $this->apply($request, $response, $nonce);

        return $response;
    }

    private function nonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function apply(Request $request, Response $response, string $nonce): void
    {
        $response->headers->set('Content-Security-Policy', $this->policy($request, $nonce));
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Permissions-Policy',
            'accelerometer=(), camera=(self), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()',
        );
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }

    private function policy(Request $request, string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'", "'strict-dynamic'"];
        $style = ["'self'", "'nonce-{$nonce}'"];
        $font = ["'self'", 'data:'];
        $connect = ["'self'"];

        if ($request->is('/')) {
            $style[] = 'https://fonts.googleapis.com';
            $font[] = 'https://fonts.gstatic.com';
        }

        if (app()->environment('local') && is_file(public_path('hot'))) {
            $script[] = 'http://localhost:5173';
            $script[] = 'http://127.0.0.1:5173';
            $style[] = 'http://localhost:5173';
            $style[] = 'http://127.0.0.1:5173';
            array_push($connect, 'http://localhost:5173', 'http://127.0.0.1:5173', 'ws://localhost:5173', 'ws://127.0.0.1:5173');
        }

        if (app()->environment('local') && $request->is('telescope*', '_debugbar*', 'telescope-toolbar*')) {
            $script[] = "'unsafe-inline'";
            $script[] = "'unsafe-eval'";
            $style[] = "'unsafe-inline'";
        }

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            'font-src '.implode(' ', $font),
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "worker-src 'self'",
            "manifest-src 'self'",
        ];

        if (app()->isProduction()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }
}
