<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $this->ensureAccountCanOperate();

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Una cuenta puede autenticarse solo si su registro del directorio está
     * activo y tiene un rol asignado.
     *
     * Las cuentas inactivas se validan primero: si además perdieron su rol,
     * el mensaje mostrado es el de inactividad (al reactivarlas se pedirá el rol).
     *
     * @throws ValidationException
     */
    private function ensureAccountCanOperate(): void
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return;
        }

        $message = null;

        if (! $user->isAccountActive()) {
            $message = 'Tu cuenta está inactiva. Contacta al administrador de la promotoría.';
        } elseif ($user->requiresRoleAssignment()) {
            $message = 'Tu cuenta no tiene un rol asignado. Contacta al administrador.';
        }

        if ($message === null) {
            return;
        }

        Auth::guard('web')->logout();

        throw ValidationException::withMessages(['email' => $message]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
