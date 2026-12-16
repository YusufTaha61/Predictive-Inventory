@php
    $sampleRows = [
        ['2026-10-15', 'BAK-001', 'Sale', '40', ''],
        ['2026-10-15', 'Milk 1 L', 'In', '24', 'Supplier'],
    ];
@endphp

<x-app-layout>
    <x-slot name="title">Upload file</x-slot>
    <x-slot name="header">
        <x-page-header title="Upload stock movements" subtitle="Enter many movements at once with a CSV file prepared in Excel.">
            <a href="{{ route('stock-movements.index') }}" class="btn-secondary">Back to stock movements</a>
        </x-page-header>
    </x-slot>

    @if (session('import_errors'))
        <div class="alert-error" role="alert">
            <div>
                <p class="font-medium">The file was not uploaded and no rows were saved. Fix these errors and try again:</p>
                <ul class="mt-2 list-disc space-y-1 ps-5">
                    @foreach (session('import_errors') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <div class="card card-body h-fit">
            <h2 class="card-title">Choose your file</h2>
            <form action="{{ route('stock-movements.import.store') }}" method="POST" enctype="multipart/form-data" class="mt-4">
                @csrf
                <label for="file"
                       class="flex cursor-pointer flex-col items-center rounded-xl border-2 border-dashed border-line bg-canvas/50 px-4 py-8 text-center transition hover:border-leaf-300 hover:bg-leaf-50/50 focus-within:border-leaf-400"
                       x-data="{ name: '' }">
                    <svg class="h-8 w-8 text-leaf-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2M12 4v12m0-12-4 4m4-4 4 4"/></svg>
                    <span class="mt-3 text-sm font-medium text-ink" x-text="name || 'Choose a CSV file'">Choose a CSV file</span>
                    <span class="mt-1 text-xs text-ink-muted">.csv or .txt</span>
                    <input id="file" name="file" type="file" accept=".csv,.txt" required class="sr-only"
                           @change="name = $event.target.files[0]?.name || ''" />
                </label>
                <x-input-error :messages="$errors->get('file')" class="mt-2" />

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <x-primary-button>Upload</x-primary-button>
                    <a href="{{ route('stock-movements.import.template') }}" class="btn-secondary">Download sample file</a>
                </div>
            </form>
        </div>

        <div class="card card-body space-y-4 text-sm text-ink-soft">
            <h2 class="card-title">What should the file look like?</h2>
            <p>The first row must be the header. You can prepare it in Excel and use <strong class="font-medium text-ink">Save As → CSV</strong>.</p>

            <div class="overflow-x-auto rounded-lg border border-line">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Type</th>
                            <th class="num">Quantity</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sampleRows as [$date, $product, $type, $qty, $note])
                            <tr>
                                <td class="tabular-nums">{{ $date }}</td>
                                <td>{{ $product }}</td>
                                <td>{{ $type }}</td>
                                <td class="num">{{ $qty }}</td>
                                <td>{{ $note }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="list-disc space-y-1.5 ps-5">
                <li><strong class="font-medium text-ink">Date:</strong> 2026-10-15 or 15.10.2026.</li>
                <li><strong class="font-medium text-ink">Product:</strong> the SKU or the product's full name.</li>
                <li><strong class="font-medium text-ink">Type:</strong> In, Sale or Waste.</li>
                <li><strong class="font-medium text-ink">Quantity:</strong> a positive number (decimals like 1.5 are fine). The <strong class="font-medium text-ink">Note</strong> column can stay empty.</li>
                <li>Up to {{ number_format(\App\Services\MovementCsvImporter::MAX_ROWS, 0) }} rows can be uploaded at once.</li>
                <li>If even one row has an error, no rows are saved and the errors are listed with their row numbers.</li>
            </ul>
        </div>
    </div>
</x-app-layout>
