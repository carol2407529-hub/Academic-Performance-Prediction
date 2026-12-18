<?php
declare(strict_types=1);

class AuthController
{
    private UserModel $model;
    private AuthMailService $mail;

    public function __construct()
    {
        $this->model = new UserModel();
        $this->mail = new AuthMailService();
    }

    public function me(): never
    {
        $u = me();
        ok(['user' => $u ? user_public($u) : null, 'csrf' => $_SESSION['csrf']]);
    }

    public function login(): never
    {
        need_method('POST');
        $email = strtolower(s_in('email', 190));
        $pw = auth_secret('password');
        $role = s_in('role', 20);
        if (!valid_email($email) || $pw === '') {
            fail('Enter a valid university email and password.');
        }
        if ($this->model->lockRemaining($email) > 0) {
            fail('Too many failed sign-ins. Try again later.', 429);
        }
        $u = $this->model->findByEmail($email);
        $hash = $u['password_hash'] ?? '$2y$10$rD8ZIrB6Ujuj5KQCb/WO3Odujw9dIKYI..tlZMCCsHwYSFkIDg3Li';
        $passwordValid = password_verify($pw, $hash);
        if (!$u || !$passwordValid) {
            $this->model->recordLogin($email, false);
            $locked = $this->model->lockRemaining($email) > 0;
            (new AuditModel())->record('Login', 'Failed sign-in for ' . $email, $u ? (int) $u['id'] : null, $email);
            fail($locked ? 'Too many failed sign-ins. Try again later.' : 'Incorrect email or password.', $locked ? 429 : 401);
        }
        if ($u['status'] === 'suspended') {
            fail('This account is suspended.', 403);
        }
        if (!(int) $u['email_verified']) {
            fail('Verify your email first. You can request a new link from the sign-in page.', 403);
        }
        if ($u['status'] !== 'active') {
            fail('This account is waiting for administrator approval.', 403);
        }
        if ($u['role'] !== $role) {
            fail('Choose the correct account role.', 403);
        }
        $this->model->recordLogin($email, true);
        start_authenticated_session($u);
        $this->model->updateLastLogin((int) $u['id']);
        (new AuditModel())->record('Login', 'Signed in', (int) $u['id'], $email);
        ok(['user' => user_public($u), 'csrf' => $_SESSION['csrf']]);
    }

    public function logout(): never
    {
        need_method('POST');
        if (me()) {
            (new AuditModel())->record('Login', 'Signed out');
        }
        end_authenticated_session();
        ok(['csrf' => $_SESSION['csrf']]);
    }

    public function register(): never
    {
        need_method('POST');
        $name = s_in('name', 120);
        $email = strtolower(s_in('email', 190));
        $pw = auth_secret('password');
        $role = s_in('role', 20);
        if ($role === 'admin') $name = preg_replace('/^Dr\.?\s+/i', '', $name);
        if ($name === '') {
            fail('Enter your full name.');
        }
        if (!valid_email($email)) {
            fail('Use your @' . cfg('email_domain') . ' email.');
        }
        if (!in_array($role, ['student', 'instructor', 'admin'], true)) {
            fail('Choose an account role.');
        }
        if ($p = password_problem($pw)) {
            fail($p);
        }
        if ($this->model->emailExists($email)) {
            fail('That email is already registered. Request verification or a password reset from the sign-in page.', 409);
        }
        // Students never supply a student ID to claim grades. Only the verified official email can match.
        if ($role !== 'student' && (new StudentModel())->emailClash($email)) {
            fail('This university email belongs to a student record. Register as a student.');
        }
        $id = $this->model->register($name, $email, $role, password_hash($pw, PASSWORD_DEFAULT));
        $sent = $this->mail->request($id, $email, 'verify', true);
        (new AuditModel())->record('User', 'Registration for ' . $email, $id, $email);
        ok(['email_sent' => $sent]);
    }

    /** Resolve a token twice, taking the same user lock used when issuing/invalidation it. */
    private function lockToken(string $type): ?array
    {
        $token = auth_secret('token');
        $initial = $this->model->findToken($token, $type);
        if (!$initial) {
            return null;
        }
        $u = $this->model->lockUser((int) $initial['user_id']);
        $t = $this->model->findToken($token, $type, true);
        if (!$u || !$t || (int) $t['user_id'] !== (int) $u['id']) {
            return null;
        }
        return [$u, $t];
    }

    public function verify(): never
    {
        need_method('POST');
        $db = db();
        $db->beginTransaction();
        $locked = $this->lockToken('verify');
        if (!$locked || $locked[0]['status'] === 'suspended' || (int) $locked[0]['email_verified']) {
            $db->rollBack();
            fail('This verification link is invalid, expired or already used.');
        }
        [$u, $t] = $locked;
        $id = (int) $u['id'];
        $this->model->useToken((int) $t['id']);
        $this->model->invalidateTokens($id, 'verify');
        $this->model->verifyEmail($id);
        // Educators must be approved by an administrator, not merely own a university address.
        if ($u['role'] === 'student') {
            $this->model->activatePending($id);
        }
        $db->commit();
        (new AuditModel())->record('User', 'Email verified ' . $u['email'], $id, $u['email']);
        ok(['status' => $u['role'] === 'student' ? 'active' : 'pending_admin']);
    }

    private function requestMail(string $type): never
    {
        need_method('POST');
        $email = strtolower(s_in('email', 190));
        if (!valid_email($email)) {
            fail('Enter a valid university email.');
        }
        if (!$this->mail->configured()) {
            fail('Email delivery is not configured. Contact the system administrator.', 503);
        }
        $u = $this->model->findByEmail($email);
        if ($u) {
            $this->mail->request((int) $u['id'], $email, $type);
        }
        // Do not disclose whether the recipient exists, was eligible, or was rate limited.
        ok();
    }

    public function resend(): never { $this->requestMail('verify'); }
    public function forgot(): never { $this->requestMail('reset'); }

    public function resetCheck(): never
    {
        need_method('POST');
        ok(['valid' => (bool) $this->model->findToken(auth_secret('token'), 'reset')]);
    }

    public function reset(): never
    {
        need_method('POST');
        $pw = auth_secret('password');
        if ($p = password_problem($pw)) {
            fail($p);
        }
        if ($pw !== auth_secret('confirm')) {
            fail('Passwords do not match.');
        }
        $db = db();
        $db->beginTransaction();
        $locked = $this->lockToken('reset');
        if (!$locked || $locked[0]['status'] === 'suspended' || !(int) $locked[0]['email_verified']) {
            $db->rollBack();
            fail('This reset link is invalid, expired or already used.');
        }
        [$u, $t] = $locked;
        if (password_verify($pw, $u['password_hash'])) {
            $db->rollBack();
            fail('Choose a different password.');
        }
        $id = (int) $u['id'];
        $this->model->updatePassword($id, password_hash($pw, PASSWORD_DEFAULT));
        $this->model->useToken((int) $t['id']);
        $this->model->invalidateTokens($id);
        $this->model->clearLoginAttempts($u['email']);
        $db->commit();
        // No automatic login. Existing sessions with the old password stamp are invalidated.
        if ((int) ($_SESSION['uid'] ?? 0) === $id) {
            end_authenticated_session();
        }
        (new AuditModel())->record('User', 'Password reset for ' . $u['email'], $id, $u['email']);
        ok(['csrf' => $_SESSION['csrf']]);
    }

    public function profile(): never
    {
        need_method('POST');
        $u = need_login(true);
        $name = s_in('name', 120);
        $email = strtolower(s_in('email', 190));
        $cur = auth_secret('current_password');
        $np = auth_secret('new_password');
        $cp = auth_secret('confirm_password');

        $db = db();
        $db->beginTransaction();
        $id = (int) $u['id'];
        $full = $this->model->lockUser($id);
        if (!$full || $full['status'] !== 'active' || !(int) $full['email_verified'] ||
            !hash_equals(session_stamp($full), (string) ($_SESSION['auth_stamp'] ?? ''))) {
            $db->rollBack();
            fail('Your session is no longer valid. Sign in again.', 401);
        }

        $emailChanged = strcasecmp($email, $full['email']) !== 0;
        if ($full['role'] === 'admin') {
            $name = preg_replace('/^Dr\.?\s+/i', '', $name);
            $full['name'] = preg_replace('/^Dr\.?\s+/i', '', $full['name']);
        }
        if ($name === '' || !valid_email($email)) {
            fail('Enter your name and a valid university email.');
        }
        if ((int) $full['must_change_password'] && ($emailChanged || $name !== $full['name'] || $np === '')) {
            fail('Change your temporary password first, without editing your name or email.');
        }
        // The official student email is the data-ownership key. Administrators manage its changes.
        // A sole administrator must not accidentally put their own account into pending approval.
        if ($emailChanged && in_array($full['role'], ['student', 'admin'], true)) {
            fail('Ask an administrator to change your official account email.');
        }
        if ($emailChanged && ($this->model->emailExists($email, $id) || (new StudentModel())->emailClash($email))) {
            fail('That email is already registered or linked to a student record.', 409);
        }
        if (($emailChanged || $np !== '' || $full['must_change_password']) && !password_verify($cur, $full['password_hash'])) {
            fail('Enter your current password.');
        }
        if ($np !== '') {
            if ($p = password_problem($np)) {
                fail($p);
            }
            if ($np !== $cp || password_verify($np, $full['password_hash'])) {
                fail('Passwords must match and be different from your current password.');
            }
        }
        $this->model->updateProfile($id, $name, $email, $emailChanged);
        if ($np !== '') {
            $this->model->updatePassword($id, password_hash($np, PASSWORD_DEFAULT));
            $this->model->clearLoginAttempts($full['email']);
        }
        if ($emailChanged || $np !== '') {
            $this->model->invalidateTokens($id);
        }
        if ($full['role'] === 'student') {
            $this->model->updateStudentProfile($full['email'], $full['email'], $name);
        }
        $db->commit();
        (new AuditModel())->record('User', 'Profile updated for ' . $email, $id, $email);
        if ($emailChanged) {
            end_authenticated_session();
            $sent = $this->mail->request($id, $email, 'verify', true);
            ok(['user' => null, 'emailChanged' => true, 'email_sent' => $sent, 'csrf' => $_SESSION['csrf']]);
        }
        $updated = $this->model->findFullById($id);
        if ($np !== '') {
            start_authenticated_session($updated);
        } else {
            me_reset();
        }
        ok(['user' => user_public($updated), 'passwordChanged' => $np !== '', 'csrf' => $_SESSION['csrf']]);
    }
}
