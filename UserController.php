<?php

declare(strict_types=1);

class UserController
{
    private UserModel $model;

    public function __construct()
    {
        $this->model = new UserModel();
    }

    public function save(): never
    {
        $admin = need_role(['admin']);
        need_method('POST');

        $id = i_in('id');
        $name = s_in('name', 120);
        $email = strtolower(s_in('email', 190));
        $role = s_in('role', 20);
        if ($role === 'admin') $name = preg_replace('/^Dr\.?\s+/i', '', $name);
        $status = s_in('status', 20);

        $courseIds = array_values(
            array_unique(
                array_filter(
                    array_map('intval', a_in('course_ids'))
                )
            )
        );

        if ($name === '') {
            fail('Enter a name.');
        }

        if (!valid_email($email)) {
            fail('Use a @' . cfg('email_domain') . ' email.');
        }

        if (!in_array($role, ['admin', 'instructor', 'student'], true)) {
            fail('Invalid role.');
        }

        if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
            fail('Invalid status.');
        }

        if ($role !== 'instructor' && $courseIds) {
            fail('Only instructors can be assigned courses.');
        }

        if ($role === 'instructor') {
            $courseModel = new CourseModel();

            foreach ($courseIds as $courseId) {
                if (!$courseModel->find($courseId)) {
                    fail('One selected course does not exist.');
                }
            }
        }

        $existing = $id ? $this->model->find($id) : null;

        if ($id && !$existing) {
            fail('User not found.', 404);
        }

        if ($existing &&
            (int) $existing['id'] === (int) $admin['id'] &&
            ($role !== $admin['role'] || $status !== 'active' || strcasecmp($existing['email'], $email) !== 0)) {
            fail('You cannot change your own role, email or account status here.');
        }

        if ($this->model->emailExists($email, $id ?? 0)) {
            fail('That email is already registered.', 409);
        }

        $studentModel = new StudentModel();
        $emailChanged = $existing && strcasecmp($existing['email'], $email) !== 0;
        if ($role !== 'student' && ($studentModel->emailClash($email) ||
            ($existing && $studentModel->emailClash($existing['email'])))) {
            fail('An email linked to a student record cannot become a non-student account.');
        }
        if ($emailChanged && $studentModel->emailClash($email)) {
            fail('That email already belongs to a student record.', 409);
        }

        $db = db();
        $db->beginTransaction();

        $temporaryPassword = null;
        $needsVerification = false;

        if ($id) {
            $existing = $this->model->lockUser($id);
            if (!$existing) { fail('User not found.', 404); }
            $emailChanged = strcasecmp($existing['email'], $email) !== 0;

            if ($emailChanged) {
                $this->model->updateEmail(
                    $id, $name, $email, $role
                );

                $this->model->invalidateTokens($id);
                $needsVerification = true;
            } else {
                if ($status === 'active' && !(int) $existing['email_verified']) {
                    fail('The account holder must verify their email before activation.');
                }
                $this->model->update($id, $name, $email, $role, $status);
                if ($role !== $existing['role'] || $status === 'suspended') {
                    $this->model->invalidateTokens($id);
                }
            }
        } else {
            $temporaryPassword = temp_password();

            $id = $this->model->create(
                $name,
                $email,
                $role,
                password_hash($temporaryPassword, PASSWORD_DEFAULT)
            );

            $needsVerification = true;
        }

        $this->model->assignCourses($id, $courseIds);

        if ($existing &&
            strcasecmp($existing['email'], $email) !== 0) {

            $this->model->updateStudentEmail(
                $existing['email'],
                $email
            );
        }

        $db->commit();
        $sent = $needsVerification
            ? (new AuthMailService())->request((int) $id, $email, 'verify', true)
            : null;

        (new AuditModel())->record(
            'User',
            ($existing ? 'Updated ' : 'Created ') . $email,
            (int) $id,
            $email
        );

        ok([
            'id' => $id,
            'temporary_password' => $temporaryPassword,
            'email_verification_required' => $needsVerification,
            'email_sent' => $sent,
        ]);
    }

    public function status(): never
    {
        $admin = need_role(['admin']);
        need_method('POST');

        $id = i_in('id');
        $status = s_in('status', 20);

        if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
            fail('Invalid status.');
        }

        if (!$id || $id === (int) $admin['id']) {
            fail('You cannot change your own account status.');
        }

        $db = db();
        $db->beginTransaction();
        $user = $this->model->lockUser($id);

        if (!$user) {
            fail('User not found.', 404);
        }
        if ($status === 'active' && !(int) $user['email_verified']) {
            fail('The account holder must verify their email before activation.');
        }
        if ($status === 'suspended') {
            $this->model->invalidateTokens($id);
        }

        $this->model->updateStatus($id, $status);
        $db->commit();

        (new AuditModel())->record('User', $status . ' ' . $user['email']);

        ok();
    }

    public function delete(): never
    {
        $admin = need_role(['admin']);
        need_method('POST');

        $id = i_in('id');

        if (!$id || $id === (int) $admin['id']) {
            fail('You cannot delete your own account.');
        }

        $user = $this->model->find($id);

        if (!$user) {
            fail('User not found.', 404);
        }

        $this->model->delete($id);

        (new AuditModel())->record('User', 'Deleted ' . $user['email']);

        ok();
    }
}
