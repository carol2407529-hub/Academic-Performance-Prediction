'use strict';

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const esc = value => String(value ?? '').replace(/[&<>"']/g, character => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
}[character]));

function risk(value) {
  if (value < S.hi) return ['High', 'high'];
  if (value < S.med) return ['Medium', 'med'];
  return ['Low', 'low'];
}
function tag(value) {
  const [label, className] = risk(value);
  return `<span class="tag ${className}">${label}</span>`;
}
function bar(value, color) {
  return `<div class="bar"><i style="width:${clamp(value)}%;${color ? `background:var(--${color})` : ''}"></i></div>`;
}
function tbl(headers, rows) {
  return `<div class="tw"><table><tr>${headers.map(value => `<th>${value}</th>`).join('')}</tr>${rows.map(row =>
    `<tr>${row.map(cell => `<td>${cell}</td>`).join('')}</tr>`).join('')}</table></div>`;
}
function stat(value, label, color) {
  return `<div class="card stat"><b ${color ? `style="color:var(--${color})"` : ''}>${value}</b><span>${label}</span></div>`;
}
function avg(list) {
  return list.length ? Math.round(list.reduce((sum, student) => sum + Number(student.pred || 0), 0) / list.length) : 0;
}
function toast(message) {
  const target = $('#toast');
  if (!target) return;
  target.textContent = message;
  target.classList.add('on');
  clearTimeout(toast.id);
  toast.id = setTimeout(() => target.classList.remove('on'), 3500);
}
function dl(name, text) {
  const link = document.createElement('a');
  link.href = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
  link.download = name;
  link.click();
  URL.revokeObjectURL(link.href);
}
function bind(id, callback) {
  const form = $('#' + id);
  if (!form) return;
  form.addEventListener('submit', event => {
    event.preventDefault();
    Promise.resolve(callback(new FormData(form), form)).catch(error => {
      const errorBox = $('#er');
      if (errorBox) errorBox.textContent = error.message;
      else toast(error.message);
    });
  });
}
function param(name) { return new URLSearchParams(location.search).get(name); }
function clamp(value, min = 0, max = 100) { return Math.max(min, Math.min(max, Number(value) || 0)); }
function factors(student) {
  const result = [];
  if (student.att < 75) result.push(`Attendance is ${student.att}%`);
  if (student.eng < 50) result.push(`Engagement score is only ${student.eng}`);
  if (student.gpa < 2.5) result.push(`GPA is ${student.gpa}`);
  if (student.incomplete) result.push('Some quiz data is missing; confidence is lower');
  return (result.length ? result : ['Steady attendance and engagement']).slice(0, 3);
}
function myCourses() { return S.courses || []; }
function mine() { return S.students || []; }
function demographicLabel(student) {
  const parts = [`Year ${student.year} ${student.program}`];
  if (student.gender) parts.push(student.gender);
  if (student.age) parts.push(`age ${student.age}`);
  return parts.join(' · ');
}
function suggestedActions(student) {
  const actions = [];
  if (student.att < 75) actions.push(`Your attendance is ${student.att}%. Aim to attend every lecture over the next four weeks.`);
  if (student.eng < 50) actions.push('Your engagement is low. Join the weekly tutoring session and complete the course activities.');
  if (student.gpa < 2.5) actions.push('Your GPA is below 2.5. Consider booking an academic counselling appointment.');
  if (student.pred < S.med) actions.push('Meet your instructor in office hours to agree a catch-up plan.');
  if (student.incomplete) actions.push('Some of your data is missing, so this prediction is less certain. Check your records with the administration.');
  return actions.length ? actions : ['You are on track. Keep your current attendance and activity levels.'];
}
function csvCell(value) {
  let text = String(value ?? '');
  if (/^[=+\-@\t\r]/.test(text)) text = "'" + text;
  return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}
function formulaNote(algorithm = 'assessment_weighted') {
  const base = 'Demo formula (not a trained model): predicted = clamp(round(GPA×12 + attendance×0.35 + engagement×0.25))';
  return algorithm === 'metrics_only'
    ? base + ', using GPA, attendance and engagement only.'
    : base + ', blended with recorded assessment scores.';
}
const GENDERS = ['Female', 'Male'];
