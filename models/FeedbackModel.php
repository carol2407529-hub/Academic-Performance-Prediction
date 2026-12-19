<?php
declare(strict_types=1);

class FeedbackModel
{
    /** Only predictions belonging to the student's own record or educator's courses may be rated. */
    private function scope(array $u, array &$params): string
    {
        if ($u['role'] === 'admin') {
            return '1=1';
        }
        if ($u['role'] === 'student') {
            $params[] = $u['email'];
            return 'LOWER(s.email) = LOWER(?)';
        }
        if ($u['role'] === 'instructor') {
            $ids = (new CourseModel())->getAllowedIds($u);
            if ($ids) {
                $params = array_merge($params, $ids);
                return 'e.course_id IN (' . marks($ids) . ')';
            }
        }
        return '1=0';
    }

    private const PREDICTION_SELECT =
        'SELECT p.id, p.enrollment_id, p.target, p.predicted, p.model_label, p.created_at,
                s.name AS student, s.student_number, c.name AS course
         FROM app2_predictions p JOIN app2_enrollments e ON e.id = p.enrollment_id
         JOIN app2_students s ON s.id = e.student_id JOIN app2_courses c ON c.id = e.course_id';

    public function getChoices(array $u): array
    {
        $params = [];
        $scope = $this->scope($u, $params);
        return array_map(function ($record) {
            $record['id'] = (string) $record['id'];
            return $record;
        }, rows(self::PREDICTION_SELECT . ' WHERE ' . $scope . ' ORDER BY p.id DESC LIMIT 500', $params));
    }

    public function findVisiblePrediction(int $id, array $u): ?array
    {
        $params = [$id];
        $scope = $this->scope($u, $params);
        return row(self::PREDICTION_SELECT . ' WHERE p.id = ? AND (' . $scope . ')', $params);
    }

    public function getForUser(array $u): array
    {
        $scopeParams = [];
        $scope = $this->scope($u, $scopeParams);
        $legacyParams = [];
        // Legacy feedback has no course/prediction ID. Instructors cannot establish its current scope.
        $legacyScope = match ($u['role']) {
            'admin' => '1=1',
            'student' => 'LOWER(s.email) = LOWER(?)',
            default => '1=0',
        };
        if ($u['role'] === 'student') { $legacyParams[] = $u['email']; }
        $sql = "SELECT history.* FROM (
                  SELECT f.id, f.prediction_id, s.name AS student,
                         c.name AS course, p.target, p.predicted, p.created_at AS predicted_at, p.model_label,
                         f.accuracy, f.useful, f.comments, f.author_name, f.user_id, f.created_at
                  FROM app2_feedback f
                  JOIN app2_predictions p ON p.id = f.prediction_id
                  JOIN app2_enrollments e ON e.id = p.enrollment_id
                  JOIN app2_students s ON s.id = e.student_id
                  JOIN app2_courses c ON c.id = e.course_id
                  WHERE " . $scope . "
                  UNION ALL
                  SELECT f.id, NULL AS prediction_id, s.name AS student,
                         NULL AS course, NULL AS target, NULL AS predicted, NULL AS predicted_at, NULL AS model_label,
                         f.accuracy, f.useful, f.comments, f.author_name, f.user_id, f.created_at
                  FROM app2_legacy_feedback f JOIN app2_students s ON s.id = f.student_id
                  WHERE " . $legacyScope . "
                ) AS history";
        $params = array_merge($scopeParams, $legacyParams);
        if ($u['role'] !== 'admin') {
            $sql .= ' WHERE history.user_id = ?';
            $params[] = $u['id'];
        }
        $sql .= ' ORDER BY history.created_at DESC, history.id DESC LIMIT 300';
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'prediction_id' => $r['prediction_id'] === null ? null : (string) $r['prediction_id'],
            'student' => $r['student'],
            'course' => $r['course'],
            'target' => $r['target'],
            'predicted' => $r['predicted'] === null ? null : (int) $r['predicted'],
            'predicted_at' => $r['predicted_at'],
            'model_label' => $r['model_label'],
            'accuracy' => $r['accuracy'],
            'useful' => (int) $r['useful'],
            'comments' => $r['comments'],
            'by' => $r['author_name'],
            'byEmail' => (int) $r['user_id'] === (int) $u['id'] ? $u['email'] : '',
        ], rows($sql, $params));
    }

    public function create(
        int $predictionId, int $userId, string $authorName,
        string $accuracy, int $useful, ?string $comments
    ): int {
        return ins('INSERT INTO app2_feedback (prediction_id, user_id, author_name, accuracy, useful, comments)
                    VALUES (?, ?, ?, ?, ?, ?)',
            [$predictionId, $userId, $authorName, $accuracy, $useful, $comments]);
    }
}
