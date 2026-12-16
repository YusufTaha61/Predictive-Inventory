<section class="space-y-6">
    <header>
        <h2 class="card-title text-lg">
            {{ 'Delete account' }}
        </h2>

        <p class="mt-1 text-sm text-ink-soft">
            {{ 'Deleting your account permanently deletes all of your data. Save anything you want to keep first.' }}
        </p>
    </header>

    <x-danger-button
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >{{ 'Delete account' }}</x-danger-button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
            @csrf
            @method('delete')

            <h2 class="card-title text-lg">
                {{ 'Are you sure you want to delete your account?' }}
            </h2>

            <p class="mt-1 text-sm text-ink-soft">
                {{ 'Deleting your account permanently deletes all of your data. Enter your password to confirm.' }}
            </p>

            <div class="mt-6">
                <x-input-label for="password" value="{{ 'Password' }}" class="sr-only" />

                <x-text-input
                    id="password"
                    name="password"
                    type="password"
                    class="mt-1 block w-3/4"
                    placeholder="{{ 'Password' }}"
                />

                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">
                    {{ 'Cancel' }}
                </x-secondary-button>

                <x-danger-button class="ms-3">
                    {{ 'Delete account' }}
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
