<?php
declare(strict_types=1);

class ReportController
{
    private ReportModel $model;

    public function __construct()
    {
        $this->model = new ReportModel();
    }

    public function generate(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $type = s_in('type', 40);
        $courseId = i_in('course_id');

        if (!in_array($type, [
            'Class performance',
            'At-risk summary',
            'Prediction accuracy'
        ], true)) {
            fail('Choose a supported report type.');
        }

        if ($courseId !== null &&
            !(new CourseModel())->canManage($courseId, $u)) {
            fail('You do not manage that course.', 403);
        }

        $id = $this->model->create(
            $type,
            $courseId,
            (int) $u['id']
        );

        $csv = $this->model->generateCsv(
            $type,
            $courseId,
            $u
        );

        (new AuditModel())->record(
            'Report',
            'Generated ' . $type . ' report'
        );

        ok([
            'id' => $id,
            'csv' => $csv,
            'filename' => strtolower(
                str_replace(' ', '-', $type)
            ) . '.csv'
        ]);
    }

    public function download(): never
    {
        $u = need_role(['admin', 'instructor']);

        $id = i_in('id');

        $report = $this->model->findForUser(
            (int) $id,
            (int) $u['id']
        );

        if (!$report) {
            fail('Report not found.', 404);
        }

        $courseId = $report['course_id'] === null
            ? null
            : (int) $report['course_id'];

        if ($courseId !== null &&
            !(new CourseModel())->canManage($courseId, $u)) {
            fail('You do not manage that course.', 403);
        }

        ok([
            'csv' => $this->model->generateCsv(
                $report['type'],
                $courseId,
                $u
            ),
            'filename' => strtolower(
                str_replace(' ', '-', $report['type'])
            ) . '.csv'
        ]);
    }
}
