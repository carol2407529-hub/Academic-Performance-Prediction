'use strict';

const API_URL = '../api/index.php';
let API_CSRF = '';
let ME = null;
let APP_STATE = null;
const S = {
  hi: 60, med: 72, days: 7, alerts: true, term: 'Fall 2026', model: 'APPS-v1.2',
  courses: [], courseRecords: [], groups: [], students: [], users: [], docs: [],
  passages: [], topics: [], reports: [], feedback: [], imports: [], audit: [],
  jobs: [], log: [], sent: {}, assessments: {}, accuracyDemo: { label: '', rows: [] }, accuracyRecords: [],
  notifications: [], notificationCount: 0, predictionChoices: [], student: null
};

async function api(action, payload = {}, options = {}) {
  const method = options.method || (options.formData ? 'POST' : 'POST');
  const url = new URL(API_URL, window.location.href);
  url.searchParams.set('action', action);
  if (method === 'GET') {
    Object.entries(payload).forEach(([key, value]) => {
      if (value !== undefined && value !== null) url.searchParams.set(key, String(value));
    });
  }
  const headers = { Accept: 'application/json' };
  const request = { method, credentials: 'same-origin', headers };
  if (method !== 'GET') {
    headers['X-CSRF-Token'] = API_CSRF;
    if (options.formData) {
      request.body = payload;
    } else {
      headers['Content-Type'] = 'application/json';
      request.body = JSON.stringify(payload);
    }
  }
  const response = await fetch(url.toString(), request);
  let result;
  try {
    result = await response.json();
  } catch (error) {
    throw new Error('The server returned an invalid response. Check that Apache and MySQL are running.');
  }
  if (result.csrf) API_CSRF = result.csrf;
  if (!response.ok || !result.ok) {
    if (result.code === 'must_change' && !location.pathname.endsWith('/profile.html')) {
      location.replace('profile.html');
    }
    const error = new Error(result.error || `Request failed (${response.status}).`);
    error.status = response.status;
    error.code = result.code || '';
    throw error;
  }
  return result;
}

function applyAppState(state) {
  APP_STATE = state;
  Object.assign(S, state);
  Object.assign(S, state.settings || {});
  S.term = (state.settings && state.settings.term) || 'Fall 2026';
  S.student = (state.students || []).find(s => ME && String(s.email || '').toLowerCase() === ME.email.toLowerCase()) || null;
  return S;
}

async function initializeApp() {
  const auth = await api('auth.me', {}, { method: 'GET' });
  API_CSRF = auth.csrf || '';
  ME = auth.user || null;
  if (!ME || ME.mustChange) return auth;
  const result = await api('app.state', {}, { method: 'GET' });
  applyAppState(result.state);
  return auth;
}

function setCurrentUser(user) {
  ME = user || null;
}

function flash(message) {
  try { sessionStorage.setItem('flash', message); } catch (error) { /* storage may be disabled */ }
}
