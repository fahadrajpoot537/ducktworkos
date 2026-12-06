<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class QrController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 404);

        $equipment = Equipment::query()->withoutGlobalScopes()->where('qr_token', $token)->first();
        $companyId = $user->getAttributes()['company_id'] ?? null;

        if (! $equipment instanceof Equipment || $equipment->trashed() || ! is_numeric($companyId) || (int) $equipment->getAttributes()['company_id'] !== (int) $companyId) {
            abort(404);
        }

        abort_unless($user->can('view', $equipment), 404);

        return to_route('app.equipment.show', $equipment);
    }
}
