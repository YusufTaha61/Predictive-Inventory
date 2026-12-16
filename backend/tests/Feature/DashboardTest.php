<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_waste_cost_uses_purchase_price_and_falls_back_to_60_percent(): void
    {
        $company = Company::create(['name' => 'Test Shop']);
        $user = User::factory()->create(['company_id' => $company->id]);

        // Purchase price entered: 5 wasted x 4.00 = 20.00
        $milk = $company->products()->create([
            'name' => 'Milk', 'sku' => 'T-1', 'unit' => 'pcs',
            'price' => 10, 'purchase_price' => 4, 'shelf_life_days' => 5,
        ]);
        // No purchase price: 2 wasted x (50.00 x 60%) = 60.00
        $cheese = $company->products()->create([
            'name' => 'Cheese', 'sku' => 'T-2', 'unit' => 'kg',
            'price' => 50, 'purchase_price' => null, 'shelf_life_days' => 30,
        ]);

        $day = now()->toDateString();
        foreach ([[$milk, 'in', 20], [$milk, 'sale', 10], [$milk, 'waste', 5],
            [$cheese, 'in', 10], [$cheese, 'sale', 3], [$cheese, 'waste', 2]] as [$product, $type, $qty]) {
            StockMovement::forceCreate([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => $qty,
                'moved_on' => $day,
            ]);
        }

        $response = $this->actingAs($user)->get('/dashboard')->assertOk();

        $this->assertEqualsWithDelta(80.0, $response->viewData('totals')['waste_cost'], 0.001);
        $this->assertSame(5.0, $milk->fresh()->currentStock());
        $this->assertSame(5.0, $cheese->fresh()->currentStock());
    }
}
