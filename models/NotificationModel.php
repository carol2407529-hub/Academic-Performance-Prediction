<?php
declare(strict_types=1);

class NotificationModel
{
    // Existing risk alerts carry an enrollment link; hide historical alerts when the
    // instructor no longer teaches that course or the enrollment has been removed.
    private function visibleWhere(): string
    {
        return "user_id = ? AND EXISTS (
            SELECT 1 FROM users u WHERE u.id = notifications.user_id
            AND u.status = 'active' AND u.email_verified = 1
            AND (u.role = 'admin' OR (u.role = 'instructor' AND
                (notifications.type <> 'risk' OR EXISTS (
                    SELECT 1 FROM app2_enrollments e JOIN app2_instructor_courses ic ON ic.course_id = e.course_id
                    WHERE ic.user_id = u.id AND notifications.link = CONCAT('student.html?id=', e.id)
                ))))
        )";
    }

    public function getForUser(int $userId): array
    {
        $records = rows(
            'SELECT id, type, title, body, link,
                    is_read, created_at
             FROM notifications
             WHERE ' . $this->visibleWhere() . '
             ORDER BY id DESC LIMIT 100',
            [$userId]
        );

        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'type' => $r['type'],
            'title' => $r['title'],
            'body' => $r['body'],
            'link' => $r['link'],
            'read' => (bool) $r['is_read'],
            'created_at' => $r['created_at']
        ], $records);
    }

    public function countUnread(int $userId): int
    {
        return (int) val(
            'SELECT COUNT(*) FROM notifications
             WHERE ' . $this->visibleWhere() . ' AND is_read = 0',
            [$userId]
        );
    }

    public function markRead(
        int $userId,
        ?int $id = null
    ): void {
        if ($id !== null) {
            q(
                'UPDATE notifications
                 SET is_read = 1
                 WHERE id = ? AND user_id = ?',
                [$id, $userId]
            );
        } else {
            q(
                'UPDATE notifications
                 SET is_read = 1
                 WHERE user_id = ?',
                [$userId]
            );
        }
    }

    public function create(
        int $userId,
        string $type,
        string $title,
        string $body = '',
        ?string $link = null
    ): void {
        q(
            'INSERT INTO notifications
             (user_id, type, title, body, link)
             VALUES (?, ?, ?, ?, ?)',
            [
                $userId,
                $type,
                mb_substr($title, 0, 200),
                mb_substr($body, 0, 600),
                $link
            ]
        );
    }

    public function getActiveInstructors(int $courseId): array
    {
        return rows(
            "SELECT u.id, u.name
             FROM users u
             JOIN app2_instructor_courses ic
             ON ic.user_id = u.id
             WHERE ic.course_id = ?
             AND u.role = 'instructor'
             AND u.status = 'active' AND u.email_verified = 1",
            [$courseId]
        );
    }

    public function wasRecentlySent(
        int $enrollmentId,
        int $days
    ): bool {
        return (int) val(
            "SELECT COUNT(*) FROM app2_alerts_sent
             WHERE enrollment_id = ?
             AND sent_at > DATE_SUB(
                 NOW(), INTERVAL $days DAY
             )",
            [$enrollmentId]
        ) > 0;
    }

    public function recordAlert(
        int $enrollmentId,
        int $actorId
    ): void {
        q(
            'INSERT INTO app2_alerts_sent
             (enrollment_id, sent_by, sent_at)
             VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE
             sent_by = VALUES(sent_by),
             sent_at = NOW()',
            [$enrollmentId, $actorId]
        );
    }

    public function getSentMap(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $sent = [];

        $records = rows(
            'SELECT enrollment_id FROM app2_alerts_sent
             WHERE enrollment_id IN (' . marks($ids) . ')',
            $ids
        );

        foreach ($records as $r) {
            $sent[(int) $r['enrollment_id']] = 1;
        }

        return $sent;
    }

    public function sendAlertForStudent(
        array $s,
        int $actorId,
        bool $respectWindow
    ): int {
        if (!(new SettingsModel())->getAll()['alerts']) {
            return 0;
        }

        if ($respectWindow &&
            $this->wasRecentlySent(
                (int) $s['id'],
                (int) (new SettingsModel())->getAll()['days']
            )) {
            return 0;
        }

        $instructors = $this->getActiveInstructors(
            (int) $s['course_id']
        );

        if (!$instructors) {
            return 0;
        }

        $db = db();
        $db->beginTransaction();

        try {
            foreach ($instructors as $instructor) {
                $this->create(
                    (int) $instructor['id'],
                    'risk',
                    'At-risk student: ' . $s['name'],
                    $s['course'] . ' prediction is '
                        . $s['pred']
                        . '%. Review this student and plan an intervention.',
                    'student.html?id=' . $s['id']
                );
            }

            $this->recordAlert(
                (int) $s['id'],
                $actorId
            );

            $db->commit();

            return count($instructors);

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }
}
