<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\OrgUnit;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string', // email or phone
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('email', $data['login'])->orWhere('phone', $data['login'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => ['These credentials do not match our records.']]);
        }

        // Long-lived device token: devices may stay offline for weeks.
        $token = $user->createToken($data['device_name'] ?? 'web', ['*'], now()->addDays(180))->plainTextToken;

        return ['token' => $token, 'user' => $this->profile($user)];
    }

    /** Self-registration for faithful: creates a member record and a self-service account. */
    public function register(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email|max:120|unique:users,email',
            'phone' => 'nullable|string|max:30|unique:users,phone',
            'password' => 'required|string|min:8|confirmed',
            'unit_id' => 'required|uuid|exists:org_units,id',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = DB::transaction(function () use ($data) {
            $member = Member::create([
                'unit_id' => $data['unit_id'], 'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
                'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'status' => 'active',
            ]);
            $user = User::create([
                'name' => "{$data['first_name']} {$data['last_name']}", 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'password' => $data['password'], 'member_id' => $member->id, 'home_unit_id' => $data['unit_id'],
            ]);
            RoleAssignment::create(['user_id' => $user->id, 'unit_id' => $data['unit_id'], 'role' => 'member']);

            return $user;
        });

        $token = $user->createToken($data['device_name'] ?? 'web', ['*'], now()->addDays(180))->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->profile($user)], 201);
    }

    public function me(Request $request)
    {
        return $this->profile($request->user());
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /** Public list of churches so faithful can pick their parish when registering. */
    public function churches()
    {
        return OrgUnit::where('is_active', true)->orderBy('level')->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'level']);
    }

    private function profile(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'member_id' => $user->member_id, 'home_unit_id' => $user->home_unit_id,
            'access' => $user->access()->toArray(),
        ];
    }
}
