<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\MovementCsvImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bulk upload of stock movements from a CSV file.
 * If the file has even one error, no rows are saved.
 */
class StockMovementImportController extends Controller
{
    public function create()
    {
        return view('stock-movements.import');
    }

    public function store(Request $request, MovementCsvImporter $importer)
    {
        // If the file never reached the server, show the real reason PHP gives
        $upload = $request->file('file');
        if ($upload && ! $upload->isValid()) {
            return back()->withErrors(['file' => 'The file could not be uploaded to the server. Reason: ' . $upload->getErrorMessage()]);
        }

        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
        ], [
            'file.required' => 'Choose a CSV file.',
            'file.extensions' => 'The file must be a .csv file. In Excel use "Save As → CSV".',
            'file.max' => 'Dosya en fazla 2 MB olabilir.',
        ]);

        // 1) Read the file and check the rows
        $products = $this->companyProducts($request)->keyBy('id');
        $result = $importer->parse(
            file_get_contents($upload->getRealPath()),
            $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku])->values()->all(),
            Carbon::today(),
        );

        if ($result['errors']) {
            return $this->failed($result['errors']);
        }

        // 2) No product's stock may go below zero after the upload
        $effects = [];
        foreach ($result['rows'] as $row) {
            $effect = $row['type'] === StockMovement::TYPE_IN ? $row['quantity'] : -$row['quantity'];
            $effects[$row['product_id']] = ($effects[$row['product_id']] ?? 0) + $effect;
        }

        $format = fn ($n) => rtrim(rtrim(number_format($n, 2), '0'), '.');
        $stockErrors = [];
        foreach ($effects as $productId => $effect) {
            $product = $products[$productId];
            $stock = $product->currentStock();
            if ($stock + $effect < 0) {
                $stockErrors[] = "{$product->name}: current stock is {$format($stock)} and would be {$format($stock + $effect)} after the upload. Add the stock-in rows first.";
            }
        }
        if ($stockErrors) {
            return $this->failed($stockErrors);
        }

        // 3) Save all at once (if even one fails, none are saved)
        DB::transaction(function () use ($result, $request) {
            $now = now();
            $records = array_map(fn ($row) => [
                'company_id' => $request->user()->company_id,
                'product_id' => $row['product_id'],
                'type' => $row['type'],
                'quantity' => $row['quantity'],
                'moved_on' => $row['moved_on'],
                'note' => $row['note'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $result['rows']);

            // Insert in chunks of 500 rows (faster for many rows)
            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('stock_movements')->insert($chunk);
            }
        });

        $count = count($result['rows']);

        return redirect()->route('stock-movements.index')
            ->with('status', "$count stock movements uploaded from the file.");
    }

    /** Sample file: filled with the company's own products, opens directly in Excel */
    public function template(Request $request)
    {
        $examples = $this->companyProducts($request)->take(3);
        $day = Carbon::yesterday()->format('Y-m-d');
        $types = ['In', 'Sale', 'Waste'];

        $lines = ['Date;Product;Type;Quantity;Note'];
        foreach ($examples->values() as $i => $product) {
            $lines[] = implode(';', [
                $day,
                $product->sku ?: $product->name,
                $types[$i],
                $i === 0 ? 20 : 3,
                $i === 0 ? 'Supplier delivery' : '',
            ]);
        }
        if ($examples->isEmpty()) {
            $lines[] = "$day;Bread;Sale;40;";
        }

        // Leading BOM so Excel shows non-ASCII characters correctly
        return response("\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="stock-movements-sample.csv"',
        ]);
    }

    /** Only the products of the logged-in user's company */
    private function companyProducts(Request $request)
    {
        return Product::where('company_id', $request->user()->company_id)
            ->orderBy('name')
            ->get();
    }

    /** Sends the errors back (shows at most 20) */
    private function failed(array $errors)
    {
        $shown = array_slice($errors, 0, 20);
        if (count($errors) > 20) {
            $shown[] = '… and ' . (count($errors) - 20) . ' more errors.';
        }

        return back()->with('import_errors', $shown);
    }
}