<?php
declare(strict_types=1);

class DashboardModel
{
    public function getState(array $u): array
    {
        $role = $u['role'];

        $students = $role === 'student'
            ? (new StudentModel())->getAllForUser($u)
            : (new StudentModel())->getFiltered(null, null, $u);
        $courseIds = $role === 'student' ? array_values(array_unique(array_column($students, 'course_id'))) : (new CourseModel())->getAllowedIds($u);
        $courses = (new CourseModel())->findByIds($courseIds);
        $groups = $role === 'student' ? [] : (new GroupModel())->getAll();
        $state = [
            'user' => user_public($u),
            'settings' => (new SettingsModel())->getAll(),
            'courseRecords' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'instructors' => array_column(rows(
                "SELECT u.name FROM app2_instructor_courses ic JOIN users u ON u.id = ic.user_id WHERE ic.course_id = ? AND u.role = 'instructor' ORDER BY u.name", [$r['id']]
            ), 'name')], $courses),
            'courses' => array_column($courses, 'name'),
            'groups' => array_map(fn($r) => [
                'id' => (int) $r['id'], 'name' => $r['name'],
                'year' => $r['year'] === null ? null : (int) $r['year'], 'program' => $r['program'],
            ], $groups),
            'students' => $students,
            'users' => [],
            'docs' => [],
            'documentRecords' => [],
            'passages' => [],
            'topics' => [],
            'reports' => [],
            'feedback' => [],
            'predictionChoices' => (new FeedbackModel())->getChoices($u),
            'imports' => [],
            'audit' => [],
            'jobs' => [],
            'log' => [],
            'sent' => [],
            'assessments' => [],
            'assessmentRecords' => [],
            'accuracyDemo' => ['label' => 'Fall 2025 demo cohort (invented sample data)', 'rows' => []],
            'accuracyRecords' => [],
            'notifications' => [],
            'notificationCount' => 0,
        ];

        // Every enrollment has its own grades, cached prediction and assessment records.
        $assessments = new AssessmentModel();
        foreach ($students as $index => $s) {
            $items = $assessments->getForStudent($s['id'], $s['course_id']);
            $state['assessmentRecords'][$s['id']] = array_map(fn($a) => [
                'id' => (int) $a['id'], 'name' => $a['name'], 'weight' => (float) $a['weight'],
                'max' => (float) $a['max_score'], 'score' => $a['score'] === null ? null : (float) $a['score'],
            ], $items);
            $state['assessments'][$s['id']] = array_map(fn($a) => [
                $a['name'], (float) $a['weight'],
                $a['score'] === null ? null : (float) $a['score'], (float) $a['max_score'],
            ], $items);
            $state['students'][$index]['final'] = $assessments->getFinalGrade($s['id'], $state['settings']['term']);
        }

        if ($role !== 'student' && $students) {
            $ids = array_column($students, 'id');
            $state['log'] = (new InterventionModel())->getLog($ids);
            $state['sent'] = (new NotificationModel())->getSentMap($ids);
        }

        if ($role === 'admin') {
            $state['users'] = (new UserModel())->getAll();
            $state['documentRecords'] = (new ResourceModel())->getDocuments();

            $state['docs'] = array_column(
                $state['documentRecords'],
                'filename'
            );

            $state['passages'] = array_map(fn($r) => [
                'id' => (int) $r['id'],
                'doc' => $r['doc_title'],
                'text' => $r['text']
            ], (new ResourceModel())->getPassages());
            $state['imports'] = (new ImportModel())->getRecent();
            $state['audit'] = (new AuditModel())->getRecent();
            $state['jobs'] = (new JobModel())->getRecent();
        }

        if (in_array($role, ['admin', 'instructor'], true)) {
            $state['topics'] = (new ForumModel())->getAll();
            $state['reports'] = (new ReportModel())->getRecent(
                (int) $u['id'], $courseIds
            );
            $state['feedback'] = (new FeedbackModel())->getForUser($u);
            $state['accuracyDemo']['rows'] = (new ReportModel())->getDemoRows(
                $courseIds
            );
            $state['accuracyRecords'] = (new ReportModel())->accuracyStats(null, true, $courseIds)['records'];
            $state['notifications'] = (new NotificationModel())->getForUser(
                (int) $u['id']
            );
            $state['notificationCount'] = (new NotificationModel())->countUnread(
                (int) $u['id']
            );
        } else {
            $state['feedback'] = (new FeedbackModel())->getForUser($u);
        }
        return $state;
    }
}
