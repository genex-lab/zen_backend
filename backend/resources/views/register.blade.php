<x-filament-panels::layout.simple :has-topbar="false">
    <style>
        .registration, .registration form { display: grid; gap: 1.25rem }
        .registration { font-size: .875rem; line-height: 1.5rem }
        .registration label { display: block; margin-bottom: .375rem; font-weight: 500 }
        .registration .hint { color: var(--gray-600); text-align: center; overflow-wrap: anywhere }
        .dark .registration .hint { color: var(--gray-300) }
        .registration .actions { display: flex; justify-content: space-between; gap: .75rem; flex-wrap: wrap }
        .registration .actions button { font-weight: 500; color: var(--primary-700); cursor: pointer }
        .dark .registration .actions button { color: var(--primary-400) }
        .registration .actions button:disabled { opacity: .65; cursor: default }
        .registration .password { position: relative }
        .registration .password input { padding-right: 3rem }
        .registration .toggle { position: absolute; inset: 0 0 0 auto; padding: 0 .75rem; cursor: pointer }
        .registration .toggle svg { width: 1.125rem }
        .registration ul { font-size: .8125rem; line-height: 1.375rem; margin-top: .5rem }
        .registration li::before { content: '○'; display: inline-block; width: 1.25rem }
        .registration li.met::before { content: '✓'; color: var(--success-600); font-weight: bold }
        .registration [role=alert] { color: var(--danger-600) }
        .dark .registration [role=alert] { color: var(--danger-400) }
    </style>
    <div class="registration" x-data="registration" x-cloak>
        @include('auth.logo')
        <header class="fi-simple-header">
            <h1 class="fi-simple-header-heading" x-text="titles[step]"></h1>
        </header>

        <form x-show="step === 'email'" x-on:submit.prevent="sendCode">
            <div>
                <label for="email">Adresse e-mail</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="email" type="email" autocomplete="email" x-model="email" maxlength="255" required autofocus />
                </x-filament::input.wrapper>
            </div>
            <x-filament::button type="submit" x-bind:disabled="busy">Continuer</x-filament::button>
            @include('auth.form-footer', [
                'prompt' => 'Déjà inscrit ?',
                'href' => '/login',
                'label' => 'Se connecter',
            ])
        </form>

        <form x-show="step === 'code'" x-on:submit.prevent="submit('verify', { code })">
            <p class="hint">Un code à six chiffres a été envoyé à <strong x-text="email"></strong>. Il est valable 10 minutes.</p>
            <div>
                <label for="code">Code de confirmation</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="code" type="text" maxlength="12" autocomplete="one-time-code" x-model="code" required />
                </x-filament::input.wrapper>
            </div>
            <x-filament::button type="submit" x-bind:disabled="busy">Confirmer</x-filament::button>
            <div class="actions">
                <button type="button" x-on:click="step = 'email'; error = ''" x-bind:disabled="busy">Modifier l’adresse</button>
                <button type="button" x-on:click="sendCode" x-bind:disabled="busy || remaining > 0">
                    Renvoyer le code <span x-show="remaining" x-text="'(' + remaining + ' s)'"></span>
                </button>
            </div>
        </form>

        <form x-show="step === 'details'" method="post" action="{{ route('registration.complete', absolute: false) }}" x-on:submit="busy = true">
            @csrf
            <div>
                <label for="first_name">Prénom</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="first_name" name="first_name" :value="old('first_name')" autocomplete="given-name" maxlength="253" required />
                </x-filament::input.wrapper>
            </div>
            <div>
                <label for="last_name">Nom (facultatif)</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="last_name" name="last_name" :value="old('last_name')" autocomplete="family-name" maxlength="255" />
                </x-filament::input.wrapper>
            </div>
            @foreach (['password' => 'Mot de passe', 'password_confirmation' => 'Confirmer le mot de passe'] as $field => $label)
                <div x-data="{ visible: false, pasteBlocked: false }">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <div class="password">
                        <x-filament::input.wrapper>
                            <x-filament::input :id="$field" :name="$field" type="password" x-bind:type="visible ? 'text' : 'password'"
                                x-on:paste.prevent="pasteBlocked = true" x-on:drop.prevent="pasteBlocked = true"
                                x-on:input="pasteBlocked = false"
                                autocomplete="new-password" x-model="{{ $field }}" required />
                        </x-filament::input.wrapper>
                        <button class="toggle" type="button" x-on:click="visible = !visible"
                            x-bind:aria-label="visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'">
                            <x-heroicon-m-eye x-show="!visible" />
                            <x-heroicon-m-eye-slash x-show="visible" />
                        </button>
                    </div>
                    <p role="alert" x-show="pasteBlocked">Saisissez le mot de passe au clavier.</p>
                    @if ($field === 'password')
                        <ul>
                            <template x-for="rule in rules" x-bind:key="rule.label">
                                <li x-bind:class="{ met: rule.valid }" x-text="rule.label"></li>
                            </template>
                        </ul>
                    @else
                        <p role="alert" x-show="password_confirmation && password_confirmation !== password">
                            Les mots de passe ne correspondent pas.
                        </p>
                    @endif
                </div>
            @endforeach
            <x-filament::button type="submit" x-bind:disabled="busy || rules.some(rule => !rule.valid) || password !== password_confirmation">
                S’inscrire
            </x-filament::button>
        </form>

        <template x-if="step === 'existing'">
            <div class="registration">
                <p class="hint">Un compte existe déjà avec cette adresse e-mail.</p>
                <x-filament::button tag="a" href="/login">Se connecter</x-filament::button>
            </div>
        </template>
        <p role="alert" x-show="error" x-text="error"></p>
    </div>
    <script>
        document.title = 'Inscription · ZenPrix';
        document.addEventListener('alpine:init', () => Alpine.data('registration', () => ({
            titles: {
                email: 'Créer un compte',
                code: 'Vérifiez votre adresse e-mail',
                details: 'Finalisez votre inscription',
                existing: 'Compte existant',
            },
            urls: {
                code: @js(route('registration.code', absolute: false)),
                verify: @js(route('registration.verify', absolute: false)),
            },
            step: @js($step),
            email: @js($email),
            remaining: @js($resendIn),
            code: '',
            password: '',
            password_confirmation: '',
            error: @js($errors->first()),
            busy: false,
            init() {
                setInterval(() => { if (this.remaining > 0) this.remaining-- }, 1000)
            },
            get rules() {
                return [
                    { label: '12 caractères minimum', valid: [...this.password].length >= 12 },
                    { label: 'Une majuscule', valid: /\p{Lu}/u.test(this.password) },
                    { label: 'Une minuscule', valid: /\p{Ll}/u.test(this.password) },
                    { label: 'Un chiffre', valid: /\p{Nd}/u.test(this.password) },
                    { label: 'Un caractère spécial', valid: /[\p{P}\p{S}]/u.test(this.password) },
                ]
            },
            sendCode() {
                return this.submit('code', { email: this.email })
            },
            async submit(action, payload) {
                if (this.busy) return
                this.busy = true
                this.error = ''
                try {
                    const response = await fetch(this.urls[action], {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify(payload),
                    })
                    const result = await response.json()
                    if (!response.ok) {
                        this.error = response.status === 429
                            ? 'Veuillez patienter ' + response.headers.get('Retry-After') + ' s avant de réessayer.'
                            : Object.values(result.errors ?? {}).flat()[0] ?? 'Impossible de continuer. Rechargez la page et réessayez.'
                        return
                    }
                    if (result.step === 'code') {
                        this.email = result.email
                        this.remaining = result.resendIn
                        this.code = ''
                    }
                    this.step = result.step
                    const target = { code: 'code', details: 'first_name' }[this.step]
                    if (target) this.$nextTick(() => document.getElementById(target).focus())
                } catch {
                    this.error = 'Une erreur est survenue. Veuillez réessayer.'
                } finally {
                    this.busy = false
                }
            },
        })))
    </script>
</x-filament-panels::layout.simple>
