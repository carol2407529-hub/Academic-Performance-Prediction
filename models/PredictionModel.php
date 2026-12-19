<?php
declare(strict_types=1);

class PredictionModel
{
    public const TARGETS = ['Final exam', 'Midterm'];

    private PredictionStrategy $strategy;

    public function __construct(?PredictionStrategy $strategy = null)
    {
        $this->strategy = $strategy ?? PredictionStrategyFactory::create();
    }

    public function setStrategy(PredictionStrategy $strategy): void
    {
        $this->strategy = $strategy;
    }

    public function getAlgorithm(): string
    {
        return $this->strategy->key();
    }

    public function getModelLabel(): string
    {
        return $this->strategy->modelLabel((new SettingsModel())->getBaseModelLabel());
    }

    public function calculate(
        float $gpa,
        float $att,
        float $eng,
        bool $incomplete,
        array $assessments,
        string $target
    ): array {
        return $this->strategy->calculate(
            $gpa, $att, $eng, $incomplete, $assessments, $target
        );
    }

    public function getStudentData(int $enrollmentId): ?array
    {
        return row(
            'SELECT id, course_id, gpa, attendance, engagement,
             (1 - (has_gpa AND has_att AND has_eng)) AS incomplete
             FROM app2_enrollments WHERE id = ?',
            [$enrollmentId]
        );
    }

    public function savePrediction(
        int $enrollmentId,
        string $target,
        array $calc,
        ?int $userId
    ): void {
        q(
            'INSERT INTO app2_predictions
             (enrollment_id, target, predicted, confidence,
              risk, formula_score, assessment_pct,
              blend_weight, model_label, run_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $enrollmentId,
                $target,
                $calc['pred'],
                $calc['confidence'],
                $this->riskOf($calc['pred']),
                $calc['formula'],
                $calc['assessment_pct'],
                $calc['blend'],
                $this->getModelLabel(),
                $userId
            ]
        );
    }

    public function updateCurrentPrediction(
        int $enrollmentId,
        int $predicted,
        int $confidence
    ): void {
        q(
            'UPDATE app2_enrollments
             SET predicted = ?, confidence = ?
             WHERE id = ?',
            [$predicted, $confidence, $enrollmentId]
        );
    }

    public function refresh(
        int $enrollmentId,
        string $target = 'Final exam',
        ?int $userId = null
    ): array {
        $r = $this->getStudentData($enrollmentId);

        if (!$r) {
            throw new RuntimeException('Student not found.');
        }

        $assessments = (new AssessmentModel())->getForStudent(
            $enrollmentId,
            (int) $r['course_id']
        );

        $calc = $this->calculate(
            (float) $r['gpa'],
            (float) $r['attendance'],
            (float) $r['engagement'],
            (bool) $r['incomplete'],
            $assessments,
            $target
        );

        $this->savePrediction(
            $enrollmentId,
            $target,
            $calc,
            $userId
        );

        if ($target === 'Final exam') {
            $this->updateCurrentPrediction(
                $enrollmentId,
                $calc['pred'],
                $calc['confidence']
            );
        }

        return $calc;
    }

    public function refreshCourse(
        int $courseId,
        ?int $userId = null
    ): int {
        $ids = array_column(
            rows(
                'SELECT id FROM app2_enrollments WHERE course_id = ?',
                [$courseId]
            ),
            'id'
        );

        foreach ($ids as $id) {
            $this->refresh(
                (int) $id,
                'Final exam',
                $userId
            );
        }

        return count($ids);
    }

    public function getHistory(int $enrollmentId): array
    {
        return rows(
            "SELECT id, model_label, DATE_FORMAT(created_at, '%d %b %Y %H:%i') AS d,
             target, predicted, confidence, risk,
             formula_score, assessment_pct, blend_weight
             FROM app2_predictions
             WHERE enrollment_id = ?
             ORDER BY id DESC LIMIT 20",
            [$enrollmentId]
        );
    }

    /** Explicit thresholds allow deterministic unit tests; production uses the stored settings. */
    public function riskOf(float|int $p, ?array $thresholds = null): string
    {
        $s = $thresholds ?? (new SettingsModel())->getAll();
        return $p < $s['hi'] ? 'High' : ($p < $s['med'] ? 'Medium' : 'Low');
    }
}
