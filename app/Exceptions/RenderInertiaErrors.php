<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\User;
use App\Support\Billing\BillingSuspensionAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RenderInertiaErrors
{
    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        $content = $response->getContent();

        if (is_string($content) && str_contains($content, 'Errors\\/Show')) {
            return $response;
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $response;
        }

        $status = $response->getStatusCode();

        if (! in_array($status, [403, 404, 419, 429, 500, 503], true)) {
            return $response;
        }

        if ($status === 500 && config('app.debug') === true) {
            return $response;
        }

        return Inertia::render('Errors/Show', [
            'status' => $status,
            'message' => $this->message($status),
            'billing_href' => $this->billingHref($request, $status),
        ])->toResponse($request)->setStatusCode($status);
    }

    private function message(int $status): string
    {
        return match ($status) {
            403 => 'Your account does not have access to this part of Ductworkos.',
            404 => 'The link may be out of date, or the record is not in this company.',
            419 => 'Your session expired. Please refresh and try again.',
            429 => 'Too many requests. Wait a moment and try again.',
            503 => 'Ductworkos is briefly unavailable. Please try again shortly.',
            default => 'Something went wrong. The request did not finish. Try again in a moment.',
        };
    }

    private function billingHref(Request $request, int $status): ?string
    {
        $user = $request->user();

        if ($status !== 403 || ! $user instanceof User || ! $user->isActive() || $user->company_id === null) {
            return null;
        }

        if (! BillingSuspensionAccess::canOpenBilling($user)) {
            return null;
        }

        return route('app.billing.show');
    }
}
