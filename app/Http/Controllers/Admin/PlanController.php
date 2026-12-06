<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\Plan;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlanController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Plan::class);
        $search = $request->string('search')->trim()->toString();

        $plans = Plan::query()
            ->select(['id', 'ulid', 'name', 'slug', 'currency', 'price_per_seat_cents', 'billing_interval', 'min_seats', 'max_seats', 'is_active', 'is_public', 'sort_order', 'deleted_at'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('sort_order')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Plan $plan): array => $this->row($plan));

        return Inertia::render('Admin/Plans/Index', [
            'plans' => $plans,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Plan::class);

        return Inertia::render('Admin/Plans/Form', ['plan' => null]);
    }

    public function store(PlanRequest $request, AuditLogger $audit): RedirectResponse
    {
        $plan = Plan::query()->create($this->payload($request));
        $audit->log('plans.created', 'Created a plan.', $plan, ['slug' => $plan->slug]);

        return to_route('admin.plans.index')->with('success', 'Plan created.');
    }

    public function edit(Plan $plan): Response
    {
        $this->authorize('update', $plan);

        return Inertia::render('Admin/Plans/Form', ['plan' => $this->form($plan)]);
    }

    public function update(PlanRequest $request, Plan $plan, AuditLogger $audit): RedirectResponse
    {
        $before = $plan->price_per_seat_cents;
        $plan->update($this->payload($request));
        $audit->log('plans.updated', 'Updated a plan.', $plan, [
            'slug' => $plan->slug,
            'previous_price_per_seat_cents' => $before,
            'price_per_seat_cents' => $plan->price_per_seat_cents,
        ]);

        return to_route('admin.plans.index')->with('success', 'Plan updated.');
    }

    public function destroy(Plan $plan, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $plan);
        $plan->delete();
        $audit->log('plans.archived', 'Archived a plan.', $plan, ['slug' => $plan->slug]);

        return back()->with('success', 'Plan archived.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PlanRequest $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->safe()->only([
            'name',
            'slug',
            'description',
            'currency',
            'price_per_seat_cents',
            'billing_interval',
            'min_seats',
            'max_seats',
            'trial_days',
            'grace_days',
            'is_active',
            'is_public',
            'sort_order',
            'features',
        ]);
        $data['currency'] = strtoupper((string) $data['currency']);
        $data['features'] = array_values($data['features'] ?? []);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Plan $plan): array
    {
        return [
            'ulid' => $plan->ulid,
            'name' => $plan->name,
            'slug' => $plan->slug,
            'currency' => $plan->currency,
            'price_per_seat_cents' => $plan->price_per_seat_cents,
            'price' => Money::ofCents($plan->price_per_seat_cents)->format(strtoupper($plan->currency)),
            'billing_interval' => $plan->billing_interval->value,
            'min_seats' => $plan->min_seats,
            'max_seats' => $plan->max_seats,
            'is_active' => $plan->is_active,
            'is_public' => $plan->is_public,
            'sort_order' => $plan->sort_order,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function form(Plan $plan): array
    {
        return [
            ...$this->row($plan),
            'description' => $plan->description,
            'trial_days' => $plan->trial_days,
            'grace_days' => $plan->grace_days,
            'features' => $plan->features,
        ];
    }
}
