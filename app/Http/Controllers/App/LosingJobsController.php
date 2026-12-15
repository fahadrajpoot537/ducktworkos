<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Services\Operations\LosingJobs;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LosingJobsController extends Controller
{
    public function index(Request $request, LosingJobs $jobs): Response
    {
        $this->authorize('report', Project::class);
        $user = $request->user();
        $company = $user instanceof User ? Company::query()->find($user->company_id) : null;

        if (! $company instanceof Company) {
            abort(404);
        }

        $kind = $request->string('kind')->toString();
        $customer = $request->string('customer')->toString();
        $rows = array_values(array_filter(
            $jobs->rows($company),
            static function (array $row) use ($kind, $customer): bool {
                if ($kind !== '' && $row['kind'] !== $kind) {
                    return false;
                }

                return $customer === '' || $row['customer_ulid'] === $customer;
            },
        ));

        return Inertia::render('App/Reports/JobsLosingMoney', [
            'rows' => $rows,
            'filters' => ['kind' => $kind, 'customer' => $customer],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
        ]);
    }
}
