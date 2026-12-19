<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PredictionTest extends TestCase
{
    public function testBaselinePredictionAndConfidence(): void
    {
        $model = new PredictionModel(new MetricsOnlyStrategy());
        $result = $model->calculate(3.0, 80.0, 70.0, false, [], 'Final exam');
        self::assertSame(82, $result['pred']);
        self::assertSame(82, $result['formula']);
        self::assertSame(78, $result['confidence']);
        self::assertNull($result['assessment_pct']);
    }

    public function testPredictionBounds(): void
    {
        $model = new PredictionModel(new MetricsOnlyStrategy());
        self::assertSame(0, $model->calculate(0, 0, 0, false, [], 'Final exam')['pred']);
        self::assertSame(100, $model->calculate(4, 100, 100, false, [], 'Final exam')['pred']);
    }

    public function testIncompleteDataLowersConfidence(): void
    {
        $model = new PredictionModel(new MetricsOnlyStrategy());
        self::assertSame(62, $model->calculate(3.0, 80, 70, true, [], 'Final exam')['confidence']);
    }

    public function testWeightedStrategyExcludesTargetAndUngradedAssessments(): void
    {
        $assessments = [
            ['name' => 'Quiz', 'score' => 18, 'max_score' => 20, 'weight' => 25],
            ['name' => 'Final exam', 'score' => 0, 'max_score' => 100, 'weight' => 50],
            ['name' => 'Homework', 'score' => null, 'max_score' => 20, 'weight' => 25],
        ];
        $model = new PredictionModel(new AssessmentWeightedStrategy());
        $result = $model->calculate(3, 80, 70, false, $assessments, 'Final exam');
        self::assertSame(86, $result['pred']);
        self::assertSame(90.0, $result['assessment_pct']);
        self::assertSame(25.0, $result['completed_weight']);
        self::assertSame(0.5, $result['blend']);

        $model->setStrategy(new MetricsOnlyStrategy());
        $baseline = $model->calculate(3, 80, 70, false, $assessments, 'Final exam');
        self::assertSame(82, $baseline['pred']);
        self::assertSame(0.0, $baseline['blend']);
        self::assertSame(array_keys($result), array_keys($baseline));
    }

    public function testZeroScoreCountsAsCompleted(): void
    {
        $result = (new AssessmentWeightedStrategy())->calculate(3, 80, 70, false,
            [['name' => 'Quiz', 'score' => 0, 'max_score' => 20, 'weight' => 25]], 'Final exam');
        self::assertSame(41, $result['pred']);
        self::assertSame(0.0, $result['assessment_pct']);
    }

    public function testUnknownStrategyIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PredictionStrategyFactory::create('not-supported');
    }
}
