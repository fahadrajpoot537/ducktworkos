<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterCompanyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class RegisterCompanyController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(RegisterCompanyRequest $request, RegisterCompanyAction $action): RedirectResponse
    {
        /** @var array{company_name: string, name: string, email: string, password: string} $data */
        $data = $request->validated();
        $user = $action->execute($data['company_name'], $data['name'], $data['email'], $data['password']);

        Auth::login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return to_route('verification.notice');
    }
}
