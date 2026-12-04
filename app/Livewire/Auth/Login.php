<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = false;
    public string $error = '';

    public function login()
    {
        $this->validate(['email' => 'required|email', 'password' => 'required']);

        // 5 attempts per minute per email + IP, so a password cannot be guessed by hammering the form.
        $key = Str::lower($this->email).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key, 60);
            $this->reset('password');
            $this->error = 'These credentials do not match our records.';

            return;
        }

        RateLimiter::clear($key);
        session()->regenerate();
        $this->reset('password');   // the snapshot sent back to the browser must not contain the password

        return $this->redirectIntended('/products', navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login')->title('Sign in');
    }
}
