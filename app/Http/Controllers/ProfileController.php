<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use RuntimeException;

class ProfileController extends Controller
{
    public function show(): View
    {
        $user = Auth::user()->load(['division', 'department', 'position', 'roles']);
        return view('profile.show', compact('user'));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:25'],
            'current_password' => [
                'nullable',
                'required_with:new_password',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $input = (string) $value;
                    $trimmed = trim($input);
                    $stored = (string) $user->password;

                    $isPlainMatch = $stored === $input
                        || $stored === $trimmed
                        || strcasecmp($stored, $trimmed) === 0;

                    if ($isPlainMatch) {
                        return;
                    }

                    $algoInfo = password_get_info($stored);
                    $isHashed = ($algoInfo['algo'] ?? 0) !== 0 && ($algoInfo['algo'] ?? null) !== null;

                    if ($isHashed) {
                        try {
                            if (Hash::check($trimmed, $stored) || Hash::check($input, $stored)) {
                                return;
                            }
                        } catch (RuntimeException) {
                            // Fall through to validation failure instead of throwing 500
                        }
                    }

                    $fail('Kata sandi saat ini tidak sesuai.');
                },
            ],
            'new_password' => ['nullable', 'min:6', 'confirmed'],
        ]);

        if (array_key_exists('phone', $validated) && $validated['phone'] !== null) {
            $user->phone = $validated['phone'];
        }

        if (!empty($validated['new_password'])) {
            $user->password = $validated['new_password'];
            AuditLog::log(action: 'CHANGE_PASSWORD', notes: "Pengguna {$user->name} memperbarui kata sandi.");
        }

        $user->save();

        return back()->with('success', 'Profil Anda berhasil diperbarui.');
    }
}
