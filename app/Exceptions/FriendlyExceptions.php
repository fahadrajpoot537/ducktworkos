<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class FriendlyExceptions
{
    public function __invoke(Throwable $exception, Request $request): ?Response
    {
        if ($this->passthrough($exception)) {
            return null;
        }

        if ($request->isMethod('GET') && config('app.debug') === true && app()->environment('local')) {
            return null;
        }

        $reference = $this->reference();
        Log::error('request.failed', [
            'reference' => $reference,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'company_id' => $request->user()?->getAttribute('company_id'),
            'route' => $request->route()?->getName(),
            'exception' => $exception::class,
        ]);

        if ($this->isWrite($request)) {
            return back()->with('error', 'We could not save your changes. Nothing was saved.')->with('error_reference', $reference);
        }

        RenderInertiaErrors::ensureShared($request);

        return Inertia::render('Errors/Show', [
            'status' => 500,
            'message' => 'Something went wrong. The request did not finish. Try again in a moment.',
            'reference' => $reference,
        ])->toResponse($request)->setStatusCode(500);
    }

    private function passthrough(Throwable $exception): bool
    {
        if ($exception instanceof ValidationException || $exception instanceof AuthenticationException || $exception instanceof AuthorizationException || $exception instanceof ModelNotFoundException || $exception instanceof TokenMismatchException) {
            return true;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return in_array($exception->getStatusCode(), [401, 403, 404, 419, 429, 503], true);
        }

        return false;
    }

    private function isWrite(Request $request): bool
    {
        return in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    private function reference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = 'ERR-';

        for ($i = 0; $i < 5; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
