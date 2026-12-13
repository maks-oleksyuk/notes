@php($providers = array_filter(\App\Enums\SocialProvider::cases(), fn ($provider) => $provider->isConfigured()))

@if ($providers !== [])
    <div style="display: flex; gap: 0.75rem">
        @foreach ($providers as $provider)
            @php($label = __('Sign in with :provider', ['provider' => $provider->label()]))
            <x-filament::button :href="route('auth.redirect', $provider)" tag="a" color="gray" outlined label-sr-only :title="$label" style="flex: 1">
                <x-slot name="icon">{!! file_get_contents(resource_path('icons/'.$provider->value.'.svg')) !!}</x-slot>
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>
@endif
