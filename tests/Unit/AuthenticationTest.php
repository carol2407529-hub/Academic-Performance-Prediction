<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthenticationTest extends TestCase
{
    public static function passwordCases(): array
    {
        return [
            'valid' => ['ValidPassword123!', true],
            'minimum length' => ['Abcdefg1', true],
            'too short' => ['Abc123', false],
            'no numbers' => ['LongPassword', false],
            'no letters' => ['123456789', false],
            'empty' => ['', false],
            '72 bytes accepted' => [str_repeat('a', 71) . '1', true],
            '73 bytes rejected' => [str_repeat('a', 72) . '1', false],
            'null byte rejected' => ["ValidPass1\0", false],
        ];
    }

    #[DataProvider('passwordCases')]
    public function testPasswordValidation(string $password, bool $valid): void
    {
        self::assertSame($valid, password_problem($password) === '');
    }

    public function testPasswordHashAndTemporaryPassword(): void
    {
        $plain = temp_password();
        self::assertSame('', password_problem($plain));
        $hash = password_hash($plain, PASSWORD_DEFAULT);
        self::assertNotSame($plain, $hash);
        self::assertTrue(password_verify($plain, $hash));
        self::assertFalse(password_verify('WrongPassword123!', $hash));
    }

    public function testUniversityEmailValidation(): void
    {
        $domain = (string) cfg('email_domain');
        self::assertTrue(valid_email('test.user@' . $domain));
        self::assertTrue(valid_email('test.user@' . strtoupper($domain)));
        self::assertFalse(valid_email('test.user@example.invalid'));
        self::assertFalse(valid_email('not-an-email'));
        self::assertFalse(valid_email("test\nuser@" . $domain));
    }

    public function testSessionStampChangesAfterCredentialChanges(): void
    {
        $user = ['password_hash' => password_hash('FirstPass123!', PASSWORD_DEFAULT),
            'email' => 'fixture@' . cfg('email_domain'), 'role' => 'student'];
        $stamp = session_stamp($user);
        self::assertSame($stamp, session_stamp($user));
        foreach ([
            ['password_hash' => password_hash('SecondPass123!', PASSWORD_DEFAULT)],
            ['email' => 'other@' . cfg('email_domain')],
            ['role' => 'instructor'],
        ] as $change) {
            self::assertNotSame($stamp, session_stamp(array_replace($user, $change)));
        }
    }

    public function testPublicUserPayloadNeverContainsPasswordHash(): void
    {
        $public = user_public(['id' => '10', 'name' => 'Fixture', 'email' => 'fixture@' . cfg('email_domain'),
            'role' => 'student', 'password_hash' => 'secret', 'must_change_password' => 1]);
        self::assertSame(10, $public['id']);
        self::assertTrue($public['mustChange']);
        self::assertArrayNotHasKey('password_hash', $public);
    }

    public function testEmailLinksUseKnownUrlAndFragment(): void
    {
        $token = str_repeat('a', 64);
        self::assertSame('https://example.com/project/html/verify.html#token=' . $token,
            AuthMailService::link('verify', $token, 'https://example.com/project'));
        self::assertSame('http://localhost/project/html/reset.html#token=' . $token,
            AuthMailService::link('reset', $token, 'http://localhost/project'));
    }

    public function testRejectsInsecureRemoteResetLink(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AuthMailService::link('reset', str_repeat('a', 64), 'http://example.com/project');
    }

    public function testRejectsInvalidTokenFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AuthMailService::link('verify', 'not-a-token', 'https://example.com/project');
    }
}
