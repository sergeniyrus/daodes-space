<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ORGANIZATION_ID = 2;
    private const SCREEN_NUMBER = 4;

    public function up(): void
    {
        $this->swapTv4SectionOrder();
    }

    public function down(): void
    {
        // Reversing the same swap restores the previous relative order.
        $this->swapTv4SectionOrder();
    }

    private function swapTv4SectionOrder(): void
    {
        DB::transaction(function (): void {
            $wok = DB::table('menu_sections')
                ->where('organization_id', self::ORGANIZATION_ID)
                ->where('tv_screen', self::SCREEN_NUMBER)
                ->where('name', 'Лапша WOK')
                ->lockForUpdate()
                ->first(['id', 'sort_order']);

            $hotDogs = DB::table('menu_sections')
                ->where('organization_id', self::ORGANIZATION_ID)
                ->where('tv_screen', self::SCREEN_NUMBER)
                ->whereIn('name', ['Хот-доги', 'Хот доги', 'Хотдоги'])
                ->lockForUpdate()
                ->first(['id', 'sort_order']);

            // Keep the migration harmless if one of the sections is not present.
            if (!$wok || !$hotDogs || $wok->id === $hotDogs->id) {
                return;
            }

            $wokOrder = (int) $wok->sort_order;
            $hotDogsOrder = (int) $hotDogs->sort_order;

            if ($wokOrder === $hotDogsOrder) {
                return;
            }

            $temporaryOrder = (int) DB::table('menu_sections')
                ->where('organization_id', self::ORGANIZATION_ID)
                ->max('sort_order') + 1;

            DB::table('menu_sections')
                ->where('id', $wok->id)
                ->update(['sort_order' => $temporaryOrder]);

            DB::table('menu_sections')
                ->where('id', $hotDogs->id)
                ->update(['sort_order' => $wokOrder]);

            DB::table('menu_sections')
                ->where('id', $wok->id)
                ->update(['sort_order' => $hotDogsOrder]);
        });
    }
};
