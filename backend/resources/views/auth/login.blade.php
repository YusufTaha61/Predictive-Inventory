<x-guest-layout>
    <h1 class="font-display text-3xl font-semibold tracking-tight text-ink">Log in</h1>
    <p class="mt-2 text-ink-muted">
        No account yet?
        <a href="{{ route('register') }}" class="text-link">Create one</a>
    </p>

    <x-auth-session-status class="mt-6" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="mt-1.5 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <div class="flex items-center justify-between">
                <x-input-label for="password" value="Password" />
                @if (Route::has('password.request'))
                    <a class="text-sm text-leaf-600 hover:underline" href="{{ route('password.request') }}">Forgot password?</a>
                @endif
            </div>
            <x-text-input id="password" class="mt-1.5 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="inline-flex items-center gap-2">
            <input id="remember_me" type="checkbox" name="remember"
                   class="rounded border-line text-leaf-500 shadow-sm focus:ring-leaf-400">
            <span class="text-sm text-ink-soft">Remember me</span>
        </label>

        <x-primary-button class="w-full py-2.5">Log in</x-primary-button>
    </form>

    {{-- The demo account is only shown on a local machine (APP_ENV=local), never on a public site --}}
    @env('local')
        {{-- Demo account: the button fills in the email and password fields --}}
        <div class="mt-8 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-line bg-white px-4 py-3 text-sm text-ink-soft">
            <span>
                Demo account: <strong class="font-medium text-ink">{{ config('demo.email') }}</strong>, password <strong class="font-medium text-ink">{{ config('demo.password') }}</strong>
            </span>
            <button type="button" class="btn-secondary px-3 py-1.5 text-xs"
                    onclick="document.getElementById('email').value = @js(config('demo.email'));
                             document.getElementById('password').value = @js(config('demo.password'));
                             document.getElementById('password').focus();">
                Fill in demo login
            </button>
        </div>
    @endenv
</x-guest-layout>
