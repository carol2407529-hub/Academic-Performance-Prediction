<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RiskClassificationTest extends TestCase
{
    public static function boundaries(): array
    {
        return [
            'minimum' => [0, 60, 72, 'High'],
            'below high boundary' => [59.99, 60, 72, 'High'],
            'exact high boundary' => [60, 60, 72, 'Medium'],
            'below medium boundary' => [71.99, 60, 72, 'Medium'],
            'exact medium boundary' => [72, 60, 72, 'Low'],
            'maximum' => [100, 60, 72, 'Low'],
            'custom high boundary' => [65, 65, 80, 'Medium'],
            'custom medium boundary' => [80, 65, 80, 'Low'],
        ];
    }

    #[DataProvider('boundaries')]
    public function testRiskClassification(float|int $score, int $high, int $medium, string $expected): void
    {
        self::assertSame($expected, (new PredictionModel())->riskOf($score, ['hi' => $high, 'med' => $medium]));
    }
}
