<?php

namespace App\Livewire\Users;

use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * User management: list, create, edit, set role, reset password, delete. Every action checks its own
 * permission on the server. Guard rails: nobody changes or deletes their own account here, only a Super Admin
 * can touch Super Admin accounts or grant that role, and the last Super Admin can never be removed.
 */
class Index extends Component
{
    public string $search = '';
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $email = '';
    public string $role = 'viewer';
    public string $password = '';
    public string $password_confirmation = '';
    public ?string $message = null;
    public ?string $problem = null;

    private function allow(string $ability): void
    {
        abort_unless(auth()->user()?->can("users.$ability"), 403);
    }

    private function actorIsSuper(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    /** Roles the signed-in user may hand out. */
    private function assignableRoles(): array
    {
        return Role::orderBy('id')->pluck('name')
            ->reject(fn ($r) => $r === 'Super Admin' && ! $this->actorIsSuper())
            ->values()->all();
    }

    private function superAdminCount(): int
    {
        return User::role('Super Admin')->count();
    }

    /** Can the signed-in user change or delete this account at all? Returns the reason if not. */
    private function refusal(User $target, string $action): ?string
    {
        if ($target->is(auth()->user())) {
            return $action === 'delete' ? 'You cannot delete your own account.' : 'You cannot change your own account here (it could lock you out).';
        }
        if ($target->hasRole('Super Admin') && ! $this->actorIsSuper()) {
            return 'Only a Super Admin can change or delete a Super Admin account.';
        }
        if ($action === 'delete' && $target->hasRole('Super Admin') && $this->superAdminCount() <= 1) {
            return 'The last Super Admin cannot be deleted.';
        }

        return null;
    }

    public function create(): void
    {
        $this->allow('create');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->allow('edit');
        $user = User::findOrFail($id);
        if ($why = $this->refusal($user, 'edit')) {
            $this->problem = $why;

            return;
        }
        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->getRoleNames()->first() ?? 'viewer';
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->allow($this->editingId ? 'edit' : 'create');
        $this->problem = $this->message = null;

        $roles = $this->assignableRoles();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::in($roles)],
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            if ($why = $this->refusal($user, 'edit')) {
                $this->problem = $why;

                return;
            }
            $user->name = $data['name'];
            $user->email = $data['email'];
            if ($data['password'] !== null && $data['password'] !== '') {
                $user->password = $data['password']; // hashed by the model cast
            }
            $user->save();
            $user->syncRoles([$data['role']]);
            $this->message = "Saved {$user->name}.";
        } else {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->save();
            $user->assignRole($data['role']);
            $this->message = "Created {$user->name} as {$data['role']}.";
        }
        $this->resetForm();
    }

    public function delete(int $id): void
    {
        $this->allow('delete');
        $this->problem = $this->message = null;
        $user = User::findOrFail($id);
        if ($why = $this->refusal($user, 'delete')) {
            $this->problem = $why;

            return;
        }
        $name = $user->name;
        $user->delete();
        $this->message = "Deleted {$name}.";
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset('showForm', 'editingId', 'name', 'email', 'password', 'password_confirmation');
        $this->role = 'viewer';
        $this->resetValidation();
    }

    public function render()
    {
        $this->allow('view');

        // LIKE with "!" as the escape character, so a typed % or _ is searched for literally.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $this->search).'%';
        $users = User::with('roles')->orderBy('name')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [$like])->orWhereRaw("email like ? escape '!'", [$like])))
            ->get();

        $roles = Role::with('permissions')->orderBy('id')->get();

        return view('livewire.users.index', [
            'users' => $users,
            'assignable' => $this->assignableRoles(),
            'roles' => $roles,
            'permissions' => Permission::orderBy('name')->pluck('name'),
            'me' => auth()->id(),
        ])->title('Users');
    }
}
