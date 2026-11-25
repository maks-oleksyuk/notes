@foreach (\App\Enums\SocialProvider::cases() as $provider)
    @if ($provider->isConfigured())
        <x-filament::button :href="route('auth.redirect', $provider)" tag="a" color="gray" outlined icon-position="before">
            <x-slot name="icon">{!! file_get_contents(resource_path('icons/'.$provider->value.'.svg')) !!}</x-slot>
            {{ __('Sign in with :provider', ['provider' => $provider->label()]) }}
        </x-filament::button>
    @endif
@endforeach
