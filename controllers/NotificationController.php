<?php
declare(strict_types=1);

class NotificationController
{
    private NotificationModel $model;

    public function __construct()
    {
        $this->model = new NotificationModel();
    }

    public function index(): never
    {
        $u = need_role(['admin', 'instructor']);

        ok([
            'notifications' => $this->model->getForUser(
                (int) $u['id']
            )
        ]);
    }

    public function read(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $rawId = inp('id');
        $id = i_in('id');

        if ($rawId !== null &&
            ($id === null || $id < 1)) {
            fail('Invalid notification ID.');
        }

        $this->model->markRead(
            (int) $u['id'],
            $id
        );

        ok();
    }

    public function sendAlert(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $s = (new StudentModel())->findVisible(
            (int) i_in('enrollment_id'),
            $u
        );

        if (!$s) {
            fail(
                'Student not found or outside your course scope.',
                404
            );
        }

        if ($s['pred'] >= (new SettingsModel())->getAll()['med']) {
            fail('This student is not currently at risk.');
        }

        if (!(new SettingsModel())->getAll()['alerts']) {
            fail('In-app alerts are disabled in system settings.');
        }

        $sent = $this->model->sendAlertForStudent(
            $s,
            (int) $u['id'],
            false
        );

        if ($sent > 0) {
            (new AuditModel())->record(
                'Alert',
                'Created in-app alert for ' . $s['name']
            );
        }

        ok(['notified' => $sent]);
    }
}
