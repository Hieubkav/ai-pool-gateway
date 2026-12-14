<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class TokenAdminController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['required', 'string', 'max:80'],
        ]);

        $user = User::firstOrCreate(
            ['email' => 'api@local.test'],
            [
                'name' => 'API Client',
                'password' => Str::random(32),
            ],
        );

        $token = $user->createToken($validated['token_name']);

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'tokens')
            ->with('new_api_token', $token->plainTextToken)
            ->with('success', "Đã tạo API Token [{$validated['token_name']}]. Hãy copy ngay, hệ thống chỉ hiển thị 1 lần.");
    }

    public function destroy(int $id): RedirectResponse
    {
        PersonalAccessToken::query()->whereKey($id)->delete();

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'tokens')
            ->with('success', 'Đã thu hồi API Token.');
    }
}
