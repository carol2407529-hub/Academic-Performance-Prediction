<?php
declare(strict_types=1);

class EnrollmentModel
{
    public function find(int $id): ?array
    {
        return row(
            'SELECT e.*, s.name, s.student_number, s.email
             FROM app2_enrollments e JOIN app2_students s ON s.id = e.student_id
             WHERE e.id = ?',
            [$id]
        );
    }

    public function findForCourse(int $studentId, int $courseId): ?array
    {
        return row('SELECT * FROM app2_enrollments WHERE student_id = ? AND course_id = ?',
            [$studentId, $courseId]);
    }

    public function create(int $studentId, int $courseId): int
    {
        return ins('INSERT INTO app2_enrollments (student_id, course_id) VALUES (?, ?)',
            [$studentId, $courseId]);
    }

    // Only supplied metrics are changed; missing import fields cannot overwrite existing data.
    public function updateMetrics(int $id, ?float $gpa, ?float $attendance): void
    {
        if ($gpa !== null) {
            q('UPDATE app2_enrollments SET gpa = ?, has_gpa = 1 WHERE id = ?', [$gpa, $id]);
        }
        if ($attendance !== null) {
            q('UPDATE app2_enrollments SET attendance = ?, has_att = 1 WHERE id = ?', [$attendance, $id]);
        }
    }

    public function delete(int $id): void
    {
        q('DELETE FROM app2_enrollments WHERE id = ?', [$id]);
    }

    public function getWeeklyEngagement(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $records = rows(
                'SELECT enrollment_id, value FROM app2_engagement_weekly
                 WHERE enrollment_id IN (' . marks($chunk) . ')
                 ORDER BY enrollment_id, week_no',
                $chunk
            );
            foreach ($records as $record) {
                $out[(int) $record['enrollment_id']][] = (float) $record['value'];
            }
        }
        foreach ($out as $id => $values) {
            $out[$id] = array_slice($values, -6);
        }
        return $out;
    }

    public function setEngagement(int $enrollmentId, float $value, ?int $week = null): void
    {
        if ($week === null) {
            $week = (int) (val('SELECT MAX(week_no) FROM app2_engagement_weekly WHERE enrollment_id = ?', [$enrollmentId]) ?? 0);
            if ($week < 1) {
                $week = 1;
            }
        }
        q('INSERT INTO app2_engagement_weekly (enrollment_id, week_no, value) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE value = VALUES(value)', [$enrollmentId, $week, $value]);
        $latest = val('SELECT value FROM app2_engagement_weekly WHERE enrollment_id = ? ORDER BY week_no DESC LIMIT 1', [$enrollmentId]);
        q('UPDATE app2_enrollments SET engagement = ?, has_eng = 1 WHERE id = ?', [$latest, $enrollmentId]);
    }
}
