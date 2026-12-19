<?php
declare(strict_types=1);

class JobModel
{
    public function getRecent(): array
    {
        return array_map(fn($r) => [
            $r['date'], $r['kind'], $r['detail']
        ], rows(
            "SELECT DATE_FORMAT(created_at, '%d %b %Y') AS date,
             kind, detail FROM jobs ORDER BY id DESC LIMIT 50"
        ));
    }

    public function create(string $kind, string $detail, int $userId): int
    {
        return ins(
            'INSERT INTO jobs (kind, detail, user_id) VALUES (?, ?, ?)',
            [$kind, $detail, $userId]
        );
    }

    public function run(array $u): array
    {
        $count = 0;
        $high = 0;
        $predictionModel = new PredictionModel();
        $studentModel = new StudentModel();
        $notificationModel = new NotificationModel();
        $courseIds = (new CourseModel())->getAllowedIds($u);
        sort($courseIds);

        foreach ($courseIds as $courseId) {
            $count += $predictionModel->refreshCourse($courseId, (int) $u['id']);

            $students = $studentModel->getFiltered($courseId, null, $u);

            foreach ($students as $s) {
                if ($s['pred'] < (new SettingsModel())->getAll()['hi']) {
                    $high++;
                    $notificationModel->sendAlertForStudent($s, (int) $u['id'], true);
                }
            }
        }

        $detail = "Updated predictions for $count enrollments; "
            . "$high high-risk enrollment(s) checked for notifications.";

        $this->create('On-demand job', $detail, (int) $u['id']);

        return ['students' => $count, 'high_risk' => $high];
    }
}
