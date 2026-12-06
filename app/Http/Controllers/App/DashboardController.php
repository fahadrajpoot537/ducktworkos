<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CompanyDashboard;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(CompanyDashboard $dashboard): Response
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);
        $company = $user->company()->first();
        abort_if($company === null, 404);

        return Inertia::render('App/Dashboard', $dashboard->present($user, $company));
    }
}
