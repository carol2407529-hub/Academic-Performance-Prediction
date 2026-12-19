<?php

declare(strict_types=1);

class StudentController
{
    private StudentModel $model;
    private UserModel $userModel;

    public function __construct()
    {
        $this->model = new StudentModel();
        $this->userModel = new UserModel();
    }

    public function index(): never
    {
        $u = need_role(['admin', 'instructor']);
        $courseId = i_in('course_id');
        $groupId = i_in('group_id');
        $group = null;

        if ($groupId) {
            $group = (new GroupModel())->find($groupId);
            if (!$group) {
                fail('Group not found.', 404);
            }
        }

        ok([
            'students' => $this->model->getFiltered($courseId, $group, $u)
        ]);
    }

    public function show(): never
    {
        $u = need_role(['admin', 'instructor']);
        $s = $this->model->findVisible((int) i_in('id'), $u);

        if (!$s) {
            fail('This student does not exist or is not in one of your courses.', 404);
        }

        $interventions = $this->model->getInterventions($s['id']);
        $history = $this->model->getHistory($s['id']);
        $term = (new SettingsModel())->getAll()['term'];

        ok([
            'student' => $s,

            'interventions' => array_map(
                fn($r) => [
                    'date' => $r['d'],
                    'text' => $r['text'],
                    'by' => $r['who']
                ],
                $interventions
            ),

            'assessments' => (new AssessmentModel())->getPayload(
                $s['id'],
                $s['course_id']
            ),

            'history' => array_map(
                fn($r) => [
                    'id' => (string) $r['id'],
                    'model_label' => $r['model_label'],
                    'date' => $r['d'],
                    'target' => $r['target'],
                    'predicted' => (int) $r['predicted'],
                    'confidence' => (int) $r['confidence'],
                    'risk' => $r['risk'],
                    'formula' => (int) $r['formula_score'],
                    'assessment_pct' =>
                        $r['assessment_pct'] === null
                            ? null : (float) $r['assessment_pct'],
                    'blend' => (float) $r['blend_weight']
                ],
                $history
            ),

            'final' => $this->model->getFinalGrade($s['id'], $term),
            'term' => $term,
            'canFinal' => $u['role'] === 'admin'
        ]);
    }

    public function me(): never
    {
        $u = need_role(['student']);
        $id = i_in('enrollment_id');
        if (inp('enrollment_id') !== null && ($id === null || $id < 1)) {
            fail('Invalid enrollment ID.');
        }
        $enrollments = $this->model->getAllForUser($u);
        $s = $this->model->getForUser($u, $id);
        if (!$s) {
            if ($id !== null) {
                fail('Enrollment not found.', 404);
            }
            ok(['student' => null, 'enrollments' => []]);
        }
        ok([
            'student' => $s,
            'enrollments' => $enrollments,
            'actions' => $this->model->suggestedActions($s),
            'assessments' => (new AssessmentModel())->getPayload($s['id'], $s['course_id'])
        ]);
    }

    public function save(): never
    {
        $u = need_role(['admin']);
        need_method('POST');

        $id = i_in('id'); // enrollment ID
        $rawId = inp('id');
        if ($rawId !== null && $rawId !== '' && ($id === null || $id < 1)) {
            fail('Invalid enrollment ID.');
        }
        $number = i_in('student_number');
        $name = s_in('name', 120);
        $course = i_in('course_id');
        $year = i_in('year') ?? 3;
        $prog = s_in('program', 20) ?: 'SWE';
        $email = strtolower(s_in('email', 190));
        $gender = s_in('gender', 30);
        $age = i_in('age');
        $gpa = n_in('gpa');
        $att = n_in('attendance');
        $eng = n_in('engagement');

        if ($number === null || $number < 1 || $number > 9999999999) {
            fail('Student number must be a positive whole number (up to 10 digits).');
        }
        if ($name === '') {
            fail('Name is required.');
        }
        if (!$course || !(new CourseModel())->find($course)) {
            fail('Choose a course.');
        }
        if ($year < 1 || $year > 7 || (inp('year') !== null && inp('year') !== '' && i_in('year') === null)) {
            fail('Year must be 1-7.');
        }
        if (($age === null && inp('age') !== null && inp('age') !== '') ||
            ($age !== null && ($age < 16 || $age > 70))) {
            fail('Age must be a whole number 16-70.');
        }
        if ($gender !== '' && !in_array($gender, StudentModel::GENDERS, true)) {
            fail('Choose a valid gender.');
        }
        if ($gpa === null || $gpa < 0 || $gpa > 4) {
            fail('GPA must be 0-4.');
        }
        if ($att === null || $att < 0 || $att > 100) {
            fail('Attendance must be 0-100.');
        }
        if ($eng === null || $eng < 0 || $eng > 100) {
            fail('Engagement must be 0-100.');
        }

        $enrollments = new EnrollmentModel();
        $current = $id === null ? null : $enrollments->find($id);
        if ($id !== null && !$current) {
            fail('Enrollment not found.', 404);
        }
        if ($current && (int) $current['course_id'] !== $course) {
            fail('The course of an existing enrollment cannot be changed. Add another course instead.');
        }

        $profile = $current
            ? $this->model->find((int) $current['student_id'])
            : $this->model->findByNumber($number);
        $studentId = $profile ? (int) $profile['id'] : 0;

        if ($this->model->numberExists($number, $studentId)) {
            fail('That student number already exists.', 409);
        }
        if ($profile && !$current) {
            if ($enrollments->findForCourse($studentId, $course)) {
                fail('This student is already enrolled in that course. Edit the existing enrollment.', 409);
            }
            if (strcasecmp($name, $profile['name']) !== 0) {
                fail('The student number belongs to a different name. Use the existing student profile.', 409);
            }
            // Adding a course does not overwrite shared student demographics.
            $name = $profile['name'];
            $gender = $profile['gender'] ?? '';
            $age = $profile['age'] === null ? null : (int) $profile['age'];
            $year = (int) $profile['year'];
            $prog = $profile['program'];
        }
        if ($profile && !empty($profile['email'])) {
            if ($email !== '' && strcasecmp($email, $profile['email']) !== 0) {
                fail('This student already has a different email. Change the account email in Users first.', 409);
            }
            $email = strtolower($profile['email']);
        }
        $existingUser = null;
        if ($email !== '') {
            if (!valid_email($email)) {
                fail('Student email must be @' . cfg('email_domain') . '.');
            }
            if ($this->model->emailClash($email, $studentId)) {
                fail('That email is already linked to another student.', 409);
            }
            $existingUser = $this->userModel->findByEmail($email);
            if ($existingUser && $existingUser['role'] !== 'student') {
                fail('That email is already used by a non-student account.', 409);
            }
        }

        $db = db();
        $db->beginTransaction();
        try {
            $values = [$number, $name, $email === '' ? null : $email,
                $gender === '' ? null : $gender, $age, $year, $prog];
            if (!$profile) {
                $studentId = $this->model->create($values);
            } else {
                $this->model->update($studentId, $values);
            }
            if ($id === null) {
                $id = $enrollments->create($studentId, $course);
            }
            $enrollments->updateMetrics($id, $gpa, $att);
            $enrollments->setEngagement($id, $eng);
            (new PredictionModel())->refresh($id, 'Final exam', (int) $u['id']);

            $temporaryPassword = null;
            $createdUserId = null;
            if ($email !== '') {
                if (!$existingUser) {
                    $temporaryPassword = temp_password();
                    $createdUserId = $this->userModel->createStudentAccount($name, $email,
                        password_hash($temporaryPassword, PASSWORD_DEFAULT));
                } else {
                    $this->userModel->updateName((int) $existingUser['id'], $name);
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        $emailSent = $createdUserId ? (new AuthMailService())->request($createdUserId, $email, 'verify', true) : null;
        (new AuditModel())->record('Data', 'Saved enrollment ' . $id . ' for student ' . $name . ' (' . $number . ')');
        ok(['id' => $id, 'enrollment_id' => $id, 'student_id' => $studentId,
            'temporary_password' => $temporaryPassword, 'email_sent' => $emailSent, 'email' => $email, 'name' => $name]);
    }

    public function delete(): never
    {
        need_role(['admin']);
        need_method('POST');
        $id = i_in('id');
        $enrollments = new EnrollmentModel();
        $s = $id ? $enrollments->find($id) : null;
        if (!$s) {
            fail('Enrollment not found.', 404);
        }

        // Delete only the selected course and its dependent records, not the person's profile or other courses.
        $enrollments->delete($id);
        (new AuditModel())->record('Data', 'Deleted enrollment ' . $id . ' for ' . $s['name']);
        ok();
    }
}
