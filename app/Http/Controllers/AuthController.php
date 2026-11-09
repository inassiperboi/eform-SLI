<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $demoUsers = User::with(['roles', 'position', 'division'])
            ->where('is_active', true)
            ->take(6)
            ->get();

        return view('auth.login', compact('demoUsers'));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = $credentials['login'];
        $fieldType = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $attemptCredentials = [
            $fieldType => $loginInput,
            'password' => $credentials['password'],
            'is_active' => true,
        ];

        if (Auth::attempt($attemptCredentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            AuditLog::log(
                action: 'LOGIN',
                notes: "Pengguna " . Auth::user()->name . " (" . Auth::user()->employee_id . ") berhasil login ke sistem."
            );

            return redirect()->intended(route('dashboard'))
                ->with('success', 'Selamat datang kembali, ' . Auth::user()->name . '!');
        }

        return back()->withErrors([
            'login' => 'Kredensial yang diberikan tidak cocok atau akun Anda sedang dinonaktifkan.',
        ])->onlyInput('login');
    }

    public function quickLogin(Request $request): RedirectResponse
    {
        $userId = $request->input('user_id');
        $user = User::where('id', $userId)->where('is_active', true)->firstOrFail();

        Auth::login($user);
        $request->session()->regenerate();

        AuditLog::log(
            action: 'LOGIN',
            notes: "Demo Quick-Login: " . $user->name . " (" . $user->employee_id . ") masuk ke sistem."
        );

        return redirect()->route('dashboard')
            ->with('success', "Login berhasil sebagai {$user->name} ({$user->position?->name})");
    }

    public function logout(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            AuditLog::log(
                action: 'LOGOUT',
                notes: "Pengguna " . Auth::user()->name . " logout dari sistem."
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'Anda telah berhasil keluar dari sistem.');
    }
}
