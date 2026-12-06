<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Invitations\AcceptInvitationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\Invitation;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class AcceptInvitationController extends Controller
{
    public function create(Request $request, string $invitation): Response
    {
        abort_unless($request->hasValidSignature(), 403);
        $invitation = $this->invitation($invitation);

        return Inertia::render('Auth/AcceptInvite', [
            'email' => $invitation->email,
            'role' => $invitation->role,
            'token' => $request->string('token')->toString(),
            'open' => $invitation->isOpen(),
        ]);
    }

    public function store(AcceptInvitationRequest $request, string $invitation, AcceptInvitationAction $action): RedirectResponse
    {
        $invitation = $this->invitation($invitation);
        /** @var array{token: string, name: string, email: string, password: string} $data */
        $data = $request->validated();
        $user = $action->execute($invitation, $data['token'], $data['name'], $data['email'], $data['password']);

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('app.dashboard')->with('success', 'Welcome to Ductworkos.');
    }

    private function invitation(string $ulid): Invitation
    {
        $invitation = Invitation::withoutGlobalScope(CompanyScope::class)->where('ulid', $ulid)->firstOrFail();

        return $invitation;
    }
}
