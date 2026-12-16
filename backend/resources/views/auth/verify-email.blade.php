<x-guest-layout>
    <div class="mb-4 text-sm text-ink-soft">
        {{ 'Thanks for signing up. Before you start, please verify your email address by clicking the link we sent you. If the email did not arrive, we can send another one.' }}
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 font-medium text-sm text-leaf-600">
            {{ 'A new verification link has been sent to the email address you signed up with.' }}
        </div>
    @endif

    <div class="mt-4 flex items-center justify-between">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button>
                    {{ 'Resend verification email' }}
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="underline text-sm text-ink-soft hover:text-ink rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-leaf-400">
                {{ 'Log out' }}
            </button>
        </form>
    </div>
</x-guest-layout>
