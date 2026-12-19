<?php
declare(strict_types=1);

class DashboardController
{
    private DashboardModel $model;

    public function __construct()
    {
        $this->model = new DashboardModel();
    }

    public function state(): never
    {
        $u = need_role(['admin', 'instructor', 'student']);
        ok(['state' => $this->model->getState($u)]);
    }
}
