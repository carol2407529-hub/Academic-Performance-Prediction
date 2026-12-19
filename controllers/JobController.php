<?php
declare(strict_types=1);

class JobController
{
    private JobModel $model;

    public function __construct()
    {
        $this->model = new JobModel();
    }

    public function run(): never
    {
        $u = need_role(['admin']);
        need_method('POST');

        $result = $this->model->run($u);
        (new AuditModel())->record('Job', 'Ran on-demand prediction and notification job');
        ok($result);
    }
}
