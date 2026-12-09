<?php

namespace App\Http\Controllers;

use App\Services\RuleEngineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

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

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        DB::transaction(function () use ($user): void {
            $user->delete();
        });

        return redirect()
            ->route('login')
            ->with('status', 'Tu cuenta y todos tus datos fueron eliminados definitivamente.');
    }
}
