<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Technician;
use App\Models\User;
use App\Support\Authorization\PermissionCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $term = trim($request->string('q')->toString());

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $allowed = app(PermissionCache::class)->namesFor($user);
        $can = static fn (string $permission): bool => in_array($permission, $allowed, true);
        $results = [];

        if ($can('customers.view')) {
            $customers = Customer::query()
                ->where(function ($query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhere('customer_number', 'like', $like);
                })
                ->orderBy('name')
                ->limit(5)
                ->get(['ulid', 'name', 'email', 'customer_number']);

            foreach ($customers as $customer) {
                $results[] = [
                    'type' => 'Customer',
                    'label' => $customer->name,
                    'detail' => $customer->email ?: ($customer->getAttribute('customer_number') ?: 'Customer'),
                    'href' => '/app/customers/'.$customer->ulid,
                ];
            }
        }

        if ($can('equipment.view')) {
            $equipment = Equipment::query()
                ->where(function ($query) use ($like): void {
                    $query->where('manufacturer', 'like', $like)
                        ->orWhere('model', 'like', $like)
                        ->orWhere('serial_number', 'like', $like)
                        ->orWhere('unit_tag', 'like', $like);
                })
                ->orderBy('manufacturer')
                ->limit(5)
                ->get(['ulid', 'manufacturer', 'model', 'serial_number', 'unit_tag']);

            foreach ($equipment as $unit) {
                $label = trim($unit->manufacturer.' '.($unit->model ?? ''));
                $results[] = [
                    'type' => 'Equipment',
                    'label' => $label !== '' ? $label : 'Equipment',
                    'detail' => $unit->unit_tag ?: ($unit->serial_number ?: 'Equipment'),
                    'href' => '/app/equipment/'.$unit->ulid,
                ];
            }
        }

        if ($can('technicians.view')) {
            $technicians = Technician::query()
                ->where(function ($query) use ($like): void {
                    $query->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('employee_code', 'like', $like);
                })
                ->orderBy('first_name')
                ->limit(5)
                ->get(['ulid', 'first_name', 'last_name', 'email', 'employee_code']);

            foreach ($technicians as $technician) {
                $results[] = [
                    'type' => 'Technician',
                    'label' => trim($technician->first_name.' '.$technician->last_name),
                    'detail' => $technician->email ?: ($technician->employee_code ?: 'Technician'),
                    'href' => '/app/technicians/'.$technician->ulid,
                ];
            }
        }

        if ($can('users.manage')) {
            $people = User::query()
                ->where(function ($query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                })
                ->orderBy('name')
                ->limit(5)
                ->get(['ulid', 'name', 'email']);

            foreach ($people as $person) {
                $results[] = [
                    'type' => 'User',
                    'label' => $person->name,
                    'detail' => $person->email,
                    'href' => '/app/users?search='.urlencode($person->name),
                ];
            }
        }

        return response()->json(['results' => $results]);
    }
}
