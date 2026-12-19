<?php
declare(strict_types=1);

/** Centralized selection of the concrete Strategy. */
final class PredictionStrategyFactory
{
    public static function create(?string $algorithm = null): PredictionStrategy
    {
        $algorithm ??= (string) cfg('prediction_algorithm', 'assessment_weighted');

        return match ($algorithm) {
            'assessment_weighted' => new AssessmentWeightedStrategy(),
            'metrics_only' => new MetricsOnlyStrategy(),
            default => throw new InvalidArgumentException('Unknown prediction algorithm: ' . $algorithm),
        };
    }
}
