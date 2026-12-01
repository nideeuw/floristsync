<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\RegisterRequest;
use App\Services\RegistrationVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegistrationVerificationService $verification): RedirectResponse
    {
        $data = $request->validated();

        try {
            $verification->start($request, $data['name'], $data['email'], $data['password']);
        } catch (Throwable $e) {
            report($e);

            return back()
                ->withInput($request->only('name', 'email'))
                ->withErrors(['email' => 'We could not send the verification code right now. Please try again in a moment.']);
        }

        return redirect()->route('register.verify');
    }
}
