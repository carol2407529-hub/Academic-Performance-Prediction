<?php
declare(strict_types=1);

class InterventionController
{
    private InterventionModel $model;

    public function __construct()
    {
        $this->model = new InterventionModel();
    }

    public function generate(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');
        $s = (new StudentModel())->findVisible((int) i_in('enrollment_id'), $u);

        if (!$s) {
            fail('Student not found or outside your course scope.', 404);
        }

        $passages = $this->model->retrievePlan($s);
        $id = $this->model->createPlan($s['id'], (int) $u['id'], $passages);
        ok(['id' => $id, 'passages' => $passages]);
    }

    public function resolve(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');
        $plan = $this->model->findPlan((int) i_in('id'));

        if (!$plan || !(new StudentModel())->findVisible((int) $plan['enrollment_id'], $u)) {
            fail('Advisor plan not found.', 404);
        }

        $status = s_in('status', 20);

        if (!in_array($status, ['accepted', 'rejected'], true)) {
            fail('Invalid plan status.');
        }

        $text = '';

        if ($status === 'accepted') {
            $text = s_in('text', 600);
            if ($text === '') {
                fail('Enter the agreed intervention plan.');
            }
        }

        if (!$this->model->resolvePlan($plan, (int) $u['id'], $status, $text)) {
            fail('This advisor plan has already been resolved.', 409);
        }

        (new AuditModel())->record('Intervention', ucfirst($status) . ' advisor plan for student ' . $plan['enrollment_id']);
        ok();
    }

    public function add(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');
        $s = (new StudentModel())->findVisible((int) i_in('enrollment_id'), $u);

        if (!$s) {
            fail('Student not found.', 404);
        }

        $text = s_in('text', 500);

        if ($text === '') {
            fail('Describe the action you took.');
        }

        $this->model->add($s['id'], (int) $u['id'], $text);
        (new AuditModel())->record('Intervention', 'Logged for ' . $s['name']);
        ok();
    }
}
