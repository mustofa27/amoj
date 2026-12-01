<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sso\PolteraSsoClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(PolteraSsoClient $sso): Response
    {
        return Inertia::render('Auth/Login', [
            'ssoEnabled' => $sso->isConfigured(),
            'allowLocalLogin' => (bool) config('sso.allow_local_login', true),
        ]);
    }

    public function store(Request $request, PolteraSsoClient $sso): RedirectResponse
    {
        if ($sso->isConfigured() && ! config('sso.allow_local_login', true)) {
            return redirect()
                ->route('login')
                ->with('error', 'Local password login is disabled. Please sign in with Poltera SSO.');
        }

        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $identifier = trim($validated['identifier']);

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('nim', $identifier)
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => 'Invalid email/NIM or password.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'identifier' => 'This account has been deactivated. Contact your lecturer.',
            ]);
        }

        Auth::login($user, (bool) ($validated['remember'] ?? false));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, PolteraSsoClient $sso): RedirectResponse
    {
        $user = $request->user();
        $wasSsoSession = $request->session()->has('sso.authenticated_at');

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user && $wasSsoSession) {
            $sso->triggerBackchannelLogout($user);
        }

        return redirect()->route('login');
    }
}
