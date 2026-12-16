<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data: the last 12 months of stock movements for the "Demo Market" company.
 *
 * A grocery store is simulated day by day:
 *  - Sales change with weekday/weekend, season and public holidays.
 *  - Perishable products become "waste" once they pass their expiry date.
 *  - When stock gets low, a "stock in" delivery arrives from the supplier.
 *  - Products sometimes have 3-7 day campaigns (discounts) that raise sales on those days.
 *    Some products also have a campaign starting tomorrow (so it shows on the forecast page).
 *
 * Randomness starts from a fixed seed (42) so the same data is produced every time.
 * Safe to run again: it deletes the old Demo Market data first.
 *
 * Run: php artisan db:seed
 * Login details are in config/demo.php (.env: DEMO_EMAIL, DEMO_PASSWORD)
 */
class DemoDataSeeder extends Seeder
{
    private const COMPANY_NAME = 'Demo Market';
    private const DAYS = 365;

    /**
     * Product definitions:
     *  price    : sale price (₺)
     *  cost     : purchase price (₺), what we pay the supplier
     *  unit     : unit (one of Product::UNITS), "pcs" if missing
     *  shelf    : shelf life (days) written on the product card for non-perishables
     *  daily    : average daily sales
     *  life     : shelf life left after delivery (days); if missing, the product does not spoil
     *  every    : for perishables, how often (in days) an order is placed
     *  over     : over-ordering rate (1.20 = 20% extra, which causes waste)
     *  season   : strength of the seasonal effect (0 = none)
     *  peak     : best-selling month (1-12)
     *  weekend  : weekend multiplier
     *  holiday  : multiplier on public holidays
     */
    private const PRODUCTS = [
        ['name' => 'Bread', 'sku' => 'BAK-001', 'price' => 15, 'cost' => 10, 'daily' => 60, 'life' => 1, 'every' => 1, 'over' => 1.05, 'weekend' => 1.25],
        ['name' => 'Simit', 'sku' => 'BAK-002', 'price' => 20, 'cost' => 13, 'daily' => 25, 'life' => 1, 'every' => 1, 'over' => 1.05, 'weekend' => 1.40],
        ['name' => 'Milk 1 L', 'sku' => 'DAI-001', 'price' => 45, 'cost' => 34, 'daily' => 18, 'life' => 4, 'every' => 2, 'over' => 1.20],
        ['name' => 'Yogurt 1 kg', 'sku' => 'DAI-002', 'price' => 110, 'cost' => 80, 'daily' => 10, 'life' => 5, 'every' => 3, 'over' => 1.10, 'season' => 0.15, 'peak' => 7],
        ['name' => 'Ayran 300 ml', 'sku' => 'DAI-003', 'price' => 20, 'cost' => 13, 'daily' => 14, 'life' => 6, 'every' => 3, 'over' => 1.15, 'season' => 0.60, 'peak' => 7],
        ['name' => 'White Cheese 500 g', 'sku' => 'DAI-004', 'price' => 220, 'cost' => 165, 'daily' => 5, 'life' => 12, 'every' => 7, 'over' => 1.10, 'holiday' => 1.8],
        ['name' => 'Eggs (30 pack)', 'sku' => 'BRK-001', 'price' => 230, 'cost' => 185, 'unit' => 'pack', 'daily' => 6, 'life' => 8, 'every' => 5, 'over' => 1.10],
        ['name' => 'Tomatoes', 'sku' => 'PRD-001', 'price' => 50, 'cost' => 32, 'unit' => 'kg', 'daily' => 12, 'life' => 3, 'every' => 2, 'over' => 1.20, 'season' => 0.35, 'peak' => 8],
        ['name' => 'Bananas', 'sku' => 'PRD-002', 'price' => 90, 'cost' => 60, 'unit' => 'kg', 'daily' => 8, 'life' => 3, 'every' => 2, 'over' => 1.15],
        ['name' => 'Chicken Breast', 'sku' => 'MEA-001', 'price' => 300, 'cost' => 230, 'unit' => 'kg', 'daily' => 5, 'life' => 3, 'every' => 2, 'over' => 1.10, 'holiday' => 1.5],
        ['name' => 'Ice Cream', 'sku' => 'FRZ-001', 'price' => 60, 'cost' => 38, 'shelf' => 180, 'daily' => 8, 'season' => 0.90, 'peak' => 7, 'weekend' => 1.35],
        ['name' => 'Water 1.5 L', 'sku' => 'BEV-001', 'price' => 20, 'cost' => 11, 'shelf' => 365, 'daily' => 30, 'season' => 0.50, 'peak' => 7],
        ['name' => 'Tea 1 kg', 'sku' => 'BEV-002', 'price' => 450, 'cost' => 330, 'unit' => 'pack', 'shelf' => 730, 'daily' => 3, 'season' => 0.20, 'peak' => 1],
        ['name' => 'Pasta 500 g', 'sku' => 'DRY-001', 'price' => 35, 'cost' => 24, 'unit' => 'pack', 'shelf' => 730, 'daily' => 10],
        ['name' => 'Sunflower Oil 1 L', 'sku' => 'DRY-002', 'price' => 110, 'cost' => 85, 'shelf' => 365, 'daily' => 4],
        ['name' => 'Turkish Delight 500 g', 'sku' => 'SWT-001', 'price' => 180, 'cost' => 110, 'unit' => 'pack', 'daily' => 2, 'life' => 60, 'every' => 14, 'over' => 1.10, 'holiday' => 6.0],
        ['name' => 'Dish Soap', 'sku' => 'CLN-001', 'price' => 120, 'cost' => 80, 'shelf' => 730, 'daily' => 2],
    ];

    /** Effect of a discount on sales: a 20% discount multiplies sales by 1 + 0.20 x 2.5 = 1.5 */
    private const PROMO_EFFECT = 2.5;

    /** Products with a campaign in the coming days (SKU => discount %). Starts tomorrow, lasts 4 days. */
    private const UPCOMING_PROMOS = ['BEV-001' => 20, 'FRZ-001' => 25, 'DRY-001' => 15, 'DAI-002' => 20];

    /**
     * Public holidays and the days just before them (shopping peaks on the eve of the holiday).
     * The same list is in ml/src/features.py; if you change one, change the other too.
     */
    private const HOLIDAYS = [
        // Eid al-Fitr (Ramazan Bayramı) 2026: 20-22 March
        '2026-03-17', '2026-03-18', '2026-03-19', '2026-03-20',
        // Eid al-Adha (Kurban Bayramı) 2026: 27-30 May
        '2026-05-24', '2026-05-25', '2026-05-26', '2026-05-27',
    ];

    public function run(): void
    {
        mt_srand(42);

        DB::transaction(function () {
            // Remove demo data created earlier (so this can run again)
            $oldIds = Company::where('name', self::COMPANY_NAME)->pluck('id');
            User::where('email', config('demo.email'))->orWhereIn('company_id', $oldIds)->delete();
            StockMovement::whereIn('company_id', $oldIds)->delete();
            Promotion::whereIn('company_id', $oldIds)->delete();
            Product::whereIn('company_id', $oldIds)->delete();
            Company::whereIn('id', $oldIds)->delete();

            $company = Company::create(['name' => self::COMPANY_NAME]);

            User::create([
                'name' => 'Demo User',
                'email' => config('demo.email'),
                'password' => Hash::make(config('demo.password')),
                'company_id' => $company->id,
            ]);

            // Data ends yesterday; the user can enter today's movements.
            $end = Carbon::yesterday();
            $start = $end->copy()->subDays(self::DAYS - 1);

            foreach (self::PRODUCTS as $definition) {
                $this->simulateProduct($company->id, $definition, $start, $end);
            }
        });
    }

    private function simulateProduct(int $companyId, array $p, Carbon $start, Carbon $end): void
    {
        $p += ['unit' => 'pcs', 'life' => null, 'shelf' => 365, 'every' => 1, 'over' => 1.0, 'season' => 0, 'peak' => 7, 'weekend' => 1.10, 'holiday' => 1.0];
        $perishable = $p['life'] !== null;

        $productId = DB::table('products')->insertGetId([
            'company_id' => $companyId,
            'name' => $p['name'],
            'sku' => $p['sku'],
            'unit' => $p['unit'],
            'price' => $p['price'],
            'purchase_price' => $p['cost'] ?? null,
            'shelf_life_days' => $p['life'] ?? $p['shelf'],
            'created_at' => $start,
            'updated_at' => $start,
        ]);

        // Movements are collected in an array first and saved in bulk at the end (much faster).
        $rows = [];
        $add = function (string $type, int $qty, Carbon $day, ?string $note = null) use (&$rows, $companyId, $productId) {
            if ($qty <= 0) {
                return;
            }
            $rows[] = [
                'company_id' => $companyId,
                'product_id' => $productId,
                'type' => $type,
                'quantity' => $qty,
                'moved_on' => $day->toDateString(),
                'note' => $note,
                'created_at' => $day->copy()->setTime(9, 0),
                'updated_at' => $day->copy()->setTime(9, 0),
            ];
        };

        // Campaigns and the sales multiplier on campaign days (no campaigns for daily products like bread and simit)
        $promotions = $p['life'] === 1 ? [] : $this->planPromotions($start, $end);
        if (isset(self::UPCOMING_PROMOS[$p['sku']])) {
            $first = $end->copy()->addDays(2); // data ends yesterday, so the campaign starts tomorrow
            $promotions[] = [$first, $first->copy()->addDays(3), self::UPCOMING_PROMOS[$p['sku']]];
        }
        $promoBoost = [];
        foreach ($promotions as [$from, $to, $discount]) {
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $promoBoost[$d->toDateString()] = 1 + $discount / 100 * self::PROMO_EFFECT;
            }
            DB::table('promotions')->insert([
                'company_id' => $companyId,
                'product_id' => $productId,
                'name' => "$discount% off",
                'starts_on' => $from->toDateString(),
                'ends_on' => $to->toDateString(),
                'discount_percent' => $discount,
                'created_at' => $start,
                'updated_at' => $start,
            ]);
        }

        // Stock is kept as batches with different expiry dates: [quantity, last day]
        $batches = [];
        $demandHistory = [];

        // Opening stock
        $opening = (int) round($p['daily'] * ($perishable ? $p['every'] : 14));
        $batches[] = [$opening, $perishable ? $start->copy()->addDays($p['life'] - 1) : null];
        $add(StockMovement::TYPE_IN, $opening, $start, 'Opening stock');

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $boost = $promoBoost[$day->toDateString()] ?? 1.0;
            $expected = $this->expectedDemand($p, $day) * $boost;

            // 1) Morning: goods arrive from the supplier
            if (! $day->eq($start)) {
                $order = 0;
                if ($perishable) {
                    if ((int) $start->diffInDays($day) % $p['every'] === 0) {
                        // The shop owner cannot see the future: they look at the last 2 weeks' average,
                        // order a bit extra and don't count the shelf exactly.
                        // So waste happens when demand drops, and stock-outs when it rises.
                        $recent = array_slice($demandHistory, -14);
                        $estimate = $recent ? array_sum($recent) / count($recent) : $p['daily'];
                        // They know their own campaigns, so they order extra for campaign days
                        $need = $estimate * $p['every'] * $p['over'] * mt_rand(85, 115) / 100
                            * $this->averageBoost($promoBoost, $day, $p['every']);
                        $order = (int) round($need - $this->total($batches) * 0.5);
                    }
                } elseif ($this->total($batches) < $expected * 5) {
                    // Non-perishable: when stock drops below 5 days' worth, order 3 weeks' worth
                    $order = (int) round($expected * 21 - $this->total($batches));
                }
                if ($order > 0) {
                    $batches[] = [$order, $perishable ? $day->copy()->addDays($p['life'] - 1) : null];
                    $add(StockMovement::TYPE_IN, $order, $day, 'Supplier delivery');
                }
            }

            // 2) During the day: sales (oldest batch sells first)
            $demand = $this->poisson($expected);
            $sold = min($demand, $this->total($batches));
            $add(StockMovement::TYPE_SALE, $sold, $day);
            $demandHistory[] = $demand / $boost; // removes the campaign effect, remembers normal demand
            $left = $sold;
            foreach ($batches as $i => $batch) {
                $take = min($left, $batch[0]);
                $batches[$i][0] -= $take;
                $left -= $take;
                if ($left === 0) {
                    break;
                }
            }

            // 3) Evening: expired products become waste
            $wasted = 0;
            foreach ($batches as $i => $batch) {
                if ($batch[1] !== null && $batch[1]->lte($day)) {
                    $wasted += $batch[0];
                    $batches[$i][0] = 0;
                }
            }
            $add(StockMovement::TYPE_WASTE, $wasted, $day, 'Expired');

            // Occasional breakage / damage waste
            if ($this->total($batches) > 0 && mt_rand(1, 100) <= 2) {
                foreach ($batches as $i => $batch) {
                    if ($batch[0] > 0) {
                        $batches[$i][0] -= 1;
                        break;
                    }
                }
                $add(StockMovement::TYPE_WASTE, 1, $day, 'Damaged');
            }

            $batches = array_values(array_filter($batches, fn ($b) => $b[0] > 0));
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('stock_movements')->insert($chunk);
        }
    }

    /**
     * Past campaigns: every 25-55 days, lasting 3-7 days, 10-30% off.
     *
     * @return array<int, array{0: Carbon, 1: Carbon, 2: int}> [start, end, discount %]
     */
    private function planPromotions(Carbon $start, Carbon $end): array
    {
        $promotions = [];
        $from = $start->copy()->addDays(mt_rand(14, 40));
        while (true) {
            $to = $from->copy()->addDays(mt_rand(3, 7) - 1);
            if ($to->gt($end)) {
                break;
            }
            $promotions[] = [$from, $to, [10, 15, 20, 25, 30][mt_rand(0, 4)]];
            $from = $to->copy()->addDays(mt_rand(25, 55));
        }

        return $promotions;
    }

    /** Average campaign multiplier over the $days days starting at $day */
    private function averageBoost(array $promoBoost, Carbon $day, int $days): float
    {
        $total = 0.0;
        for ($i = 0; $i < $days; $i++) {
            $total += $promoBoost[$day->copy()->addDays($i)->toDateString()] ?? 1.0;
        }

        return $total / $days;
    }

    /** Total stock across batches */
    private function total(array $batches): int
    {
        return array_sum(array_column($batches, 0));
    }

    /** Expected average sales for that day */
    private function expectedDemand(array $p, Carbon $day): float
    {
        $demand = $p['daily'];

        if ($day->isWeekend()) {
            $demand *= $p['weekend'];
        }

        // Seasonal effect: highest in the peak month, lowest 6 months later
        if ($p['season'] > 0) {
            $peakDay = Carbon::create($day->year, $p['peak'], 15)->dayOfYear;
            $angle = 2 * M_PI * ($day->dayOfYear - $peakDay) / 365;
            $demand *= 1 + $p['season'] * cos($angle);
        }

        if (in_array($day->toDateString(), self::HOLIDAYS, true)) {
            $demand *= $p['holiday'];
        }

        return max($demand, 0.1);
    }

    /** Random integer with mean $mean (Poisson distribution) */
    private function poisson(float $mean): int
    {
        if ($mean > 30) {
            // Normal approximation for large means
            $u1 = max(mt_rand() / mt_getrandmax(), 1e-12);
            $u2 = mt_rand() / mt_getrandmax();
            $z = sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2);

            return max(0, (int) round($mean + $z * sqrt($mean)));
        }

        $limit = exp(-$mean);
        $k = 0;
        $product = mt_rand() / mt_getrandmax();
        while ($product > $limit) {
            $k++;
            $product *= mt_rand() / mt_getrandmax();
        }

        return $k;
    }
}
