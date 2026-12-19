<?php
declare(strict_types=1);

require_once __DIR__ . '/IsolatedDatabaseTestCase.php';

final class DatabaseOperationsTest extends IsolatedDatabaseTestCase
{
    public function testCourseCrud(): void
    {
        $model = new CourseModel();
        $name = $this->fixtureName('Course');
        $id = $model->create($name);
        self::assertGreaterThan(0, $id);
        self::assertSame($name, $model->find($id)['name']);
        self::assertTrue($model->nameExists($name));
        $newName = $this->fixtureName('Renamed');
        $model->update($id, $newName);
        self::assertSame($newName, $model->find($id)['name']);
        $model->delete($id);
        self::assertNull($model->find($id));
    }

    public function testGroupCrud(): void
    {
        $model = new GroupModel();
        $name = $this->fixtureName('Group');
        $id = $model->create($name, 3, 'SWE');
        self::assertSame($name, $model->find($id)['name']);
        $newName = $this->fixtureName('New group');
        $model->update($id, $newName, 4, 'CS');
        $updated = $model->find($id);
        self::assertSame($newName, $updated['name']);
        self::assertSame(4, (int) $updated['year']);
        self::assertSame('CS', $updated['program']);
        $model->delete($id);
        self::assertNull($model->find($id));
    }

    public function testUserCrudAndPasswordHash(): void
    {
        $model = new UserModel();
        $email = $this->fixtureEmail();
        $id = $this->fixtureUser('student', $email);
        self::assertTrue($model->emailExists($email));
        $user = $model->findByEmail($email);
        self::assertSame($id, (int) $user['id']);
        self::assertTrue(password_verify('LoginTest123!', $user['password_hash']));
        $model->updateName($id, 'Renamed fixture');
        self::assertSame('Renamed fixture', $model->findByEmail($email)['name']);
        $model->updateStatus($id, 'suspended');
        self::assertSame('suspended', $model->find($id)['status']);
        $model->delete($id);
        self::assertNull($model->find($id));
    }

    public function testTwoEnrollmentsAndIndependentGrades(): void
    {
        $email = $this->fixtureEmail();
        $student = $this->fixtureStudent($email);
        $profile = new StudentModel();
        $record = $profile->find($student);
        $profile->update($student, [(int) $record['student_number'], 'Updated fixture', $email, null, null, 4, 'CS']);
        self::assertSame('Updated fixture', $profile->find($student)['name']);
        self::assertSame(4, (int) $profile->find($student)['year']);
        $course = new CourseModel();
        $a = $course->create($this->fixtureName('Course A'));
        $b = $course->create($this->fixtureName('Course B'));
        $enrollment = new EnrollmentModel();
        $ea = $enrollment->create($student, $a);
        $eb = $enrollment->create($student, $b);
        self::assertNotSame($ea, $eb);
        $enrollment->updateMetrics($ea, 3.0, 80);
        $enrollment->updateMetrics($eb, 2.0, 60);
        $enrollment->updateMetrics($ea, null, 85);
        self::assertEquals(3.0, (float) $enrollment->find($ea)['gpa']);
        self::assertEquals(85.0, (float) $enrollment->find($ea)['attendance']);
        self::assertEquals(60.0, (float) $enrollment->find($eb)['attendance']);
        $grades = new AssessmentModel();
        $term = $this->fixtureName('Term');
        $grades->saveFinalGrade($enrollment->find($ea), $term, 88);
        $grades->saveFinalGrade($enrollment->find($eb), $term, 51);
        self::assertSame(88, $grades->getFinalGrade($ea, $term));
        self::assertSame(51, $grades->getFinalGrade($eb, $term));

        $enrollment->delete($ea);
        self::assertNull($enrollment->find($ea));
        self::assertNotNull((new StudentModel())->find($student));
        self::assertNotNull($enrollment->find($eb));
        self::assertSame(51, $grades->getFinalGrade($eb, $term));
    }

    public function testDuplicateEnrollmentRejectedByDatabase(): void
    {
        $student = $this->fixtureStudent($this->fixtureEmail());
        $course = (new CourseModel())->create($this->fixtureName('Duplicate test'));
        $model = new EnrollmentModel();
        $model->create($student, $course);
        $this->expectException(PDOException::class);
        $model->create($student, $course);
    }

    public function testAssessmentCrudAndInvalidScorePreservation(): void
    {
        $student = $this->fixtureStudent($this->fixtureEmail());
        $course = (new CourseModel())->create($this->fixtureName('Assessments'));
        $enrollment = (new EnrollmentModel())->create($student, $course);
        $actor = $this->fixtureUser('admin', $this->fixtureEmail());
        $model = new AssessmentModel();
        $id = $model->create($course, 'Quiz', 25, 20);
        self::assertSame('Quiz', $model->find($id)['name']);
        $model->saveScore($id, $enrollment, $course, 15, $actor);
        try {
            $model->saveScore($id, $enrollment, $course, parse_grade('invalid', 20), $actor);
            self::fail('Invalid input must not be saved.');
        } catch (InvalidArgumentException $expected) {
            self::assertEquals(15, (float) val('SELECT score FROM app2_assessment_scores WHERE assessment_id=? AND enrollment_id=?', [$id, $enrollment]));
        }
        $model->saveScore($id, $enrollment, $course, parse_grade('0', 20), $actor);
        self::assertEquals(0, (float) val('SELECT score FROM app2_assessment_scores WHERE assessment_id=? AND enrollment_id=?', [$id, $enrollment]));
        $model->update($id, 'Updated Quiz', 20, 20);
        self::assertSame('Updated Quiz', $model->find($id)['name']);
        $model->delete($id);
        self::assertNull($model->find($id));
        self::assertSame(0, (int) val('SELECT COUNT(*) FROM app2_assessment_scores WHERE assessment_id=?', [$id]));
    }

    public function testCrossCourseScoreRejectedByForeignKey(): void
    {
        $student = $this->fixtureStudent($this->fixtureEmail());
        $courses = new CourseModel();
        $a = $courses->create($this->fixtureName('A'));
        $b = $courses->create($this->fixtureName('B'));
        $enrollment = (new EnrollmentModel())->create($student, $b);
        $actor = $this->fixtureUser('admin', $this->fixtureEmail());
        $model = new AssessmentModel();
        $id = $model->create($a, 'Quiz', 25, 20);
        $this->expectException(PDOException::class);
        $model->saveScore($id, $enrollment, $a, 10, $actor);
    }

    public function testInstructorAndStudentDataScope(): void
    {
        $studentEmail = $this->fixtureEmail();
        $otherEmail = $this->fixtureEmail();
        $student = $this->fixtureStudent($studentEmail);
        $other = $this->fixtureStudent($otherEmail);
        $courses = new CourseModel();
        $a = $courses->create($this->fixtureName('Assigned'));
        $b = $courses->create($this->fixtureName('Unassigned'));
        $teacher = $this->fixtureUser('instructor', $this->fixtureEmail());
        (new UserModel())->assignCourses($teacher, [$a]);
        $instructor = ['role' => 'instructor', 'id' => $teacher];
        $enrollments = new EnrollmentModel();
        $ea = $enrollments->create($student, $a);
        $eb = $enrollments->create($other, $b);
        $model = new StudentModel();
        self::assertTrue($courses->canManage($a, $instructor));
        self::assertFalse($courses->canManage($b, $instructor));
        self::assertNotNull($model->findVisible($ea, $instructor));
        self::assertNull($model->findVisible($eb, $instructor));
        self::assertSame([$ea], array_column($model->getAllForUser(['email' => $studentEmail, 'role' => 'student']), 'id'));
        self::assertNull($model->getForUser(['email' => $studentEmail, 'role' => 'student'], $eb));
        $admin = ['role' => 'admin'];
        self::assertNotNull($model->findVisible($eb, $admin));

        // Link a prediction and test the exact feedback ownership query.
        $actor = $this->fixtureUser('admin', $this->fixtureEmail());
        (new PredictionModel())->refresh($ea, 'Final exam', $actor);
        $prediction = (int) (new PredictionModel())->getHistory($ea)[0]['id'];
        $feedback = new FeedbackModel();
        self::assertNotNull($feedback->findVisiblePrediction($prediction, ['role' => 'student', 'email' => $studentEmail]));
        self::assertNull($feedback->findVisiblePrediction($prediction, ['role' => 'student', 'email' => $otherEmail]));
        $fid = $feedback->create($prediction, $actor, 'PHPUnit', 'Yes', 5, 'Fixture');
        self::assertSame($prediction, (int) val('SELECT prediction_id FROM app2_feedback WHERE id=?', [$fid]));
    }

    public function testDashboardLoadsForAllThreeRolesWithoutLeakingOtherRecords(): void
    {
        $courses = new CourseModel();
        $a = $courses->create($this->fixtureName('Dashboard assigned'));
        $b = $courses->create($this->fixtureName('Dashboard other'));
        $users = new UserModel();
        $admin = $this->fixtureUser('admin', $this->fixtureEmail());
        $teacher = $this->fixtureUser('instructor', $this->fixtureEmail());
        $email = $this->fixtureEmail();
        $student = $this->fixtureUser('student', $email);
        $users->assignCourses($teacher, [$a]);
        $enrollments = new EnrollmentModel();
        $ea = $enrollments->create($this->fixtureStudent($email), $a);
        $eb = $enrollments->create($this->fixtureStudent($this->fixtureEmail()), $b);
        $dashboard = new DashboardModel();
        $adminState = $dashboard->getState($users->getSessionUser($admin));
        self::assertContains($ea, array_column($adminState['students'], 'id'));
        self::assertContains($eb, array_column($adminState['students'], 'id'));
        $educatorState = $dashboard->getState($users->getSessionUser($teacher));
        self::assertSame([$ea], array_column($educatorState['students'], 'id'));
        self::assertSame([], $educatorState['users']);
        $studentState = $dashboard->getState($users->getSessionUser($student));
        self::assertSame([$ea], array_column($studentState['students'], 'id'));
        self::assertSame([], $studentState['users']);
        self::assertSame([], $studentState['audit']);
        self::assertSame([], $studentState['notifications']);
    }
}
