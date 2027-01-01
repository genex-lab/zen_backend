<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\WelcomeMail;
use App\Services\RegistrationCode;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

use function Illuminate\Support\defer;

class RegistrationController extends Controller
{
    public function show(Request $request): View|RedirectResponse|JsonResponse
    {
        if ($this->guard($request)->check()) {
            return new RedirectResponse('/');
        }

        $progress = [
            'step' => $request->session()->get('registration.step', 'email'),
            'email' => $request->session()->get('registration.email', ''),
            'resendIn' => max(0, $request->session()->get('registration.resend_at', 0) - now()->timestamp),
        ];

        if ($request->routeIs('registration.site.show')) {
            $source = $request->query('return_to', $request->headers->get('referer'));
            if ($source !== null) {
                $path = $this->returnPath($request, $source);
                if (parse_url($path, PHP_URL_PATH) !== $request->getPathInfo()) {
                    $request->session()->put('registration.return_to', $path);
                }
            }

            return response()->json($progress);
        }

        app()->setLocale('fr');
        Filament::bootCurrentPanel();

        return view('register', $progress);
    }

    public function pending(Request $request): RedirectResponse|Response
    {
        $user = Filament::auth()->user();
        if (! $user) {
            return redirect()->to(Filament::getLoginUrl());
        }

        $registeredId = $request->session()->pull('pending_registration_id');
        if ($user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            return new RedirectResponse('/');
        }

        abort_unless($registeredId === $user->getKey(), 403);

        app()->setLocale('fr');
        Filament::bootCurrentPanel();

        return response()->view('auth.pending')->header('Cache-Control', 'private, no-store');
    }

    public function sendCode(Request $request, RegistrationCode $codes): JsonResponse
    {
        abort_if($this->guard($request)->check(), 403);
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower($email)]);
        }

        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']], [
            'email.*' => 'Saisissez une adresse e-mail valide.',
        ]);
        $email = $data['email'];
        $codes->send($email, $request->session()->getId());
        $request->session()->put([
            'registration.email' => $email,
            'registration.step' => 'code',
            'registration.resend_at' => now()->timestamp + RegistrationCode::RESEND_SECONDS,
        ]);

        return response()->json(['step' => 'code', 'email' => $email, 'resendIn' => RegistrationCode::RESEND_SECONDS]);
    }

    public function verify(Request $request, RegistrationCode $codes): JsonResponse
    {
        $email = $this->emailForStep($request, 'code');
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], [
            'code.max' => 'Le champ est limité à 12 caractères.',
            'code.*' => 'Saisissez le code de confirmation.',
        ]);
        $codes->verify($email, $request->session()->getId(), $data['code']);

        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            return $this->existingAccount($request);
        }

        $request->session()->put('registration.step', 'details');

        return response()->json(['step' => 'details']);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $email = $this->emailForStep($request, 'details');
        $adminRegistration = $request->routeIs('registration.complete');
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:253'],
            'last_name' => [$adminRegistration ? 'required' : 'nullable', 'string', 'max:255'],
            'password' => [
                'required', 'string', 'confirmed', Password::min(12)->mixedCase(),
                'regex:/\p{Nd}/u', 'regex:/[\p{P}\p{S}]/u', 'not_regex:/\x00/',
            ],
        ], [
            'first_name.*' => 'Saisissez un prénom de 253 caractères maximum.',
            'last_name.required' => 'Saisissez votre nom de famille.',
            'last_name.*' => 'Le nom doit contenir au maximum 255 caractères.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
            'password.*' => 'Votre mot de passe doit respecter toutes les conditions.',
        ]);

        $lastName = $data['last_name'] ?? null;
        $user = new User;
        $user->email = $email;
        $user->email_verified_at = now();
        $user->first_name = $data['first_name'];
        $user->last_name = $lastName;
        $user->name = $user->first_name.($lastName !== null ? ' '.mb_substr($lastName, 0, 1) : '');
        $user->password = $data['password'];
        $user->is_stuff = false;

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            return $this->existingAccount($request);
        }

        $source = $request->input('return_to', $request->session()->get('registration.return_to'));
        $request->session()->forget('registration');
        $this->guard($request)->login($user);
        defer(fn () => $user->notify(new WelcomeMail(awaitingApproval: $adminRegistration)));

        if ($adminRegistration) {
            $request->session()->flash('pending_registration_id', $user->getKey());

            return new RedirectResponse(route('registration.pending', absolute: false), 303);
        }

        return response()->json(['redirect' => $this->returnPath($request, $source)], 201);
    }

    private function guard(Request $request): StatefulGuard
    {
        return $request->routeIs('registration.site.*') ? Auth::guard('site') : Filament::auth();
    }

    private function returnPath(Request $request, mixed $source): string
    {
        if (! is_string($source)) {
            return '/';
        }

        $origin = $request->getSchemeAndHttpHost();
        if (str_starts_with($source, $origin.'/')) {
            $source = substr($source, strlen($origin));
        }

        $decoded = rawurldecode($source);
        if (! str_starts_with($source, '/') || str_starts_with($decoded, '//') || preg_match('/[\\\\\x00-\x1f\x7f]/', $decoded)) {
            return '/';
        }

        return $source;
    }

    private function emailForStep(Request $request, string $step): string
    {
        abort_if($this->guard($request)->check(), 403);
        abort_unless($request->session()->get('registration.step') === $step, 409, 'Session expirée. Rechargez la page.');

        return $request->session()->get('registration.email');
    }

    private function existingAccount(Request $request): JsonResponse|RedirectResponse
    {
        $request->session()->forget('registration');

        if ($request->routeIs('registration.complete')) {
            return redirect()->route('registration.show')->with('registration.step', 'existing');
        }

        return response()->json(['step' => 'existing']);
    }
}
