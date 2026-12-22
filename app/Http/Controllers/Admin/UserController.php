<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();

        return Inertia::render('Admin/Users', [
            'users' => User::query()
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
                ->when($request->string('role')->toString(), fn ($query, $r) => $query->where('role', $r))
                ->orderBy('name')
                ->paginate(15)->withQueryString()
                ->through(fn (User $u) => $u->only('id', 'name', 'email', 'department', 'phone', 'is_active') + [
                    'role' => $u->role->value,
                    'role_label' => $u->role->label(),
                ]),
            'filters' => ['q' => $q, 'role' => $request->string('role')->toString() ?: null],
            'roles' => array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], Role::cases()),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        User::create($request->validated());

        return back()->with('success', 'Pengguna ditambahkan.');
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        if ($user->is($request->user()) && (($data['role'] ?? 'manager') !== Role::Manager->value || ! ($data['is_active'] ?? true))) {
            throw ValidationException::withMessages(['role' => 'Tidak bisa menurunkan peran atau menonaktifkan akun sendiri.']);
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);

        return back()->with('success', 'Pengguna diperbarui.');
    }
}
