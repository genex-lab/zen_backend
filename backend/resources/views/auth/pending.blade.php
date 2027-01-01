<x-filament-panels::layout.simple :has-topbar="false">
    <div style="display: grid; gap: 1.25rem; text-align: center">
        @include('auth.logo')
        <h1 class="fi-simple-header-heading">En attente d’approbation</h1>
        <p style="font-size: .875rem; line-height: 1.5rem">
            Votre compte a bien été créé. Un administrateur du site doit encore approuver votre accès au panneau d’administration.
        </p>
        <form method="post" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <x-filament::button type="submit">
                {{ __('filament-panels::layout.actions.logout.label') }}
            </x-filament::button>
        </form>
    </div>
    <script>document.title = 'En attente d’approbation · ZenPrix'</script>
</x-filament-panels::layout.simple>
