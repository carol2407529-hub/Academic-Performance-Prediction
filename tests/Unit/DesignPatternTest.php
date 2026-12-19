<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DesignPatternTest extends TestCase
{
    public function testDatabaseSingletonDoesNotConnectDuringUnitTests(): void
    {
        self::assertSame(Database::getInstance(), Database::getInstance());
        self::assertFalse(db_open_tx());
        self::assertTrue((new ReflectionClass(Database::class))->getConstructor()->isPrivate());
    }

    public function testConfiguredStrategyFactory(): void
    {
        self::assertInstanceOf(AssessmentWeightedStrategy::class, PredictionStrategyFactory::create('assessment_weighted'));
        self::assertInstanceOf(MetricsOnlyStrategy::class, PredictionStrategyFactory::create('metrics_only'));
        self::assertSame(cfg('prediction_algorithm'), (new PredictionModel())->getAlgorithm());
    }
}
