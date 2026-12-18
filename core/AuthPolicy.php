<?php
declare(strict_types=1);

/** Central API permission boundary. Controllers still enforce ownership and course scope. */
final class AuthPolicy
{
    private const PUBLIC = [
        'auth.me', 'auth.login', 'auth.register', 'auth.verify', 'auth.resend',
        'auth.forgot', 'auth.reset-check', 'auth.reset', 'auth.logout',
    ];
    private const ADMIN = [
        'users.save', 'users.status', 'users.delete', 'courses.save', 'courses.delete',
        'groups.save', 'groups.delete', 'students.save', 'students.delete',
        'students.final.set', 'imports.preview', 'imports.apply', 'settings.save',
        'demo.connection', 'jobs.run', 'resources.save', 'resources.delete', 'passages.save', 'passages.delete',
        'forum.topic.update', 'forum.topic.delete',
    ];
    private const EDUCATOR = [
        'students.list', 'students.get', 'students.assessment.save',
        'students.assessment.delete', 'students.assessment.score', 'students.intervention.add',
        'predictions.run', 'alerts.send', 'notifications.list', 'notifications.read',
        'advisor.generate', 'advisor.resolve', 'reports.generate', 'reports.download',
        'forum.topic.save', 'forum.reply', 'forum.post.update', 'forum.post.delete',
    ];
    private const ALL_ROLES = ['app.state', 'feedback.save'];

    /** Return HTTP denial code, or null when permitted. No database or UI dependency. */
    public static function denial(string $action, ?array $user): ?int
    {
        if ($user && !empty($user['must_change_password'])) {
            return in_array($action, ['auth.me', 'auth.logout', 'auth.profile'], true) ? null : 403;
        }
        if (in_array($action, self::PUBLIC, true)) {
            return null;
        }
        if ($action === 'auth.profile' || in_array($action, self::ALL_ROLES, true)) {
            $roles = ['admin', 'instructor', 'student'];
        } elseif (in_array($action, self::ADMIN, true)) {
            $roles = ['admin'];
        } elseif (in_array($action, self::EDUCATOR, true)) {
            $roles = ['admin', 'instructor'];
        } elseif ($action === 'students.me') {
            $roles = ['student'];
        } else {
            return 404; // Default deny for new actions until explicitly classified.
        }
        return !$user ? 401 : (in_array($user['role'], $roles, true) ? null : 403);
    }

    public static function enforce(string $action, ?array $user): void
    {
        $denial = self::denial($action, $user);
        if ($denial === null) {
            return;
        }
        if ($denial === 403 && !empty($user['must_change_password'])) {
            fail('You must change your temporary password first.', 403, ['code' => 'must_change']);
        }
        fail(match ($denial) {
            401 => 'You are not signed in.',
            404 => 'Unknown API action.',
            default => 'You do not have permission to do that.',
        }, $denial);
    }
}
