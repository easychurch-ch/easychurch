<?php

namespace Tests\Unit;

use App\Support\ColorTone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ColorToneTest extends TestCase
{
    public static function colors(): array
    {
        $all = ['#000000', '#ffffff', '#777777', '#ffcc55', '#ffcccc', '#eee0e0', '#1aa260', '#ffff00', '#0000ff', '#ff0000', '#112233', '#fffffe'];
        foreach (['00', '55', 'aa', 'ff'] as $r) {
            foreach (['00', '55', 'aa', 'ff'] as $g) {
                foreach (['00', '55', 'aa', 'ff'] as $b) {
                    $all[] = "#$r$g$b";
                }
            }
        }

        return array_combine($all, array_map(fn ($c) => [$c], $all));
    }

    #[DataProvider('colors')]
    public function test_text_and_background_contrast_in_both_designs(string $base): void
    {
        $t = ColorTone::for($base);
        $this->assertGreaterThanOrEqual(ColorTone::MIN_LIGHT, ColorTone::contrast($t['light'], ColorTone::INK_LIGHT));
        $this->assertGreaterThanOrEqual(ColorTone::MIN_DARK, ColorTone::contrast($t['dark'], ColorTone::INK_DARK));
        $this->assertGreaterThanOrEqual(3, ColorTone::contrast($t['dark'], '#2e3a4f'));   // hellster Hintergrund im dunklen Design (Dialog)
    }

    public function test_good_colors_stay_and_gray_stays_gray(): void
    {
        $this->assertSame('#0000ff', ColorTone::for('#0000FF')['light']);
        $this->assertSame('#ffaa55', ColorTone::for('#ffaa55')['dark']);
        foreach (ColorTone::for('#777777') as $c) {
            $this->assertCount(1, array_unique(str_split(substr($c, 1), 2)), $c);
        }
        $this->assertSame(ColorTone::for('#777777'), ColorTone::for(null));
        $this->assertSame(ColorTone::for('#777777'), ColorTone::for('red;}'));
    }
}
