<x-app-layout>
    <x-slot name="title">New product</x-slot>
    <x-slot name="header">
        <x-page-header title="New product" subtitle="Enter the product details. You add its stock later on the Stock movements page.">
            <a href="{{ route('products.index') }}" class="btn-secondary">Back to products</a>
        </x-page-header>
    </x-slot>

    <div class="max-w-2xl">
        <div class="card card-body">
            <form method="POST" action="{{ route('products.store') }}">
                @include('products._form')
            </form>
        </div>
    </div>
</x-app-layout>
