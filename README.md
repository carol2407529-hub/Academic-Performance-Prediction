# Academic Performance Prediction System

## Authentication and User Management module

Sign-in, registration, email verification, password reset, profiles and
admin user management.

This module is one part of the full project. It relies on shared files owned by
other modules (`api/`, `config.php`, `core/Database.php`, the remaining models,
`js/pages.js`, the shared CSS, `database.sql` and the integration test helpers),
so it does not run on its own.

### Files

| Area | Files |
|---|---|
| Controllers | `controllers/AuthController.php`, `controllers/UserController.php` |
| Model | `models/UserModel.php` |
| Core | `core/AuthPolicy.php`, `core/AuthMailService.php` |
| Pages | `html/login.html`, `register.html`, `forgot.html`, `reset.html`, `verify.html`, `profile.html`, `users.html`, `user-form.html` |
| Front end | `js/auth.js`, `css/auth.css` |
| Tests | `tests/Unit/AuthenticationTest.php`, `tests/Unit/RolePermissionTest.php`, `tests/Integration/AuthenticationIntegrationTest.php` |

### Authentication versus authorization

- **Authentication** asks *who are you?* Login checks the email and password.
- **Authorization** asks *what may you do?* It is checked on every API request.

| Step | Question | Where |
|---|---|---|
| 1. Session cookie | Who is this? | The `MIUSESS` cookie holds only a session ID. The server loads the user, role and status from the database on each request. |
| 2. Role policy | May this role perform this action? | `AuthPolicy::denial()`. Unlisted actions are refused with 404. |
| 3. Controller | May this user touch this record? | For example, an instructor can open only students in their own courses, and a profile update always uses the session's user ID. |

Responses: **401** means not signed in, **403** means signed in but not allowed.
Page redirects in `js/auth.js` are only for convenience; the server enforces access.

### Passwords, tokens and sessions

- **Password hashes are one-way.** `password_hash()` stores a salted hash and
  `password_verify()` checks a login against it. The original is never stored.
- **Reset tokens are single-use and expire.** Tokens are 32 random bytes, and only
  their SHA-256 hash is stored. Reset links last 30 minutes and verification links
  24 hours. Using a token marks it used; a new link cancels the previous one.
- **Sessions** get a new ID at sign-in and sign-out. Changing a password, email or
  role makes existing sessions invalid. The cookie is HttpOnly and SameSite=Lax.
- **New accounts** start as pending. Students activate by verifying their email;
  instructors and admins also need administrator approval.

### Demonstration

1. **Login:** open `html/login.html`, enter an active account and choose its role.
   Then try a wrong password: "Incorrect email or password."
2. **Password eye:** type a password on the login page and click the eye. The text
   appears and the icon gains a slash; click again to hide it.
3. **Forbidden access:** sign in as a student, then
   - open `html/users.html`: the browser returns you to the student home page;
   - open `api/index.php?action=demo.connection`: the server itself answers 403,
     "You do not have permission to do that."
4. **Not signed in:** sign out and open the same API address: 401.

### Test evidence

Run from the full project with PHP 8.2+:

```bash
bash tests/run_tests.sh         # unit tests, no database
bash tests/run_tests.sh --all   # adds integration tests on a temporary database
```

| Check | Result |
|---|---|
| Full PHPUnit 11.5.58 run, PHP 8.5.13, 18 December 2026 (before the `demo.connection` test update below) | 78 of 78 passed, including the 5 authentication integration tests |
| Module review, 19 December 2026: `AuthenticationTest` and `RolePermissionTest` | All 18 cases passed |
| PHP syntax check of the 5 PHP source files, and `js/auth.js` | No errors |

The 19 December check ran the test methods through a small stand-in runner on
PHP 8.0.30, because PHPUnit 11 needs PHP 8.2+. The integration tests were not
re-run that day.

**Found and fixed during review:** `RolePermissionTest` expected 51 API actions, but
the API now has 52 after the admin-only `demo.connection` was added. The test failed
until it was updated to cover that action. The access policy was already correct.

### Known limitations

- Login lockout (5 failures in 15 minutes) is implemented but **disabled** in the
  demo configuration. Enable it before real use.
- Verification and reset emails need SMTP settings. Without them, new accounts
  cannot verify themselves. Real email delivery is not covered by the tests.
- The password eye is only on the login page, not on register, reset or profile.
- Registration reports when an email is already registered, so it can reveal that an
  account exists. Login and forgot-password use neutral messages.
- There is no multi-factor authentication or university single sign-on.
- HTTPS must be provided by the server; the cookie's Secure flag is set only on HTTPS.
- `tests/authentication_smoke.php`, a shared file outside this module, still expects
  51 actions and fails until it is updated.
- The browser interface has no automated tests.
