-- NON-DESTRUCTIVE UPGRADE FOR THE WORKING DESIGN PATTERNS PROJECT.
-- Back up the existing miu_predictor database. Stop using the website while importing.
-- This script never drops, renames, modifies or overwrites any original table.
-- It creates new app2_ tables in the SAME database and copies academic records.
-- User accounts, passwords, settings and DB connection remain unchanged.
-- Import ONLY this file, not database.sql or seed.sql.
USE miu_predictor;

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

CREATE TABLE IF NOT EXISTS app2_upgrade_state (
  id TINYINT UNSIGNED NOT NULL,
  schema_version INT UNSIGNED NOT NULL,
  completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- All data copying is one transaction. A failed copy rolls back; originals remain safe.
DELIMITER $$
DROP PROCEDURE IF EXISTS app2_copy_academic_data$$
CREATE PROCEDURE app2_copy_academic_data()
copy_body: BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF EXISTS (SELECT 1 FROM app2_upgrade_state WHERE id=1 AND schema_version=2) THEN
        SELECT 'Already upgraded; no rows changed.' AS upgrade_status;
        LEAVE copy_body;
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND (TABLE_NAME,COLUMN_NAME) IN (
        ('students','course_id'),('students','gpa'),('students','has_gpa'),
        ('assessment_scores','student_id'),('predictions','student_id'),
        ('engagement_weekly','student_id'),('accuracy_records','student_id'),
        ('interventions','student_id'),('advisor_plans','student_id'),
        ('alerts_sent','student_id'),('feedback','student_id'))) <> 11 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Source is not the original Design Patterns schema. No original records changed.';
    END IF;
    -- Never overwrite a prior incomplete copy, even if an unexpected table was present.
    IF EXISTS (SELECT 1 FROM app2_upgrade_state)
        OR EXISTS (SELECT 1 FROM app2_courses)
        OR EXISTS (SELECT 1 FROM app2_instructor_courses)
        OR EXISTS (SELECT 1 FROM app2_students)
        OR EXISTS (SELECT 1 FROM app2_enrollments)
        OR EXISTS (SELECT 1 FROM app2_engagement_weekly)
        OR EXISTS (SELECT 1 FROM app2_assessments)
        OR EXISTS (SELECT 1 FROM app2_assessment_scores)
        OR EXISTS (SELECT 1 FROM app2_predictions)
        OR EXISTS (SELECT 1 FROM app2_accuracy_records)
        OR EXISTS (SELECT 1 FROM app2_interventions)
        OR EXISTS (SELECT 1 FROM app2_advisor_plans)
        OR EXISTS (SELECT 1 FROM app2_alerts_sent)
        OR EXISTS (SELECT 1 FROM app2_legacy_feedback)
        OR EXISTS (SELECT 1 FROM app2_feedback)
        OR EXISTS (SELECT 1 FROM app2_reports)
        OR EXISTS (SELECT 1 FROM app2_assessment_conflicts) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='New tables contain data but no completion marker. Original tables remain intact; do not overwrite.';
    END IF;

    START TRANSACTION;
    INSERT INTO app2_courses (id,name,created_at)
        SELECT id,name,created_at FROM courses;
    INSERT INTO app2_instructor_courses (user_id,course_id)
        SELECT user_id,course_id FROM instructor_courses;
    INSERT INTO app2_students (id,student_number,name,email,gender,age,study_mode,year,program,created_at,updated_at)
        SELECT id,student_number,name,email,gender,age,study_mode,year,program,created_at,updated_at FROM students;
    -- Keep original student IDs as original enrollment IDs. This preserves detail links and notifications.
    INSERT INTO app2_enrollments (id,student_id,course_id,gpa,attendance,engagement,has_gpa,has_att,has_eng,predicted,confidence,created_at,updated_at)
        SELECT id,id,course_id,gpa,attendance,engagement,has_gpa,has_att,has_eng,predicted,confidence,created_at,updated_at FROM students;
    -- Historical final marks for a former course need their own enrollment (unobserved metrics).
    INSERT INTO app2_enrollments (student_id,course_id)
        SELECT DISTINCT ar.student_id,ar.course_id
        FROM accuracy_records ar LEFT JOIN app2_enrollments e ON e.student_id=ar.student_id AND e.course_id=ar.course_id
        WHERE ar.student_id IS NOT NULL AND e.id IS NULL;
    INSERT INTO app2_engagement_weekly (enrollment_id,week_no,value)
        SELECT student_id,week_no,value FROM engagement_weekly;
    INSERT INTO app2_assessments (id,course_id,name,weight,max_score,created_at)
        SELECT id,course_id,name,weight,max_score,created_at FROM assessments;
    -- Correct-course, valid old scores transfer as-is.
    INSERT INTO app2_assessment_scores (assessment_id,enrollment_id,course_id,score,updated_by,updated_at)
        SELECT sc.assessment_id,sc.student_id,a.course_id,sc.score,sc.updated_by,sc.updated_at
        FROM assessment_scores sc JOIN assessments a ON a.id=sc.assessment_id JOIN students s ON s.id=sc.student_id
        WHERE a.course_id=s.course_id AND (sc.score IS NULL OR sc.score BETWEEN 0 AND a.max_score);
    -- Keep the original invalid/wrong-course score in an archive without guessing its true course.
    INSERT INTO app2_assessment_conflicts (assessment_id,student_id,assessment_course_id,student_course_id,score,updated_by,updated_at)
        SELECT sc.assessment_id,sc.student_id,a.course_id,s.course_id,sc.score,sc.updated_by,sc.updated_at
        FROM assessment_scores sc JOIN assessments a ON a.id=sc.assessment_id JOIN students s ON s.id=sc.student_id
        WHERE a.course_id<>s.course_id OR (sc.score IS NOT NULL AND (sc.score<0 OR sc.score>a.max_score));

    -- Repair precisely identified erroneous sample data when the corresponding correct score is absent.
    -- Nonmatching historical records remain in the archive and in the untouched source table.
    INSERT INTO app2_assessment_scores (assessment_id,enrollment_id,course_id,score,updated_by,updated_at)
    SELECT fixed.id,sc.student_id,r.course_id,sc.score,sc.updated_by,sc.updated_at
    FROM app2_assessment_conflicts sc
    JOIN students s ON s.id=sc.student_id
    JOIN (
        SELECT 2023002 AS student_number,1 AS old_assessment,2 AS course_id,9 AS score,3 AS actor,4 AS new_assessment
        UNION ALL SELECT 2023002,2,2,18,3,5
        UNION ALL SELECT 2023003,1,3,7,2,7
        UNION ALL SELECT 2023003,2,3,14,2,8
        UNION ALL SELECT 2023005,1,2,6,3,4
        UNION ALL SELECT 2023005,2,2,12,3,5
        UNION ALL SELECT 2023006,1,3,9,2,7
        UNION ALL SELECT 2023006,2,3,19,2,8
        UNION ALL SELECT 2023008,1,2,7,3,4
        UNION ALL SELECT 2023008,2,2,14,3,5
    ) AS r ON r.student_number=s.student_number AND r.old_assessment=sc.assessment_id
        AND r.course_id=s.course_id AND r.score=sc.score AND r.actor=sc.updated_by
    JOIN assessments wrong ON wrong.id=sc.assessment_id AND wrong.course_id=1
    JOIN app2_assessments fixed ON fixed.id=r.new_assessment AND fixed.course_id=r.course_id
        AND fixed.name=wrong.name AND fixed.weight=wrong.weight AND fixed.max_score=wrong.max_score
    LEFT JOIN app2_assessment_scores existing ON existing.assessment_id=fixed.id AND existing.enrollment_id=sc.student_id
    WHERE existing.assessment_id IS NULL AND sc.score BETWEEN 0 AND fixed.max_score;

    INSERT INTO app2_predictions (id,enrollment_id,target,predicted,confidence,risk,formula_score,assessment_pct,blend_weight,model_label,run_by,created_at)
        SELECT id,student_id,target,predicted,confidence,risk,formula_score,assessment_pct,blend_weight,model_label,run_by,created_at FROM predictions;
    INSERT INTO app2_accuracy_records (id,enrollment_id,course_id,term,predicted,actual,is_demo,created_at)
        SELECT ar.id,e.id,ar.course_id,ar.term,ar.predicted,ar.actual,ar.is_demo,ar.created_at
        FROM accuracy_records ar LEFT JOIN app2_enrollments e ON e.student_id=ar.student_id AND e.course_id=ar.course_id;
    INSERT INTO app2_interventions (id,enrollment_id,user_id,text,created_at)
        SELECT id,student_id,user_id,text,created_at FROM interventions;
    INSERT INTO app2_advisor_plans (id,enrollment_id,user_id,passages,status,created_at)
        SELECT id,student_id,user_id,passages,status,created_at FROM advisor_plans;
    INSERT INTO app2_alerts_sent (enrollment_id,sent_by,sent_at)
        SELECT student_id,sent_by,sent_at FROM alerts_sent;
    -- There was no exact prediction ID on original feedback; preserve its original values honestly.
    INSERT INTO app2_legacy_feedback (id,student_id,user_id,author_name,accuracy,useful,comments,created_at)
        SELECT id,student_id,user_id,author_name,accuracy,useful,comments,created_at FROM feedback;
    INSERT INTO app2_reports (id,type,course_id,user_id,created_at)
        SELECT id,type,course_id,user_id,created_at FROM reports;

    -- Verify all original records are accounted for before marking this copy ready.
    IF (SELECT COUNT(*) FROM app2_courses) <> (SELECT COUNT(*) FROM courses)
        OR (SELECT COUNT(*) FROM app2_instructor_courses) <> (SELECT COUNT(*) FROM instructor_courses)
        OR (SELECT COUNT(*) FROM app2_students) <> (SELECT COUNT(*) FROM students)
        OR (SELECT COUNT(*) FROM app2_enrollments) < (SELECT COUNT(*) FROM students)
        OR (SELECT COUNT(*) FROM app2_engagement_weekly) <> (SELECT COUNT(*) FROM engagement_weekly)
        OR (SELECT COUNT(*) FROM app2_assessments) <> (SELECT COUNT(*) FROM assessments)
        OR EXISTS (SELECT 1 FROM assessment_scores sc
            LEFT JOIN app2_assessment_scores target ON target.assessment_id=sc.assessment_id AND target.enrollment_id=sc.student_id
            LEFT JOIN app2_assessment_conflicts archive ON archive.assessment_id=sc.assessment_id AND archive.student_id=sc.student_id
            WHERE target.assessment_id IS NULL AND archive.assessment_id IS NULL)
        OR (SELECT COUNT(*) FROM app2_predictions) <> (SELECT COUNT(*) FROM predictions)
        OR (SELECT COUNT(*) FROM app2_accuracy_records) <> (SELECT COUNT(*) FROM accuracy_records)
        OR (SELECT COUNT(*) FROM app2_interventions) <> (SELECT COUNT(*) FROM interventions)
        OR (SELECT COUNT(*) FROM app2_advisor_plans) <> (SELECT COUNT(*) FROM advisor_plans)
        OR (SELECT COUNT(*) FROM app2_alerts_sent) <> (SELECT COUNT(*) FROM alerts_sent)
        OR (SELECT COUNT(*) FROM app2_legacy_feedback) <> (SELECT COUNT(*) FROM feedback)
        OR (SELECT COUNT(*) FROM app2_reports) <> (SELECT COUNT(*) FROM reports)
        OR EXISTS (SELECT 1 FROM accuracy_records ar JOIN app2_accuracy_records v ON v.id=ar.id
            WHERE ar.student_id IS NOT NULL AND v.enrollment_id IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Copy verification failed. Transaction rolled back; original data unchanged.';
    END IF;
    INSERT INTO app2_upgrade_state (id,schema_version) VALUES (1,2);
    COMMIT;
    SELECT 'READY - Database upgrade completed; original tables unchanged.' AS upgrade_status;
END$$
CALL app2_copy_academic_data()$$
DROP PROCEDURE IF EXISTS app2_copy_academic_data$$
DELIMITER ;

-- A row (1,2,...) means the new app2 schema is ready.
SELECT id,schema_version,completed_at FROM app2_upgrade_state WHERE id=1;
