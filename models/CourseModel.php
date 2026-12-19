<?php

declare(strict_types=1);

class CourseModel
{
    public function find(int $id): ?array
    {
        return row(
            'SELECT * FROM app2_courses WHERE id = ?',
            [$id]
        );
    }

    public function nameExists(string $name, int $id = 0): bool
    {
        return row(
            'SELECT id FROM app2_courses WHERE name = ? AND id <> ?',
            [$name, $id]
        ) !== null;
    }

    public function create(string $name): int
    {
        return ins(
            'INSERT INTO app2_courses (name) VALUES (?)',
            [$name]
        );
    }

    public function update(int $id, string $name): void
    {
        q(
            'UPDATE app2_courses SET name = ? WHERE id = ?',
            [$name, $id]
        );
    }

    public function delete(int $id): void
    {
        q(
            'DELETE FROM app2_courses WHERE id = ?',
            [$id]
        );
    }

    public function hasStudents(int $id): bool
    {
        return row(
            'SELECT id FROM app2_enrollments WHERE course_id = ? LIMIT 1',
            [$id]
        ) !== null;
    }

    public function findByIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return rows(
            'SELECT id, name FROM app2_courses
             WHERE id IN (' . marks($ids) . ')
             ORDER BY name',
            $ids
        );
    }

    public function getAllowedIds(?array $u = null): array
    {
        $u = $u ?? me();
        if (!$u) {
            return [];
        }
        if ($u['role'] === 'admin') {
            return array_map('intval', array_column(rows('SELECT id FROM app2_courses'), 'id'));
        }
        if ($u['role'] === 'instructor') {
            return array_map('intval', array_column(rows('SELECT course_id FROM app2_instructor_courses WHERE user_id = ?', [$u['id']]), 'course_id'));
        }
        return [];
    }

    public function canManage(int $courseId, ?array $u = null): bool
    {
        return in_array($courseId, $this->getAllowedIds($u), true);
    }
}
