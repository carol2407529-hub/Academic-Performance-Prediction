<?php
declare(strict_types=1);

class AssessmentModel
{
    public function find(int $id): ?array
    {
        return row(
            'SELECT * FROM app2_assessments WHERE id = ?',
            [$id]
        );
    }

    public function getForStudent(
        int $enrollmentId,
        int $courseId
    ): array {
        return rows(
            'SELECT a.id, a.name, a.weight,
                    a.max_score, sc.score
             FROM app2_assessments a
             LEFT JOIN app2_assessment_scores sc
             ON sc.assessment_id = a.id
             AND sc.enrollment_id = ?
             AND sc.course_id = a.course_id
             WHERE a.course_id = ?
             ORDER BY a.id',
            [$enrollmentId, $courseId]
        );
    }

    public function getTotalWeight(
        int $courseId,
        int $excludeId = 0
    ): float {
        return (float) val(
            'SELECT COALESCE(SUM(weight), 0)
             FROM app2_assessments
             WHERE course_id = ? AND id <> ?',
            [$courseId, $excludeId]
        );
    }

    public function nameExists(
        int $courseId,
        string $name,
        int $excludeId = 0
    ): bool {
        return (bool) row(
            'SELECT id FROM app2_assessments
             WHERE course_id = ? AND name = ?
             AND id <> ?',
            [$courseId, $name, $excludeId]
        );
    }

    public function getHighestScore(int $assessmentId): float
    {
        return (float) val(
            'SELECT COALESCE(MAX(score), 0)
             FROM app2_assessment_scores
             WHERE assessment_id = ?',
            [$assessmentId]
        );
    }

    public function create(
        int $courseId,
        string $name,
        float $weight,
        float $maxScore
    ): int {
        return ins(
            'INSERT INTO app2_assessments
             (course_id, name, weight, max_score)
             VALUES (?, ?, ?, ?)',
            [$courseId, $name, $weight, $maxScore]
        );
    }

    public function update(
        int $id,
        string $name,
        float $weight,
        float $maxScore
    ): void {
        q(
            'UPDATE app2_assessments
             SET name = ?, weight = ?, max_score = ?
             WHERE id = ?',
            [$name, $weight, $maxScore, $id]
        );
    }

    public function delete(int $id): void
    {
        q(
            'DELETE FROM app2_assessments WHERE id = ?',
            [$id]
        );
    }

    public function saveScore(
        int $assessmentId,
        int $enrollmentId,
        int $courseId,
        ?float $score,
        int $updatedBy
    ): void {
        q(
            'INSERT INTO app2_assessment_scores
             (assessment_id, enrollment_id, course_id, score, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
             score = VALUES(score),
             updated_by = VALUES(updated_by)',
            [$assessmentId, $enrollmentId, $courseId, $score, $updatedBy]
        );
    }

    public function getFinalGrade(int $id, string $term): ?int
    {
        $grade = val(
            'SELECT actual FROM app2_accuracy_records WHERE enrollment_id = ? AND term = ?',
            [$id, $term]
        );

        return $grade === null ? null : (int) $grade;
    }

    public function saveFinalGrade(array $student, string $term, int $final): void
    {
        q(
            'INSERT INTO app2_accuracy_records
             (enrollment_id, course_id, term, predicted, actual, is_demo)
             VALUES (?, ?, ?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE predicted = VALUES(predicted),
             actual = VALUES(actual), course_id = VALUES(course_id), is_demo = 0',
            [$student['id'], $student['course_id'], $term, $student['predicted'], $final]
        );
    }

    public function clearFinalGrade(int $id, string $term): void
    {
        q('DELETE FROM app2_accuracy_records WHERE enrollment_id = ? AND term = ?', [$id, $term]);
    }

    public function getPayload(int $enrollmentId, int $courseId): array
    {
        return array_map(fn($a) => [
            'id' => (int) $a['id'], 'name' => $a['name'], 'weight' => (float) $a['weight'],
            'max' => (float) $a['max_score'], 'score' => $a['score'] === null ? null : (float) $a['score'],
        ], $this->getForStudent($enrollmentId, $courseId));
    }
}
