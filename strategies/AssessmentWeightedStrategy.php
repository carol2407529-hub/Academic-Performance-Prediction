<?php
declare(strict_types=1);

/** The original algorithm: baseline score blended with completed assessments. */
final class AssessmentWeightedStrategy implements PredictionStrategy
{
    public function key(): string
    {
        return 'assessment_weighted';
    }

    public function modelLabel(string $defaultLabel): string
    {
        return $defaultLabel;
    }

    public function calculate(
        float $gpa,
        float $att,
        float $eng,
        bool $incomplete,
        array $assessments,
        string $target
    ): array {
        $result = (new MetricsOnlyStrategy())->calculate(
            $gpa, $att, $eng, $incomplete, [], $target
        );
        $done = 0.0;
        $earned = 0.0;

        foreach ($assessments as $a) {
            if ($a['score'] === null ||
                (float) $a['max_score'] <= 0 ||
                strcasecmp((string) $a['name'], $target) === 0) {
                continue;
            }

            $done += (float) $a['weight'];
            $earned += (float) $a['weight'] *
                ((float) $a['score'] / (float) $a['max_score']);
        }

        if ($done > 0) {
            $pct = $earned / $done * 100;
            $blend = min(0.5, $done / 100 * 2);
            $result['pred'] = (int) clampn(
                (int) round($result['formula'] * (1 - $blend) + $pct * $blend)
            );
            $result['assessment_pct'] = round($pct, 2);
            $result['blend'] = round($blend, 3);
        }

        $result['completed_weight'] = round($done, 2);

        return $result;
    }
}
