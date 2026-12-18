<?php
declare(strict_types=1);

require_once __DIR__ . '/IsolatedDatabaseTestCase.php';

final class AuthenticationIntegrationTest extends IsolatedDatabaseTestCase
{
    private function login(string $email, string $role, string $password = 'LoginTest123!'): array
    {
        $command = [PHP_BINARY, __DIR__ . '/login_probe.php'];
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { self::fail('Could not launch login fixture subprocess.'); }
        fwrite($pipes[0], json_encode([
            'database' => $this->databaseName(),
            'payload' => ['email' => $email, 'role' => $role, 'password' => $password],
        ], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $status = proc_close($process);
        self::assertSame(0, $status, $errors);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('ok', $result);
        return $result;
    }

    public function testCorrectPasswordWorksForAllThreeRoles(): void
    {
        foreach (['admin', 'instructor', 'student'] as $role) {
            $email = $this->fixtureEmail();
            $this->fixtureUser($role, $email);
            $loggedIn = $this->login($email, $role);
            self::assertTrue($loggedIn['ok'], "Login for $role");
            self::assertSame($role, $loggedIn['user']['role']);
            self::assertArrayNotHasKey('password_hash', $loggedIn['user']);
            self::assertNotEmpty($loggedIn['csrf']);
        }
    }

    public function testWrongPasswordUnknownEmailAndWrongRoleAreRejected(): void
    {
        $email = $this->fixtureEmail();
        $this->fixtureUser('student', $email);
        $wrongPassword = $this->login($email, 'student', 'Incorrect123!');
        self::assertFalse($wrongPassword['ok']);
        self::assertSame('Incorrect email or password.', $wrongPassword['error']);
        $unknown = $this->login($this->fixtureEmail(), 'student');
        self::assertFalse($unknown['ok']);
        self::assertSame($wrongPassword['error'], $unknown['error']);
        $role = $this->login($email, 'admin');
        self::assertFalse($role['ok']);
        self::assertSame('Choose the correct account role.', $role['error']);
    }

    public function testUnverifiedPendingAndSuspendedAccountsCannotLogin(): void
    {
        $model = new UserModel();
        $email = $this->fixtureEmail();
        $id = $this->fixtureUser('instructor', $email, false);
        $unverified = $this->login($email, 'instructor');
        self::assertFalse($unverified['ok']);
        self::assertStringContainsString('Verify your email first', $unverified['error']);
        $model->verifyEmail($id);
        $pending = $this->login($email, 'instructor');
        self::assertFalse($pending['ok']);
        self::assertStringContainsString('administrator approval', $pending['error']);
        $model->activatePending($id);
        self::assertTrue($this->login($email, 'instructor')['ok']);
        $model->updateStatus($id, 'suspended');
        self::assertFalse($this->login($email, 'instructor')['ok']);
    }

    public function testTemporaryPasswordMustBeChanged(): void
    {
        $model = new UserModel();
        $email = $this->fixtureEmail();
        $id = $model->createStudentAccount('PHPUnit Temp', $email, password_hash('LoginTest123!', PASSWORD_DEFAULT));
        $model->verifyEmail($id);
        $model->activatePending($id);
        $login = $this->login($email, 'student');
        self::assertTrue($login['ok']);
        self::assertTrue($login['user']['mustChange']);
        self::assertSame(403, AuthPolicy::denial('app.state', $model->getSessionUser($id)));
        $model->updatePassword($id, password_hash('ChangedTest123!', PASSWORD_DEFAULT));
        self::assertFalse($this->login($email, 'student')['ok']);
        $new = $this->login($email, 'student', 'ChangedTest123!');
        self::assertTrue($new['ok']);
        self::assertFalse($new['user']['mustChange']);
    }

    public function testVerificationAndResetTokenLifecycle(): void
    {
        $model = new UserModel();
        $id = $this->fixtureUser('student', $this->fixtureEmail(), false);
        self::assertSame('pending', $model->find($id)['status']);
        $token = $model->createToken($id, 'verify', 60);
        $stored = $model->findToken($token, 'verify');
        self::assertNotNull($stored);
        self::assertSame(64, strlen($token));
        self::assertSame(hash('sha256', $token), $stored['token_hash']);
        self::assertNull($model->findToken($token, 'reset'));
        self::assertFalse($model->canIssueToken($id, 'verify'));
        $model->useToken((int) $stored['id']);
        self::assertNull($model->findToken($token, 'verify'));
        $expired = $model->createToken($id, 'reset', -1);
        self::assertNull($model->findToken($expired, 'reset'));
        $active = $model->createToken($id, 'reset', 30);
        self::assertNotNull($model->findToken($active, 'reset'));
        $model->invalidateTokens($id);
        self::assertNull($model->findToken($active, 'reset'));
    }
}
