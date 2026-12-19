<?php
declare(strict_types=1);

class ReportModel
{
    public function create(
        string $type,
        ?int $courseId,
        int $userId
    ): int {
        return ins(
            'INSERT INTO app2_reports (type, course_id, user_id)
             VALUES (?, ?, ?)',
            [$type, $courseId, $userId]
        );
    }

    public function findForUser(
        int $id,
        int $userId
    ): ?array {
        return row(
            'SELECT id, type, course_id, user_id
             FROM app2_reports
             WHERE id = ? AND user_id = ?',
            [$id, $userId]
        );
    }

    public function getRecent(int $userId, array $allowedCourseIds): array
    {
        $courseScope = $allowedCourseIds ? ' OR r.course_id IN (' . marks($allowedCourseIds) . ')' : '';
        $records = rows(
            "SELECT r.id, r.type, c.name AS course,
             DATE_FORMAT(r.created_at, '%d %b %Y') AS date
             FROM app2_reports r
             LEFT JOIN app2_courses c ON c.id = r.course_id
             WHERE r.user_id = ? AND (r.course_id IS NULL" . $courseScope . ")
             ORDER BY r.id DESC LIMIT 100",
            array_merge([$userId], $allowedCourseIds)
        );

        return array_map(fn($r) => [
            $r['type'],
            $r['course'] ?? 'All courses',
            $r['date'],
            (int) $r['id']
        ], $records);
    }

    public function getDemoRows(array $courseIds): array
    {
        if (!$courseIds) {
            return [];
        }

        $records = rows(
            "SELECT c.name AS course, ar.predicted, ar.actual
             FROM app2_accuracy_records ar
             JOIN app2_courses c ON c.id = ar.course_id
             WHERE ar.is_demo = 1
             AND ar.course_id IN (" . marks($courseIds) . ")
             ORDER BY ar.id",
            $courseIds
        );

        return array_map(fn($r) => [
            $r['course'],
            (int) $r['predicted'],
            (int) $r['actual']
        ], $records);
    }

    public function accuracyStats(
        ?int $courseId,
        bool $includeDemo,
        array $allowedCourseIds
    ): array {
        $where = ['1=1'];
        $params = [];

        if (!$allowedCourseIds) {
            $where[] = '0=1';
        } else {
            $where[] = 'ar.course_id IN ('
                . marks($allowedCourseIds) . ')';

            $params = array_merge(
                $params,
                $allowedCourseIds
            );
        }

        if ($courseId) {
            $where[] = 'ar.course_id = ?';
            $params[] = $courseId;
        }

        if (!$includeDemo) {
            $where[] = 'ar.is_demo = 0';
        }

        $recs = rows(
            'SELECT c.name AS course, ar.term,
                    ar.predicted, ar.actual, ar.is_demo
             FROM app2_accuracy_records ar
             JOIN app2_courses c ON c.id = ar.course_id
             WHERE ' . implode(' AND ', $where) .
            ' ORDER BY ar.is_demo DESC, c.name, ar.id',
            $params
        );

        $levels = ['High', 'Medium', 'Low'];
        $matrix = [];

        foreach ($levels as $a) {
            $matrix[$a] = [
                'High' => 0,
                'Medium' => 0,
                'Low' => 0
            ];
        }

        $n = count($recs);
        $abs = 0;
        $sq = 0;
        $within = 0;
        $agree = 0;
        $demo = 0;

        foreach ($recs as $r) {
            $e = (int) $r['predicted'] - (int) $r['actual'];

            $abs += abs($e);
            $sq += $e * $e;

            if (abs($e) <= 10) {
                $within++;
            }

            $pa = (new PredictionModel())->riskOf((int) $r['predicted']);
            $aa = (new PredictionModel())->riskOf((int) $r['actual']);

            $matrix[$aa][$pa]++;

            if ($pa === $aa) {
                $agree++;
            }

            if ($r['is_demo']) {
                $demo++;
            }
        }

        $actualHigh = $matrix['High']['High']
            + $matrix['High']['Medium']
            + $matrix['High']['Low'];

        $predHigh = $matrix['High']['High']
            + $matrix['Medium']['High']
            + $matrix['Low']['High'];

        $hit = $matrix['High']['High'];

        return [
            'n' => $n,
            'demo_count' => $demo,
            'real_count' => $n - $demo,
            'levels' => $levels,
            'matrix' => $matrix,
            'mae' => $n ? $abs / $n : 0,
            'rmse' => $n ? sqrt($sq / $n) : 0,
            'within10' => $n
                ? (int) round($within / $n * 100) : 0,
            'agree' => $n
                ? (int) round($agree / $n * 100) : 0,
            'recallHigh' => $actualHigh
                ? (int) round($hit / $actualHigh * 100) : null,
            'precisionHigh' => $predHigh
                ? (int) round($hit / $predHigh * 100) : null,
            'actualHigh' => $actualHigh,
            'predHigh' => $predHigh,

            'records' => array_map(fn($r) => [
                'course' => $r['course'],
                'term' => $r['term'],
                'predicted' => (int) $r['predicted'],
                'actual' => (int) $r['actual'],
                'demo' => (bool) $r['is_demo'],
                'pred_risk' => (new PredictionModel())->riskOf((int) $r['predicted']),
                'actual_risk' => (new PredictionModel())->riskOf((int) $r['actual'])
            ], $recs)
        ];
    }

    public function generateCsv(
        string $type,
        ?int $courseId,
        array $u
    ): string {
        if ($type === 'Prediction accuracy') {
            $a = $this->accuracyStats(
                $courseId,
                true,
                (new CourseModel())->getAllowedIds($u)
            );

            $out = csv_line([
                '# Records ' . $a['n']
                . ' (' . $a['demo_count']
                . ' invented demo records, '
                . $a['real_count'] . ' real)'
            ]);

            $out .= csv_line([
                '# MAE ' . round($a['mae'], 2)
                . '; RMSE ' . round($a['rmse'], 2)
                . '; within 10 points ' . $a['within10']
                . '%; risk level matched ' . $a['agree'] . '%'
            ]);

            $out .= csv_line([
                'Course', 'Term', 'Source',
                'Predicted', 'Actual', 'Error',
                'Predicted risk', 'Actual risk'
            ]);

            foreach ($a['records'] as $r) {
                $out .= csv_line([
                    $r['course'],
                    $r['term'],
                    $r['demo'] ? 'DEMO' : 'Real',
                    $r['predicted'],
                    $r['actual'],
                    $r['predicted'] - $r['actual'],
                    $r['pred_risk'],
                    $r['actual_risk']
                ]);
            }

            return $out;
        }

        $list = (new StudentModel())->getFiltered($courseId, null, $u);

        if ($type === 'At-risk summary') {
            $med = (new SettingsModel())->getAll()['med'];

            $list = array_values(
                array_filter(
                    $list,
                    fn($s) => $s['pred'] < $med
                )
            );

            usort(
                $list,
                fn($a, $b) => $a['pred'] <=> $b['pred']
            );
        }

        $out = csv_line([
            'Student number', 'Student', 'Course',
            'GPA', 'Attendance', 'Engagement',
            'Predicted', 'Risk'
        ]);

        foreach ($list as $s) {
            $out .= csv_line([
                $s['student_number'],
                $s['name'],
                $s['course'],
                $s['gpa'],
                $s['att'],
                $s['eng'],
                $s['pred'],
                $s['risk']
            ]);
        }

        return $out;
    }
}
