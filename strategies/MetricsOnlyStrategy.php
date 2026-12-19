<?php
declare(strict_types=1);

/** Baseline: GPA, attendance and engagement without assessment scores. */
final class MetricsOnlyStrategy implements PredictionStrategy
{
    public function key(): string
    {
        return 'metrics_only';
    }

    public function modelLabel(string $defaultLabel): string
    {
        return 'APPS-metrics-only-v1';
    }

    public function calculate(
        float $gpa,
        float $att,
        float $eng,
        bool $incomplete,
        array $assessments,
        string $target
    ): array {
        $formula = (int) clampn(
            (int) round($gpa * 12 + $att * 0.35 + $eng * 0.25)
        );

        $confidence = $incomplete
            ? 62
            : (int) clampn((int) round(70 + ($att + $eng) / 20));

        return [
            'pred' => $formula,
            'confidence' => $confidence,
            'formula' => $formula,
            'assessment_pct' => null,
            'blend' => 0.0,
            'completed_weight' => 0.0,
        ];
    }
}
