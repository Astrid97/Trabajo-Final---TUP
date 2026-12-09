<?php

namespace App\Http\Controllers;

use App\Mail\AccountDeletedMail;
use App\Mail\PasswordChangedMail;
use App\Services\RuleEngineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    public function __construct(
        private readonly RuleEngineService $ruleEngineService
    ) {}

    public function index(Request $request, int $cuentaId): View
    {
        $user = $request->user();
        $cuenta = $user->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        return view('profile.index', [
            'cuentaId' => $cuenta->id,
            'saldoMinimo' => $this->ruleEngineService->obtenerSaldoMinimo($user->id),
        ]);
    }

    public function updatePassword(Request $request, int $cuentaId): RedirectResponse
    {
        $user = $request->user();
        $cuenta = $user->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        $datos = $request->validateWithBag('passwordUpdate', [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Ingresá tu contraseña actual.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'password.required' => 'Ingresá tu nueva contraseña.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas nuevas no coinciden.',
            'password.different' => 'La nueva contraseña debe ser distinta a la actual.',
        ]);

        $user->update([
            'password' => $datos['password'],
        ]);

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($user->username));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de confirmación de cambio de contraseña', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('profile', $cuenta->id)
            ->with('password_status', 'Tu contraseña se actualizó correctamente.');
    }

    public function destroy(Request $request, int $cuentaId): RedirectResponse
    {
        $user = $request->user();
        $cuenta = $user->cuenta;
        abort_unless($cuenta && $cuenta->id === $cuentaId, 404);

        $request->validateWithBag('accountDeletion', [
            'password' => ['required', 'string', 'current_password'],
        ], [
            'password.required' => 'Ingresá tu contraseña actual para confirmar la eliminación.',
            'password.current_password' => 'La contraseña ingresada no es correcta.',
        ]);

        $userEmail = $user->email;
        $username = $user->username;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        DB::transaction(function () use ($user): void {
            $user->delete();
        });

        try {
            Mail::to($userEmail)->send(new AccountDeletedMail($username));
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de confirmación de baja de cuenta', [
                'email' => $userEmail,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('login')
            ->with('status', 'Tu cuenta y todos tus datos fueron eliminados definitivamente.');
    }
}
