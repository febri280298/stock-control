<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Kelola user. Semua route-nya khusus admin (role:admin di routes/api.php).
// Aturan keselamatan: admin tidak boleh menonaktifkan / mengubah role dirinya sendiri,
// jadi selalu ada minimal 1 admin aktif (yaitu admin yang sedang login).
class UserController extends Controller
{
    private const ROLES = ['admin', 'pcd', 'marketing', 'user'];

    public function index()
    {
        return response()->json(
            User::orderByDesc('is_active')->orderBy('name')->get()->map(fn ($u) => $this->format($u))
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100', 'unique:users,name'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'role'     => ['required', Rule::in(self::ROLES)],
            'password' => ['required', 'string', 'min:6', 'max:100'],
        ], [
            'name.unique'  => 'Username sudah dipakai user lain.',
            'email.unique' => 'Email sudah dipakai user lain.',
            'password.min' => 'Password minimal 6 karakter.',
        ]);

        $user = new User();
        $user->name      = trim($data['name']);
        $user->email     = trim($data['email']);
        $user->role      = $data['role'];
        $user->password  = $data['password']; // di-hash otomatis oleh cast 'hashed' di model User
        $user->is_active = true;
        $user->save();

        ActivityLogger::log($request, 'user_create', 'User', $user->id,
            "Membuat user {$user->name} (role {$user->role})");

        return response()->json($this->format($user), 201);
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $data = $request->validate([
            'name'  => ['required', 'string', 'max:100', Rule::unique('users', 'name')->ignore($user->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role'  => ['required', Rule::in(self::ROLES)],
        ], [
            'name.unique'  => 'Username sudah dipakai user lain.',
            'email.unique' => 'Email sudah dipakai user lain.',
        ]);

        $isSelf      = $user->id === $request->user()->id;
        $roleChanged = $data['role'] !== $user->role;

        if ($isSelf && $roleChanged) {
            return response()->json(['message' => 'Kamu tidak bisa mengubah role akunmu sendiri.'], 422);
        }

        $before = "{$user->name} / {$user->email} / {$user->role}";
        $user->name  = trim($data['name']);
        $user->email = trim($data['email']);
        $user->role  = $data['role'];
        $user->save();

        // Role berubah -> paksa login ulang supaya role di browser user itu ikut ter-update
        if ($roleChanged) {
            $user->tokens()->delete();
        }

        ActivityLogger::log($request, 'user_update', 'User', $user->id,
            "Mengubah user: {$before} -> {$user->name} / {$user->email} / {$user->role}");

        return response()->json($this->format($user));
    }

    public function resetPassword(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:6', 'max:100'],
        ], ['password.min' => 'Password minimal 6 karakter.']);

        $user->password = $data['password'];
        $user->save();

        // Sesi lama ditutup. Kalau admin mereset password dirinya sendiri, sesi yang sedang dipakai tetap hidup.
        $tokens = $user->tokens();
        if ($user->id === $request->user()->id) {
            $tokens->where('id', '!=', $request->user()->currentAccessToken()->id);
        }
        $tokens->delete();

        // Password sengaja TIDAK dicatat di audit log
        ActivityLogger::log($request, 'user_reset_password', 'User', $user->id,
            "Mereset password user {$user->name}");

        return response()->json(['message' => "Password {$user->name} berhasil direset."]);
    }

    public function toggleActive(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Kamu tidak bisa menonaktifkan akunmu sendiri.'], 422);
        }

        $user->is_active = !$user->is_active;
        $user->save();

        if (!$user->is_active) {
            $user->tokens()->delete(); // langsung keluar dari semua sesi
        }

        ActivityLogger::log($request, $user->is_active ? 'user_activate' : 'user_deactivate', 'User', $user->id,
            ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . " user {$user->name}");

        return response()->json($this->format($user));
    }

    private function format(User $u): array
    {
        return [
            'id'            => $u->id,
            'name'          => $u->name,
            'email'         => $u->email,
            'role'          => $u->role ?? 'user',
            'is_active'     => $u->is_active !== false,
            'last_login_at' => optional($u->last_login_at)->toDateTimeString(),
        ];
    }
}
