<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use RuntimeException;

return new class extends Migration
{
    private const OLD_INDEX = 'uq_section_org_name';

    private const NEW_INDEX = 'uq_section_org_screen_name';

    public function up(): void
    {
        if (!Schema::hasTable('menu_sections')
            || !Schema::hasColumn('menu_sections', 'organization_id')
            || !Schema::hasColumn('menu_sections', 'tv_screen')
            || !Schema::hasColumn('menu_sections', 'name')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('menu_sections'))->pluck('name');

        if ($indexes->contains(self::NEW_INDEX)) {
            return;
        }

        Schema::table('menu_sections', function (Blueprint $table) use ($indexes) {
            if ($indexes->contains(self::OLD_INDEX)) {
                $table->dropUnique(self::OLD_INDEX);
            }

            $table->unique(
                ['organization_id', 'tv_screen', 'name'],
                self::NEW_INDEX
            );
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('menu_sections')) {
            return;
        }

        $duplicateExists = DB::table('menu_sections')
            ->select('organization_id', 'name')
            ->groupBy('organization_id', 'name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateExists) {
            throw new RuntimeException(
                'Cannot restore uq_section_org_name: menu sections with the same name exist on different TV screens.'
            );
        }

        $indexes = collect(Schema::getIndexes('menu_sections'))->pluck('name');

        Schema::table('menu_sections', function (Blueprint $table) use ($indexes) {
            if ($indexes->contains(self::NEW_INDEX)) {
                $table->dropUnique(self::NEW_INDEX);
            }

            if (!$indexes->contains(self::OLD_INDEX)) {
                $table->unique(
                    ['organization_id', 'name'],
                    self::OLD_INDEX
                );
            }
        });
    }
};
