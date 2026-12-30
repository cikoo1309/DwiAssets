<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->orderBy('name')->orderBy('id')->paginate(15),
        ]);
    }

    public function store(StoreUserRequest $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $activityLogger): void {
            $user = User::create([
                ...Arr::except($validated, ['password']),
                'email' => Str::uuid().'@local.invalid',
                'password' => $validated['password'],
                'status' => 'aktif',
            ]);

            $activityLogger->record($request->user(), 'user.created', $user, 'Akun pengguna dibuat.');
        });

        return to_route('admin.users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $leavingAdminRole = $user->role === User::ROLE_ADMIN
            && $user->status === 'aktif'
            && $validated['role'] !== User::ROLE_ADMIN;

        DB::transaction(function () use ($leavingAdminRole, $user, $validated, $request, $activityLogger): void {
            if ($leavingAdminRole) {
                $this->ensureAnotherActiveAdminExists($user, 'role');
            }

            $attributes = Arr::except($validated, ['password']);

            if (filled($validated['password'] ?? null)) {
                $attributes['password'] = $validated['password'];
            }

            $user->update($attributes);
            $activityLogger->record($request->user(), 'user.updated', $user, 'Data pengguna diperbarui.');
        });

        return to_route('admin.users.index')->with('status', 'Data pengguna berhasil diperbarui.');
    }

    public function deactivate(
        Request $request,
        User $user,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'status' => 'Akun yang sedang digunakan tidak dapat dinonaktifkan.',
            ]);
        }

        DB::transaction(function () use ($user, $request, $activityLogger): void {
            if ($user->role === User::ROLE_ADMIN && $user->status === 'aktif') {
                $this->ensureAnotherActiveAdminExists($user, 'status');
            }

            $user->update(['status' => 'nonaktif']);
            $activityLogger->record($request->user(), 'user.deactivated', $user, 'Akun pengguna dinonaktifkan.');
        });

        return to_route('admin.users.index')->with('status', 'Akun pengguna dinonaktifkan.');
    }

    public function activate(
        Request $request,
        User $user,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        DB::transaction(function () use ($user, $request, $activityLogger): void {
            $user->update(['status' => 'aktif']);
            $activityLogger->record($request->user(), 'user.activated', $user, 'Akun pengguna diaktifkan.');
        });

        return to_route('admin.users.index')->with('status', 'Akun pengguna diaktifkan.');
    }

    private function ensureAnotherActiveAdminExists(User $user, string $errorField): void
    {
        $anotherAdminExists = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('status', 'aktif')
            ->whereKeyNot($user->getKey())
            ->exists();

        if (! $anotherAdminExists) {
            throw ValidationException::withMessages([
                $errorField => 'Minimal satu akun administrator aktif harus dipertahankan.',
            ]);
        }
    }
}
