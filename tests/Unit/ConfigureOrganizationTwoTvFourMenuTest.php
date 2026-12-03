<?php

namespace Tests\Unit;

use App\Console\Commands\ConfigureOrganizationTwoTvFourMenu;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use Tests\TestCase;

#[CoversClass(ConfigureOrganizationTwoTvFourMenu::class)]
class ConfigureOrganizationTwoTvFourMenuTest extends TestCase
{
    public function test_menu_definition_contains_only_the_four_confirmed_wok_items(): void
    {
        $command = app(ConfigureOrganizationTwoTvFourMenu::class);

        $method = new ReflectionMethod($command, 'menuDefinition');
        $method->setAccessible(true);

        $menu = $method->invoke($command);

        $this->assertSame(['Лапша WOK', 'Паста'], array_keys($menu));
        $this->assertCount(4, $menu['Лапша WOK']);
        $this->assertCount(2, $menu['Паста']);
        $this->assertSame(['Карбонара', 'С курицей и грибами'], array_column($menu['Паста'], 'name'));

        $pasta = collect($menu['Паста'])->keyBy('name');
        $this->assertSame(350, $pasta['Карбонара']['price']);
        $this->assertSame(330, $pasta['Карбонара']['weight']);
        $this->assertSame(350, $pasta['С курицей и грибами']['price']);
        $this->assertSame(330, $pasta['С курицей и грибами']['weight']);
        
        $items = collect($menu)->collapse()->keyBy('name');

        $this->assertSame(350, $items['Манго чили']['price']);
        $this->assertSame(300, $items['Манго чили']['weight']);
        $this->assertSame(350, $items['Терияки']['price']);
        $this->assertSame(300, $items['Терияки']['weight']);
        $this->assertSame(350, $items['Сладкий чили']['price']);
        $this->assertSame(300, $items['Сладкий чили']['weight']);

        $this->assertSame(380, $items['С креветками Терияки']['price']);
        $this->assertSame(300, $items['С креветками Терияки']['weight']);
        $this->assertStringContainsString('креветки', $items['С креветками Терияки']['description']);
        $this->assertStringNotContainsString('жареная курица', $items['С креветками Терияки']['description']);

    }

    public function test_tv4_includes_all_eleven_shawarma_variants_from_tv1(): void
    {
        $command = app(ConfigureOrganizationTwoTvFourMenu::class);
        $method = new ReflectionMethod($command, 'expectedShawarmaItems');
        $method->setAccessible(true);

        $items = $method->invoke($command);

        $this->assertCount(11, $items);
        $this->assertSame([
            'Классическая',
            'Классическая (больше мяса)',
            'Томатос',
            'Томатос (больше мяса)',
            'Деревенская',
            'Деревенская (больше мяса)',
            'Сырная',
            'Сырная (больше мяса)',
            'Вегетарианская',
            'Шаурма Цезарь',
            'Денер бокс',
        ], array_column($items, 'name'));
    }
}
