<?php
declare(strict_types=1);

/** Common contract for interchangeable prediction algorithms. */
interface PredictionStrategy
{
    public function key(): string;

    public function modelLabel(string $defaultLabel): string;

    /**
     * Return pred, confidence, formula, assessment_pct, blend and completed_weight.
     * Implementations are pure calculations; they do not access the database.
     */
    public function calculate(
        float $gpa,
        float $att,
        float $eng,
        bool $incomplete,
        array $assessments,
        string $target
    ): array;
}
