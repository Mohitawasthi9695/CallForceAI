<?php

namespace App\Http\Controllers\Api;

use App\Actions\Audit\LogAuditEventAction;
use App\Actions\Auth\LoginAdminAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function login(Request $request, LoginAdminAction $action, LogAuditEventAction $audit): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $result = $action->execute($data['email'], $data['password']);
        $audit->execute('auth.login', $result['user'], actor: $result['user']);

        return response()->json([
            'token' => $result['token'],
            'user' => $this->profile($result['user']),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    public function logout(Request $request, LogAuditEventAction $audit): Response
    {
        $user = $request->user();
        $audit->execute('auth.logout', $user, actor: $user);
        $user->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'permissions' => array_column($user->role->permissions(), 'value'),
        ];
    }
}
