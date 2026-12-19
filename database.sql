-- =====================================================================
-- MIU Performance Predictor : database schema
-- Target: MariaDB 10.4+ / MySQL 5.7+ (XAMPP with PHP 8.2)
-- Import this file first, then seed.sql (see SETUP.md).
-- NEW EMPTY DATABASE ONLY. Existing Design Patterns installations: import migration.sql instead.
-- app2_ tables are the upgraded academic data; login and unchanged system tables retain their names.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS miu_predictor
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE miu_predictor;

-- ---------- accounts and security ----------

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  role ENUM('admin','instructor','student') NOT NULL,
  status ENUM('active','pending','suspended') NOT NULL DEFAULT 'pending',
  password_hash VARCHAR(255) NOT NULL,
  study_mode ENUM('Full-time','Part-time') NULL,
  email_verified TINYINT(1) NOT NULL DEFAULT 0,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- one-time tokens for email verification (24 h) and password reset (30 min); only the SHA-256 hash is stored
CREATE TABLE IF NOT EXISTS auth_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('verify','reset') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_tokens_hash (token_hash),
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_attempts_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- academic structure ----------

CREATE TABLE IF NOT EXISTS app2_courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_courses_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_instructor_courses (
  user_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, course_id),
  CONSTRAINT app2_fk_ic_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_ic_course FOREIGN KEY (course_id) REFERENCES app2_courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- a group is a saved filter: NULL year / program means "any"
CREATE TABLE IF NOT EXISTS student_groups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  year TINYINT UNSIGNED NULL,
  program VARCHAR(20) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_groups_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_students (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_number BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL,
  gender ENUM('Female','Male') NULL,
  age TINYINT UNSIGNED NULL,
  study_mode ENUM('Full-time','Part-time') NULL,
  year TINYINT UNSIGNED NOT NULL DEFAULT 3,
  program VARCHAR(20) NOT NULL DEFAULT 'SWE',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_students_number (student_number),
  UNIQUE KEY uq_students_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A student profile can have any number of courses; metrics belong to a course enrollment.
CREATE TABLE IF NOT EXISTS app2_enrollments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  gpa DECIMAL(3,2) NOT NULL DEFAULT 2.50,
  attendance DECIMAL(5,2) NOT NULL DEFAULT 80,
  engagement DECIMAL(5,2) NOT NULL DEFAULT 70,
  has_gpa TINYINT(1) NOT NULL DEFAULT 0,
  has_att TINYINT(1) NOT NULL DEFAULT 0,
  has_eng TINYINT(1) NOT NULL DEFAULT 0,
  predicted TINYINT UNSIGNED NOT NULL DEFAULT 0,
  confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_enrollment_student_course (student_id, course_id),
  UNIQUE KEY uq_enrollment_id_course (id, course_id),
  KEY ix_enrollment_course (course_id),
  CONSTRAINT app2_fk_enrollment_student FOREIGN KEY (student_id) REFERENCES app2_students(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_enrollment_course FOREIGN KEY (course_id) REFERENCES app2_courses(id) ON DELETE RESTRICT,
  CHECK (gpa BETWEEN 0 AND 4),
  CHECK (attendance BETWEEN 0 AND 100),
  CHECK (engagement BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_engagement_weekly (
  enrollment_id INT UNSIGNED NOT NULL,
  week_no TINYINT UNSIGNED NOT NULL,
  value DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (enrollment_id, week_no),
  CONSTRAINT app2_fk_ew_enrollment FOREIGN KEY (enrollment_id) REFERENCES app2_enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- assessments (defined per course, scored per student) ----------

CREATE TABLE IF NOT EXISTS app2_assessments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  course_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  weight DECIMAL(5,2) NOT NULL,          -- percent of the final grade
  max_score DECIMAL(6,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assess_course_name (course_id, name),
  UNIQUE KEY uq_assess_id_course (id, course_id),
  CONSTRAINT app2_fk_assess_course FOREIGN KEY (course_id) REFERENCES app2_courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_assessment_scores (
  assessment_id INT UNSIGNED NOT NULL,
  enrollment_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  score DECIMAL(6,2) NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (assessment_id, enrollment_id),
  CONSTRAINT app2_fk_as_assess_course FOREIGN KEY (assessment_id, course_id) REFERENCES app2_assessments(id, course_id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_as_enrollment_course FOREIGN KEY (enrollment_id, course_id) REFERENCES app2_enrollments(id, course_id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_as_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- predictions ----------

CREATE TABLE IF NOT EXISTS app2_predictions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enrollment_id INT UNSIGNED NOT NULL,
  target ENUM('Final exam','Midterm') NOT NULL DEFAULT 'Final exam',
  predicted TINYINT UNSIGNED NOT NULL,
  confidence TINYINT UNSIGNED NOT NULL,
  risk ENUM('High','Medium','Low') NOT NULL,
  formula_score TINYINT UNSIGNED NOT NULL,
  assessment_pct DECIMAL(5,2) NULL,
  blend_weight DECIMAL(4,3) NOT NULL DEFAULT 0,
  model_label VARCHAR(40) NOT NULL,
  run_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_pred_enrollment (enrollment_id, created_at),
  KEY ix_pred_created (created_at),
  CONSTRAINT app2_fk_pred_enrollment FOREIGN KEY (enrollment_id) REFERENCES app2_enrollments(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_pred_user FOREIGN KEY (run_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- predicted vs actual final grade pairs used by the accuracy report.
-- is_demo = 1 rows are the invented Fall 2025 sample; real rows are created when final grades are entered.
CREATE TABLE IF NOT EXISTS app2_accuracy_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  enrollment_id INT UNSIGNED NULL,
  course_id INT UNSIGNED NOT NULL,
  term VARCHAR(60) NOT NULL,
  predicted TINYINT UNSIGNED NOT NULL,
  actual TINYINT UNSIGNED NOT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_acc_enrollment_term (enrollment_id, term),
  KEY ix_acc_course (course_id),
  CONSTRAINT app2_fk_acc_enrollment_course FOREIGN KEY (enrollment_id, course_id) REFERENCES app2_enrollments(id, course_id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_acc_course FOREIGN KEY (course_id) REFERENCES app2_courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- system ----------

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(40) NOT NULL,
  v VARCHAR(255) NOT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS imports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(30) NOT NULL,
  filename VARCHAR(200) NOT NULL DEFAULT '',
  rows_stored INT UNSIGNED NOT NULL DEFAULT 0,
  rows_rejected INT UNSIGNED NOT NULL DEFAULT 0,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_imports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  user_email VARCHAR(190) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  kind VARCHAR(30) NOT NULL,
  detail VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_audit_created (created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind VARCHAR(40) NOT NULL,
  detail VARCHAR(300) NOT NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_jobs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- interventions, advisor, alerts ----------

CREATE TABLE IF NOT EXISTS app2_interventions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  enrollment_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  text VARCHAR(600) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_int_enrollment (enrollment_id),
  CONSTRAINT app2_fk_int_enrollment FOREIGN KEY (enrollment_id) REFERENCES app2_enrollments(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_int_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_advisor_plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  enrollment_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  passages TEXT NOT NULL,                       -- JSON list of the passages suggested
  status ENUM('generated','accepted','rejected') NOT NULL DEFAULT 'generated',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT app2_fk_plan_enrollment FOREIGN KEY (enrollment_id) REFERENCES app2_enrollments(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_plan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_alerts_sent (
  enrollment_id INT UNSIGNED NOT NULL,
  sent_by INT UNSIGNED NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (enrollment_id),
  CONSTRAINT app2_fk_alert_enrollment FOREIGN KEY (enrollment_id) REFERENCES app2_enrollments(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_alert_user FOREIGN KEY (sent_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(30) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body VARCHAR(600) NOT NULL DEFAULT '',
  link VARCHAR(200) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_notif_user (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- knowledge base the intervention advisor retrieves from (managed by admins)
CREATE TABLE IF NOT EXISTS passages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_title VARCHAR(200) NOT NULL,
  text TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  filename VARCHAR(200) NOT NULL,
  stored_name VARCHAR(80) NULL,
  size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_docs_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- collaboration ----------

CREATE TABLE IF NOT EXISTS forum_topics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(200) NOT NULL,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NOT NULL,
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  locked TINYINT(1) NOT NULL DEFAULT 0,
  resource VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_topic_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forum_posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  topic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_posts_topic (topic_id),
  CONSTRAINT fk_post_topic FOREIGN KEY (topic_id) REFERENCES forum_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_post_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Archive for ratings created before predictions were individually linked. New ratings never write here.
CREATE TABLE IF NOT EXISTS app2_legacy_feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NOT NULL,
  accuracy ENUM('Yes','Partly','No') NOT NULL,
  useful TINYINT UNSIGNED NOT NULL,
  comments TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT app2_fk_legacy_fb_student FOREIGN KEY (student_id) REFERENCES app2_students(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_legacy_fb_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  prediction_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NOT NULL,
  accuracy ENUM('Yes','Partly','No') NOT NULL,
  useful TINYINT UNSIGNED NOT NULL,
  comments TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT app2_fk_fb_prediction FOREIGN KEY (prediction_id) REFERENCES app2_predictions(id) ON DELETE CASCADE,
  CONSTRAINT app2_fk_fb_prediction_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app2_reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(40) NOT NULL,
  course_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT app2_fk_reports_course FOREIGN KEY (course_id) REFERENCES app2_courses(id) ON DELETE SET NULL,
  CONSTRAINT app2_fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- The marker is inserted only after the initial data copy or fresh seed succeeds.
CREATE TABLE IF NOT EXISTS app2_upgrade_state (
  id TINYINT UNSIGNED NOT NULL,
  schema_version INT UNSIGNED NOT NULL,
  completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Original wrong-course or invalid scores retained for review (source tables also remain untouched).
CREATE TABLE IF NOT EXISTS app2_assessment_conflicts (
  assessment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  assessment_course_id INT UNSIGNED NOT NULL,
  student_course_id INT UNSIGNED NOT NULL,
  score DECIMAL(6,2) NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (assessment_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
