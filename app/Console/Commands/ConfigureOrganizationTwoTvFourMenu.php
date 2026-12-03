<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Models\MenuSection;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ConfigureOrganizationTwoTvFourMenu extends Command
{
    protected $signature = 'menu:configure-org2-tv4 {--apply : Apply the changes to organization 2}';

    protected $description = 'Prepare the WOK, pasta and TV1 shawarma menu on organization 2 TV4';

    private const ORGANIZATION_ID = 2;

    private const SCREEN_NUMBER = 4;

    private const SCREEN_NAME = 'Лапша WOK';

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

        $this->info('Организация: ' . $organization->name . ' (ID ' . self::ORGANIZATION_ID . ')');
        $this->info('Экран: TV4 — ' . self::SCREEN_NAME);
        $this->newLine();

        $menu = $this->menuDefinition();

        try {
            $shawarmaItems = $this->loadShawarmaItems();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($menu as $sectionName => $items) {
            $this->line($sectionName . ':');

            foreach ($items as $item) {
                $this->line(sprintf(
                    '  • %s — %s ₽ / %s г',
                    $item['name'],
                    number_format($item['price'], 0, ',', ' '),
                    $item['weight']
                ));
            }
        }

        $this->line('Шаурма и донер:');
        foreach ($shawarmaItems as $item) {
            $this->line(sprintf(
                '  • %s — %s ₽ / %s %s',
                $item->name,
                number_format((float) $item->price, 0, ',', ' '),
                rtrim(rtrim((string) $item->weight, '0'), '.'),
                $item->unit
            ));
        }

        if (!$this->option('apply')) {
            $this->newLine();
            $this->warn('Режим проверки: база данных не изменена.');
            $this->line('Для применения запустите: php artisan menu:configure-org2-tv4 --apply');

            return self::SUCCESS;
        }

        $result = DB::transaction(function () use ($menu, $shawarmaItems): array {
            $lockedOrganization = Organization::query()
                ->whereKey(self::ORGANIZATION_ID)
                ->lockForUpdate()
                ->firstOrFail();

            $currentScreenCount = max(
                1,
                (int) ($lockedOrganization->tv_screens_count ?? 3)
            );

            $screenConfigs = $lockedOrganization->tv_screens_config ?? [];
            $screenConfig = $screenConfigs[self::SCREEN_NUMBER] ?? [];

            $screenConfig['name'] = self::SCREEN_NAME;
            $screenConfig['background_fit'] = $screenConfig['background_fit'] ?? 'cover';
            $screenConfig['rotation_seconds'] = (int) ($screenConfig['rotation_seconds'] ?? 0);

            $screenConfigs[self::SCREEN_NUMBER] = $screenConfig;

            $lockedOrganization->tv_screens_count = max(
                $currentScreenCount,
                self::SCREEN_NUMBER
            );
            $lockedOrganization->tv_screens_config = $screenConfigs;
            $lockedOrganization->save();

            $createdSections = 0;
            $createdItems = 0;
            $existingItems = 0;

            foreach ($menu as $sectionName => $items) {
                $section = MenuSection::query()
                    ->where('organization_id', self::ORGANIZATION_ID)
                    ->where('tv_screen', self::SCREEN_NUMBER)
                    ->where('name', $sectionName)
                    ->first();

                if (!$section) {
                    $maxSortOrder = $lockedOrganization->menuSections()->max('sort_order');

                    $section = $lockedOrganization->menuSections()->create([
                        'name' => $sectionName,
                        'sort_order' => ($maxSortOrder ?? 0) + 1,
                        'tv_screen' => self::SCREEN_NUMBER,
                        'is_active' => true,
                        'delivery_enabled' => true,
                        'pickup_enabled' => true,
                        'dine_in_enabled' => true,
                    ]);

                    $createdSections++;
                }

                foreach ($items as $itemData) {
                    $existingItem = MenuItem::query()
                        ->where('menu_section_id', $section->id)
                        ->where('name', $itemData['name'])
                        ->first();

                    if ($existingItem) {
                        $existingItem->fill([
                            'weight' => $itemData['weight'],
                            'unit' => 'г',
                            'price' => $itemData['price'],
                            'description' => $itemData['description'],
                            'sort_order' => array_search($itemData['name'], array_column($items, 'name'), true) + 1,
                            'is_active' => true,
                            'is_available' => true,
                        ])->save();

                        $existingItems++;

                        continue;
                    }

                    $maxItemSortOrder = $section->items()->max('sort_order');

                    $section->items()->create([
                        'name' => $itemData['name'],
                        'weight' => $itemData['weight'],
                        'unit' => 'г',
                        'price' => $itemData['price'],
                        'description' => $itemData['description'],
                        'sort_order' => ($maxItemSortOrder ?? 0) + 1,
                        'is_active' => true,
                        'image_path' => null,
                        'image_cid' => null,
                        'delivery_enabled' => true,
                        'pickup_enabled' => true,
                        'dine_in_enabled' => true,
                    ]);

                    $createdItems++;
                }
            }

            $shawarmaSection = MenuSection::query()
                ->where('organization_id', self::ORGANIZATION_ID)
                ->where('tv_screen', self::SCREEN_NUMBER)
                ->where('name', 'Шаурма и донер')
                ->first();

            if (!$shawarmaSection) {
                $maxSortOrder = $lockedOrganization->menuSections()->max('sort_order');

                $shawarmaSection = $lockedOrganization->menuSections()->create([
                    'name' => 'Шаурма и донер',
                    'sort_order' => ($maxSortOrder ?? 0) + 1,
                    'tv_screen' => self::SCREEN_NUMBER,
                    'is_active' => true,
                    'delivery_enabled' => true,
                    'pickup_enabled' => true,
                    'dine_in_enabled' => true,
                ]);

                $createdSections++;
            }

            foreach ($shawarmaItems as $sourceItem) {
                $existingItem = MenuItem::query()
                    ->where('menu_section_id', $shawarmaSection->id)
                    ->where('name', $sourceItem->name)
                    ->where('weight', $sourceItem->weight)
                    ->where('unit', $sourceItem->unit)
                    ->first();

                $sourceAttributes = [
                    'name' => $sourceItem->name,
                    'weight' => $sourceItem->weight,
                    'unit' => $sourceItem->unit,
                    'price' => $sourceItem->price,
                    'description' => $sourceItem->description,
                    'sort_order' => $sourceItem->sort_order,
                    'is_active' => $sourceItem->is_active,
                    'is_available' => $sourceItem->is_available,
                    'unavailable_reason' => $sourceItem->unavailable_reason,
                    'image_path' => $sourceItem->image_path,
                    'image_cid' => $sourceItem->image_cid,
                    'delivery_enabled' => $sourceItem->delivery_enabled,
                    'pickup_enabled' => $sourceItem->pickup_enabled,
                    'dine_in_enabled' => $sourceItem->dine_in_enabled,
                ];

                if ($existingItem) {
                    $existingItem->fill($sourceAttributes)->save();
                    $existingItems++;

                    continue;
                }

                $shawarmaSection->items()->create($sourceAttributes);

                /*
                    'name' => $sourceItem->name,
                    'weight' => $sourceItem->weight,
                    'unit' => $sourceItem->unit,
                    'price' => $sourceItem->price,
                    'description' => $sourceItem->description,
                    'sort_order' => $sourceItem->sort_order,
                    'is_active' => $sourceItem->is_active,
                    'is_available' => $sourceItem->is_available,
                    'unavailable_reason' => $sourceItem->unavailable_reason,
                    'image_path' => $sourceItem->image_path,
                    'image_cid' => $sourceItem->image_cid,
                    'delivery_enabled' => $sourceItem->delivery_enabled,
                    'pickup_enabled' => $sourceItem->pickup_enabled,
                    'dine_in_enabled' => $sourceItem->dine_in_enabled,
                ]);

                $createdItems++;
            }

            // Фиксируем порядок разделов TV4: WOK, затем паста, затем шаурма.
            $priority = ['Лапша WOK', 'Паста', 'Шаурма и донер'];
            $tv4Sections = MenuSection::query()
                ->where('organization_id', self::ORGANIZATION_ID)
                ->where('tv_screen', self::SCREEN_NUMBER)
                ->get()
                ->sortBy(function (MenuSection $section) use ($priority) {
                    $position = array_search($section->name, $priority, true);

                    return $position === false
                        ? count($priority) + (int) $section->sort_order
                        : $position;
                })
                ->values();

            foreach ($tv4Sections as $index => $section) {
                $section->sort_order = $index + 1;
                $section->save();
            }

            return [
                'screen_count' => (int) $lockedOrganization->tv_screens_count,
                'created_sections' => $createdSections,
                'created_items' => $createdItems,
                'existing_items' => $existingItems,
            ];
        });

        $this->newLine();
        $this->info('Настройки TV4 и меню организации №2 сохранены.');
        $this->line('Количество TV-экранов: ' . $result['screen_count']);
        $this->line('Создано разделов: ' . $result['created_sections']);
        $this->line('Создано блюд: ' . $result['created_items']);
        $this->line('Уже существовало и оставлено без изменений: ' . $result['existing_items']);
        $this->newLine();
        $this->line('Адрес экрана: /organization/2/tv?screen=4');

        return self::SUCCESS;
    }

    private function hasRequiredSchema(): bool
    {
        return Schema::hasTable('organizations')
            && Schema::hasTable('menu_sections')
            && Schema::hasTable('menu_items')
            && Schema::hasColumn('organizations', 'tv_screens_count')
            && Schema::hasColumn('organizations', 'tv_screens_config')
            && Schema::hasColumns('menu_sections', [
                'organization_id',
                'name',
                'sort_order',
                'tv_screen',
                'is_active',
                'delivery_enabled',
                'pickup_enabled',
                'dine_in_enabled',
            ])
            && Schema::hasColumns('menu_items', [
                'menu_section_id',
                'name',
                'weight',
                'unit',
                'price',
                'description',
                'sort_order',
                'is_active',
                'is_available',
                'unavailable_reason',
                'image_path',
                'image_cid',
                'delivery_enabled',
                'pickup_enabled',
                'dine_in_enabled',
            ]);
    }

    /**
     * Загружает ровно шесть подтверждённых вариантов шаурмы с TV1.
     * Данные копируются из реальных записей, включая описания, цены и изображения.
     */
    /**
     * Все 11 подтверждённых активных позиций шаурмы TV1.
     * Их актуальные цены, описания и медиа копируются из БД, а не задаются повторно.
     */
    private function expectedShawarmaItems(): array
    {
        return [
            ['name' => 'Классическая', 'weight' => 370, 'unit' => 'г'],
            ['name' => 'Классическая (больше мяса)', 'weight' => 410, 'unit' => 'г'],
            ['name' => 'Томатос', 'weight' => 360, 'unit' => 'г'],
            ['name' => 'Томатос (больше мяса)', 'weight' => 400, 'unit' => 'г'],
            ['name' => 'Деревенская', 'weight' => 370, 'unit' => 'г'],
            ['name' => 'Деревенская (больше мяса)', 'weight' => 410, 'unit' => 'г'],
            ['name' => 'Сырная', 'weight' => 350, 'unit' => 'г'],
            ['name' => 'Сырная (больше мяса)', 'weight' => 390, 'unit' => 'г'],
            ['name' => 'Вегетарианская', 'weight' => 350, 'unit' => 'г'],
            ['name' => 'Шаурма Цезарь', 'weight' => 370, 'unit' => 'г'],
            ['name' => 'Денер бокс', 'weight' => 360, 'unit' => 'г'],
        ];
    }

    private function loadShawarmaItems(): array
    {
        $expectedItems = $this->expectedShawarmaItems();

        $names = array_column($expectedItems, 'name');

        $sourceSections = MenuSection::query()
            ->where('organization_id', self::ORGANIZATION_ID)
            ->where('tv_screen', 1)
            ->where('is_active', true)
            ->whereHas('items', function ($query) use ($names) {
                $query->whereIn('name', $names)
                    ->where('is_active', true)
                    ->where('is_available', true);
            })
            ->with(['items' => function ($query) use ($names) {
                $query->whereIn('name', $names)
                    ->where('is_active', true)
                    ->where('is_available', true)
                    ->orderBy('sort_order')
                    ->orderBy('id');
            }])
            ->get();

        $sourceItems = $sourceSections->flatMap(function (MenuSection $section) {
            return $section->items;
        });

        $resolvedItems = [];

        foreach ($expectedItems as $definition) {
            $matches = $sourceItems->filter(function (MenuItem $item) use ($definition) {
                return $item->name === $definition['name']
                    && (float) $item->weight === (float) $definition['weight']
                    && $item->unit === $definition['unit'];
            })->values();

            if ($matches->count() !== 1) {
                throw new RuntimeException(sprintf(
                    'Для TV4 требуется ровно одна активная и доступная позиция TV1: %s, %s %s. Найдено: %d. Ничего не применено.',
                    $definition['name'],
                    $definition['weight'],
                    $definition['unit'],
                    $matches->count()
                ));
            }

            $resolvedItems[] = $matches->first();
        }

        return $resolvedItems;
    }

    private function menuDefinition(): array
    {
        return [
            'Лапша WOK' => [
                [
                    'name' => 'Манго чили',
                    'weight' => 300,
                    'price' => 350,
                    'description' => 'Лапша удон, жареная курица, болгарский перец, красный лук, морковь, соус манго чили, зелёный лук, кунжут.',
                ],
                [
                    'name' => 'Терияки',
                    'weight' => 300,
                    'price' => 350,
                    'description' => 'Лапша удон, жареная курица, болгарский перец, красный лук, морковь, соус терияки, зелёный лук, кунжут.',
                ],
                [
                    'name' => 'Сладкий чили',
                    'weight' => 300,
                    'price' => 350,
                    'description' => 'Лапша удон, жареная курица, болгарский перец, красный лук, морковь, соус сладкий чили, зелёный лук, кунжут.',
                ],
                [
                    'name' => 'С креветками Терияки',
                    'weight' => 300,
                    'price' => 380,
                    'description' => 'Лапша удон, креветки, болгарский перец, красный лук, морковь, соус терияки, зелёный лук, кунжут.',
                ],
            ],
            'Паста' => [
                [
                    'name' => 'Карбонара',
                    'weight' => 330,
                    'price' => 350,
                    'description' => 'Феттучини, бекон, красный лук, сливки, моцарелла, пармезан, желток.',
                ],
                [
                    'name' => 'С курицей и грибами',
                    'weight' => 330,
                    'price' => 350,
                    'description' => 'Феттучини, жареная курица, шампиньоны, репчатый лук, сливки, моцарелла, зелёный лук.',
                ],
            ],
        ];
    }
}
