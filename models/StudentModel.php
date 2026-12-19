<?php

declare(strict_types=1);

class StudentModel
{
    public const GENDERS = ['Female', 'Male'];

    // One view row represents an enrollment; student_id identifies the unique profile.
    private const STUDENT_SELECT =
        'SELECT e.id, e.student_id, s.student_number, s.name, s.email, s.gender, s.age,
                s.study_mode, e.course_id, c.name AS course, e.gpa, e.attendance,
                e.engagement, e.predicted, e.confidence, s.year, s.program,
                (1 - (e.has_gpa AND e.has_att AND e.has_eng)) AS incomplete
           FROM app2_students s JOIN app2_enrollments e ON e.student_id = s.id
           JOIN app2_courses c ON c.id = e.course_id';

    public function find(int $id): ?array
    {
        return row('SELECT * FROM app2_students WHERE id = ?', [$id]);
    }

    public function findByNumber(int $number): ?array
    {
        return row('SELECT * FROM app2_students WHERE student_number = ?', [$number]);
    }

    public function emailClash(string $email, int $id = 0): ?array
    {
        return row('SELECT name FROM app2_students WHERE LOWER(email) = LOWER(?) AND id <> ?',
            [$email, $id]);
    }

    public function numberExists(int $number, int $id = 0): bool
    {
        return row('SELECT id FROM app2_students WHERE student_number = ? AND id <> ?',
            [$number, $id]) !== null;
    }

    public function create(array $values): int
    {
        return ins('INSERT INTO app2_students (student_number, name, email, gender, age, year, program)
                    VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
    }

    public function update(int $id, array $values): void
    {
        q('UPDATE app2_students SET student_number = ?, name = ?, email = ?, gender = ?,
              age = ?, year = ?, program = ? WHERE id = ?', array_merge($values, [$id]));
    }

    public function getInterventions(int $id): array
    {
        return (new InterventionModel())->getForStudent($id);
    }

    public function getHistory(int $id): array
    {
        return (new PredictionModel())->getHistory($id);
    }

    public function getFinalGrade(int $id, string $term): ?int
    {
        return (new AssessmentModel())->getFinalGrade($id, $term);
    }

    private function getVisible(
        string $where = '1=1',
        array $params = [],
        string $order = 's.name, c.name',
        ?array $u = null
    ): array {
        $u = $u ?? me();

        if (!$u || !in_array($u['role'], ['admin', 'instructor'], true)) {
            return [];
        }

        $scopeSql = '';

        if ($u['role'] === 'instructor') {
            $ids = (new CourseModel())->getAllowedIds($u);

            if (!$ids) {
                return [];
            }

            $scopeSql = ' AND e.course_id IN (' . marks($ids) . ')';
            $params = array_merge($params, $ids);
        }

        $list = rows(
            self::STUDENT_SELECT . ' WHERE ' . $where .
            $scopeSql . ' ORDER BY ' . $order,
            $params
        );

        $weekly = (new EnrollmentModel())->getWeeklyEngagement(
            array_map(fn($r) => (int) $r['id'], $list)
        );

        return array_map(
            fn($r) => $this->shapeStudent(
                $r,
                $weekly[(int) $r['id']] ?? null
            ),
            $list
        );
    }

    public function getAllForUser(array $u): array
    {
        $list = rows(self::STUDENT_SELECT . ' WHERE LOWER(s.email) = LOWER(?) ORDER BY c.name, e.id',
            [$u['email']]);
        $weekly = (new EnrollmentModel())->getWeeklyEngagement(array_map(fn($r) => (int) $r['id'], $list));
        return array_map(fn($r) => $this->shapeStudent($r, $weekly[(int) $r['id']] ?? null), $list);
    }

    public function getForUser(array $u, ?int $enrollmentId = null): ?array
    {
        foreach ($this->getAllForUser($u) as $enrollment) {
            if ($enrollmentId === null || $enrollment['id'] === $enrollmentId) {
                return $enrollment;
            }
        }
        return null;
    }

    private function factorsFor(array $s): array
    {
        $f = [];
        if ($s['att'] < 75) { $f[] = 'Attendance is ' . $s['att'] . '%'; }
        if ($s['eng'] < 50) { $f[] = 'Engagement score is only ' . $s['eng']; }
        if ($s['gpa'] < 2.5) { $f[] = 'GPA is ' . $s['gpa']; }
        if ($s['incomplete']) { $f[] = 'Some quiz data is missing; confidence is lower'; }
        if (!$f) { $f[] = 'Steady attendance and engagement'; }
        return array_slice($f, 0, 3);
    }

    private function shapeStudent(array $r, ?array $weekly = null): array
    {
        $s = [
            'id'             => (int) $r['id'],
            'enrollment_id'  => (int) $r['id'],
            'student_id'     => (int) $r['student_id'],
            'student_number' => (int) $r['student_number'],
            'name'           => $r['name'],
            'email'          => $r['email'] ?? '',
            'gender'         => $r['gender'] ?? '',
            'age'            => $r['age'] === null ? null : (int) $r['age'],
            'studyMode'      => $r['study_mode'] ?? '',
            'course_id'      => (int) $r['course_id'],
            'course'         => $r['course'],
            'gpa'            => (float) $r['gpa'],
            'att'            => (float) $r['attendance'],
            'eng'            => (float) $r['engagement'],
            'pred'           => (int) $r['predicted'],
            'confidence'     => (int) $r['confidence'],
            'year'           => (int) $r['year'],
            'program'        => $r['program'],
            'incomplete'     => (bool) $r['incomplete'],
        ];
        $w = $weekly ?? [$s['eng'], $s['eng']];
        if (count($w) === 0) { $w = [$s['eng'], $s['eng']]; }
        if (count($w) === 1) { $w = [$w[0], $w[0]]; }
        $s['weeklyEng'] = $w;
        $s['risk']      = (new PredictionModel())->riskOf($s['pred']);
        $s['factors']   = $this->factorsFor($s);
        return $s;
    }

    public function suggestedActions(array $s): array
    {
        $a = [];
        $med = (new SettingsModel())->getAll()['med'];
        if ($s['att'] < 75) { $a[] = 'Your attendance is ' . $s['att'] . '%. Aim to attend every lecture over the next four weeks.'; }
        if ($s['eng'] < 50) { $a[] = 'Your engagement is low. Join the weekly tutoring session and complete the course activities.'; }
        if ($s['gpa'] < 2.5) { $a[] = 'Your GPA is below 2.5. Consider booking an academic counselling appointment.'; }
        if ($s['pred'] < $med) { $a[] = 'Meet your instructor in office hours to agree a catch-up plan.'; }
        if ($s['incomplete']) { $a[] = 'Some of your data is missing, so this prediction is less certain. Check your records with the administration.'; }
        if (!$a) { $a[] = 'You are on track. Keep your current attendance and activity levels.'; }
        return $a;
    }

    /**
     * Apply course/group filters without exposing SQL to controllers.
     * Access is always scoped to the signed-in educator.
     */
    public function getFiltered(
        ?int $courseId = null,
        ?array $group = null,
        ?array $u = null
    ): array {
        $where = ['1=1'];
        $params = [];

        if ($courseId) {
            $where[] = 'e.course_id = ?';
            $params[] = $courseId;
        }

        if ($group !== null) {
            if ($group['year'] !== null) {
                $where[] = 's.year = ?';
                $params[] = $group['year'];
            }
            if ($group['program'] !== null) {
                $where[] = 's.program = ?';
                $params[] = $group['program'];
            }
        }

        return $this->getVisible(implode(' AND ', $where), $params, 's.name, c.name', $u);
    }

    public function findVisible(int $id, ?array $u = null): ?array
    {
        $list = $this->getVisible('e.id = ?', [$id], 'e.id', $u);
        return $list[0] ?? null;
    }
}
