<?php

declare(strict_types=1);

class CourseController
{
    private CourseModel $model;

    public function __construct()
    {
        $this->model = new CourseModel();
    }

    public function save(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = i_in('id');
        $name = s_in('name', 80);

        if ($name === '') {
            fail('Course name is required.');
        }

        if ($this->model->nameExists($name, $id ?? 0)) {
            fail('A course with that name already exists.', 409);
        }

        if ($id) {
            if (!$this->model->find($id)) {
                fail('Course not found.', 404);
            }

            $this->model->update($id, $name);
        } else {
            $id = $this->model->create($name);
        }

        (new AuditModel())->record('Course', 'Saved course ' . $name);

        ok(['id' => $id]);
    }

    public function delete(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = i_in('id');

        if ($id === null) {
            fail('Invalid course ID.');
        }

        $course = $this->model->find($id);

        if (!$course) {
            fail('Course not found.', 404);
        }

        if ($this->model->hasStudents($id)) {
            fail('Remove the course enrollments before deleting this course.');
        }

        $this->model->delete($id);

        (new AuditModel())->record('Course', 'Deleted course ' . $course['name']);

        ok();
    }
}
