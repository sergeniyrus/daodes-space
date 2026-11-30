<?php

namespace Tests\\Unit;

use App\\Console\\Commands\\ConfigureOrganizationTwoTopTvScreens;
use PHPUnit\\Framework\\Attributes\\CoversClass;
use ReflectionClass;
use Tests\\TestCase;

#[CoversClass(ConfigureOrganizationTwoTopTvScreens::class)]
class ConfigureOrganizationTwoTopTvScreensTest extends TestCase
{
    public function test_two_additional_screens_contain_the_confirmed_real_menu_positions(): void
    {
        $reflection = new ReflectionClass(ConfigureOrganizationTwoTopTvScreens::class);
        $screens = $reflection->getReflectionConstant('SCREENS')->getValue();

        $this->assertSame([5, 6], array_keys($screens));
        $this->assertSame('Хиты кухни', $screens[5]['name']);
        $this->assertSame('Напитки и десерты', $screens[6]['name']);

        $this->assertCount(2, $screens[5]['sections']);
        $this->assertCount(4, $screens[6]['sections']);

        // Flatten only the section level so every menu item remains one record.
        $screenFiveItems = collect($screens[5]['sections'])
            ->flatMap(fn (array $items) => $items)
            ->values();
        $screenSixItems = collect($screens[6]['sections'])
            ->flatMap(fn (array $items) => $items)
            ->values();

        $this->assertCount(16, $screenFiveItems);
        $this->assertCount(16, $screenSixItems);

        $screenFiveNames = $screenFiveItems->pluck('name');
        $screenSixNames = $screenSixItems->pluck('name');

        $this->assertContains('Классическая', $screenFiveNames);
        $this->assertContains('Денер бокс', $screenFiveNames);
        $this->assertContains('Карбонара', $screenFiveNames);
        $this->assertContains('Морс брусничный', $screenSixNames);
        $this->assertContains('Молочный коктейль клубничный', $screenSixNames);
        $this->assertContains('Соус чесночный', $screenSixNames);

        $classicShawarma = $screenFiveItems->firstWhere('name', 'Классическая');
        $this->assertSame(370, $classicShawarma['weight']);
        $this->assertSame('г', $classicShawarma['unit']);

        $this->assertNotContains('АКЦИЯ 50%', $screenFiveNames);
    }
}
