<?php

declare(strict_types=1);

class UserModel
{
    public function getAll(): array
    {
        $users = rows(
            'SELECT id, name, email, role, status, email_verified,
             study_mode, must_change_password
             FROM users ORDER BY name'
        );

        foreach ($users as &$user) {
            $linked = rows(
                'SELECT c.id, c.name
                 FROM app2_instructor_courses ic
                 JOIN app2_courses c ON c.id = ic.course_id
                 WHERE ic.user_id = ?
                 ORDER BY c.name',
                [$user['id']]
            );

            if ($user['role'] === 'admin') {
                $user['name'] = preg_replace('/^Dr\.?\s+/i', '', $user['name']);
            }
            $user['id'] = (int) $user['id'];
            $user['email_verified'] = (bool) $user['email_verified'];
            $user['must_change_password'] =
                (bool) $user['must_change_password'];
            $user['courses'] = array_column($linked, 'name');
            $user['courseIds'] =
                array_map('intval', array_column($linked, 'id'));
        }

        unset($user);

        return $users;
    }

    public function find(int $id): ?array
    {
        return row(
            'SELECT id, email, role, status, email_verified FROM users WHERE id = ?',
            [$id]
        );
    }

    public function emailExists(string $email, int $id = 0): bool
    {
        return row(
            'SELECT id FROM users WHERE email = ? AND id <> ?',
            [$email, $id]
        ) !== null;
    }

    public function create(
        string $name,
        string $email,
        string $role,
        string $passwordHash
    ): int {
        return ins(
            "INSERT INTO users
             (name, email, role, status, password_hash,
              email_verified, must_change_password)
             VALUES (?, ?, ?, 'pending', ?, 0, 1)",
            [$name, $email, $role, $passwordHash]
        );
    }

    public function update(
        int $id,
        string $name,
        string $email,
        string $role,
        string $status
    ): void {
        q(
            'UPDATE users
             SET name = ?, email = ?, role = ?, status = ?
             WHERE id = ?',
            [$name, $email, $role, $status, $id]
        );
    }

    public function updateEmail(
        int $id,
        string $name,
        string $email,
        string $role
    ): void {
        q(
            "UPDATE users
             SET name = ?, email = ?, role = ?,
                 status = 'pending', email_verified = 0
             WHERE id = ?",
            [$name, $email, $role, $id]
        );
    }

    public function assignCourses(int $id, array $courseIds): void
    {
        q('DELETE FROM app2_instructor_courses WHERE user_id = ?', [$id]);

        foreach ($courseIds as $courseId) {
            q(
                'INSERT INTO app2_instructor_courses (user_id, course_id)
                 VALUES (?, ?)',
                [$id, $courseId]
            );
        }
    }

    public function updateStudentEmail(
        string $oldEmail,
        string $newEmail
    ): void {
        q(
            'UPDATE app2_students SET email = ?
             WHERE LOWER(email) = LOWER(?)',
            [$newEmail, $oldEmail]
        );
    }

    public function updateStatus(int $id, string $status): void
    {
        q(
            'UPDATE users SET status = ? WHERE id = ?',
            [$status, $id]
        );
    }

    public function delete(int $id): void
    {
        q('DELETE FROM users WHERE id = ?', [$id]);
    }


    public function findByEmail(string $email): ?array
    {
        return row('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public function findFullById(int $id): ?array
    {
        return row('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function updateLastLogin(int $id): void
    {
        q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$id]);
    }

    public function register(
        string $name,
        string $email,
        string $role,
        string $passwordHash
    ): int {
        return ins(
            "INSERT INTO users
            (name, email, role, status, password_hash,
             email_verified, must_change_password)
            VALUES (?, ?, ?, 'pending', ?, 0, 0)",
            [$name, $email, $role, $passwordHash]
        );
    }

    public function verifyEmail(int $id): void
    {
        q('UPDATE users SET email_verified = 1 WHERE id = ?', [$id]);
    }

    public function activatePending(int $id): void
    {
        q(
            "UPDATE users SET status = 'active'
             WHERE id = ? AND status = 'pending'",
            [$id]
        );
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        q(
            'UPDATE users SET password_hash = ?,
             must_change_password = 0 WHERE id = ?',
            [$passwordHash, $id]
        );
    }

    public function invalidateResetTokens(int $id): void
    {
        q(
            "UPDATE auth_tokens SET used_at = NOW()
             WHERE user_id = ? AND type = 'reset'
             AND used_at IS NULL",
            [$id]
        );
    }

    public function clearLoginAttempts(string $email): void
    {
        q('DELETE FROM login_attempts WHERE email = ?', [$email]);
    }

    public function updateProfile(
        int $id,
        string $name,
        string $email,
        bool $emailChanged
    ): void {
        if ($emailChanged) {
            q(
                "UPDATE users SET name = ?, email = ?,
                 status = 'pending', email_verified = 0
                 WHERE id = ?",
                [$name, $email, $id]
            );
        } else {
            q(
                'UPDATE users SET name = ?, email = ? WHERE id = ?',
                [$name, $email, $id]
            );
        }
    }

    public function updateStudentProfile(
        string $oldEmail,
        string $newEmail,
        string $name
    ): void {
        q(
            'UPDATE app2_students SET email = ?, name = ?
             WHERE LOWER(email) = LOWER(?)',
            [$newEmail, $name, $oldEmail]
        );
    }

    public function createStudentAccount(
        string $name,
        string $email,
        string $passwordHash
    ): int {
        return ins(
            "INSERT INTO users
             (name, email, role, status, password_hash,
              email_verified, must_change_password)
             VALUES (?, ?, 'student', 'pending', ?, 0, 1)",
            [$name, $email, $passwordHash]
        );
    }

    public function updateName(int $id, string $name): void
    {
        q(
            'UPDATE users SET name = ? WHERE id = ?',
            [$name, $id]
        );
    }

    public function getSessionUser(int $id): ?array
    {
        return row(
            'SELECT id, name, email, role, status, study_mode,
             must_change_password, email_verified, password_hash FROM users WHERE id = ?',
            [$id]
        );
    }

    public function lockRemaining(string $email): int
    {
        $c = cfg('lockout');
        if (empty($c['enabled'])) {
            return 0;
        }
        $max = max(1, (int) $c['max_attempts']);
        $min = max(1, (int) $c['minutes']);
        $left = val('SELECT TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(created_at, INTERVAL ' . $min . ' MINUTE))
                       FROM login_attempts
                      WHERE email = ? AND success = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ' . $min . ' MINUTE)
                      ORDER BY created_at DESC LIMIT 1 OFFSET ' . ($max - 1), [$email]);
        return $left === null ? 0 : max(0, (int) $left);
    }

    public function recordLogin(string $email, bool $success): void
    {
        q('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)', [$email, client_ip(), $success ? 1 : 0]);
        if ($success) {
            q('DELETE FROM login_attempts WHERE email = ? AND success = 0', [$email]);
        }
        q('DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }

    public function createToken(int $userId, string $type, int $minutes): string
    {
        $plain = bin2hex(random_bytes(32));
        q('INSERT INTO auth_tokens (user_id, type, token_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . (int) $minutes . ' MINUTE))',
            [$userId, $type, hash('sha256', $plain)]);
        return $plain;
    }

    public function findToken(string $plain, string $type, bool $lock = false): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $plain)) {
            return null;
        }
        return row('SELECT * FROM auth_tokens WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > NOW()' . ($lock ? ' FOR UPDATE' : ''),
            [hash('sha256', $plain), $type]);
    }

    public function useToken(int $id): void
    {
        q('UPDATE auth_tokens SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$id]);
    }

    public function lockUser(int $id): ?array
    {
        return row('SELECT * FROM users WHERE id = ? FOR UPDATE', [$id]);
    }

    public function invalidateTokens(int $id, ?string $type = null): void
    {
        q('UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL'
            . ($type === null ? '' : ' AND type = ?'), $type === null ? [$id] : [$id, $type]);
    }

    public function canIssueToken(int $id, string $type): bool
    {
        // Checked under the locked user row, including tokens already consumed.
        return (int) val('SELECT COUNT(*) FROM auth_tokens WHERE user_id = ? AND type = ?
            AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)', [$id, $type]) === 0
            && (int) val('SELECT COUNT(*) FROM auth_tokens WHERE user_id = ? AND type = ?
            AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$id, $type]) < 5;
    }
}
