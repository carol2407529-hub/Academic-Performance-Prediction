<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class RolePermissionTest extends TestCase
{
    public function testEveryApiActionHasCorrectRolePermission(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/api/index.php');
        preg_match_all("~case\s+'([^']+)':~", $source, $matches);
        self::assertCount(52, $matches[1]);
        self::assertCount(52, array_unique($matches[1]));

        $public = ['auth.me', 'auth.login', 'auth.register', 'auth.verify', 'auth.resend', 'auth.forgot',
            'auth.reset-check', 'auth.reset', 'auth.logout'];
        $student = array_merge($public, ['auth.profile', 'app.state', 'students.me', 'feedback.save']);
        $adminOnly = ['users.save', 'users.status', 'users.delete', 'courses.save', 'courses.delete',
            'groups.save', 'groups.delete', 'students.save', 'students.delete', 'students.final.set',
            'imports.preview', 'imports.apply', 'settings.save', 'demo.connection', 'jobs.run', 'resources.save',
            'resources.delete', 'passages.save', 'passages.delete', 'forum.topic.update', 'forum.topic.delete'];
        foreach ($matches[1] as $action) {
            self::assertSame(in_array($action, $public, true) ? null : 401, AuthPolicy::denial($action, null), "Guest: $action");
            self::assertSame($action === 'students.me' ? 403 : null,
                AuthPolicy::denial($action, ['role' => 'admin']), "Admin: $action");
            self::assertSame(in_array($action, array_merge($adminOnly, ['students.me']), true) ? 403 : null,
                AuthPolicy::denial($action, ['role' => 'instructor']), "Instructor: $action");
            self::assertSame(in_array($action, $student, true) ? null : 403,
                AuthPolicy::denial($action, ['role' => 'student']), "Student: $action");
            foreach (['admin', 'instructor', 'student'] as $role) {
                self::assertSame(in_array($action, ['auth.me', 'auth.logout', 'auth.profile'], true) ? null : 403,
                    AuthPolicy::denial($action, ['role' => $role, 'must_change_password' => 1]),
                    "Temporary-password $role: $action");
            }
        }
    }

    public function testUnknownRouteIsDenied(): void
    {
        self::assertSame(404, AuthPolicy::denial('unknown.route', ['role' => 'admin']));
    }
}
