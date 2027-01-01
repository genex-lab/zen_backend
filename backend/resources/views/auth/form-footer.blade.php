<div class="auth-form-footer">
    <style>
        .auth-form-footer { color: var(--gray-600); text-align: center; font-size: .875rem; line-height: 1.5rem }
        .auth-form-footer hr { margin: 0 0 1.25rem; border: 0; border-top: 1px solid var(--gray-200) }
        .dark .auth-form-footer { color: var(--gray-300) }
        .dark .auth-form-footer hr { border-color: var(--gray-700) }
    </style>
    <hr>
    <p>
        {{ $prompt }}
        <x-filament::link :href="$href">{{ $label }}</x-filament::link>
    </p>
</div>
