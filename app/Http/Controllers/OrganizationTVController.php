<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\IPFSService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Illuminate\View\View;

class OrganizationTVController extends Controller
{
    /**
     * Публичный экран меню конкретной организации.
     *
     * Поддерживает адреса:
     * /organization/2/tv?1
     * /organization/2/tv?2
     * /organization/2/tv?3
     * а также /organization/2/tv?screen=1
     */
    public function show(Request $request, Organization $organization): View
    {
        abort_unless($organization->isActive(), 404);

        $screen = $request->query('screen');

        if ($screen === null) {
            foreach ([1, 2, 3] as $candidate) {
                if ($request->query->has((string) $candidate)) {
                    $screen = $candidate;
                    break;
                }
            }
        }

        abort_unless(is_numeric($screen), 404);

        $screen = (int) $screen;
        abort_unless($screen >= 1 && $screen <= max(1, (int) ($organization->tv_screens_count ?? 3)), 404);
        if ($screen === 8) {
            abort_unless((int) $organization->id === 2, 404);
        }

        $screenConfigs = $organization->tv_screens_config ?? [];
        $screenConfig = $screenConfigs[$screen] ?? [];
        $hasCustomSections = array_key_exists('section_ids', $screenConfig);

        $sections = $organization->menuSections()
            ->where('is_active', true)
            ->when(
                !$hasCustomSections && $screen === 5,
                function ($query) {
                    // TV5 показывает только активный раздел шаурмы/дёнера,
                    // независимо от прежнего номера экрана у этого раздела.
                    $query->where(function ($sectionQuery) {
                        $sectionQuery
                            ->whereRaw('LOWER(name) LIKE ?', ['%шаурма%'])
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%дёнер%'])
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%донер%']);
                    });
                },
                function ($query) use ($screen, $organization, $screenConfig, $hasCustomSections) {
                    if ($hasCustomSections) {
                        $query->whereIn('id', array_map('intval', $screenConfig['section_ids'] ?? []));
                        return;
                    }
                    if ($screen === 6) {
                        // TV6 — отдельное меню только для лапши WOK и пасты.
                        $query->where(function ($sectionQuery) {
                            $sectionQuery
                                ->whereRaw('LOWER(name) LIKE ?', ['%wok%'])
                                ->orWhereRaw('LOWER(name) LIKE ?', ['%паста%']);
                        });

                        return;
                    }

                    if ($screen === 1 && (int) $organization->id === 2) {
                        // TV1 организации: состав и порядок разделов полностью задаются
                        // в настройках меню через поле tv_screen.
                        $query->where('tv_screen', 1);

                        return;
                    }

                    if ($screen === 2) {
                        // TV2 показывает только разделы, назначенные менеджером на экран 2.
                        // Неактивные разделы уже исключены общим where('is_active', true).
                        $query->where('tv_screen', 2);

                        return;
                    }

                    if ($screen === 3) {
                        // TV3 организации повторяет состав старого TV3:
                        // домашние напитки, коктейли, напитки, кофе,
                        // мороженое, пиво и кондитерские изделия.
                        $query->whereIn('id', [5, 6, 7, 8, 11, 12, 13]);

                        return;
                    }

                    if ($screen === 8) {
                        // TV8 организации 2 показывает только раздел №36.
                        $query->where('id', 36);

                        return;
                    }

                    if ($screen === 7) {
                        // TV7 использует конкретные разделы организации:
                        // 34 — хот-доги, 35 — курица гриль.
                        $query->whereIn('id', [34, 35]);

                        return;
                    }

                    $query->where('tv_screen', $screen);
                }
            )
            ->with([
                'items' => function ($query) {
                    $query->where('is_active', true)
                        ->where('is_available', true)
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Экраны 2 и 3 используют отдельные копии шаблонов TV2/TV3.
        // Товары и названия разделов берутся из текущей организации.
        $menuItems = $sections->flatMap(fn ($section) => $section->items)->values();

        // Единое представление блюд для TV1/TV4/TV5/TV6/TV7/TV8:
        // одинаковые названия внутри одного раздела показываются одной карточкой,
        // а исходные модели остаются отдельными вариантами с собственными весом и ценой.
        $sections->each(function ($section) {
            $section->setAttribute(
                'tv_display_items',
                $section->items
                    ->groupBy(function ($item) {
                        $name = preg_replace('/\\s+/u', ' ', trim((string) $item->name));

                        return mb_strtolower($name) . '|' . mb_strtolower(preg_replace('/\\s+/u', ' ', trim((string) ($item->unit ?? ''))));
                    })
                    ->map(function ($items) {
                        $first = $items->first();
                        $description = $items->first(fn ($item) => filled($item->description));
                        $image = $items->first(fn ($item) => filled($item->image_url));

                        return (object) [
                            'name' => trim((string) $first->name),
                            'description' => $description?->description,
                            'image_url' => $image?->image_url,
                            'variants' => $items
                                ->sortBy(fn ($item) => $item->weight === null ? PHP_FLOAT_MAX : (float) $item->weight)
                                ->values(),
                        ];
                    })
                    ->values()
            );
        });

        $sectionNames = $sections->pluck('name', 'id');

        $screenCount = max(1, (int) ($organization->tv_screens_count ?? 3));
        $backgroundUrl = null;

        if (!empty($screenConfig['background_cid'])) {
            $backgroundUrl = app(IPFSService::class)->gatewayUrl(
                $screenConfig['background_cid']
            );
        } else {
            // Совместимость со старыми фонами до их переноса в IPFS.
            foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                $backgroundPath = 'images/org/' . $organization->id
                    . '/tv-backgrounds/tv' . $screen . '.' . $extension;

                if (is_file(public_path($backgroundPath))) {
                    $backgroundUrl = asset($backgroundPath);
                    break;
                }
            }
        }
        // Старые/неполные настройки экрана могут не содержать background_fit.
        // Используем безопасное значение по умолчанию и не обращаемся к отсутствующему ключу.
        $configuredBackgroundFit = $screenConfig['background_fit'] ?? 'cover';
        $backgroundFit = in_array($configuredBackgroundFit, ['cover', 'contain', 'stretch'], true)
            ? $configuredBackgroundFit
            : 'cover';

        $viewData = [
            'screenNumber' => $screen,
            'organization' => $organization,
            'screen' => $screen,
            'screenCount' => $screenCount,
            'screenName' => match ($screen) {
                // У организации 2 TV1 имеет фиксированную специализацию; остальные организации
                // используют имя экрана, сохранённое в настройках.
                1 => (int) $organization->id === 2
                    ? (trim((string) ($screenConfig['name'] ?? '')) !== ''
                        && !in_array(trim((string) ($screenConfig['name'] ?? '')), ['TV1', 'TV-экран 1'], true)
                        ? trim((string) $screenConfig['name'])
                        : 'НАШИ НОВИНКИ')
                    : (trim((string) ($screenConfig['name'] ?? '')) ?: 'TV1'),
                2 => trim((string) ($screenConfig['name'] ?? '')) ?: 'TV2',
                3 => 'TV3',
                5 => trim((string) ($screenConfig['name'] ?? '')) !== ''
                    && trim((string) ($screenConfig['name'] ?? '')) !== 'TV-экран 5'
                    ? trim((string) $screenConfig['name'])
                    : 'ШАУРМА & ДЁНЕР',
                6 => trim((string) ($screenConfig['name'] ?? '')) !== ''
                    && trim((string) ($screenConfig['name'] ?? '')) !== 'TV-экран 6'
                    ? trim((string) $screenConfig['name'])
                    : 'ЛАПША WOK & ПАСТА',
                7 => trim((string) ($screenConfig['name'] ?? '')) !== ''
                    && trim((string) ($screenConfig['name'] ?? '')) !== 'TV-экран 7'
                    ? trim((string) $screenConfig['name'])
                    : 'ХОТ-ДОГИ & КУРИЦА ГРИЛЬ',
                8 => trim((string) ($screenConfig['name'] ?? '')) ?: 'Меню раздела 36',
                default => trim((string) ($screenConfig['name'] ?? '')) ?: 'TV-экран ' . $screen,
            },
            'backgroundFit' => $backgroundFit,
            'hasCustomScreenDesign' => !empty($screenConfig['design']) && is_array($screenConfig['design']),
            'screenDesign' => array_merge([
                'font_family' => 'inter',
                'title_size' => 52,
                'section_size' => 30,
                'item_size' => 27,
                'description_size' => 18,
                'weight_size' => 20,
                'price_size' => 34,
                'font_weight' => 800,
                'line_height' => 1.2,
                'grid_columns' => 0,
                'dish_columns' => 0,
                'dish_rows' => 0,
                'card_gap' => 12,
                'card_padding' => 12,
                'image_size' => 28,
                'card_radius' => 14,
                'card_opacity' => 82,
                'background_color' => '#E9E3D8',
                'title_color' => '#39332C',
                'section_color' => '#6B563E',
                'item_color' => '#39332C',
                'description_color' => '#655F56',
                'weight_color' => '#78836B',
                'price_color' => '#9B5E2E',
                'card_color' => '#FFF9EF',
            ], is_array($screenConfig['design'] ?? null) ? $screenConfig['design'] : []),
            'screenLayout' => isset($screenConfig['layout']) ? (int) $screenConfig['layout'] : null,
            'tv2Theme' => (string) ($screenConfig['theme'] ?? 'bright-red'),
            'tv2Colors' => array_merge([
                'section_bg' => '#FFF0F0',
                'section_border' => '#FF2424',
                'section_title' => '#C90016',
                'card_bg' => '#FFFFFF',
                'card_border' => '#FF5A5A',
                'item_name' => '#A90012',
                'description' => '#492126',
                'weight' => '#8D1B28',
                'price' => '#E00018',
                'screen_title' => '#C90016',
            ], is_array($screenConfig['colors'] ?? null) ? array_intersect_key(
                $screenConfig['colors'],
                array_flip(['section_bg', 'section_border', 'section_title', 'card_bg', 'card_border', 'item_name', 'description', 'weight', 'price', 'screen_title'])
            ) : []),
            'rotationSeconds' => max(0, min(3600, (int) ($screenConfig['rotation_seconds'] ?? 0))),
            'sections' => $sections,
            'menuItems' => $menuItems,
            'sectionNames' => $sectionNames,
            'backgroundUrl' => $backgroundUrl,
        ];

        return view(
            match ($screen) {
                1 => (int) $organization->id === 2 ? 'tv.organization-tv1' : 'tv.organization',
                2 => 'tv.organization-tv2',
                3 => 'tv.organization-tv3',
                5 => 'tv.organization-shawarma',
                6 => 'tv.organization-wok-pasta',
                7 => 'tv.organization-hotdogs-grill',
                8 => 'tv.organization-section-six',
                default => 'tv.organization',
            },
            $viewData
        );
    }


    /**
     * Отдельный экран выбора TV-экрана перед открытием редактора.
     */
    public function studioIndex(Organization $organization): View
    {
        abort_unless((int) $organization->id === 2, 404);

        $screenCount = max(1, min(20, (int) ($organization->tv_screens_count ?? 3)));
        $configs = $organization->tv_screens_config ?? [];
        $screens = [];

        for ($screen = 1; $screen <= $screenCount; $screen++) {
            $config = $configs[$screen] ?? [];
            $screens[] = [
                'number' => $screen,
                'name' => trim((string) ($config['name'] ?? '')) ?: 'TV-экран ' . $screen,
                'has_design' => !empty($config['design']) && is_array($config['design']),
                'sections_count' => count($config['section_ids'] ?? []),
            ];
        }

        return view('organizations.tv-studio', [
            'organization' => $organization,
            'screens' => $screens,
        ]);
    }

    /**
     * Полноэкранная студия оформления TV-экрана организации №2.
     */
    public function constructor(Organization $organization, int $screen): View
    {
        abort_unless((int) $organization->id === 2, 404);
        abort_unless($screen >= 1 && $screen <= min(20, (int) ($organization->tv_screens_count ?? 3)), 404);

        $config = ($organization->tv_screens_config ?? [])[$screen] ?? [];
        $sections = $organization->menuSections()
            ->where('is_active', true)
            ->withCount(['items' => function ($query) {
                $query->where('is_active', true)->where('is_available', true);
            }])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('organizations.tv-constructor', [
            'organization' => $organization,
            'screen' => $screen,
            'config' => $config,
            'design' => is_array($config['design'] ?? null) ? $config['design'] : [],
            'sections' => $sections,
            'selectedSectionIds' => array_key_exists('section_ids', $config)
                ? array_map('intval', $config['section_ids'])
                : $sections->filter(function ($section) use ($screen) {
                    if ($screen === 3) return in_array((int) $section->id, [5, 6, 7, 8, 11, 12, 13], true);
                    if ($screen === 5) return preg_match('/шаурма|д[её]нер/i', $section->name) === 1;
                    if ($screen === 6) return preg_match('/wok|паста/i', $section->name) === 1;
                    if ($screen === 7) return in_array((int) $section->id, [34, 35], true);
                    if ($screen === 8) return (int) $section->id === 36;
                    return (int) $section->tv_screen === $screen;
                })->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    /**
     * Сохраняет состав разделов и оформление выбранного TV-экрана.
     */
    public function saveConstructor(Request $request, Organization $organization, int $screen)
    {
        abort_unless((int) $organization->id === 2, 404);
        abort_unless($screen >= 1 && $screen <= min(20, (int) ($organization->tv_screens_count ?? 3)), 404);

        $validated = $request->validate([
            'screen_name' => ['required', 'string', 'max:60'],
            'design_theme' => ['nullable', 'in:aurora,nordic,minimal,editorial,neon,warm,glass'],
            'screen_theme' => ['sometimes', 'in:bright-red,classic-light'],
            'screen_layout' => ['sometimes', 'integer', 'in:0,1,2,4,6,8,9,12'],
            'section_ids' => ['sometimes', 'array'],
            'section_ids.*' => ['integer', 'distinct'],
            'design' => ['required', 'array'],
            'design.font_family' => ['required', 'in:inter,arial,georgia,verdana'],
            'design.title_size' => ['required', 'integer', 'min:20', 'max:120'],
            'design.section_size' => ['required', 'integer', 'min:14', 'max:72'],
            'design.item_size' => ['required', 'integer', 'min:12', 'max:60'],
            'design.description_size' => ['required', 'integer', 'min:10', 'max:36'],
            'design.weight_size' => ['required', 'integer', 'min:10', 'max:36'],
            'design.price_size' => ['required', 'integer', 'min:14', 'max:72'],
            'design.font_weight' => ['required', 'integer', 'min:400', 'max:900'],
            'design.line_height' => ['required', 'numeric', 'min:0.9', 'max:1.8'],
            'design.grid_columns' => ['required', 'integer', 'in:0,1,2,3,4'],
            'design.dish_columns' => ['required', 'integer', 'in:0,1,2,3,4,5,6,7,8,9,10,11,12'],
            'design.dish_rows' => ['required', 'integer', 'in:0,1,2,3,4,5,6'],
            'design.card_gap' => ['required', 'integer', 'min:0', 'max:40'],
            'design.card_padding' => ['required', 'integer', 'min:0', 'max:40'],
            'design.image_size' => ['required', 'integer', 'min:12', 'max:45'],
            'design.card_radius' => ['required', 'integer', 'min:0', 'max:40'],
            'design.card_opacity' => ['required', 'integer', 'min:30', 'max:100'],
            'design.background_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.title_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.section_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.item_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.description_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.weight_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.price_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.card_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $validSectionIds = $organization->menuSections()
            ->whereIn('id', array_map('intval', $validated['section_ids'] ?? []))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_if(count($validSectionIds) !== count($validated['section_ids'] ?? []), 422, 'Выбраны недопустимые разделы.');

        DB::transaction(function () use ($organization, $screen, $validated, $validSectionIds) {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $configs = $locked->tv_screens_config ?? [];
            $current = $configs[$screen] ?? [];
            $configs[$screen] = array_merge($current, [
                'name' => trim($validated['screen_name']),
                'section_ids' => $validSectionIds,
                'design' => array_merge(is_array($current['design'] ?? null) ? $current['design'] : [], $validated['design']),
            ]);
            if (!empty($validated['design_theme'])) {
                $configs[$screen]['design_theme'] = $validated['design_theme'];
            }
            if ($screen === 2) {
                if (array_key_exists('screen_theme', $validated)) {
                    $configs[$screen]['theme'] = $validated['screen_theme'];
                }
                if (array_key_exists('screen_layout', $validated)) {
                    $configs[$screen]['layout'] = (int) $validated['screen_layout'];
                }
            }
            $locked->tv_screens_config = $configs;
            $locked->save();
        });

        return redirect()->route('organizations.tv.constructor', [$organization, $screen])
            ->with('success', 'Экран сохранён.');
    }

    /**
     * Полное меню организации для просмотра и печати на бумаге A4.
     */
    public function printMenu(Organization $organization): View
    {
        abort_unless($organization->isActive(), 404);

        $sections = $organization->menuSections()
            ->where('is_active', true)
            ->where('tv_screen', '<=', 4)
            ->whereHas('items', function ($query) {
                $query->where('is_active', true);
            })
            ->with([
                'items' => function ($query) {
                    $query->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('tv.organization-print', [
            'organization' => $organization,
            'sections' => $sections,
        ]);
    }

    /**
     * Создание дополнительного TV-экрана.
     */
    public function createScreen(Request $request, Organization $organization)
    {
        $newCount = DB::transaction(function () use ($organization) {
            $lockedOrganization = Organization::query()
                ->whereKey($organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentCount = max(1, (int) ($lockedOrganization->tv_screens_count ?? 3));

            if ($currentCount >= 20) {
                abort(422, 'Можно создать не более 20 TV-экранов.');
            }

            $newScreen = $currentCount + 1;
            $screenConfigs = $lockedOrganization->tv_screens_config ?? [];
            $screenConfigs[$newScreen] = [
                'name' => 'TV-экран ' . $newScreen,
                'background_fit' => 'cover',
                'rotation_seconds' => 0,
            ];

            $lockedOrganization->tv_screens_count = $newScreen;
            $lockedOrganization->tv_screens_config = $screenConfigs;
            $lockedOrganization->save();

            return $currentCount + 1;
        });

        app(\App\Services\OrganizationActivityLogger::class)->record(
            $organization,
            'tv_screen.created',
            'Создан TV-экран ' . $newCount,
            ['screens_count' => $newCount - 1],
            ['screens_count' => $newCount],
            'tv_screen',
            $newCount
        );

        return redirect()
            ->route('organizations.manage', $organization)
            ->with('success', 'TV-экран ' . $newCount . ' создан.');
    }

    /**
     * Сохранение имени, режима фона и интервала переключения TV-экрана.
     */
    public function updateScreenSettings(Request $request, Organization $organization, int $screen)
    {
        $rules = [
            'screen_name' => ['required', 'string', 'max:60'],
            'background_fit' => ['required', 'in:cover,contain,stretch'],
            'rotation_seconds' => ['required', 'integer', 'min:0', 'max:3600'],
        ];

        if ((int) $organization->id === 2 && $screen === 2) {
            $rules['screen_layout'] = ['nullable', 'integer', 'in:0,1,2,4,6,8,9,12'];
            $rules['screen_theme'] = ['required', 'in:bright-red,classic-light'];
        }

        if ((int) $organization->id === 2 && $screen >= 1 && $screen <= 8) {
            $rules += [
                'design' => ['nullable', 'array'],
                'design.font_family' => ['nullable', 'in:inter,arial,georgia,verdana'],
                'design.title_size' => ['nullable', 'integer', 'min:20', 'max:120'],
                'design.section_size' => ['nullable', 'integer', 'min:14', 'max:72'],
                'design.item_size' => ['nullable', 'integer', 'min:12', 'max:60'],
                'design.description_size' => ['nullable', 'integer', 'min:10', 'max:36'],
                'design.weight_size' => ['nullable', 'integer', 'min:10', 'max:36'],
                'design.price_size' => ['nullable', 'integer', 'min:14', 'max:72'],
                'design.font_weight' => ['nullable', 'integer', 'min:400', 'max:900'],
                'design.line_height' => ['nullable', 'numeric', 'min:0.9', 'max:1.8'],
                'design.grid_columns' => ['nullable', 'integer', 'in:0,1,2,3,4'],
                'design.dish_columns' => ['nullable', 'integer', 'in:0,1,2,3,4,5,6,7,8,9,10,11,12'],
                'design.dish_rows' => ['nullable', 'integer', 'in:0,1,2,3,4,5,6'],
                'design.card_gap' => ['nullable', 'integer', 'min:0', 'max:40'],
                'design.card_padding' => ['nullable', 'integer', 'min:0', 'max:40'],
                'design.image_size' => ['nullable', 'integer', 'min:12', 'max:45'],
                'design.card_radius' => ['nullable', 'integer', 'min:0', 'max:40'],
                'design.card_opacity' => ['nullable', 'integer', 'min:30', 'max:100'],
                'design.background_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.title_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.section_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.item_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.description_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.weight_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.price_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'design.card_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            ];
        }

        $validated = $request->validate($rules);

        $beforeConfig = DB::transaction(function () use ($organization, $screen, $validated) {
            $lockedOrganization = Organization::query()
                ->whereKey($organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            $screenCount = max(1, (int) ($lockedOrganization->tv_screens_count ?? 3));
            abort_unless($screen >= 1 && $screen <= $screenCount, 404);

            $screenConfigs = $lockedOrganization->tv_screens_config ?? [];
            $beforeConfig = $screenConfigs[$screen] ?? [];
            // Сохраняем CID фона при изменении остальных настроек экрана.
            $screenConfigs[$screen] = array_merge($beforeConfig, [
                'name' => trim($validated['screen_name']),
                'background_fit' => $validated['background_fit'],
                'rotation_seconds' => (int) $validated['rotation_seconds'],
            ]);

            if ((int) $lockedOrganization->id === 2 && $screen === 2) {
                $screenConfigs[$screen]['theme'] = $validated['screen_theme'];

                // Цветовая палитра хранится в tv_screens_config в БД,
                // а TV2 получает значения именно из сохранённой конфигурации.
                $screenConfigs[$screen]['colors'] = $validated['screen_theme'] === 'bright-red'
                    ? [
                        'section_bg' => '#FFF0F0',
                        'section_border' => '#FF2424',
                        'section_title' => '#C90016',
                        'card_bg' => '#FFFFFF',
                        'card_border' => '#FF5A5A',
                        'item_name' => '#A90012',
                        'description' => '#492126',
                        'weight' => '#8D1B28',
                        'price' => '#E00018',
                        'screen_title' => '#C90016',
                    ]
                    : [
                        'section_bg' => '#F3EDE2',
                        'section_border' => '#D8CCB9',
                        'section_title' => '#38332D',
                        'card_bg' => '#FFF9EF',
                        'card_border' => '#E5DCCF',
                        'item_name' => '#38332D',
                        'description' => '#655F56',
                        'weight' => '#78836B',
                        'price' => '#9B5E2E',
                        'screen_title' => '#38332D',
                    ];
            }

            if ((int) $lockedOrganization->id === 2 && $screen === 2
                && array_key_exists('screen_layout', $validated)) {
                if ($validated['screen_layout'] === null || (int) $validated['screen_layout'] === 0) {
                    unset($screenConfigs[$screen]['layout']);
                } else {
                    $screenConfigs[$screen]['layout'] = (int) $validated['screen_layout'];
                }
            }

            if ((int) $lockedOrganization->id === 2 && $screen >= 1 && $screen <= 8
                && isset($validated['design']) && is_array($validated['design'])) {
                $screenConfigs[$screen]['design'] = array_merge(
                    is_array($beforeConfig['design'] ?? null) ? $beforeConfig['design'] : [],
                    $validated['design']
                );
            }

            // При смене готовой темы TV2 обновляем цветовые поля конструктора,
            // сохраняя пользовательские размеры, сетку и отступы.
            if ((int) $lockedOrganization->id === 2 && $screen === 2
                && ($beforeConfig['theme'] ?? 'bright-red') !== $validated['screen_theme']) {
                $palette = $screenConfigs[$screen]['colors'];
                $design = is_array($screenConfigs[$screen]['design'] ?? null)
                    ? $screenConfigs[$screen]['design']
                    : [];
                $screenConfigs[$screen]['design'] = array_merge($design, [
                    'background_color' => $validated['screen_theme'] === 'bright-red' ? '#FFF0F0' : '#F3EDE2',
                    'title_color' => $palette['screen_title'],
                    'section_color' => $palette['section_title'],
                    'item_color' => $palette['item_name'],
                    'description_color' => $palette['description'],
                    'weight_color' => $palette['weight'],
                    'price_color' => $palette['price'],
                    'card_color' => $palette['card_bg'],
                ]);
            }

            $lockedOrganization->tv_screens_config = $screenConfigs;
            $lockedOrganization->save();

            return $beforeConfig;
        });

        app(\App\Services\OrganizationActivityLogger::class)->record(
            $organization,
            'tv_screen.settings_updated',
            'Обновлены настройки TV-экрана ' . $screen,
            $beforeConfig,
            [
                'name' => trim($validated['screen_name']),
                'background_fit' => $validated['background_fit'],
                'rotation_seconds' => (int) $validated['rotation_seconds'],
                ...(((int) $organization->id === 2 && $screen === 2)
                    ? ['layout' => $validated['screen_layout'] ?? null]
                    : []),
            ],
            'tv_screen',
            $screen
        );

        return redirect()
            ->route('organizations.manage', $organization)
            ->with('success', 'Настройки TV-экрана ' . $screen . ' сохранены.');
    }

    /**
     * Удаление TV-экрана с перенумерацией последующих экранов.
     */
    public function deleteScreen(Request $request, Organization $organization, int $screen)
    {
        $validated = $request->validate([
            'expected_screens_count' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $expectedCount = (int) $validated['expected_screens_count'];
        $directory = public_path('images/org/' . $organization->id . '/tv-backgrounds');
        $backupDirectory = $directory . '/.tv-delete-' . (string) Str::uuid();
        $deleteResult = 'stale';
        $deletedScreenConfig = [];
        $originalsCleared = false;

        try {
            $deleteResult = DB::transaction(function () use (
                $organization,
                $screen,
                $expectedCount,
                $directory,
                $backupDirectory,
                &$originalsCleared,
                &$deletedScreenConfig
            ) {
                // Количество экранов читаем только после блокировки строки организации.
                $lockedOrganization = Organization::query()
                    ->whereKey($organization->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedCount = max(1, (int) ($lockedOrganization->tv_screens_count ?? 3));

                abort_unless($screen >= 1 && $screen <= $lockedCount, 404);

                // Повторный запрос со старой формой не должен удалить уже перенумерованный экран.
                if ($lockedCount !== $expectedCount) {
                    return 'stale';
                }

                if ($lockedCount <= 1) {
                    return 'last';
                }

                File::ensureDirectoryExists($directory);
                File::ensureDirectoryExists($backupDirectory);

                // Сохраняем все затрагиваемые фоны, чтобы восстановить их при ошибке транзакции.
                foreach (range($screen, $lockedCount) as $oldScreen) {
                    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                        $source = $directory . '/tv' . $oldScreen . '.' . $extension;

                        if (is_file($source)) {
                            if (!File::copy($source, $backupDirectory . '/tv' . $oldScreen . '.' . $extension)) {
                                throw new RuntimeException('Не удалось создать резервную копию фона TV-экрана.');
                            }
                        }
                    }
                }

                // Оригиналы удаляем только после успешного резервного копирования всех файлов.
                $originalsCleared = true;

                foreach (range($screen, $lockedCount) as $oldScreen) {
                    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                        $original = $directory . '/tv' . $oldScreen . '.' . $extension;

                        if (is_file($original)) {
                            File::delete($original);
                        }
                    }
                }

                // Удаляемый экран пропускаем, последующие фоны сдвигаем на одну позицию.
                for ($oldScreen = $screen + 1; $oldScreen <= $lockedCount; $oldScreen++) {
                    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                        $source = $backupDirectory . '/tv' . $oldScreen . '.' . $extension;

                        if (is_file($source)) {
                            if (!File::copy($source, $directory . '/tv' . ($oldScreen - 1) . '.' . $extension)) {
                                throw new RuntimeException('Не удалось перенести фон TV-экрана.');
                            }
                        }
                    }
                }

                $lockedOrganization->menuSections()
                    ->where('tv_screen', $screen)
                    ->update(['tv_screen' => 1]);

                $lockedOrganization->menuSections()
                    ->where('tv_screen', '>', $screen)
                    ->decrement('tv_screen');

                $screenConfigs = $lockedOrganization->tv_screens_config ?? [];
                $deletedScreenConfig = $screenConfigs[$screen] ?? [];
                unset($screenConfigs[$screen]);

                $renumberedConfigs = [];

                for ($oldScreen = 1; $oldScreen <= $lockedCount; $oldScreen++) {
                    if ($oldScreen === $screen) {
                        continue;
                    }

                    $newScreen = $oldScreen > $screen ? $oldScreen - 1 : $oldScreen;
                    $screenConfig = $screenConfigs[$oldScreen] ?? [
                        'name' => 'TV-экран ' . $oldScreen,
                        'background_fit' => 'cover',
                        'rotation_seconds' => 0,
                    ];

                    if (($screenConfig['name'] ?? null) === 'TV-экран ' . $oldScreen) {
                        $screenConfig['name'] = 'TV-экран ' . $newScreen;
                    }

                    $renumberedConfigs[$newScreen] = $screenConfig;
                }

                $lockedOrganization->tv_screens_count = $lockedCount - 1;
                $lockedOrganization->tv_screens_config = $renumberedConfigs;
                $lockedOrganization->save();

                return 'deleted';
            });
        } catch (\Throwable $exception) {
            // Компенсируем файловые операции, если БД не смогла зафиксировать изменения.
            if (File::isDirectory($backupDirectory)) {
                if ($originalsCleared) {
                    // Удаляем частично созданные файлы и возвращаем исходные.
                    foreach (range($screen, 20) as $oldScreen) {
                        foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                            $current = $directory . '/tv' . $oldScreen . '.' . $extension;

                            if (is_file($current)) {
                                File::delete($current);
                            }
                        }
                    }

                    foreach (range($screen, 20) as $oldScreen) {
                        foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                            $backup = $backupDirectory . '/tv' . $oldScreen . '.' . $extension;

                            if (is_file($backup)) {
                                File::move($backup, $directory . '/tv' . $oldScreen . '.' . $extension);
                            }
                        }
                    }
                }

                File::deleteDirectory($backupDirectory);
            }

            throw $exception;
        }

        if ($deleteResult === 'stale') {
            return redirect()
                ->route('organizations.manage', $organization)
                ->with('error', 'Список TV-экранов уже изменился. Обновите страницу и повторите действие.');
        }

        if ($deleteResult === 'last') {
            return redirect()
                ->route('organizations.manage', $organization)
                ->with('error', 'Нельзя удалить последний TV-экран.');
        }

        app(\App\Services\OrganizationActivityLogger::class)->record(
            $organization,
            'tv_screen.deleted',
            'Удалён TV-экран ' . $screen,
            $deletedScreenConfig,
            ['screens_count' => $expectedCount - 1],
            'tv_screen',
            $screen
        );

        if (File::isDirectory($backupDirectory)) {
            File::deleteDirectory($backupDirectory);
        }

        return redirect()
            ->route('organizations.manage', $organization)
            ->with('success', 'TV-экран ' . $screen . ' удалён. Последующие экраны перенумерованы.');
    }


    /**
     * Загрузка фонового изображения отдельного TV-экрана.
     */
    public function uploadBackground(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'screen' => ['required', 'integer', 'min:1', 'max:20'],
            'background' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ], [
            'background.required' => 'Выберите изображение для загрузки.',
            'background.image' => 'Файл должен быть изображением.',
            'background.mimes' => 'Допустимые форматы: PNG, JPG, JPEG и WEBP.',
            'background.max' => 'Размер изображения не должен превышать 10 МБ.',
        ]);

        $screen = (int) $validated['screen'];

        // Сначала загружаем и проверяем новый фон. Старый CID не меняется,
        // если IPFS не подтвердил целостность нового файла.
        $uploadResult = app(IPFSService::class)->uploadFileAndVerify(
            $request->file('background')
        );
        $cid = $uploadResult['cid'];

        DB::transaction(function () use ($organization, $screen, $cid) {
            $lockedOrganization = Organization::query()
                ->whereKey($organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            $screenCount = max(1, (int) ($lockedOrganization->tv_screens_count ?? 3));
            abort_unless($screen <= $screenCount, 404);

            $screenConfigs = $lockedOrganization->tv_screens_config ?? [];
            $screenConfig = $screenConfigs[$screen] ?? [
                'name' => 'TV-экран ' . $screen,
                'background_fit' => 'cover',
                'rotation_seconds' => 0,
            ];

            $screenConfig['background_cid'] = $cid;
            $screenConfigs[$screen] = $screenConfig;

            $lockedOrganization->tv_screens_config = $screenConfigs;
            $lockedOrganization->save();
        });

        app(\App\Services\OrganizationActivityLogger::class)->record(
            $organization,
            'tv_background.updated',
            'Обновлён фон TV-экрана ' . $screen,
            [],
            ['cid' => $cid],
            'tv_background',
            $screen
        );

        return redirect()
            ->route('organizations.manage', $organization)
            ->with('success', 'Фон TV-экрана ' . $screen . ' успешно обновлён.');
    }

    /**
     * Удаление фонового изображения TV-экрана.
     */
    public function deleteBackground(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'screen' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $screen = (int) $validated['screen'];
        $directory = public_path('images/org/' . $organization->id . '/tv-backgrounds');

        DB::transaction(function () use ($organization, $screen) {
            $lockedOrganization = Organization::query()
                ->whereKey($organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            $screenCount = max(1, (int) ($lockedOrganization->tv_screens_count ?? 3));
            abort_unless($screen <= $screenCount, 404);

            $screenConfigs = $lockedOrganization->tv_screens_config ?? [];

            if (isset($screenConfigs[$screen])) {
                unset($screenConfigs[$screen]['background_cid']);
                $lockedOrganization->tv_screens_config = $screenConfigs;
                $lockedOrganization->save();
            }
        });

        // Удаляем только локальную legacy-копию. CID-объект в IPFS не удаляем.
        foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
            $legacyPath = $directory . '/tv' . $screen . '.' . $extension;

            if (is_file($legacyPath)) {
                File::delete($legacyPath);
            }
        }

        app(\App\Services\OrganizationActivityLogger::class)->record(
            $organization,
            'tv_background.deleted',
            'Удалён фон TV-экрана ' . $screen,
            [],
            [],
            'tv_background',
            $screen
        );

        return redirect()
            ->route('organizations.manage', $organization)
            ->with('success', 'Фон TV-экрана ' . $screen . ' удалён.');
    }

}
