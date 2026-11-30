<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->get('admin_authenticated') === true) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $password = $credentials['password'];

        $accounts = (array) config('admin.accounts', []);
        $matched = $accounts[$email] ?? null;

        $valid = is_array($matched) && $this->verifyPassword($password, (string) ($matched['password'] ?? ''));

        if (! $valid) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Tài khoản hoặc mật khẩu không đúng.']);
        }

        $request->session()->regenerate();
        $request->session()->put('admin_authenticated', true);
        $request->session()->put('admin_email', $email);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['admin_authenticated', 'admin_email']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function verifyPassword(string $input, string $configured): bool
    {
        if ($configured === '') {
            return false;
        }

        if (str_starts_with($configured, '$2y$') || str_starts_with($configured, '$argon2')) {
            return Hash::check($input, $configured);
        }

        return hash_equals($configured, $input);
    }
}
