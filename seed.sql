-- NEW EMPTY DATABASE ONLY. Do not import this into an existing working database.
USE miu_predictor;

-- Demo password for every account below: Demo@1234.
-- Reset this password immediately on any deployment beyond a local class demo.
INSERT IGNORE INTO users (id, name, email, role, status, password_hash, study_mode, email_verified, must_change_password)
VALUES
 (1, 'Admin', 'admin@miuegypt.edu.eg', 'admin', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', NULL, 1, 0),
 (2, 'Dr. Mona Saleh', 'mona@miuegypt.edu.eg', 'instructor', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', NULL, 1, 0),
 (3, 'Dr. Hany Reda', 'hany@miuegypt.edu.eg', 'instructor', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', NULL, 1, 0),
 (4, 'Omar Hassan', 'omar@miuegypt.edu.eg', 'student', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', 'Full-time', 1, 0),    
 (5, 'Salma Adel', 'salma@miuegypt.edu.eg', 'student', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', 'Full-time', 1, 0),
 (6, 'Karim Fathy', 'karim@miuegypt.edu.eg', 'student', 'active', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', 'Full-time', 1, 0),
 (7, 'Ahmed Samir', 'ahmed@miuegypt.edu.eg', 'student', 'pending', '$2y$10$xKQSvLfDTHabKe.1a2cb/OsMT45rawnWJDw3zapdm0Gs0hJpaAK3G', 'Part-time', 0, 0);

INSERT IGNORE INTO app2_courses (id, name) VALUES
 (1, 'CSC230 Networks'), (2, 'SWE212 Algorithms'), (3, 'SWE320 Software Eng.');
INSERT IGNORE INTO app2_instructor_courses (user_id, course_id) VALUES (2, 1), (2, 3), (3, 2);

INSERT IGNORE INTO student_groups (id, name, year, program) VALUES
 (1, 'All students', NULL, NULL), (2, 'Year 3 CS', 3, 'CS'), (3, 'Year 3 SWE', 3, 'SWE');

INSERT IGNORE INTO app2_students (id, student_number, name, email, gender, age, study_mode, year, program) VALUES
 (1, 2023001, 'Omar Hassan', 'omar@miuegypt.edu.eg', 'Male', 21, 'Full-time', 3, 'CS'),
 (2, 2023002, 'Salma Adel', 'salma@miuegypt.edu.eg', 'Female', 20, 'Full-time', 3, 'SWE'),
 (3, 2023003, 'Youssef Nabil', 'youssef@miuegypt.edu.eg', 'Male', 21, 'Full-time', 3, 'SWE'),
 (4, 2023004, 'Nour Ibrahim', 'nour@miuegypt.edu.eg', 'Female', 20, 'Part-time', 3, 'CS'),
 (5, 2023005, 'Karim Fathy', 'karim@miuegypt.edu.eg', 'Male', 21, 'Full-time', 3, 'SWE'),
 (6, 2023006, 'Mariam Tarek', 'mariam@miuegypt.edu.eg', 'Female', 20, 'Full-time', 3, 'SWE'),
 (7, 2023007, 'Ahmed Samir', 'ahmed@miuegypt.edu.eg', 'Male', 22, 'Part-time', 3, 'CS'),
 (8, 2023008, 'Laila Mostafa', 'laila@miuegypt.edu.eg', 'Female', 21, 'Full-time', 3, 'SWE');

INSERT IGNORE INTO app2_enrollments (id, student_id, course_id, gpa, attendance, engagement, has_gpa, has_att, has_eng, predicted, confidence) VALUES
 (1, 1, 1, 2.10, 68, 34, 1, 1, 1, 52, 75),
 (2, 2, 2, 3.60, 94, 88, 1, 1, 1, 91, 79),
 (3, 3, 3, 2.70, 76, 55, 1, 1, 1, 66, 77),
 (4, 4, 1, 3.20, 88, 71, 1, 1, 1, 79, 78),
 (5, 5, 2, 1.90, 59, 28, 1, 1, 1, 47, 62),
 (6, 6, 3, 3.80, 97, 92, 1, 1, 1, 94, 79),
 (7, 7, 1, 2.50, 72, 49, 1, 1, 1, 61, 62),
 (8, 8, 2, 3.00, 85, 66, 1, 1, 1, 74, 78);

INSERT IGNORE INTO app2_engagement_weekly (enrollment_id, week_no, value) VALUES
 (1,1,48),(1,2,44),(1,3,40),(1,4,36),(1,5,34),(1,6,34),
 (2,1,80),(2,2,82),(2,3,85),(2,4,86),(2,5,88),(2,6,88),
 (3,1,70),(3,2,66),(3,3,62),(3,4,58),(3,5,56),(3,6,55),
 (4,1,68),(4,2,70),(4,3,69),(4,4,71),(4,5,70),(4,6,71),
 (5,1,55),(5,2,48),(5,3,40),(5,4,34),(5,5,30),(5,6,28),
 (6,1,88),(6,2,90),(6,3,91),(6,4,92),(6,5,92),(6,6,92),
 (7,1,52),(7,2,50),(7,3,50),(7,4,49),(7,5,49),(7,6,49),
 (8,1,60),(8,2,62),(8,3,64),(8,4,65),(8,5,66),(8,6,66);

INSERT IGNORE INTO app2_assessments (id, course_id, name, weight, max_score) VALUES
 (1,1,'Quiz 1',5,10),(2,1,'Assignment 1',10,20),(3,1,'Midterm',25,100),
 (4,2,'Quiz 1',5,10),(5,2,'Assignment 1',10,20),(6,2,'Midterm',25,100),
 (7,3,'Quiz 1',5,10),(8,3,'Assignment 1',10,20),(9,3,'Midterm',25,100);
INSERT IGNORE INTO app2_assessment_scores (assessment_id, enrollment_id, course_id, score, updated_by) VALUES
 (1,1,1,5,2),
 (2,1,1,10,2),
 (4,2,2,9,3),
 (5,2,2,18,3),
 (7,3,3,7,2),
 (8,3,3,14,2),
 (1,4,1,8,2),
 (2,4,1,16,2),
 (4,5,2,6,3),
 (5,5,2,12,3),
 (7,6,3,9,2),
 (8,6,3,19,2),
 (1,7,1,6,2),
 (2,7,1,10,2),
 (4,8,2,7,3),
 (5,8,2,14,3);

INSERT IGNORE INTO settings (k, v) VALUES
 ('hi','60'), ('med','72'), ('days','7'), ('alerts','1'), ('term','Fall 2026'), ('model_label','APPS-v1.2');

INSERT IGNORE INTO documents (id, filename) VALUES
 (1,'Academic Regulations 2025.pdf'), (2,'Student Support Guide.pdf'), (3,'Study Skills Handbook.pdf');
INSERT IGNORE INTO passages (id, doc_title, text) VALUES
 (1,'Academic Regulations 2025, section 4','Students below 75% attendance should meet the instructor in office hours and agree an attendance target for the rest of the term.'),
 (2,'Student Support Guide, tutoring services','Peer tutoring is available for CSC and SWE courses. Refer students with low quiz scores or engagement to the weekly tutoring session.'),
 (3,'Study Skills Handbook, chapter 2','Share a revision guide and a catch-up schedule when activity drops after week 4.'),
 (4,'Student Support Guide, counselling','If GPA is below 2.5, suggest academic counselling and a reduced extra-curricular load until the next assessment.'),
 (5,'Past intervention notes, Networks','Texting students after the first two absences improved Networks attendance in Fall 2025.');

INSERT IGNORE INTO forum_topics (id, title, user_id, author_name, pinned, locked, resource) VALUES
 (1,'Low attendance before midterms: what worked for you?',2,'Dr. Mona Saleh',1,0,'Student Support Guide.pdf'),
 (2,'Is the 60% risk threshold too strict for first-year courses?',3,'Dr. Hany Reda',0,0,NULL);
INSERT IGNORE INTO forum_posts (id, topic_id, user_id, author_name, body) VALUES
 (1,1,2,'Dr. Mona Saleh','Texting students after the first two absences helped a lot.'),
 (2,2,3,'Dr. Hany Reda','Should we use 55% for first-year courses?');

-- Explicit demo prediction snapshots: the cached estimates supplied by the example data.
INSERT IGNORE INTO app2_predictions
 (id, enrollment_id, target, predicted, confidence, risk, formula_score, assessment_pct, blend_weight, model_label, run_by)
SELECT id, id, 'Final exam', predicted, confidence,
 CASE WHEN predicted < 60 THEN 'High' WHEN predicted < 72 THEN 'Medium' ELSE 'Low' END,
 LEAST(100, ROUND(gpa*12 + attendance*0.35 + engagement*0.25)), NULL, 0, 'Demo seed snapshot', 1
FROM app2_enrollments WHERE id BETWEEN 1 AND 8;

INSERT IGNORE INTO app2_feedback (id, prediction_id, user_id, author_name, accuracy, useful, comments) VALUES
 (1,5,3,'Dr. Hany Reda','Yes',4,'Factors match what I see in class.'),
 (2,1,2,'Dr. Mona Saleh','Partly',3,'Attendance is right, engagement feels low.');

-- These invented Fall 2025 examples are explicitly labelled demo records.
DELETE FROM app2_accuracy_records WHERE is_demo = 1 AND term = 'Fall 2025 demo cohort (invented sample data)';
INSERT INTO app2_accuracy_records (enrollment_id, course_id, term, predicted, actual, is_demo) VALUES
 (NULL,1,'Fall 2025 demo cohort (invented sample data)',52,49,1),(NULL,1,'Fall 2025 demo cohort (invented sample data)',91,93,1),
 (NULL,1,'Fall 2025 demo cohort (invented sample data)',66,58,1),(NULL,1,'Fall 2025 demo cohort (invented sample data)',79,82,1),
 (NULL,1,'Fall 2025 demo cohort (invented sample data)',47,61,1),(NULL,1,'Fall 2025 demo cohort (invented sample data)',94,90,1),
 (NULL,1,'Fall 2025 demo cohort (invented sample data)',61,63,1),(NULL,1,'Fall 2025 demo cohort (invented sample data)',74,70,1),
 (NULL,2,'Fall 2025 demo cohort (invented sample data)',55,50,1),(NULL,2,'Fall 2025 demo cohort (invented sample data)',88,85,1),
 (NULL,2,'Fall 2025 demo cohort (invented sample data)',70,77,1),(NULL,2,'Fall 2025 demo cohort (invented sample data)',45,41,1),
 (NULL,2,'Fall 2025 demo cohort (invented sample data)',82,79,1),(NULL,2,'Fall 2025 demo cohort (invented sample data)',63,52,1),
 (NULL,2,'Fall 2025 demo cohort (invented sample data)',96,94,1),(NULL,2,'Fall 2025 demo cohort (invented sample data)',58,66,1),
 (NULL,3,'Fall 2025 demo cohort (invented sample data)',73,75,1),(NULL,3,'Fall 2025 demo cohort (invented sample data)',49,44,1),
 (NULL,3,'Fall 2025 demo cohort (invented sample data)',85,88,1),(NULL,3,'Fall 2025 demo cohort (invented sample data)',62,71,1),
 (NULL,3,'Fall 2025 demo cohort (invented sample data)',90,87,1),(NULL,3,'Fall 2025 demo cohort (invented sample data)',57,54,1),
 (NULL,3,'Fall 2025 demo cohort (invented sample data)',68,60,1),(NULL,3,'Fall 2025 demo cohort (invented sample data)',77,80,1);

ALTER TABLE users AUTO_INCREMENT = 8;
ALTER TABLE app2_courses AUTO_INCREMENT = 4;
ALTER TABLE app2_students AUTO_INCREMENT = 9;
ALTER TABLE app2_enrollments AUTO_INCREMENT = 9;
ALTER TABLE student_groups AUTO_INCREMENT = 4;
ALTER TABLE app2_assessments AUTO_INCREMENT = 10;

INSERT INTO app2_upgrade_state (id,schema_version) VALUES (1,2)
ON DUPLICATE KEY UPDATE schema_version = VALUES(schema_version);
