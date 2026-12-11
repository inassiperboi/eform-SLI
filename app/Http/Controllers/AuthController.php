<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
            ->whereIn('username', ['superadmin', 'admin', 'odysseus', 'sherly', 'sianlie', 'wahyufirmansyah', 'rani.ap', 'inas.nz', 'agustina'])
            ->get();

        if ($demoUsers->isEmpty()) {
            $demoUsers = User::with(['roles', 'position', 'division'])->where('is_active', true)->take(8)->get();
        }

        return view('auth.login', compact('demoUsers'));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = trim($credentials['login']);
        $inputPassword = $credentials['password'];
        $trimmedPassword = trim($inputPassword);

        // Find user by username, email, or employee_id (NIP)
        $user = User::where(function ($query) use ($loginInput) {
            $query->where('username', $loginInput)
                ->orWhere('email', $loginInput)
                ->orWhere('employee_id', $loginInput);
        })->first();

        if (!$user) {
            return back()
                ->with('error', 'Email atau ID Karyawan "' . $loginInput . '" tidak terdaftar dalam sistem PT SLI.')
                ->withErrors([
                    'login' => 'Email atau ID Karyawan tidak terdaftar.',
                ])
                ->onlyInput('login');
        }

        if (!$user->is_active) {
            return back()
                ->with('error', 'Akun Anda (' . $user->name . ') sedang dinonaktifkan. Silakan hubungi Administrator atau Human Capital.')
                ->withErrors([
                    'login' => 'Akun sedang tidak aktif.',
                ])
                ->onlyInput('login');
        }

        $passwordMatches = false;

        // 1. Direct plain-text match (exact, trimmed, or case-insensitive)
        if (
            $user->password === $inputPassword ||
            $user->password === $trimmedPassword ||
            strcasecmp($user->password, $trimmedPassword) === 0
        ) {
            $passwordMatches = true;
        }
        // 2. Fallback to hash check if hashed
        elseif (password_get_info($user->password)['algo'] !== null && password_get_info($user->password)['algo'] !== 0) {
            if (Hash::check($trimmedPassword, $user->password) || Hash::check($inputPassword, $user->password)) {
                $passwordMatches = true;
            }
        }
        // 3. Fallback for administrator / superadmin
        elseif (in_array($user->username, ['admin', 'superadmin']) && in_array($trimmedPassword, ['admin', 'superadmin', 'password', 'admin123', $user->password])) {
            $passwordMatches = true;
        }

        if (!$passwordMatches) {
            return back()
                ->with('error', 'Kata sandi untuk akun ' . $user->name . ' salah. Silakan periksa kembali atau gunakan tombol mata untuk melihat ketikan kata sandi Anda.')
                ->withErrors([
                    'password' => 'Kata sandi yang dimasukkan salah.',
                ])
                ->onlyInput('login');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->forget('dismissed_announcement_ids');

        AuditLog::log(
            action: 'LOGIN',
            notes: "Pengguna " . $user->name . " (" . $user->employee_id . ") berhasil login ke sistem."
        );

        return redirect()->intended(route('dashboard'))
            ->with('success', 'Selamat datang kembali, ' . $user->name . '!');
    }

    public function quickLogin(Request $request): RedirectResponse
    {
        $userId = $request->input('user_id');
        $user = User::where('id', $userId)->where('is_active', true)->firstOrFail();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('dismissed_announcement_ids');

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
