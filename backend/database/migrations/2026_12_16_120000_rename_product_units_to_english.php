<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The interface is now in English, so the unit values move to English names.
     */
    private const UNITS = ['adet' => 'pcs', 'litre' => 'liter', 'paket' => 'pack', 'koli' => 'box'];

    public function up(): void
    {
        foreach (self::UNITS as $old => $new) {
            DB::table('products')->where('unit', $old)->update(['unit' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::UNITS as $old => $new) {
            DB::table('products')->where('unit', $new)->update(['unit' => $old]);
        }
    }
};
