<?php

namespace App\Http\Controllers;

use App\Models\Nasabah;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user' => ['required', 'string', 'max:120'],
            'pass' => ['required', 'string'],
        ]);

        $user = User::where('name', Str::lower(trim($validated['user'])))->first();

        if (! $user || ! Hash::check($validated['pass'], $user->password)) {
            return response()->json(['error' => 'Nama pengguna atau kata sandi salah.'], 401);
        }

        $abilities = $user->isAdmin() ? ['*'] : ['account'];

        return response()->json([
            'user' => $user->name,
            'role' => $user->role,
            'token' => $user->createToken('web', $abilities, now()->addHours(12))->plainTextToken,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'username' => Str::lower(trim((string) $request->input('username'))),
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:30', Rule::unique('users', 'name')],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'address' => ['required', 'string', 'max:120'],
            'hp' => ['required', 'regex:/^08\d{8,11}$/'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['username'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            Nasabah::create([
                'id' => (int) Nasabah::max('id') + 1,
                'nama' => trim($validated['name']),
                'alamat' => trim($validated['address']),
                'hp' => $validated['hp'],
                'user_id' => $user->id,
            ]);

            return $user;
        });

        return response()->json([
            'user' => $user->name,
            'role' => $user->role,
            'token' => $user->createToken('web', ['account'], now()->addHours(12))->plainTextToken,
        ], 201);
    }
}
