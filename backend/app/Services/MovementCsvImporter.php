<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Reads stock movements from a CSV file and checks them.
 *
 * Expected columns (first row is the header):  date ; product ; type ; quantity ; note
 *   date     : 2026-10-16 or 16.10.2026
 *   product  : the product's SKU or name
 *   type     : in / sale / waste  (the Turkish giriş / satış / fire also work)
 *   quantity : positive number (1.5 or 1,5 is fine)
 *   note     : optional
 *
 * For files saved by Excel: ; and , separators, UTF-8 and Turkish (Windows-1254) encoding are supported.
 * This class does not write to the database; it only returns the rows and errors.
 */
class MovementCsvImporter
{
    public const MAX_ROWS = 5000;

    private const TYPES = [
        'in' => 'in', 'stock in' => 'in', 'giris' => 'in', 'stok girisi' => 'in',
        'sale' => 'sale', 'satis' => 'sale',
        'waste' => 'waste', 'fire' => 'waste',
    ];

    private const HEADERS = [
        'date' => ['date', 'tarih'],
        'product' => ['product', 'product name', 'sku', 'urun', 'urun adi', 'stok kodu'],
        'type' => ['type', 'movement type', 'tur', 'hareket turu'],
        'quantity' => ['quantity', 'qty', 'miktar', 'adet'],
        'note' => ['note', 'not', 'aciklama'],
    ];

    /**
     * @param  string  $content  the file's content
     * @param  array<int, array{id:int, name:string, sku:?string}>  $products  the company's products
     * @return array{rows: array, errors: array<string>}
     */
    public function parse(string $content, array $products, Carbon $today): array
    {
        $content = $this->toUtf8($content);
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if ($lines === [''] || count($lines) < 2) {
            return ['rows' => [], 'errors' => ['The file has no rows after the header row.']];
        }

        $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $columns = $this->findColumns(str_getcsv($lines[0], $delimiter, '"', ''));
        $missing = array_diff(['date', 'product', 'type', 'quantity'], array_keys($columns));
        if ($missing) {
            return ['rows' => [], 'errors' => [
                'These columns are missing from the header row: ' . implode(', ', array_map(fn ($c) => self::HEADERS[$c][0], $missing))
                . '. Download the sample file and use its headers.',
            ]];
        }

        if (count($lines) - 1 > self::MAX_ROWS) {
            return ['rows' => [], 'errors' => ['At most ' . self::MAX_ROWS . ' rows can be uploaded at once. Split the file and upload the parts.']];
        }

        // To find products by SKU and by name
        $bySku = [];
        $byName = [];
        foreach ($products as $product) {
            if ($product['sku']) {
                $bySku[$this->key($product['sku'])] = $product['id'];
            }
            $byName[$this->key($product['name'])] = $product['id'];
        }

        $rows = [];
        $errors = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            $lineNo = $i + 2; // row number as shown in Excel
            if (trim($line) === '' || trim(str_replace($delimiter, '', $line)) === '') {
                continue; // empty row
            }
            $cells = str_getcsv($line, $delimiter, '"', '');
            $get = fn ($column) => trim($cells[$columns[$column] ?? -1] ?? '');

            $rowErrors = [];

            $date = $this->parseDate($get('date'));
            if (! $date) {
                $rowErrors[] = "date not understood (\"{$get('date')}\"), write it like 2026-10-16";
            } elseif ($date->gt($today)) {
                $rowErrors[] = 'date cannot be in the future';
            }

            $productText = $get('product');
            $productId = $bySku[$this->key($productText)] ?? $byName[$this->key($productText)] ?? null;
            if (! $productId) {
                $rowErrors[] = "no product with the name or SKU \"$productText\"";
            }

            $type = self::TYPES[$this->key($get('type'))] ?? null;
            if (! $type) {
                $rowErrors[] = "type \"{$get('type')}\" is not valid, write in, sale or waste";
            }

            // Quantity can have decimals: 1.5 or 1,5
            $quantity = str_replace(',', '.', $get('quantity'));
            if (! is_numeric($quantity) || (float) $quantity <= 0) {
                $rowErrors[] = "quantity must be a positive number (\"{$get('quantity')}\")";
            }

            if ($rowErrors) {
                $errors[] = "Row $lineNo: " . implode('; ', $rowErrors) . '.';

                continue;
            }

            $rows[] = [
                'line' => $lineNo,
                'moved_on' => $date,
                'product_id' => $productId,
                'type' => $type,
                'quantity' => round((float) $quantity, 2),
                'note' => mb_substr($get('note'), 0, 255) ?: null,
            ];
        }

        if (! $rows && ! $errors) {
            $errors[] = 'No rows to upload were found in the file.';
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function findColumns(array $header): array
    {
        $columns = [];
        foreach ($header as $index => $title) {
            $title = $this->key($title);
            foreach (self::HEADERS as $column => $names) {
                if (in_array($title, $names, true) && ! isset($columns[$column])) {
                    $columns[$column] = $index;
                }
            }
        }

        return $columns;
    }

    private function parseDate(string $value): ?Carbon
    {
        foreach (['d.m.Y', 'd/m/Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!' . $format, $value);
            } catch (\Throwable) {
                continue;
            }
            // Format it back and compare, to reject invalid days like 31.02.2026.
            // Dates without leading zeros like 1.9.2026 are accepted too.
            if ($date && in_array($value, [$date->format($format), $date->format(strtr($format, ['d' => 'j', 'm' => 'n']))], true)) {
                return $date;
            }
        }

        return null;
    }

    /** For comparing: lower case, Turkish letters simplified, no extra spaces */
    private function key(string $text): string
    {
        $text = strtr($text, ['İ' => 'i', 'I' => 'ı']);
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, ['ı' => 'i', 'ğ' => 'g', 'ü' => 'u', 'ş' => 's', 'ö' => 'o', 'ç' => 'c']);

        return preg_replace('/\s+/u', ' ', $text);
    }

    /** Converts from Excel's Turkish encoding (Windows-1254) if not UTF-8, and removes a leading BOM */
    private function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        return mb_check_encoding($content, 'UTF-8')
            ? $content
            : mb_convert_encoding($content, 'UTF-8', 'Windows-1254');
    }
}
