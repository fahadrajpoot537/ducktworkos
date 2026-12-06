<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ScanController extends Controller
{
    public function create(Request $request): Response
    {
        abort_unless($request->user()?->can('viewAny', Equipment::class) ?? false, 403);

        return Inertia::render('App/Scan/Index');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('viewAny', Equipment::class) ?? false, 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:500'],
        ]);
        $token = $this->token($data['code']);
        $user = $request->user();

        if (! is_string($token)) {
            return back()->with('error', 'That code was not recognized.');
        }

        $equipment = Equipment::query()->withoutGlobalScopes()->where('qr_token', $token)->first();
        $companyId = $user->getAttributes()['company_id'] ?? null;

        if (! $equipment instanceof Equipment || $equipment->trashed() || ! is_numeric($companyId) || (int) $equipment->getAttributes()['company_id'] !== (int) $companyId || ! $user->can('view', $equipment)) {
            return back()->with('error', 'That code was not recognized.');
        }

        return to_route('app.equipment.show', $equipment);
    }

    private function token(string $code): ?string
    {
        $code = trim($code);

        if (str_starts_with($code, 'http://') || str_starts_with($code, 'https://')) {
            $host = parse_url($code, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $path = parse_url($code, PHP_URL_PATH);

            if (! is_string($host) || ! is_string($appHost) || strcasecmp($host, $appHost) !== 0 || ! is_string($path)) {
                return null;
            }

            if (preg_match('#/q/([A-Fa-f0-9]{32,})$#', $path, $matches) !== 1) {
                return null;
            }

            return $matches[1];
        }

        return preg_match('/^[A-Fa-f0-9]{32,}$/', $code) === 1 ? $code : null;
    }
}
