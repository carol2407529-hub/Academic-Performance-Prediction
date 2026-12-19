'use strict';

function initPage() {
  const pages = {
    'login.html': initLogin, 'register.html': initRegister, 'forgot.html': initForgot,
    'reset.html': initReset, 'verify.html': initVerify, 'dashboard.html': initDashboard,
    'users.html': initUsers, 'user-form.html': initUserForm, 'data.html': initData,
    'settings.html': initSettings, 'resources.html': initResources,
    'instructor.html': initInstructor, 'predictions.html': initPredictions,
    'at-risk.html': initAtRisk, 'student.html': initStudent, 'reports.html': initReports,
    'forum.html': initForum, 'topic.html': initTopic, 'feedback.html': initFeedback,
    'my-performance.html': initMyPerformance, 'profile.html': initProfile,
    'notifications.html': initNotifications
  };
  const init = pages[pageName()];
  if (init) return init();
}

function today() { return new Date().toLocaleDateString(); }
function selectedCourseId(name) {
  const course = S.courseRecords.find(item => item.name === name);
  return course ? course.id : '';
}
function setError(text) {
  const box = $('#er');
  if (box) box.textContent = text;
  else toast(text);
}
function runSafely(callback) {
  Promise.resolve().then(callback).catch(error => toast(error.message));
}

function initLogin() {
  if (role()) { location.replace(ME.mustChange ? 'profile.html' : ROLES[role()].home); return; }
  bind('f', async data => {
    const email = String(data.get('email') || '').trim();
    const password = String(data.get('pw') || '');
    if (!isMiuEmail(email)) return setError('Enter a valid @miuegypt.edu.eg email.');
    if (!password) return setError('Enter your password.');
    $('#er').textContent = '';
    const result = await api('auth.login', { email, password, role: data.get('r') });
    setCurrentUser(result.user);
    API_CSRF = result.csrf || API_CSRF;
    flash(result.user.mustChange ? 'Change your temporary password to continue.' : 'Signed in.');
    location.href = result.user.mustChange ? 'profile.html' : ROLES[result.user.role].home;
  });
}

function initRegister() {
  bind('f', async data => {
    const name = String(data.get('n') || '').trim();
    const email = String(data.get('e') || '').trim();
    const password = String(data.get('p') || '');
    const roleName = String(data.get('r') || '');
    if (!name) return setError('Enter your full name.');
    if (!isMiuEmail(email)) return setError('Use your @miuegypt.edu.eg email.');
    const problem = passwordProblem(password);
    if (problem) return setError(problem);
    const result = await api('auth.register', { name, email, password, role: roleName });
    sessionStorage.setItem('pendingEmail', email);
    flash(result.email_sent
      ? 'Account created. Check your inbox for the verification email.'
      : 'Account created, but email could not be sent. Contact the administrator or request a new link.');
    location.href = 'verify.html';
  });
}

function initForgot() {
  bind('f', async data => {
    const email = String(data.get('e') || '').trim();
    if (!isMiuEmail(email)) return toast('Enter a valid @miuegypt.edu.eg email.');
    await api('auth.forgot', { email });
    $('#b').innerHTML = '<p>If your verified account is eligible, a reset email will arrive. Check your inbox and spam folder. The link expires in 30 minutes. If it does not arrive, wait a minute and try again or contact the administrator.</p><a href="login.html">Back to sign in</a>';
  });
}

function mailToken() {
  const token = new URLSearchParams(location.hash.slice(1)).get('token') || '';
  // Keep secret tokens out of browser history, requests to page servers and sessionStorage.
  if (location.hash) history.replaceState(null, '', location.pathname + location.search);
  return /^[a-f0-9]{64}$/.test(token) ? token : '';
}

async function initReset() {
  const token = mailToken();
  const check = token ? await api('auth.reset-check', { token }) : { valid: false };
  if (!check.valid) {
    $('#f').innerHTML = '<p class="err">This reset link is invalid or has expired. Request a new one.</p><a class="btn" href="forgot.html">Request a new link</a>';
    return;
  }
  bind('f', async data => {
    const password = String(data.get('a') || '');
    const confirmPassword = String(data.get('b') || '');
    const problem = passwordProblem(password);
    if (problem) return setError(problem);
    if (password !== confirmPassword) return setError('Passwords do not match.');
    await api('auth.reset', { token, password, confirm: confirmPassword });
    flash('Password changed. Sign in with your new password.');
    location.href = 'login.html';
  });
}

function initVerify() {
  const token = mailToken();
  const verify = $('#v');
  verify.hidden = !token;
  $('#verifyHelp').textContent = token
    ? 'Confirm your email using the button below. Verification links expire in 24 hours.'
    : 'Check your university inbox and open the verification link. If you need a new email, request one below.';
  verify.onclick = event => {
    event.preventDefault();
    runSafely(async () => {
      const result = await api('auth.verify', { token });
      sessionStorage.removeItem('pendingEmail');
      flash(result.status === 'pending_admin'
        ? 'Email verified. An administrator must approve your account.'
        : 'Email verified. You can sign in.');
      location.href = 'login.html';
    });
  };
  $('#e').value = sessionStorage.getItem('pendingEmail') || '';
  bind('resendForm', async data => {
    const email = String(data.get('e') || '').trim();
    if (!isMiuEmail(email)) return setError('Enter a valid university email.');
    await api('auth.resend', { email });
    toast('If that account needs verification, a new email will arrive. Check your inbox and spam folder.');
  });
}

function initDashboard() {
  const courseSelect = $('#df-c');
  courseSelect.innerHTML = ['All courses', ...S.courses].map(item => `<option>${esc(item)}</option>`).join('');
  $('#df-t').value = S.term;
  const draw = () => {
    const students = S.students.filter(s => courseSelect.value === 'All courses' || s.course === courseSelect.value);
    const high = students.filter(s => s.pred < S.hi);
    const count = level => students.filter(s => risk(s.pred)[0] === level).length;
    $('#stats').innerHTML = stat(new Set(students.map(s => s.student_id)).size, 'Students tracked') +
      stat(avg(students) + '%', 'Average predicted grade') +
      stat(new Set(high.map(s => s.student_id)).size, 'High-risk students', 'high') + stat(esc(S.term), 'Current term');
    const engagement = students.length
      ? [0, 1, 2, 3, 4, 5].map(i => Math.round(students.reduce((sum, s) => sum + (s.weeklyEng[i] || s.eng), 0) / students.length))
      : [58, 57, 55, 54, 56, 57];
    const grades = engagement.map((_, i) => clamp(avg(students) - 6 + i));
    $('#gradeChart').innerHTML = '<h3>Average predicted grade by week</h3>' + lineChart(grades, 'Average grade over six weeks');
    $('#engChart').innerHTML = '<h3>Engagement over time</h3>' + lineChart(engagement, 'Average engagement over six weeks');
    $('#riskBars').innerHTML = [['High', 'high'], ['Medium', 'med'], ['Low', 'low']]
      .map(([label, color]) => `<p style="margin:.6rem 0 .2rem">${label} (${count(label)})</p>${bar(students.length ? count(label) / students.length * 100 : 0, color)}`).join('');
    $('#need').innerHTML = high.length
      ? tbl(['Student', 'Course', 'Predicted', 'Risk'], high.map(s => [
        `<a href="student.html?id=${s.id}">${esc(s.name)}</a>`, esc(s.course), `${s.pred}%`, tag(s.pred)
      ]))
      : '<p class="mute">No high-risk students in this filter.</p>';
  };
  courseSelect.onchange = draw;
  draw();
  $('#job').onclick = () => runSafely(async () => {
    const result = await api('jobs.run');
    toast(`Updated predictions for ${result.students} enrollments; checked ${result.high_risk} high-risk enrollments.`);
    setTimeout(() => location.reload(), 700);
  });
}

function initUsers() {
  const draw = () => {
    const query = $('#q').value.toLowerCase();
    const filter = $('#rf').value.toLowerCase();
    const users = S.users.filter(user => (filter === 'all' || user.role === filter)
      && (user.name + user.email).toLowerCase().includes(query));
    $('#t').innerHTML = tbl(['Name', 'Email', 'Role', 'Status', 'Courses', ''], users.map(user => [
      esc(user.name), esc(user.email), esc(user.role), esc(user.status) + (user.email_verified ? '' : ' (email unverified)'),
      esc((user.courses || []).join(', ') || '—'),
      `<a class="btn ghost sm" href="user-form.html?id=${user.id}">Edit</a>
       <button class="btn ghost sm" data-status="${user.id}" ${user.status !== 'active' && !user.email_verified ? 'disabled title="Email verification required"' : ''}>${user.status === 'active' ? 'Suspend' : 'Activate'}</button>
       <button class="btn danger sm" data-delete="${user.id}">Delete</button>`
    ]));
    $$('[data-status]').forEach(button => button.onclick = () => runSafely(async () => {
      const user = S.users.find(item => item.id === Number(button.dataset.status));
      const status = user.status === 'active' ? 'suspended' : 'active';
      await api('users.status', { id: user.id, status });
      location.reload();
    }));
    $$('[data-delete]').forEach(button => button.onclick = () => runSafely(async () => {
      if (!confirm('Delete this user?')) return;
      await api('users.delete', { id: Number(button.dataset.delete) });
      location.reload();
    }));
  };
  $('#q').oninput = draw;
  $('#rf').onchange = draw;
  draw();
}

function initUserForm() {
  const id = param('id');
  const existing = id && id !== 'new' ? S.users.find(user => user.id === Number(id)) : null;
  if (id && id !== 'new' && !existing) { location.href = 'users.html'; return; }
  const user = existing || { name: '', email: '', role: 'student', status: 'active', courseIds: [] };
  $('#title').textContent = existing ? 'Edit user' : 'Add user';
  $('#n').value = user.name;
  $('#e').value = user.email;
  $('#r').value = user.role;
  $('#s').value = user.status;
  let courses = $('#courseAssignments');
  if (!courses) {
    courses = document.createElement('fieldset');
    courses.id = 'courseAssignments';
    courses.innerHTML = '<legend>Instructor courses</legend>';
    $('#s').insertAdjacentElement('afterend', courses);
  }
  courses.innerHTML = '<legend>Instructor courses</legend>' + S.courseRecords.map(course =>
    `<label><input type="checkbox" name="course_ids[]" value="${course.id}" ${(user.courseIds || []).includes(course.id) ? 'checked' : ''}> ${esc(course.name)}</label>`
  ).join('<br>');
  const toggleCourses = () => { courses.hidden = $('#r').value !== 'instructor'; };
  $('#r').onchange = toggleCourses;
  toggleCourses();
  bind('f', async data => {
    const courseIds = [...document.querySelectorAll('[name="course_ids[]"]:checked')].map(input => Number(input.value));
    const result = await api('users.save', {
      id: existing ? existing.id : null, name: String(data.get('n') || '').trim(),
      email: String(data.get('e') || '').trim(), role: data.get('r'), status: data.get('s'), course_ids: courseIds
    });
    if (result.temporary_password) {
      alert(`Temporary password: ${result.temporary_password}\nShare it securely with the account holder. They must verify their email and change the password.`);
    }
    flash(result.email_verification_required
      ? (result.email_sent ? 'User saved. Verification email sent.' : 'User saved. Email delivery failed; ask the account holder to request verification when mail is configured.')
      : 'User saved.');
    location.href = 'users.html';
  });
}

function importHeaders(type) {
  if (type === 'Grades') return ['student_number', 'name', 'email', 'course', 'gpa'];
  if (type === 'Attendance') return ['student_number', 'name', 'email', 'course', 'attendance'];
  if (type === 'Activities') return ['student_number', 'name', 'email', 'course', 'engagement', 'week'];
  if (type === 'Demographics') return ['student_number', 'name', 'email', 'course', 'year', 'program', 'gender', 'age'];
  return ['student_number', 'course', 'final'];
}

function initData() {
  const courseSelect = $('#sc');
  courseSelect.innerHTML = S.courseRecords.map(course => `<option value="${course.id}">${esc(course.name)}</option>`).join('');
  $('#sx').innerHTML = '<option value="" disabled selected>Select gender</option>' + GENDERS.map(value => `<option>${esc(value)}</option>`).join('');
  const draw = () => {
    $('#demo').innerHTML = tbl(
      ['Student number', 'Student', 'Email', 'Course', 'Year', 'Program', 'Gender', 'Age', 'GPA', 'Attendance', 'Engagement', 'Predicted', ''],
      S.students.map(student => [
        student.student_number, esc(student.name), esc(student.email || '—'), esc(student.course),
        student.year, esc(student.program), esc(student.gender || '—'), student.age || '—',
        student.gpa, `${student.att}%`, `${student.eng}%`, `${student.pred}%`,
        `<button class="btn ghost sm" data-edit-student="${student.id}">Edit</button>
         <button class="btn ghost sm" data-add-course="${student.id}">Add course</button>
         <button class="btn danger sm" data-delete-student="${student.id}">Delete</button>`
      ])
    );
    $('#hist').innerHTML = tbl(['Date', 'Type', 'Rows stored', 'Rejected'], S.imports);
    $('#audit').innerHTML = tbl(['Date', 'Type', 'Detail'], S.audit.slice(0, 8));
    const fill = (student, addCourse) => {
      $('#sid').value = addCourse ? '' : student.id;
      $('#snum').value = student.student_number;
      $('#sn').value = student.name;
      $('#sy').value = student.year;
      $('#sp').value = student.program;
      $('#sem').value = student.email || '';
      $('#sx').value = GENDERS.includes(student.gender) ? student.gender : '';
      $('#sage').value = student.age || '';
      $('#sg').value = addCourse ? '' : student.gpa;
      $('#sa').value = addCourse ? '' : student.att;
      $('#se').value = addCourse ? '' : student.eng;
      const enrolled = new Set(S.students.filter(item => item.student_id === student.student_id).map(item => item.course_id));
      const available = S.courseRecords.filter(course => !enrolled.has(course.id));
      if (addCourse && !available.length) {
        toast('This student is already enrolled in every available course.');
        $('#sf').reset();
        $('#sid').value = '';
        courseSelect.disabled = false;
        courseSelect.innerHTML = S.courseRecords.map(course => `<option value="${course.id}">${esc(course.name)}</option>`).join('');
        return;
      }
      courseSelect.innerHTML = (addCourse ? available : S.courseRecords).map(course =>
        `<option value="${course.id}">${esc(course.name)}</option>`).join('');
      courseSelect.value = addCourse ? available[0].id : student.course_id;
      courseSelect.disabled = !addCourse;
      window.scrollTo({ top: $('#sf').offsetTop - 80, behavior: 'smooth' });
    };
    $$('[data-edit-student]').forEach(button => button.onclick = () => {
      fill(S.students.find(item => item.id === Number(button.dataset.editStudent)), false);
    });
    $$('[data-add-course]').forEach(button => button.onclick = () => {
      fill(S.students.find(item => item.id === Number(button.dataset.addCourse)), true);
    });
    $$('[data-delete-student]').forEach(button => button.onclick = () => runSafely(async () => {
      if (!confirm('Remove this course enrollment and its grades, predictions and feedback? Other courses and the student profile are kept.')) return;
      await api('students.delete', { id: Number(button.dataset.deleteStudent) });
      location.reload();
    }));
  };
  draw();
  $('#newEnrollment').onclick = () => {
    $('#sf').reset();
    $('#sid').value = '';
    courseSelect.disabled = false;
    courseSelect.innerHTML = S.courseRecords.map(course => `<option value="${course.id}">${esc(course.name)}</option>`).join('');
  };
  bind('sf', async data => {
    const result = await api('students.save', {
      id: data.get('sid') || null, student_number: data.get('student_number'),
      name: data.get('sn'), course_id: courseSelect.value, year: data.get('sy'),
      program: data.get('sp'), email: data.get('sem'), gender: data.get('sx'),
      age: data.get('sage'),
      gpa: data.get('sg'), attendance: data.get('sa'), engagement: data.get('se')
    });
    if (result.temporary_password) {
      $('#rep').innerHTML = `<div class="card"><h3>New student sign-in credentials</h3>
        <p>Share this temporary password securely. The student must change it after signing in.</p>
        ${tbl(['Name', 'Email', 'Role', 'Temporary password'], [[
          esc(result.name), esc(result.email), 'student',
          `<b>${esc(result.temporary_password)}</b>`
        ]])}
        <p class="mute">Status: pending email verification. ${result.email_sent ? 'Verification email sent.' : 'Email not sent; request verification from the sign-in page.'} After verifying, sign in with the temporary password.</p></div>`;
      flash('Student account created.');
      setTimeout(() => initializeApp().then(draw).catch(error => toast(error.message)), 300);
    } else {
      flash('Course enrollment saved.');
      location.reload();
    }
  });
  $('#tpl').onclick = () => {
    const headers = importHeaders($('#t').value);
    dl(`${$('#t').value.toLowerCase().replace(/\s+/g, '-')}-template.csv`, headers.join(',') + '\r\n');
  };
  bind('f', async () => {
    const file = $('#file').files[0];
    if (!file) return toast('Choose a CSV file.');
    const type = $('#t').value;
    const formData = new FormData();
    formData.append('file', file);
    formData.append('type', type);
    const result = await api('imports.preview', formData, { formData: true });
    $('#rep').innerHTML = `<div class="card"><h3>Validation report for ${esc(result.filename)}</h3>
      <p>${result.valid} rows passed. ${result.rejected.length} rows rejected.</p>
      ${result.preview.length ? tbl(Object.keys(result.preview[0]).filter(key => key !== '_row').map(esc),
        result.preview.map(row => Object.keys(row).filter(key => key !== '_row').map(key => esc(row[key])))) : ''}
      ${result.rejected.length ? tbl(['Row', 'Problems'], result.rejected.map(row => [row.row, esc(row.problems.join('; '))])) : ''}
      ${result.valid ? '<button class="btn" id="confirmImport" type="button">Import valid rows</button>' : ''}
      <button class="btn ghost" id="cancelImport" type="button">Cancel</button></div>`;
    const confirmButton = $('#confirmImport');
    if (confirmButton) confirmButton.onclick = () => runSafely(async () => {
      const upload = new FormData();
      upload.append('file', file);
      upload.append('type', type);
      const applied = await api('imports.apply', upload, { formData: true });
      toast(`${applied.stored} rows imported; ${applied.rejected.length} rejected.`);
      if (applied.created_accounts && applied.created_accounts.length) {
        $('#rep').innerHTML = `<div class="card"><h3>New student sign-in credentials</h3>
          <p>Share these temporary passwords securely. The student must change the password after signing in.</p>
          ${tbl(['Name', 'Email', 'Role', 'Temporary password'],
            applied.created_accounts.map(account => [
              esc(account.name),
              esc(account.email),
              'student',
              `<b>${esc(account.temporary_password)}</b>`
            ]))}
          <p class="mute">Status: pending verification. Each student must request an email verification link from the sign-in page, then sign in with the temporary password.</p></div>`;
      } else {
        $('#rep').innerHTML = `<div class="card"><h3>Import complete</h3>
          <p>${applied.stored} rows imported; ${applied.rejected.length} rejected.</p>
          <p class="mute">No new student login accounts were created.</p></div>`;
      }
    });
    $('#cancelImport').onclick = () => { $('#rep').innerHTML = ''; };
  });
}

function initSettings() {
  if (role() !== 'admin') {
    $('#f').remove();
    $('#groupsAdmin').remove();
    $('main h1').textContent = 'Settings';
    $('#coursesAdmin').innerHTML = `<h2>Manage courses</h2>${tbl(['Course', 'Instructor'], S.courseRecords.map(course => [esc(course.name), esc((course.instructors || []).join(', ') || 'Unassigned')]))}`;
    return;
  }
  $('#hi').value = S.hi;
  $('#med').value = S.med;
  $('#d').value = S.days;
  $('#t').value = S.term;
  $('#a').checked = S.alerts;
  bind('f', async data => {
    const hi = Number(data.get('hi'));
    const med = Number(data.get('med'));
    if (hi >= med) return setError('The high threshold must be lower than the medium threshold.');
    await api('settings.save', {
      hi, med, days: data.get('d'), term: data.get('t'), alerts: data.has('a')
    });
    toast('Settings saved.');
  });

  const groups = $('#groupsAdmin');
  if (groups) {
    const drawGroups = () => {
      groups.innerHTML = `<h2>Manage student groups</h2>
        <form id="groupForm" class="frm">
          <input name="name" placeholder="Group name" required>
          <input name="year" type="number" min="1" max="7" placeholder="Year (optional)">
          <input name="program" placeholder="Program (optional)">
          <button type="submit" class="btn">Save group</button>
          <button type="button" class="btn ghost hidden" id="cancelGroupEdit">Cancel edit</button>
        </form>
        ${tbl(['Group', 'Year', 'Program', ''], S.groups.map(group => [
          esc(group.name), group.year || 'Any', esc(group.program || 'Any'),
          `<button class="btn ghost sm" data-edit-group="${group.id}">Edit</button> <button class="btn danger sm" data-delete-group="${group.id}">Delete</button>`
        ]))}`;
      let groupId = null;
      const form = $('#groupForm');
      const cancel = $('#cancelGroupEdit');
      cancel.onclick = () => { groupId = null; form.reset(); form.querySelector('button[type=submit]').textContent = 'Save group'; cancel.classList.add('hidden'); };
      $$('[data-edit-group]').forEach(button => button.onclick = () => {
        const group = S.groups.find(item => Number(item.id) === Number(button.dataset.editGroup));
        groupId = group.id;
        form.elements.namedItem('name').value = group.name;
        form.querySelector('button[type=submit]').textContent = 'Save changes';
        form.elements.year.value = group.year ?? '';
        form.elements.program.value = group.program ?? '';
        cancel.classList.remove('hidden');
        form.elements.namedItem('name').focus();
      });
      bind('groupForm', async data => {
        await api('groups.save', { id: groupId, name: data.get('name'), year: data.get('year') || null, program: data.get('program') });
        location.reload();
      });
      $$('[data-delete-group]').forEach(button => button.onclick = () => runSafely(async () => {
        await api('groups.delete', { id: Number(button.dataset.deleteGroup) });
        location.reload();
      }));
    };
    drawGroups();
  }
  const courses = $('#coursesAdmin');
  if (courses) {
    const drawCourses = () => {
      courses.innerHTML = `<h2>Manage courses</h2>
        <form id="courseForm" class="frm"><input name="name" placeholder="Course name" required><button class="btn" id="courseSave">Add course</button><button type="button" class="btn ghost hidden" id="cancelCourseEdit">Cancel edit</button></form>
        ${tbl(['Course', 'Instructor', ''], S.courseRecords.map(course => [
          esc(course.name), esc((course.instructors || []).join(', ') || 'Unassigned'), `<button class="btn ghost sm" data-edit-course="${course.id}">Edit</button> <button class="btn danger sm" data-delete-course="${course.id}">Delete</button>`
        ]))}`;
      let courseId = null;
      const form = $('#courseForm');
      const cancel = $('#cancelCourseEdit');
      cancel.onclick = () => { courseId = null; form.reset(); $('#courseSave').textContent = 'Add course'; cancel.classList.add('hidden'); };
      $$('[data-edit-course]').forEach(button => button.onclick = () => {
        const course = S.courseRecords.find(item => Number(item.id) === Number(button.dataset.editCourse));
        courseId = course.id;
        form.elements.namedItem('name').value = course.name;
        $('#courseSave').textContent = 'Save course';
        cancel.classList.remove('hidden');
        form.elements.namedItem('name').focus();
      });
      bind('courseForm', async data => {
        await api('courses.save', { id: courseId, name: data.get('name') });
        location.reload();
      });
      $$('[data-delete-course]').forEach(button => button.onclick = () => runSafely(async () => {
        await api('courses.delete', { id: Number(button.dataset.deleteCourse) });
        location.reload();
      }));
    };
    drawCourses();
  }
}

function initResources() {
  const list = $('#l');
  list.innerHTML = tbl(['Document', ''], S.documentRecords.map(doc => [
    esc(doc.filename), `<button class="btn danger sm" data-delete-doc="${doc.id}">Delete</button>`
  ]));
  $$('[data-delete-doc]').forEach(button => button.onclick = () => runSafely(async () => {
    if (!confirm('Delete this uploaded document?')) return;
    await api('resources.delete', { id: Number(button.dataset.deleteDoc) });
    location.reload();
  }));
  bind('f', async () => {
    const file = $('#file').files[0];
    if (!file) return toast('Choose a PDF, DOCX or TXT file.');
    const formData = new FormData();
    formData.append('file', file);
    await api('resources.save', formData, { formData: true });
    location.reload();
  });
  const passageList = $('#passageList');
  if (passageList) {
    passageList.innerHTML = tbl(['Source', 'Passage', ''], S.passages.map(passage => [
      esc(passage.doc), esc(passage.text), `<button class="btn danger sm" data-delete-passage="${passage.id}">Delete</button>`
    ]));
    $$('[data-delete-passage]').forEach(button => button.onclick = () => runSafely(async () => {
      await api('passages.delete', { id: Number(button.dataset.deletePassage) });
      location.reload();
    }));
    bind('passageForm', async data => {
      await api('passages.save', { title: data.get('title'), text: data.get('text') });
      location.reload();
    });
  }
  $('#ri').onclick = () => toast('Advisor passages are managed manually; no indexing job is configured.');
}

function initInstructor() {
  const high = new Set(S.students.filter(student => student.pred < S.hi).map(student => student.student_id)).size;
  $('#stats').innerHTML = stat(S.courses.length, 'Courses') + stat(new Set(S.students.map(student => student.student_id)).size, 'Students') +
    stat(avg(S.students) + '%', 'Average predicted grade') + stat(high, 'High-risk students', 'high');
  $('#alert').innerHTML = `<b>${high} student(s) currently meet the high-risk threshold.</b> <a href="notifications.html">Review alerts</a>`;
  $('#list').innerHTML = tbl(['Student', 'Course', 'Attendance', 'Predicted', 'Risk'], S.students.map(student => [
    `<a href="student.html?id=${student.id}">${esc(student.name)}</a>`, esc(student.course),
    `${student.att}%`, `${student.pred}%`, tag(student.pred)
  ]));
}

function initPredictions() {
  if (S.algorithm === 'metrics_only') {
    $('#prediction-description').textContent = 'Predictions use a demo formula based on GPA, attendance and engagement only. They are saved to prediction history and can be exported as CSV.';
  }
  $('#c').innerHTML = `<option value="">All courses</option>` +
    S.courseRecords.map(course => `<option value="${course.id}">${esc(course.name)}</option>`).join('');
  $('#g').innerHTML = S.groups.map(group => `<option value="${group.id}">${esc(group.name)}</option>`).join('');
  $('#st').innerHTML = S.students.map(student =>
    `<option value="${student.id}">${esc(student.name)} · ${esc(student.course)}</option>`).join('');
  const updateMode = () => {
    const individual = $('input[name="mode"]:checked').value === 'individual';
    $('#groupFields').classList.toggle('hidden', individual);
    $('#indFields').classList.toggle('hidden', !individual);
  };
  $$('input[name="mode"]').forEach(input => input.onchange = updateMode);
  updateMode();
  bind('f', async data => {
    const result = await api('predictions.run', {
      enrollment_id: data.get('mode') === 'individual' ? data.get('st') : null,
      course_id: data.get('mode') === 'group' ? data.get('c') : null,
      group_id: data.get('mode') === 'group' ? data.get('g') : null,
      target: data.get('mode') === 'individual' ? data.get('ia') : data.get('a')
    });
    const rows = result.results;
    $('#out').innerHTML = `<p class="sim">${formulaNote(result.algorithm)} Model label: ${esc(result.model)}. ${result.algorithm === "metrics_only" ? "Prediction" : "Assessment"} results are saved in prediction history.</p>
      <div class="row"><h3>Results</h3><button class="btn ghost sm" id="exportPredictions" type="button">Export CSV</button></div>
      ${tbl(['Student number', 'Student', 'Course', 'Group', 'GPA', 'Attendance', 'Engagement', 'Predicted', 'Confidence', 'Risk'],
        rows.map(student => [
          student.student_number, `<a href="student.html?id=${student.id}">${esc(student.name)}</a>`,
          esc(student.course), esc(demographicLabel(student)), student.gpa, `${student.att}%`, bar(student.eng),
          `<b>${student.pred}%</b>`, `${student.confidence}%${student.incomplete ? ' · incomplete data' : ''}`, tag(student.pred)
        ]))}`;
    $('#exportPredictions').onclick = () => dl('predictions.csv',
      'Student number,Student,Course,GPA,Attendance,Engagement,Target,Predicted,Confidence,Risk\r\n' +
      rows.map(student => [student.student_number, student.name, student.course, student.gpa, student.att,
        student.eng, student.target, student.pred, student.confidence, student.risk].map(csvCell).join(',')).join('\r\n'));
  });
}

function initAtRisk() {
  const courseSelect = $('#rf-c');
  if (courseSelect) courseSelect.innerHTML = `<option>All courses</option>` +
    S.courses.map(course => `<option>${esc(course)}</option>`).join('');
  const draw = () => {
    const list = S.students.filter(s => s.pred < S.med)
      .filter(s => !courseSelect || courseSelect.value === 'All courses' || s.course === courseSelect.value)
      .filter(s => !$('#rf-r') || $('#rf-r').value === 'all' || risk(s.pred)[0].toLowerCase() === $('#rf-r').value)
      .sort((a, b) => a.pred - b.pred);
    $('#note').innerHTML = `<b>${list.length} students</b> match this filter (below ${S.med}% counts as at-risk).`;
    $('#list').innerHTML = list.length ? list.map(student => `
      <div class="card"><div class="row"><div>
        <h3 style="margin:0"><a href="student.html?id=${student.id}">${esc(student.name)}</a> ${tag(student.pred)}</h3>
        <small>${esc(student.course)}. Predicted ${student.pred}%, attendance ${student.att}%, engagement ${student.eng}%</small>
        <p><b>Factors:</b> ${factors(student).map(esc).join('; ')}</p>
      </div><div><button class="btn sm" data-alert="${student.id}">Send in-app alert</button>
        <button class="btn ghost sm" data-intervention="${student.id}">Log intervention</button></div></div></div>`).join('')
      : '<p class="mute">No at-risk students match these filters.</p>';
    $$('[data-alert]').forEach(button => button.onclick = () => runSafely(async () => {
      const result = await api('alerts.send', { enrollment_id: Number(button.dataset.alert) });
      toast(result.notified ? `Alert sent to ${result.notified} course instructor(s).` : 'No course instructor is assigned.');
    }));
    $$('[data-intervention]').forEach(button => button.onclick = () => runSafely(async () => {
      const text = prompt('What action did you take?');
      if (!text) return;
      await api('students.intervention.add', { enrollment_id: Number(button.dataset.intervention), text });
      toast('Intervention logged.');
    }));
  };
  if (courseSelect) courseSelect.onchange = draw;
  if ($('#rf-r')) $('#rf-r').onchange = draw;
  draw();
}

function planHtml(passages, editable) {
  if (!passages.length) return `<p class="note">No similar passage was found. Write a manual plan below.</p>
    <textarea id="editPlan" rows="4">Meet the student and agree next steps.</textarea>
    <p><button class="btn sm" id="acceptPlan" type="button">Accept</button><button class="btn ghost sm" id="rejectPlan" type="button">Reject</button></p>`;
  const content = passages.slice(0, 3);
  return `<p class="mute">Suggested plan (retrieved from manually maintained passages):</p>
    ${editable ? `<textarea id="editPlan" rows="6">${esc(content.map(item => item.text).join('\n'))}</textarea>`
      : `<ol>${content.map(item => `<li>${esc(item.text)}<span class="source">Source: ${esc(item.doc)}</span></li>`).join('')}</ol>`}
    <p><button class="btn sm" id="acceptPlan" type="button">Accept</button>
    ${editable ? '' : '<button class="btn ghost sm" id="editPlanButton" type="button">Edit</button>'}
    <button class="btn ghost sm" id="rejectPlan" type="button">Reject</button></p>`;
}

async function initStudent() {
  const result = await api('students.get', { id: param('id') }, { method: 'GET' });
  const student = result.student;
  const [, color] = risk(student.pred);
  $('#who').innerHTML = `${esc(student.name)} ${tag(student.pred)}`;
  $('#meta').textContent = `${student.student_number} · ${student.course} · ${demographicLabel(student)}`;
  $('#stats').innerHTML = stat(student.gpa, 'GPA') + stat(`${student.att}%`, 'Attendance') +
    stat(`${student.eng}%`, 'Engagement') + stat(`${student.pred}%`, 'Predicted grade', color);
  $('#facts').innerHTML = `<h3>Prediction factors (confidence ${student.confidence}%)</h3>
    <ul>${factors(student).map(item => `<li>${esc(item)}</li>`).join('')}</ul>
    <div class="meter"><i style="left:${student.pred}%"></i></div>
    <small>Model ${esc(S.model)}. ${student.incomplete ? 'Incomplete data.' : ''} Predictions are estimates, not official grades.</small>
    <h3>Weekly engagement</h3>${lineChart(student.weeklyEng, 'Weekly engagement')}
    <h3>Prediction history</h3>
    ${result.history.length ? tbl(['Date', 'Target', 'Model', 'Predicted', 'Confidence', 'Risk'],
      result.history.map(item => [esc(item.date), esc(item.target), esc(item.model_label), `${item.predicted}%`, `${item.confidence}%`, tag(item.predicted)]))
      : '<p class="mute">No prediction history.</p>'}`;
  $('#ints').innerHTML = result.interventions.length
    ? tbl(['Date', 'Action', 'By'], result.interventions.map(item => [esc(item.date), esc(item.text), esc(item.by)]))
    : '<p class="mute">None logged yet.</p>';

  const drawAssessments = () => {
    const box = $('#assessmentAdmin');
    const rows = result.assessments || [];
    box.innerHTML = `<h3>Assessments</h3>
      ${tbl(['Assessment', 'Weight', 'Score', 'Actions'], rows.map(assessment => [
        esc(assessment.name), `${assessment.weight}%`, assessment.score === null ? 'Not yet entered' : `${assessment.score} / ${assessment.max}`,
        `<button class="btn ghost sm" data-score="${assessment.id}">Set score</button>
         <button class="btn ghost sm" data-edit-assessment="${assessment.id}">Edit</button>
         <button class="btn danger sm" data-delete-assessment="${assessment.id}">Delete</button>`
      ]))}
      <form id="assessmentForm" class="frm">
        <input name="name" placeholder="Assessment name" required>
        <input name="weight" type="number" min="0.01" max="100" step="0.01" placeholder="Weight %" required>
        <input name="max_score" type="number" min="0.01" step="0.01" placeholder="Maximum score" required>
        <button class="btn">Add assessment</button>
      </form>
      ${result.canFinal ? `<form id="finalForm" class="frm">
        <label>Actual final grade for ${esc(result.term)} <input name="final" type="number" min="0" max="100" value="${result.final ?? ''}"></label>
        <button class="btn">Save final grade</button></form>` : ''}`;
    bind('assessmentForm', async data => {
      await api('students.assessment.save', { course_id: student.course_id, name: data.get('name'),
        weight: data.get('weight'), max_score: data.get('max_score') });
      location.reload();
    });
    if (result.canFinal) bind('finalForm', async data => {
      const final = data.get('final');
      if (String(final).trim() === '' && result.final !== null && !confirm('Clear this course’s saved final grade?')) return;
      await api('students.final.set', { enrollment_id: student.id, final });
      location.reload();
    });
    $$('[data-score]').forEach(button => button.onclick = () => runSafely(async () => {
      const assessment = rows.find(item => item.id === Number(button.dataset.score));
      const value = prompt(`Score (0-${assessment.max}); leave blank to clear:`, assessment.score ?? '');
      if (value === null) return;
      await api('students.assessment.score', {
        assessment_id: assessment.id, enrollment_id: student.id, score: value.trim() === '' ? null : value
      });
      location.reload();
    }));
    $$('[data-edit-assessment]').forEach(button => button.onclick = () => runSafely(async () => {
      const assessment = rows.find(item => item.id === Number(button.dataset.editAssessment));
      const name = prompt('Assessment name:', assessment.name);
      if (name === null) return;
      const weight = prompt('Weight (%):', assessment.weight);
      if (weight === null) return;
      const max = prompt('Maximum score:', assessment.max);
      if (max === null) return;
      await api('students.assessment.save', { id: assessment.id, name, weight, max_score: max });
      location.reload();
    }));
    $$('[data-delete-assessment]').forEach(button => button.onclick = () => runSafely(async () => {
      if (!confirm('Delete this assessment and all its scores?')) return;
      await api('students.assessment.delete', { id: Number(button.dataset.deleteAssessment) });
      location.reload();
    }));
  };
  drawAssessments();

  $('#g').onclick = () => runSafely(async () => {
    const plan = await api('advisor.generate', { enrollment_id: student.id });
    const passages = plan.passages || [];
    const render = editable => {
      $('#plan').innerHTML = planHtml(passages, editable);
      $('#acceptPlan').onclick = () => runSafely(async () => {
        const text = $('#editPlan') ? $('#editPlan').value : passages.map(item => item.text).join('\n');
        await api('advisor.resolve', { id: plan.id, status: 'accepted', text });
        location.reload();
      });
      $('#rejectPlan').onclick = () => runSafely(async () => {
        await api('advisor.resolve', { id: plan.id, status: 'rejected' });
        $('#plan').innerHTML = '';
      });
      if ($('#editPlanButton')) $('#editPlanButton').onclick = () => render(true);
    };
    render(false);
  });
}

function accuracyStats(courseName) {
  const records = (S.accuracyRecords || []).filter(record =>
    !courseName || courseName === 'All courses' || record.course === courseName);
  const levels = ['High', 'Medium', 'Low'];
  const matrix = {};
  levels.forEach(actual => { matrix[actual] = { High: 0, Medium: 0, Low: 0 }; });
  let abs = 0, square = 0, within = 0, agree = 0;
  records.forEach(record => {
    const predicted = record.predicted;
    const actual = record.actual;
    const error = predicted - actual;
    abs += Math.abs(error); square += error * error;
    if (Math.abs(error) <= 10) within++;
    matrix[risk(actual)[0]][risk(predicted)[0]]++;
    if (risk(actual)[0] === risk(predicted)[0]) agree++;
  });
  const actualHigh = records.filter(record => risk(record.actual)[0] === 'High').length;
  const predictedHigh = records.filter(record => risk(record.predicted)[0] === 'High').length;
  const hits = matrix.High.High;
  return {
    records, levels, matrix, n: records.length,
    mae: records.length ? abs / records.length : 0,
    rmse: records.length ? Math.sqrt(square / records.length) : 0,
    within10: records.length ? Math.round(within / records.length * 100) : 0,
    agree: records.length ? Math.round(agree / records.length * 100) : 0,
    actualHigh, predictedHigh,
    recallHigh: actualHigh ? Math.round(hits / actualHigh * 100) : null,
    precisionHigh: predictedHigh ? Math.round(hits / predictedHigh * 100) : null
  };
}

function accuracyHtml(course) {
  const stats = accuracyStats(course);
  if (!stats.n) return '<p class="mute">No demo records for this course.</p>';
  const demos = stats.records.filter(record => record.demo).length;
  return `<p class="sim">${demos} invented demo records are labelled separately from actual final-grade records. The demo formula is not a trained model.</p>
    <div class="stats">${stat(stats.n, 'Demo records')}${stat(stats.mae.toFixed(1) + ' pts', 'Mean absolute error')}
      ${stat(stats.within10 + '%', 'Within ±10 points')}${stat(stats.agree + '%', 'Risk level matched')}</div>
    <p class="mute">RMSE ${stats.rmse.toFixed(1)} pts. High-risk recall: ${stats.recallHigh === null ? 'n/a' : stats.recallHigh + '%'}.
      Precision: ${stats.precisionHigh === null ? 'n/a' : stats.precisionHigh + '%'}. Risk bands: High &lt; ${S.hi}%, Medium &lt; ${S.med}%.</p>
    <h4>Actual vs predicted risk level</h4>
    ${tbl(['Actual \\ Predicted', ...stats.levels], stats.levels.map(actual =>
      [actual, ...stats.levels.map(predicted => stats.matrix[actual][predicted])]))}
    <h4>Records</h4>${tbl(['Course', 'Term', 'Source', 'Predicted', 'Actual final', ...(role() === 'admin' ? [] : ['Error']), 'Predicted risk', 'Actual risk'],
      stats.records.map(record => [esc(record.course), esc(record.term), record.demo ? 'DEMO' : 'Real',
        `${record.predicted}%`, `${record.actual}%`, ...(role() === 'admin' ? [] : [record.predicted - record.actual]),
        tag(record.predicted), tag(record.actual)]))}`;
}

function initReports() {
  $('#c').innerHTML = `<option value="">All courses</option>` + S.courseRecords.map(course =>
    `<option value="${course.id}">${esc(course.name)}</option>`).join('');
  const preview = () => {
    const accuracy = $('#t').value === 'Prediction accuracy';
    $('#acc').classList.toggle('hidden', !accuracy);
    $('#accBody').innerHTML = accuracy ? accuracyHtml($('#c').selectedOptions[0].textContent) : '';
  };
  const draw = () => {
    $('#l').innerHTML = tbl(['Report', 'Course', 'Created', ''], S.reports.map(report => [
      esc(report[0]), esc(report[1] || 'All courses'), esc(report[2]),
      `<button class="btn ghost sm" data-download-report="${report[3]}">Download CSV</button>`
    ]));
    $$('[data-download-report]').forEach(button => button.onclick = () => runSafely(async () => {
      const report = S.reports.find(item => item[3] === Number(button.dataset.downloadReport));
      const generated = await api('reports.download', { id: report[3] }, { method: 'GET' });
      dl(generated.filename, generated.csv);
    }));
  };
  draw();
  preview();
  $('#t').onchange = preview;
  $('#c').onchange = preview;
  bind('f', async data => {
    const courseId = selectedCourseId($('#c').selectedOptions[0].textContent);
    const generated = await api('reports.generate', { type: data.get('t'), course_id: courseId || null });
    dl(generated.filename, generated.csv);
    toast('Report generated and downloaded as CSV.');
    setTimeout(() => location.reload(), 500);
  });
}

function initForum() {
  const draw = () => {
    const query = ($('#q').value || '').toLowerCase();
    const topics = S.topics.filter(topic => !query || topic.t.toLowerCase().includes(query)
      || topic.posts.some(post => (post[0] + post[1]).toLowerCase().includes(query)));
    $('#topics').innerHTML = topics.length ? topics.map(topic => `<div class="post">
      <a href="topic.html?id=${topic.id}"><b>${esc(topic.t)}</b></a>
      ${topic.pin ? '<span class="tag med">Pinned</span>' : ''}${topic.lock ? '<span class="tag high">Locked</span>' : ''}
      ${topic.resource ? `<small> · resource: ${esc(topic.resource)}</small>` : ''}
      <br><small>${esc(topic.by)}, ${topic.posts.length} post(s)</small>
      ${role() === 'admin' ? `<button class="btn ghost sm" data-pin-topic="${topic.id}">${topic.pin ? 'Unpin' : 'Pin'}</button>
        <button class="btn ghost sm" data-lock-topic="${topic.id}">${topic.lock ? 'Unlock' : 'Lock'}</button>
        <button class="btn danger sm" data-delete-topic="${topic.id}">Delete</button>` : ''}</div>`).join('')
      : '<p class="mute">No discussions match that search.</p>';
    $$('[data-pin-topic]').forEach(button => button.onclick = () => runSafely(async () => {
      await api('forum.topic.update', { id: button.dataset.pinTopic, field: 'pin' }); location.reload();
    }));
    $$('[data-lock-topic]').forEach(button => button.onclick = () => runSafely(async () => {
      await api('forum.topic.update', { id: button.dataset.lockTopic, field: 'lock' }); location.reload();
    }));
    $$('[data-delete-topic]').forEach(button => button.onclick = () => runSafely(async () => {
      if (!confirm('Delete this topic and its posts?')) return;
      await api('forum.topic.delete', { id: button.dataset.deleteTopic }); location.reload();
    }));
  };
  if ($('#resWrap') && role() === 'admin') {
    $('#resWrap').classList.remove('hidden');
    $('#res').innerHTML = `<option value="">No resource</option>` + S.docs.map(doc => `<option>${esc(doc)}</option>`).join('');
  }
  if ($('#q')) $('#q').oninput = draw;
  bind('f', async data => {
    await api('forum.topic.save', { title: data.get('t'), message: data.get('m'), resource: data.get('res') || '' });
    location.reload();
  });
  draw();
}

function initTopic() {
  const topic = S.topics.find(item => item.id === Number(param('id')));
  if (!topic) { $('#box').innerHTML = '<h1>Topic not found</h1><a href="forum.html">Back to forum</a>'; return; }
  $('#title').textContent = topic.t;
  $('#res').textContent = topic.resource ? `Shared resource: ${topic.resource}` : '';
  $('#posts').innerHTML = topic.posts.map(post => `<div class="post"><b>${esc(post[0])}</b>
    <p>${esc(post[1])}</p>${role() === 'admin' || Number(post[3]) === ME.id
      ? `<button class="btn ghost sm" data-edit-post="${post[2]}">Edit</button><button class="btn danger sm" data-delete-post="${post[2]}">Delete</button>` : ''}</div>`).join('');
  $$('[data-edit-post]').forEach(button => button.onclick = () => runSafely(async () => {
    const post = topic.posts.find(item => item[2] === Number(button.dataset.editPost));
    const body = prompt('Edit your post:', post[1]);
    if (body === null) return;
    await api('forum.post.update', { id: post[2], body });
    location.reload();
  }));
  $$('[data-delete-post]').forEach(button => button.onclick = () => runSafely(async () => {
    if (!confirm('Delete this post?')) return;
    await api('forum.post.delete', { id: Number(button.dataset.deletePost) });
    location.reload();
  }));
  if (topic.lock) $('#reply').innerHTML = '<p class="note">This topic is locked.</p>';
  else bind('rf', async data => {
    await api('forum.reply', { topic_id: topic.id, body: data.get('m') });
    location.reload();
  });
  if (role() === 'admin') {
    $('#mod').innerHTML = `<button class="btn ghost" id="toggleTopic">${topic.lock ? 'Unlock' : 'Lock'} topic</button>`;
    $('#toggleTopic').onclick = () => runSafely(async () => {
      await api('forum.topic.update', { id: topic.id, field: 'lock' });
      location.reload();
    });
  }
}

function initFeedback() {
  const choices = S.predictionChoices || [];
  $('#s').innerHTML = choices.map(p =>
    `<option value="${esc(p.id)}">#${esc(p.id)} · ${esc(p.student)} · ${esc(p.course)} · ${esc(p.target)} · ${esc(p.predicted)}% · ${esc(p.created_at)}</option>`).join('');
  const preferred = param('enrollment_id');
  if (preferred) {
    const match = choices.find(p => String(p.enrollment_id) === preferred);
    if (match) $('#s').value = match.id;
  }
  if (!choices.length) {
    $('#f').innerHTML = '<p class="mute">No saved predictions are available to rate yet. Ask your instructor to run a prediction.</p>';
  }

  const table = () => tbl(['Student', 'Prediction', 'Accuracy', 'Useful', 'Comments', 'From'],
    S.feedback.map(item => [
      esc(item.student),
      item.prediction_id === null
        ? 'Legacy feedback (prediction not recorded)'
        : esc(`#${item.prediction_id} · ${item.course} · ${item.target} · ${item.predicted}% · ${item.model_label}`),
      esc(item.accuracy), item.useful, esc(item.comments || '—'), esc(item.by)
    ]));
  $('#history').innerHTML = S.feedback.length ? table() : '<p class="mute">No feedback submitted yet.</p>';
  if (role() !== 'admin') {
    $('#adminBox').classList.add('hidden');
  } else {
    const yes = S.feedback.filter(item => item.accuracy === 'Yes').length;
    const avgUseful = S.feedback.length
      ? (S.feedback.reduce((sum, item) => sum + item.useful, 0) / S.feedback.length).toFixed(1) : '—';
    $('#summary').innerHTML = stat(S.feedback.length ? Math.round(yes / S.feedback.length * 100) + '%' : '0%', 'Marked accurate')
      + stat(avgUseful, 'Average usefulness') + stat(S.feedback.length, 'Responses');
    $('#comments').innerHTML = table();
  }
  if (choices.length) bind('f', async data => {
    await api('feedback.save', {
      prediction_id: data.get('s'), accuracy: data.get('a'),
      useful: data.get('u'), comments: data.get('c')
    });
    toast('Thank you. Your feedback has been saved.');
    location.reload();
  });
}

function initMyPerformance() {
  const enrollments = S.students || [];
  if (!enrollments.length) {
    $('#stats').innerHTML = '';
    $('#course').innerHTML = '<h3>No academic record yet</h3><p class="mute">Ask an administrator to link your university email to a student record and enroll you in a course.</p>';
    $('#actions').innerHTML = '<p class="mute">Suggestions appear once your record exists.</p>';
    $('#grades').innerHTML = '<p class="mute">No assessments stored.</p>';
    return;
  }
  const selector = $('#myCourse');
  selector.innerHTML = enrollments.map(student =>
    `<option value="${student.id}">${esc(student.course)}</option>`).join('');
  if (enrollments.length > 1) $('#coursePicker').classList.remove('hidden');
  const draw = () => {
    const student = enrollments.find(item => String(item.id) === selector.value) || enrollments[0];
    const [, color] = risk(student.pred);
    $('#stats').innerHTML = stat(student.gpa, 'Current GPA') + stat(`${student.att}%`, 'Attendance')
      + stat(`${student.eng}%`, 'Engagement score') + stat(`${student.pred}%`, 'Predicted final grade', color);
    $('#course').innerHTML = `<h3>${esc(student.course)} ${tag(student.pred)}</h3>
      <div class="meter"><i style="left:${student.pred}%"></i></div>
      <small>Confidence ${student.confidence}%${student.incomplete ? ' (some data missing)' : ''}. Predictions are estimates, not final grades.</small>
      <h3>Main factors</h3><ul>${factors(student).map(item => `<li>${esc(item)}</li>`).join('')}</ul>
      <h3>Weekly engagement</h3>${lineChart(student.weeklyEng, 'My weekly engagement')}`;
    $('#actions').innerHTML = `<ol>${suggestedActions(student).map(item => `<li>${esc(item)}</li>`).join('')}</ol>`;
    const assessments = S.assessments[student.id] || [];
    $('#grades').innerHTML = assessments.length
      ? tbl(['Assessment', 'Weight', 'My score'], assessments.map(([name, weight, score, max]) =>
        [esc(name), `${weight}%`, score === null ? 'Not yet entered' : `${score} / ${max}`]))
      : '<p class="mute">No assessment scores stored for this course yet.</p>';
    $('#myFeedback').href = `feedback.html?enrollment_id=${student.id}`;
  };
  selector.onchange = draw;
  draw();
}

function initProfile() {
  $('#n').value = ME.name;
  $('#e').value = ME.email;
  $('#role').textContent = ME.role;
  const forced = ME.mustChange;
  $('#n').readOnly = forced;
  $('#e').readOnly = forced || ['student', 'admin'].includes(ME.role);
  if (forced) {
    $('#changeNotice').textContent = 'You must replace your temporary password before accessing any other part of the system.';
    ['o', 'p', 'c'].forEach(id => { $('#' + id).required = true; });
  } else if ($('#e').readOnly) {
    $('#changeNotice').textContent = 'Ask an administrator to change your official account email.';
  }
  bind('f', async data => {
    const result = await api('auth.profile', {
      name: data.get('n'), email: data.get('e'), current_password: data.get('o'),
      new_password: data.get('p'), confirm_password: data.get('c')
    });
    if (result.emailChanged) {
      sessionStorage.setItem('pendingEmail', String(data.get('e') || ''));
      flash(result.email_sent ? 'Check your new inbox for the verification link.' : 'Email changed, but delivery failed. Request a new verification email.');
      location.href = 'verify.html';
      return;
    }
    setCurrentUser(result.user);
    if (forced && !result.user.mustChange) {
      flash('Temporary password changed. You can now access the system.');
      location.href = ROLES[result.user.role].home;
      return;
    }
    toast('Profile saved.');
    setTimeout(() => location.reload(), 500);
  });
}

function initNotifications() {
  const draw = () => {
    $('#notifications').innerHTML = S.notifications.length ? S.notifications.map(item => `
      <article class="card ${item.read ? '' : 'note'}">
        <div class="row"><div><h3>${esc(item.title)}</h3><p>${esc(item.body)}</p><small>${esc(item.created_at)}</small></div>
        <div>${item.link ? `<a class="btn ghost sm" href="${esc(item.link)}">Open</a>` : ''}
          ${item.read ? '' : `<button class="btn sm" data-read="${item.id}">Mark read</button>`}</div></div>
      </article>`).join('') : '<p class="mute">No notifications.</p>';
    $$('[data-read]').forEach(button => button.onclick = () => runSafely(async () => {
      await api('notifications.read', { id: Number(button.dataset.read) });
      location.reload();
    }));
  };
  $('#markAllRead').onclick = () => runSafely(async () => {
    await api('notifications.read', {});
    location.reload();
  });
  draw();
}
