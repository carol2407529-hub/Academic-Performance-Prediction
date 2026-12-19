<?php
declare(strict_types=1);

class GroupModel
{
    public function getAll(): array
    {
        return rows(
            'SELECT id, name, year, program
             FROM student_groups ORDER BY name'
        );
    }

    public function find(int $id): ?array
    {
        return row(
            'SELECT * FROM student_groups WHERE id = ?',
            [$id]
        );
    }

    public function nameExists(string $name, int $id = 0): bool
    {
        return (bool) row(
            'SELECT id FROM student_groups
             WHERE name = ? AND id <> ?',
            [$name, $id]
        );
    }

    public function create(
        string $name,
        ?int $year,
        ?string $program
    ): int {
        return ins(
            'INSERT INTO student_groups (name, year, program)
             VALUES (?, ?, ?)',
            [$name, $year, $program]
        );
    }

    public function update(
        int $id,
        string $name,
        ?int $year,
        ?string $program
    ): void {
        q(
            'UPDATE student_groups
             SET name = ?, year = ?, program = ?
             WHERE id = ?',
            [$name, $year, $program, $id]
        );
    }

    public function delete(int $id): void
    {
        q(
            'DELETE FROM student_groups WHERE id = ?',
            [$id]
        );
    }
}
