<?php
declare(strict_types=1);

class AssessmentController
{
    private AssessmentModel $model;

    public function __construct()
    {
        $this->model = new AssessmentModel();
    }

    public function save(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $id = i_in('id');
        $course = (int) i_in('course_id');
        $name = s_in('name', 80);
        $weight = n_in('weight');
        $max = n_in('max_score');

        if ($id !== null) {
            $a = $this->model->find($id);

            if (!$a) {
                fail('Assessment not found.', 404);
            }

            $course = (int) $a['course_id'];
        }

        if (!(new CourseModel())->canManage($course, $u)) {
            fail('You do not manage this course.', 403);
        }

        if ($name === '') {
            fail('Enter an assessment name.');
        }

        if ($weight === null || $weight <= 0 || $weight > 100) {
            fail('Weight must be greater than 0 and at most 100.');
        }

        if ($max === null || $max <= 0 || $max > 1000) {
            fail('Maximum score must be between 0 and 1000, excluding 0.');
        }

        $used = $this->model->getTotalWeight(
            $course,
            $id ?? 0
        );

        if ($used + $weight > 100.0001) {
            fail(
                'Total weight for this course would be '
                . round($used + $weight, 2)
                . '%. It cannot exceed 100%.'
            );
        }

        if ($this->model->nameExists(
            $course,
            $name,
            $id ?? 0
        )) {
            fail(
                'This course already has an assessment with that name.',
                409
            );
        }

        if ($id !== null &&
            $max < $this->model->getHighestScore($id)) {
            fail(
                'Maximum score cannot be lower than an existing student score.'
            );
        }

        if ($id === null) {
            $this->model->create(
                $course,
                $name,
                $weight,
                $max
            );
        } else {
            $this->model->update(
                $id,
                $name,
                $weight,
                $max
            );
        }

        (new PredictionModel())->refreshCourse($course, (int) $u['id']);

        (new AuditModel())->record(
            'Assessment',
            'Saved ' . $name . ' for course ' . $course
        );

        ok();
    }

    public function delete(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $a = $this->model->find((int) i_in('id'));

        if (!$a) {
            fail('Assessment not found.', 404);
        }

        if (!(new CourseModel())->canManage((int) $a['course_id'], $u)) {
            fail('You do not manage this course.', 403);
        }

        $this->model->delete((int) $a['id']);

        (new PredictionModel())->refreshCourse(
            (int) $a['course_id'],
            (int) $u['id']
        );

        (new AuditModel())->record('Assessment', 'Deleted ' . $a['name']);

        ok();
    }

    public function score(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $a = $this->model->find(
            (int) i_in('assessment_id')
        );

        if (!$a) {
            fail('Assessment not found.', 404);
        }

        $s = (new StudentModel())->findVisible(
            (int) i_in('enrollment_id'),
            $u
        );

        if (!$s || $s['course_id'] !== (int) $a['course_id']) {
            fail(
                'This student is not in that course (or not one of yours).',
                404
            );
        }

        $score = grade_in('score', (float) $a['max_score']);

        $this->model->saveScore(
            (int) $a['id'],
            (int) $s['id'],
            (int) $a['course_id'],
            $score,
            (int) $u['id']
        );

        $calc = (new PredictionModel())->refresh(
            (int) $s['id'],
            'Final exam',
            (int) $u['id']
        );

        (new AuditModel())->record(
            'Assessment',
            $a['name'] . ' score for ' . $s['name']
            . ': ' . ($score === null ? 'cleared' : $score)
        );

        ok([
            'predicted' => $calc['pred'],
            'confidence' => $calc['confidence'],
            'risk' => (new PredictionModel())->riskOf($calc['pred'])
        ]);
    }

    public function finalSet(): never
    {
        need_role(['admin']);
        need_method('POST');

        $s = (new EnrollmentModel())->find((int) i_in('enrollment_id'));

        if (!$s) {
            fail('Student not found.', 404);
        }

        $term = (new SettingsModel())->getAll()['term'];
        $final = grade_in('final', 100);

        if ($final === null) {
            $this->model->clearFinalGrade((int) $s['id'], $term);
            (new AuditModel())->record('Final grade', 'Cleared final grade for ' . $s['name']);
            ok(['final' => null]);
        }

        $grade = (int) round($final);
        $this->model->saveFinalGrade($s, $term, $grade);
        (new AuditModel())->record('Final grade', 'Final grade ' . $grade . ' for ' . $s['name'] . ' (' . $term . ')');
        ok(['final' => $grade]);
    }
}
