<div>
    <div class="bar">
        <h1 style="margin:0">Users</h1>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name or email" style="min-width:240px">
        <span class="grow"></span>
        @can('users.create')<button class="primary" wire:click="create">New user</button>@endcan
    </div>

    @if ($message)<div class="flash">{{ $message }}</div>@endif
    @if ($problem)<div class="flash error">{{ $problem }}</div>@endif

    @if ($showForm)
        <form class="card" wire:submit="save" autocomplete="off">
            <h2 style="font-size:16px;margin:0 0 12px">{{ $editingId ? 'Edit user' : 'New user' }}</h2>
            <div class="grid">
                <div>
                    <label for="u-name">Name</label>
                    <input id="u-name" type="text" wire:model="name">
                    @error('name')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="u-email">Email</label>
                    <input id="u-email" type="email" wire:model="email" autocomplete="off">
                    @error('email')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="u-role">Role</label>
                    <select id="u-role" wire:model="role">
                        @foreach ($assignable as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                    </select>
                    @error('role')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="u-pass">{{ $editingId ? 'New password (leave blank to keep)' : 'Password' }}</label>
                    <input id="u-pass" type="password" wire:model="password" autocomplete="new-password">
                    @error('password')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="u-pass2">Repeat password</label>
                    <input id="u-pass2" type="password" wire:model="password_confirmation" autocomplete="new-password">
                </div>
            </div>
            <div class="bar" style="margin:12px 0 0">
                <button class="primary" type="submit">{{ $editingId ? 'Save changes' : 'Create user' }}</button>
                <button type="button" wire:click="cancel">Cancel</button>
                <span class="muted">Passwords are stored hashed and are never shown. At least 8 characters.</span>
            </div>
        </form>
    @endif

    <table>
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Permissions</th><th>Created</th><th></th></tr></thead>
        <tbody>
            @forelse ($users as $u)
                <tr wire:key="user-{{ $u->id }}" @style(['background:var(--hl)' => $u->id === $me])>
                    <td>{{ $u->name }}@if ($u->id === $me) <span class="pill">you</span>@endif</td>
                    <td>{{ $u->email }}</td>
                    <td>
                        @forelse ($u->roles as $r)
                            <span class="pill" @style(['background:var(--warn-pill)' => $r->name === 'Super Admin'])>{{ $r->name }}</span>
                        @empty
                            <span class="muted">no role</span>
                        @endforelse
                    </td>
                    <td>
                        @if ($u->hasRole('Super Admin'))
                            <span class="muted">everything (Gate::before)</span>
                        @else
                            <details>
                                <summary style="cursor:pointer">{{ $u->getAllPermissions()->count() }} permissions</summary>
                                <div class="muted" style="font-size:12px;max-width:360px">{{ $u->getAllPermissions()->pluck('name')->join(', ') ?: 'none' }}</div>
                            </details>
                        @endif
                    </td>
                    <td style="white-space:nowrap">{{ $u->created_at?->format('Y-m-d') }}</td>
                    <td class="actions">
                        @can('users.edit')<button wire:click="edit({{ $u->id }})" @disabled($u->id === $me)>Edit</button>@endcan
                        @can('users.delete')<button class="danger" wire:click="delete({{ $u->id }})" wire:confirm="Delete {{ $u->name }}? This cannot be undone." @disabled($u->id === $me)>Delete</button>@endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No users match.</td></tr>
            @endforelse
        </tbody>
    </table>

    <details class="card" style="margin-top:18px" open>
        <summary style="cursor:pointer;font-weight:600">Roles and permissions <span class="muted" style="font-weight:400">· what each role is allowed to do (Spatie)</span></summary>
        <p class="muted" style="margin:10px 0">A user gets permissions through their role. Every page and every button action checks the permission on the server. Super Admin has no list: a single rule lets it through every check.</p>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Permission</th>
                        @foreach ($roles as $r)<th style="text-align:center">{{ $r->name }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissions as $perm)
                        <tr>
                            <td><code>{{ $perm }}</code></td>
                            @foreach ($roles as $r)
                                <td style="text-align:center">
                                    @if ($r->name === 'Super Admin' || $r->permissions->contains('name', $perm))
                                        <span style="color:var(--good)" title="allowed">&#10003;</span>
                                    @else
                                        <span class="muted" title="not allowed">-</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
