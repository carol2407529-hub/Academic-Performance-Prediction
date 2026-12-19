<?php
declare(strict_types=1);

class PredictionController
{
    private PredictionModel $model;

    public function __construct()
    {
        $this->model = new PredictionModel();
    }

    public function run(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $target = s_in('target', 20);

        if (!in_array($target, PredictionModel::TARGETS, true)) {
            fail('Choose Midterm or Final exam.');
        }

        $enrollmentId = i_in('enrollment_id');
        if (inp('enrollment_id') !== null && ($enrollmentId === null || $enrollmentId < 1)) {
            fail('Invalid enrollment ID.');
        }
        $courseId = i_in('course_id');
        $groupId = i_in('group_id');

        $studentModel = new StudentModel();

        if ($enrollmentId) {
            $student = $studentModel->findVisible($enrollmentId, $u);
            if (!$student) {
                fail('Student not found or outside your course scope.', 404);
            }
            $students = [$student];
        } else {
            if ($courseId && !(new CourseModel())->canManage($courseId, $u)) {
                fail('You do not manage that course.', 403);
            }

            $group = null;
            if ($groupId) {
                $group = (new GroupModel())->find($groupId);
                if (!$group) {
                    fail('Group not found.', 404);
                }
            }

            $students = $studentModel->getFiltered($courseId, $group, $u);
        }

        if (!$students) {
            fail(
                'No students match the selected course, group, or student.',
                404
            );
        }

        $results = [];

        foreach ($students as $student) {
            $calc = $this->model->refresh(
                $student['id'],
                $target,
                (int) $u['id']
            );

            $student['pred'] = $calc['pred'];
            $student['confidence'] = $calc['confidence'];
            $student['risk'] = $this->model->riskOf($calc['pred']);
            $student['target'] = $target;
            $student['formula'] = $calc['formula'];
            $student['assessment_pct'] = $calc['assessment_pct'];
            $student['blend'] = $calc['blend'];

            $results[] = $student;
        }

        (new AuditModel())->record(
            'Prediction',
            'Ran ' . $target . ' prediction for '
            . count($results) . ' student(s)'
        );

        ok([
            'results' => $results,
            'model' => $this->model->getModelLabel(),
            'algorithm' => $this->model->getAlgorithm()
        ]);
    }
}
