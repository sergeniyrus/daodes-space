<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:users,name'],
            'password' => ['required', 'string', 'min:8', 'max:30', 'confirmed', Rules\Password::defaults()],
            'agreeToTerms' => ['required', 'accepted'],
        ], [
            'agreeToTerms.required' => __('registration.agree_required'),
            'agreeToTerms.accepted' => __('registration.agree_required'),
        ]);

        $request->session()->put('pending_user', [
            'name' => $validated['name'],
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()->route('seed.index');
    }
}
