'use strict';

const ROLES = {
  admin: {
    home: 'dashboard.html',
    nav: [
      ['dashboard.html', 'Dashboard'], ['users.html', 'Manage users'],
      ['data.html', 'Data import'], ['predictions.html', 'Predictions'],
      ['at-risk.html', 'At-risk students'], ['reports.html', 'Reports'],
      ['forum.html', 'Forum'], ['resources.html', 'Resources'],
      ['settings.html', 'Settings'], ['feedback.html', 'Feedback'],
      ['notifications.html', 'Notifications'], ['profile.html', 'Profile']
    ]
  },
  instructor: {
    home: 'instructor.html',
    nav: [
      ['instructor.html', 'My courses'], ['predictions.html', 'Predictions'],
      ['at-risk.html', 'At-risk students'], ['reports.html', 'Reports'],
      ['forum.html', 'Forum'], ['feedback.html', 'Feedback'],
      ['notifications.html', 'Notifications'], ['settings.html', 'Settings'], ['profile.html', 'Profile']
    ]
  },
  student: {
    home: 'my-performance.html',
    nav: [['my-performance.html', 'My performance'], ['feedback.html', 'Feedback'], ['settings.html', 'Settings'], ['profile.html', 'Profile']]
  }
};

const PAGE_ROLES = {
  'dashboard.html': ['admin'], 'users.html': ['admin'], 'user-form.html': ['admin'],
  'data.html': ['admin'], 'settings.html': ['admin', 'instructor', 'student'], 'resources.html': ['admin'],
  'instructor.html': ['instructor'], 'predictions.html': ['admin', 'instructor'],
  'at-risk.html': ['admin', 'instructor'], 'student.html': ['admin', 'instructor'],
  'reports.html': ['admin', 'instructor'], 'forum.html': ['admin', 'instructor'],
  'topic.html': ['admin', 'instructor'], 'feedback.html': ['admin', 'instructor', 'student'],
  'profile.html': ['admin', 'instructor', 'student'], 'my-performance.html': ['student'],
  'notifications.html': ['admin', 'instructor']
};

function sessionEmail() { return ME ? ME.email : ''; }
function currentUser() { return ME; }
function role() { return ME ? ME.role : null; }
function displayName() { return ME ? ME.name : ''; }
function currentStudent() { return role() === 'student' ? S.student : null; }
function pageName() { return location.pathname.split('/').pop() || 'index.html'; }

function guard() {
  const page = pageName();
  const allowed = PAGE_ROLES[page];
  if (ME && ME.mustChange && page !== 'profile.html') {
    location.replace('profile.html');
    return false;
  }
  if (!allowed) return true;
  if (!role()) {
    location.replace('login.html');
    return false;
  }
  if (!allowed.includes(role())) {
    location.replace(ROLES[role()].home);
    return false;
  }
  return true;
}

function isMiuEmail(email) {
  return /^[^\s@]+@miuegypt\.edu\.eg$/i.test(String(email || '').trim());
}

function passwordProblem(password) {
  const pw = String(password || '');
  if (new TextEncoder().encode(pw).length > 72 || pw.includes('\0')) return 'Use at most 72 bytes in a password.';
  if (pw.length < 8) return 'Password must be at least 8 characters.';
  if (!/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return 'Password must contain at least one letter and one number.';
  return '';
}

async function signOut() {
  if (ME) await api('auth.logout');
  setCurrentUser(null);
  location.href = 'login.html';
}
