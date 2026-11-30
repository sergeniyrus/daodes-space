<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Models\MenuSection;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ConfigureOrganizationTwoTopTvScreens extends Command
{
    protected $signature = 'menu:configure-org2-top-tv-screens {--apply : Apply the changes to organization 2}';

    protected $description = 'Prepare two additional top-selling menu screens for organization 2';

    private const ORGANIZATION_ID = 2;

    private const SCREENS = [
        5 => [
            'name' => 'Хиты кухни',
            'sections' => [
                'Шаурма и донер' => [
                    ['name' => 'Классическая', 'weight' => 370, 'unit' => 'г'],
                    ['name' => 'Деревенская', 'weight' => 370, 'unit' => 'г'],
                    ['name' => 'Шаурма Цезарь', 'weight' => 370, 'unit' => 'г'],
                    ['name' => 'Классическая (больше мяса)', 'weight' => 410, 'unit' => 'г'],
                    ['name' => 'Денер бокс', 'weight' => 360, 'unit' => 'г'],
                ],
                'Горячее и закуски' => [
                    ['name' => 'Картофель фри', 'weight' => 180, 'unit' => 'г'],
                    ['name' => 'Картофель фри', 'weight' => 100, 'unit' => 'г'],
                    ['name' => 'Наггетсы куриные 5 шт', 'weight' => 100, 'unit' => 'г'],
                    ['name' => 'Наггетсы куриные 9 шт', 'weight' => 180, 'unit' => 'г'],
                    ['name' => 'Сырные палочки 5 шт', 'weight' => 100, 'unit' => 'г'],
                    ['name' => 'Сэндвич с курицей', 'weight' => 200, 'unit' => 'г'],
                    ['name' => 'Терияки', 'weight' => 300, 'unit' => 'г'],
                    ['name' => 'Стрипсы куриные 5 шт', 'weight' => 160, 'unit' => 'г'],
                    ['name' => 'Сэндвич с ветчиной и сыром', 'weight' => 200, 'unit' => 'г'],
                    ['name' => 'С курицей и грибами', 'weight' => 330, 'unit' => 'г'],
                    ['name' => 'Карбонара', 'weight' => 330, 'unit' => 'г'],
                ],
            ],
        ],
        6 => [
            'name' => 'Напитки и десерты',
            'sections' => [
                'Напитки' => [
                    ['name' => 'Морс брусничный', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Лимонад', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Капучино', 'weight' => 300, 'unit' => 'мл'],
                    ['name' => 'Компот из сухофруктов', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Напиток из шиповника', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Бон Аква без газов', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Добрый Кола', 'weight' => 500, 'unit' => 'мл'],
                ],
                'Молочные коктейли' => [
                    ['name' => 'Молочный коктейль клубничный', 'weight' => 300, 'unit' => 'мл'],
                    ['name' => 'Молочный коктейль', 'weight' => 300, 'unit' => 'мл'],
                    ['name' => 'Молочный коктейль клубничный', 'weight' => 500, 'unit' => 'мл'],
                    ['name' => 'Молочный коктейль', 'weight' => 500, 'unit' => 'мл'],
                ],
                'Десерты' => [
                    ['name' => 'Мороженое в рожке 🍦', 'weight' => 100, 'unit' => 'г'],
                    ['name' => 'Меренги', 'weight' => 25, 'unit' => 'г'],
                ],
                'Соусы и добавки' => [
                    ['name' => 'Соус сырный', 'weight' => 25, 'unit' => 'г'],
                    ['name' => 'Соус кетчуп', 'weight' => 25, 'unit' => 'г'],
                    ['name' => 'Соус чесночный', 'weight' => 25, 'unit' => 'г'],
                ],
            ],
        ],
    ];

    public function handle(): int
    {
        if (!$this->hasRequiredSchema()) {
            $this->error('Не найдена необходимая схема меню или TV-экранов. Проверьте миграции перед запуском.');

            return self::FAILURE;
        }

        $organization = Organization::query()->find(self::ORGANIZATION_ID);

        if (!$organization) {
            $this->error('Организация с ID 2 не найдена.');

            return self::FAILURE;
        }

        $this->info('Организация: ' . $organization->name . ' (ID 2)');
        $missing = [];
        $matched = [];

        $sourceItems = MenuItem::query()
            ->whereHas('section', function ($query) {
                $query->where('organization_id', self::ORGANIZATION_ID)
                    ->where('is_active', true);
            })
            ->where('is_active', true)
            ->with('section')
            ->orderBy('id')
            ->get();

        $ambiguous = [];

        foreach (self::SCREENS as $screen => $screenData) {
            $this->newLine();
            $this->info('TV' . $screen . ' — ' . $screenData['name']);

            foreach ($screenData['sections'] as $sectionName => $names) {
                $this->line('  ' . $sectionName . ':');

                foreach ($names as $definition) {
                    $name = $definition['name'];
                    $matches = $sourceItems->filter(fn (MenuItem $item) =>
                        $this->normalizeName($item->name) === $this->normalizeName($name)
                        && (string) $item->weight === (string) $definition['weight']
                        && $this->normalizeName((string) $item->unit) === $this->normalizeName($definition['unit'])
                    );

                    if ($matches->isEmpty()) {
                        $missing[] = $name;
                        $this->error('    НЕ НАЙДЕНО в активном меню: ' . $name);
                        continue;
                    }

                    // Не выбираем случайную цену, если одинаковое название есть
                    // в нескольких разделах с разными характеристиками.
                    $sourceVariants = $matches->map(function (MenuItem $item) {
                        return sha1(json_encode([
                            'price' => (string) $item->price,
                            'weight' => (string) $item->weight,
                            'unit' => $item->unit,
                            'description' => $item->description,
                            'image_path' => $item->image_path,
                            'image_cid' => $item->image_cid,
                            'delivery_enabled' => (bool) $item->delivery_enabled,
                            'pickup_enabled' => (bool) $item->pickup_enabled,
                            'dine_in_enabled' => (bool) $item->dine_in_enabled,
                        ], JSON_UNESCAPED_UNICODE));
                    })->unique();

                    if ($sourceVariants->count() > 1) {
                        $ambiguous[] = $name;
                        $this->error('    НЕОДНОЗНАЧНО: одинаковое название имеет разные данные в активном меню: ' . $name);
                        continue;
                    }

                    $source = $matches->first();

                    $matched[$screen][$sectionName][] = [
                        'name' => $name,
                        'weight' => $definition['weight'],
                        'unit' => $definition['unit'],
                        'source_id' => $source->id,
                    ];

                    $this->line(sprintf(
                        '    • %s — %s ₽ / %s %s',
                        $source->name,
                        number_format((float) $source->price, 0, ',', ' '),
                        $source->weight ?? '—',
                        $source->unit ?? ''
                    ));
                }
            }
        }

        $inactiveTargets = [];
        $duplicateTargets = [];
        $conflictingTargets = [];

        foreach (self::SCREENS as $screen => $screenData) {
            foreach ($screenData['sections'] as $sectionName => $names) {
                $targetSection = MenuSection::query()
                    ->where('organization_id', self::ORGANIZATION_ID)
                    ->where('tv_screen', $screen)
                    ->where('name', $sectionName)
                    ->first();

                if (!$targetSection) {
                    continue;
                }

                if (!$targetSection->is_active) {
                    $inactiveTargets[] = 'раздел TV' . $screen . ': ' . $sectionName;
                    continue;
                }

                $targetItems = $targetSection->items()->get();

                foreach ($names as $definition) {
                    $name = $definition['name'];
                    $existingItems = $targetItems->filter(fn (MenuItem $item) =>
                        $this->normalizeName($item->name) === $this->normalizeName($name)
                        && (string) $item->weight === (string) $definition['weight']
                        && $this->normalizeName((string) $item->unit) === $this->normalizeName($definition['unit'])
                    );

                    if ($existingItems->isEmpty()) {
                        continue;
                    }

                    if ($existingItems->contains(fn (MenuItem $item) => !$item->is_active)) {
                        $inactiveTargets[] = 'блюдо TV' . $screen . ': ' . $name;
                    }

                    if ($existingItems->count() > 1) {
                        $duplicateTargets[] = 'TV' . $screen . ': ' . $name . ' (' . $existingItems->count() . ' записей)';
                    }

                    $sourceEntry = collect($matched[$screen][$sectionName] ?? [])
                        ->first(fn (array $entry) =>
                            $this->normalizeName($entry['name']) === $this->normalizeName($name)
                            && (string) $entry['weight'] === (string) $definition['weight']
                            && $this->normalizeName((string) $entry['unit']) === $this->normalizeName($definition['unit'])
                        );

                    if (!$sourceEntry) {
                        continue;
                    }

                    $source = $sourceItems->firstWhere('id', $sourceEntry['source_id']);

                    if (!$source) {
                        continue;
                    }

                    foreach ($existingItems as $existing) {
                        $sameData = (string) $existing->price === (string) $source->price
                            && (string) $existing->weight === (string) $source->weight
                            && (string) $existing->unit === (string) $source->unit
                            && (string) $existing->description === (string) $source->description
                            && (string) $existing->image_path === (string) $source->image_path
                            && (string) $existing->image_cid === (string) $source->image_cid
                            && (bool) $existing->delivery_enabled === (bool) $source->delivery_enabled
                            && (bool) $existing->pickup_enabled === (bool) $source->pickup_enabled
                            && (bool) $existing->dine_in_enabled === (bool) $source->dine_in_enabled;

                        if (!$sameData) {
                            $conflictingTargets[] = 'TV' . $screen . ': ' . $name . ' (данные отличаются от исходного блюда ID ' . $source->id . ')';
                            break;
                        }
                    }
                }
            }
        }

        if ($missing !== [] || $ambiguous !== [] || $inactiveTargets !== [] || $duplicateTargets !== [] || $conflictingTargets !== []) {
            $this->newLine();
            $this->error('Нельзя применить настройку: предварительная проверка обнаружила проблемы.');

            if ($missing !== []) {
                $this->line('Не найдены активные позиции: ' . implode('; ', $missing));
            }

            if ($ambiguous !== []) {
                $this->line('Неоднозначные исходные позиции: ' . implode('; ', $ambiguous));
            }

            if ($inactiveTargets !== []) {
                $this->line('Уже существующие неактивные целевые записи (не будут автоматически активированы): ' . implode('; ', $inactiveTargets));
            }

            if ($duplicateTargets !== []) {
                $this->line('Дубликаты на целевых экранах: ' . implode('; ', $duplicateTargets));
            }

            if ($conflictingTargets !== []) {
                $this->line('Целевые блюда отличаются от исходных: ' . implode('; ', $conflictingTargets));
            }

            $this->line('Исправьте данные меню организации №2 и повторите dry-run. База данных не изменена.');

            return self::FAILURE;
        }

        if (!$this->option('apply')) {
            $this->newLine();
            $this->warn('Режим проверки: база данных не изменена.');
            $this->line('Для применения: php artisan menu:configure-org2-top-tv-screens --apply');

            return self::SUCCESS;
        }

        $result = DB::transaction(function () use ($matched): array {
            $organization = Organization::query()
                ->whereKey(self::ORGANIZATION_ID)
                ->lockForUpdate()
                ->firstOrFail();

            $screenConfigs = $organization->tv_screens_config ?? [];
            $createdSections = 0;
            $createdItems = 0;
            $existingItems = 0;

            foreach (self::SCREENS as $screen => $screenData) {
                foreach (['name', 'background_fit', 'rotation_seconds'] as $key) {
                    // Preserve existing screen configuration and background CID.
                    if ($key === 'name') {
                        $screenConfigs[$screen][$key] = $screenData['name'];
                    } elseif (!isset($screenConfigs[$screen][$key])) {
                        $screenConfigs[$screen][$key] = $key === 'background_fit' ? 'cover' : 0;
                    }
                }

                foreach ($screenData['sections'] as $sectionName => $names) {
                    $section = MenuSection::query()
                        ->where('organization_id', self::ORGANIZATION_ID)
                        ->where('tv_screen', $screen)
                        ->where('name', $sectionName)
                        ->first();

                    if (!$section) {
                        $section = $organization->menuSections()->create([
                            'name' => $sectionName,
                            'sort_order' => ((int) $organization->menuSections()->max('sort_order')) + 1,
                            'tv_screen' => $screen,
                            'is_active' => true,
                            'delivery_enabled' => true,
                            'pickup_enabled' => true,
                            'dine_in_enabled' => true,
                        ]);
                        $createdSections++;
                    }

                    foreach ($matched[$screen][$sectionName] as $entry) {
                        $source = MenuItem::query()->findOrFail($entry['source_id']);
                        $alreadyThere = $section->items()
                            ->get()
                            ->first(fn (MenuItem $item) =>
                                $this->normalizeName($item->name) === $this->normalizeName($entry['name'])
                                && (string) $item->weight === (string) $entry['weight']
                                && $this->normalizeName((string) $item->unit) === $this->normalizeName($entry['unit'])
                            );

                        if ($alreadyThere) {
                            $existingItems++;
                            continue;
                        }

                        $copy = $source->replicate();
                        $copy->menu_section_id = $section->id;
                        $copy->sort_order = ((int) $section->items()->max('sort_order')) + 1;
                        $copy->save();
                        $createdItems++;
                    }
                }
            }

            $organization->tv_screens_count = max(
                6,
                (int) ($organization->tv_screens_count ?? 3)
            );
            $organization->tv_screens_config = $screenConfigs;
            $organization->save();

            return compact('createdSections', 'createdItems', 'existingItems');
        });

        $this->newLine();
        $this->info('TV5 и TV6 настроены.');
        $this->line('Создано разделов: ' . $result['createdSections']);
        $this->line('Скопировано позиций: ' . $result['createdItems']);
        $this->line('Уже присутствовало на целевых экранах: ' . $result['existingItems']);
        $this->line('TV5: /organization/2/tv?screen=5');
        $this->line('TV6: /organization/2/tv?screen=6');

        return self::SUCCESS;
    }

    private function normalizeName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim(Str::lower($name)));
    }

    private function hasRequiredSchema(): bool
    {
        return Schema::hasTable('organizations')
            && Schema::hasTable('menu_sections')
            && Schema::hasTable('menu_items')
            && Schema::hasColumn('organizations', 'tv_screens_count')
            && Schema::hasColumn('organizations', 'tv_screens_config')
            && Schema::hasColumns('menu_sections', [
                'organization_id', 'name', 'sort_order', 'tv_screen', 'is_active',
                'delivery_enabled', 'pickup_enabled', 'dine_in_enabled',
            ])
            && Schema::hasColumns('menu_items', [
                'menu_section_id', 'name', 'weight', 'unit', 'price', 'description',
                'sort_order', 'is_active', 'image_path', 'image_cid',
                'delivery_enabled', 'pickup_enabled', 'dine_in_enabled',
            ]);
    }
}
