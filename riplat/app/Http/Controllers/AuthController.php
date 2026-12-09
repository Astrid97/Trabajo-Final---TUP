<?php

namespace App\Http\Controllers;

use App\Mail\PasswordChangedMail;
use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'Ingresá tu correo o nickname.',
            'password.required' => 'Ingresá tu contraseña.',
        ]);

        $field = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL)
            ? 'email'
            : 'username';

        if (! Auth::attempt([
            $field => $credentials['login'],
            'password' => $credentials['password'],
        ], $request->boolean('remember'))) {
            return back()
                ->withErrors(['login' => 'El correo, nickname o contraseña no son correctos.'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        $cuenta = $request->user()->cuenta;

        if (! $cuenta) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['login' => 'La cuenta financiera de este usuario no está configurada.'])
                ->onlyInput('login');
        }

        return redirect()->intended(
            route('dashboard.account', $cuenta->id)
        );
    }

    public function showRegistration(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'username' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'terms' => ['accepted'],
        ], [
            'username.required' => 'Elegí un nickname.',
            'username.alpha_dash' => 'El nickname solo puede contener letras, números, guiones y guiones bajos.',
            'username.unique' => 'Ese nickname ya está en uso.',
            'email.required' => 'Ingresá tu correo electrónico.',
            'email.email' => 'Ingresá un correo electrónico válido.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'terms.accepted' => 'Tenés que aceptar los Términos y Condiciones y la Política de Privacidad para registrarte.',
        ]);

        [$user, $cuenta] = DB::transaction(function () use ($datos): array {
            $user = User::create([
                'username' => $datos['username'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'terms_accepted_at' => now(),
            ]);

            $cuenta = $user->cuenta()->create([
                'nombre' => 'Cuenta principal',
                'moneda' => 'ARS',
            ]);

            return [$user, $cuenta];
        });

        Auth::login($user);
        $request->session()->regenerate();

        try {
            Mail::to($user->email)->send(new WelcomeMail($user->username));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de bienvenida', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('dashboard.account', $cuenta->id);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Ingresá tu correo electrónico.',
            'email.email' => 'Ingresá un correo electrónico válido.',
        ]);

        try {
            $status = Password::sendResetLink(['email' => $datos['email']]);
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de recuperación de contraseña', [
                'email' => $datos['email'],
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'No pudimos enviar el correo en este momento. Intentá nuevamente en unos minutos o contactá a soporte.',
                ]);
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Esperá un minuto antes de volver a solicitar otro enlace.',
                ]);
        }

        return back()->with(
            'status',
            'Si existe una cuenta asociada a ese correo, te enviamos un enlace para restablecer tu contraseña.'
        );
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Ingresá tu correo electrónico.',
            'email.email' => 'Ingresá un correo electrónico válido.',
            'password.required' => 'Ingresá tu nueva contraseña.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $resetUser = null;

        $status = Password::reset(
            $datos,
            function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $resetUser = $user;

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            if ($resetUser instanceof User) {
                try {
                    Mail::to($resetUser->email)->send(new PasswordChangedMail($resetUser->username));
                } catch (Throwable $e) {
                    Log::warning('No se pudo enviar el correo de confirmación de restablecimiento de contraseña', [
                        'user_id' => $resetUser->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return redirect()
                ->route('login')
                ->with('status', 'Tu contraseña se actualizó correctamente. Ya podés iniciar sesión.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors([
                'email' => 'El enlace de recuperación es inválido o ya venció. Solicitá uno nuevo.',
            ]);
    }
}
