<x-app-layout>
    <x-slot name="title">Profile</x-slot>
    <x-slot name="header">
        <x-page-header title="Profile and password" subtitle="Change your account details and password here." />
    </x-slot>

    @if ($user->isDemo())
        {{-- The demo account is protected: details, password and account deletion are locked --}}
        <div class="card card-body">
            <div class="max-w-xl">
                <h2 class="card-title text-lg">Demo account</h2>
                <p class="mt-1 text-sm text-ink-soft">
                    This is a shared demo account that anyone can try.
                    Its name, email and password cannot be changed, and it cannot be deleted.
                    Create your own account to work with your own data.
                </p>
            </div>
        </div>
    @else
        <div class="card card-body">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="card card-body">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="card card-body border-tomato-200">
            <div class="max-w-xl">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    @endif
</x-app-layout>
