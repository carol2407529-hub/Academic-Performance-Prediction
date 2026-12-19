<?php
declare(strict_types=1);

class GroupController
{
    private GroupModel $model;

    public function __construct()
    {
        $this->model = new GroupModel();
    }

    public function save(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = i_in('id');
        $name = s_in('name', 80);
        $year = i_in('year');
        $program = s_in('program', 20);

        if ($name === '') {
            fail('Group name is required.');
        }

        if ($year !== null && ($year < 1 || $year > 7)) {
            fail('Year must be between 1 and 7.');
        }

        if ($this->model->nameExists($name, $id ?? 0)) {
            fail('A group with that name already exists.', 409);
        }

        $program = $program === '' ? null : $program;

        if ($id) {
            if (!$this->model->find($id)) {
                fail('Group not found.', 404);
            }

            $this->model->update(
                $id, $name, $year, $program
            );
        } else {
            $id = $this->model->create(
                $name, $year, $program
            );
        }

        (new AuditModel())->record('Group', 'Saved group ' . $name);

        ok(['id' => $id]);
    }

    public function delete(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = i_in('id');

        if (!$id || !$this->model->find($id)) {
            fail('Group not found.', 404);
        }

        $this->model->delete($id);

        (new AuditModel())->record('Group', 'Deleted a student group');

        ok();
    }
}
