<div style="max-width:380px; margin:40px auto">
    <h1>Sign in</h1>
    <form class="card" wire:submit="login">
        @if ($error) <div class="flash error">{{ $error }}</div> @endif
        <div style="margin-bottom:10px"><label>Email</label><input type="email" wire:model="email" autocomplete="username" style="width:100%">@error('email')<div class="err">{{ $message }}</div>@enderror</div>
        <div style="margin-bottom:10px"><label>Password</label><input type="password" wire:model="password" autocomplete="current-password" style="width:100%">@error('password')<div class="err">{{ $message }}</div>@enderror</div>
        <div style="margin-bottom:12px"><label style="display:inline"><input type="checkbox" wire:model="remember"> Remember me</label></div>
        <button type="submit" class="primary">Sign in</button>
    </form>
</div>
