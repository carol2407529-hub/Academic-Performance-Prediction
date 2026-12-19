<?php
declare(strict_types=1);

class ImportModel
{
    public function getCourseMap(): array
    {
        $map = [];
        foreach (rows('SELECT id, name FROM app2_courses') as $c) {
            $map[$c['name']] = (int) $c['id'];
        }
        return $map;
    }

    // Separate lookup methods make validation independently testable.
    public function findStudent(int $number): ?array
    {
        return (new StudentModel())->findByNumber($number);
    }

    public function findEnrollment(int $studentId, int $courseId): ?array
    {
        return (new EnrollmentModel())->findForCourse($studentId, $courseId);
    }

    public function emailClash(string $email, int $studentId): bool
    {
        return (new StudentModel())->emailClash($email, $studentId) !== null;
    }

    public function findAccount(string $email): ?array
    {
        return (new UserModel())->findByEmail($email);
    }

    public function getRecent(): array
    {
        return array_map(fn($r) => [
            $r['date'], $r['type'], (string) $r['rows_stored'], (string) $r['rows_rejected']
        ], rows("SELECT DATE_FORMAT(created_at, '%d %b %Y') AS date, type, rows_stored, rows_rejected
                 FROM imports ORDER BY id DESC LIMIT 100"));
    }

    public function requiredHeaders(string $type): array
    {
        return match ($type) {
            'Grades' => ['name', 'course', 'gpa'],
            'Attendance' => ['name', 'course', 'attendance'],
            'Activities' => ['name', 'course', 'engagement'],
            'Demographics' => ['name', 'course', 'year', 'program', 'gender', 'age'],
            'Final grades' => ['course', 'final'],
            default => throw new InvalidArgumentException('Unsupported import type.'),
        };
    }

    public function validateHeaders(array $headers, string $type): void
    {
        $required = $this->requiredHeaders($type);
        if (in_array('', $headers, true) || count(array_unique($headers)) !== count($headers)) {
            throw new InvalidArgumentException('CSV contains empty or duplicate column names.');
        }
        if (in_array('id', $headers, true) && in_array('student_number', $headers, true)) {
            throw new InvalidArgumentException('Use student_number or id, not both.');
        }
        if (in_array('att', $headers, true) && in_array('attendance', $headers, true)) {
            throw new InvalidArgumentException('Use attendance or att, not both.');
        }
        $allowed = $type === 'Final grades'
            ? ['student_number', 'id', 'course', 'final']
            : ['student_number', 'id', 'name', 'email', 'course', 'gpa', 'attendance',
                'att', 'engagement', 'week', 'year', 'program', 'gender', 'age'];
        $unknown = array_diff($headers, $allowed);
        if ($unknown) {
            throw new InvalidArgumentException('Unknown CSV columns: ' . implode(', ', $unknown));
        }
        $missing = array_filter($required, fn($h) => !in_array($h, $headers, true) &&
            !($h === 'attendance' && in_array('att', $headers, true)));
        if (!in_array('student_number', $headers, true) && !in_array('id', $headers, true)) {
            $missing[] = 'student_number (or id)';
        }
        if ($missing) {
            throw new InvalidArgumentException('Missing CSV columns: ' . implode(', ', $missing));
        }
    }

    /** Read a CSV stream. Invalid row widths are retained as rejected records, not silently padded. */
    public function parseCsv($handle, string $type): array
    {
        // Microsoft Excel may write a BOM before a quoted first header.
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        $headers = fgetcsv($handle, 0, ',', '"', '');
        if (!$headers) {
            throw new InvalidArgumentException('The CSV file is empty.');
        }
        $headers = array_map(fn($h) => (string) $h, $headers);
        $headers[0] = (string) preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        foreach ($headers as $header) {
            if (!mb_check_encoding($header, 'UTF-8') || str_contains($header, "\0")) {
                throw new InvalidArgumentException('CSV headers must be valid UTF-8 text.');
            }
        }
        $headers = array_map(fn($h) => strtolower(trim($h)), $headers);
        $this->validateHeaders($headers, $type);
        $records = [];
        $line = 1;

        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if (count($cells) === 1 && trim((string) $cells[0]) === '') {
                continue;
            }
            if (count($records) >= 5000) {
                throw new InvalidArgumentException('CSV files may contain at most 5,000 data rows.');
            }
            $record = ['_row' => $line, '_problems' => []];
            if (count($cells) !== count($headers)) {
                $record['_problems'][] = 'Expected ' . count($headers) . ' columns, found ' . count($cells);
            }
            foreach ($headers as $i => $key) {
                $cell = (string) ($cells[$i] ?? '');
                if (!mb_check_encoding($cell, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $cell)) {
                    $record['_problems'][] = 'Invalid text in ' . $key;
                    $cell = '';
                }
                $record[$key] = trim($cell);
            }
            $records[] = $record;
        }
        if (!$records) {
            throw new InvalidArgumentException('CSV contains headers but no data rows.');
        }
        return $records;
    }

    public function validateRecord(array $record, string $type, array $courseMap): array
    {
        $errors = $record['_problems'] ?? [];
        if ($errors) {
            return $errors;
        }
        $number = $record['student_number'] ?? $record['id'] ?? '';
        $validNumber = preg_match('/^\d{1,10}$/', $number) && (int) $number > 0;
        if (!$validNumber) {
            $errors[] = 'Invalid student_number (or id)';
        }
        $student = $validNumber ? $this->findStudent((int) $number) : null;
        $course = $record['course'] ?? '';
        $courseId = $courseMap[$course] ?? null;
        if (!$courseId) {
            $errors[] = 'Unknown or missing course';
        }
        if ($type === 'Final grades') {
            try {
                if (parse_grade($record['final'] ?? null, 100) === null) {
                    $errors[] = 'Final grade is required; a CSV blank does not clear a grade';
                }
            } catch (InvalidArgumentException $e) {
                $errors[] = 'Final grade must be a finite number from 0 to 100';
            }
            if (!$student || !$courseId || !$this->findEnrollment((int) $student['id'], $courseId)) {
                $errors[] = 'Student is not enrolled in this course';
            }
            return $errors;
        }

        foreach ($this->requiredHeaders($type) as $field) {
            if (($record[$field] ?? '') === '' &&
                !($field === 'attendance' && ($record['att'] ?? '') !== '')) {
                $errors[] = ucfirst($field) . ' is required';
            }
        }
        if (mb_strlen($record['name'] ?? '') > 120) {
            $errors[] = 'Name is too long';
        }
        if ($student && strcasecmp($record['name'] ?? '', $student['name']) !== 0) {
            $errors[] = 'Student number belongs to a different name; edit the profile separately';
        }
        foreach (['gpa' => 4, 'attendance' => 100, 'att' => 100, 'engagement' => 100] as $field => $max) {
            if (($record[$field] ?? '') !== '') {
                try {
                    parse_grade($record[$field], (float) $max);
                } catch (InvalidArgumentException $e) {
                    $errors[] = "$field must be a finite number between 0 and $max";
                }
            }
        }

        $year = $record['year'] ?? '';
        if ($year !== '' && (!ctype_digit($year) || (int) $year < 1 || (int) $year > 7)) {
            $errors[] = 'Year must be 1-7';
        }
        $age = $record['age'] ?? '';
        if ($age !== '' && (!ctype_digit($age) || (int) $age < 16 || (int) $age > 70)) {
            $errors[] = 'Age must be 16-70';
        }
        $gender = $record['gender'] ?? '';
        if ($gender !== '' && !in_array($gender, StudentModel::GENDERS, true)) {
            $errors[] = 'Invalid gender';
        }
        if (mb_strlen($record['program'] ?? '') > 20) {
            $errors[] = 'Program is too long';
        }
        $week = $record['week'] ?? '';
        if ($week !== '' && (!ctype_digit($week) || (int) $week < 1 || (int) $week > 52)) {
            $errors[] = 'Week must be 1-52';
        }
        if ($week !== '' && ($record['engagement'] ?? '') === '') {
            $errors[] = 'Week requires an engagement value';
        }

        $email = strtolower($record['email'] ?? '');
        if ($email !== '') {
            if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !valid_email($email)) {
                $errors[] = 'Invalid university email';
            } else {
                if ($this->emailClash($email, (int) ($student['id'] ?? 0))) {
                    $errors[] = 'Email already belongs to another student';
                }
                if ($student && !empty($student['email']) && strcasecmp($email, $student['email']) !== 0) {
                    $errors[] = 'Student already has a different email; change it in Users first';
                }
                $account = $this->findAccount($email);
                if ($account && $account['role'] !== 'student') {
                    $errors[] = 'Email is used by a non-student account';
                }
            }
        }
        return array_values(array_unique($errors));
    }

    public function validateRows(array $records, string $type, array $courseMap): array
    {
        $valid = [];
        $rejected = [];
        $seenEnrollments = [];
        $seenEmails = [];
        $seenProfiles = [];

        foreach ($records as $record) {
            $number = (string) (int) ($record['student_number'] ?? $record['id'] ?? 0);
            $courseId = $courseMap[$record['course'] ?? ''] ?? 0;
            $pair = $number . ':' . $courseId;
            $problems = $this->validateRecord($record, $type, $courseMap);
            if (isset($seenEnrollments[$pair])) {
                $problems[] = 'Duplicate student/course enrollment in this file';
            }

            $email = strtolower($record['email'] ?? '');
            if ($type !== 'Final grades') {
                if ($email !== '' && isset($seenEmails[$email]) && $seenEmails[$email] !== $number) {
                    $problems[] = 'Duplicate email belongs to another student number in this file';
                }
                // Repeated student numbers in different courses are valid only if shared profile values agree.
                $profile = $seenProfiles[$number] ?? [];
                foreach (['name', 'email', 'gender', 'age', 'year', 'program'] as $field) {
                    $value = $record[$field] ?? '';
                    if ($value === '') {
                        continue;
                    }
                    $normalized = in_array($field, ['age', 'year'], true) ? (string) (int) $value : mb_strtolower($value);
                    if (isset($profile[$field]) && $profile[$field] !== $normalized) {
                        $problems[] = 'Conflicting ' . $field . ' for this student number in the file';
                    }
                    $profile[$field] = $normalized;
                }
            }

            if ($problems) {
                $rejected[] = ['row' => $record['_row'], 'problems' => array_values(array_unique($problems))];
                continue;
            }
            $seenEnrollments[$pair] = true;
            if ($type !== 'Final grades') {
                $seenProfiles[$number] = $profile;
                if ($email !== '') {
                    $seenEmails[$email] = $number;
                }
            }
            unset($record['_problems']);
            $valid[] = $record;
        }
        return ['valid' => $valid, 'rejected' => $rejected];
    }

    public function storeStudent(array $record, int $courseId, int $actorId): ?array
    {
        $number = (int) ($record['student_number'] ?? $record['id']);
        $student = $this->findStudent($number);
        $studentModel = new StudentModel();
        $enrollmentModel = new EnrollmentModel();

        $name = $student['name'] ?? $record['name'];
        $email = strtolower($record['email'] ?? '');
        $profileEmail = $email !== '' ? $email : ($student['email'] ?? null);
        $gender = ($record['gender'] ?? '') !== '' ? $record['gender'] : ($student['gender'] ?? null);
        $age = ($record['age'] ?? '') !== '' ? (int) $record['age'] : ($student['age'] ?? null);
        $year = ($record['year'] ?? '') !== '' ? (int) $record['year'] : (int) ($student['year'] ?? 3);
        $program = ($record['program'] ?? '') !== '' ? $record['program'] : ($student['program'] ?? 'SWE');
        $profile = [$number, $name, $profileEmail, $gender, $age, $year, $program];

        if (!$student) {
            $studentId = $studentModel->create($profile);
        } else {
            $studentId = (int) $student['id'];
            $studentModel->update($studentId, $profile);
        }
        $enrollment = $enrollmentModel->findForCourse($studentId, $courseId);
        $enrollmentId = $enrollment ? (int) $enrollment['id'] : $enrollmentModel->create($studentId, $courseId);
        $gpa = ($record['gpa'] ?? '') === '' ? null : (float) $record['gpa'];
        $att = $record['attendance'] ?? $record['att'] ?? '';
        $enrollmentModel->updateMetrics($enrollmentId, $gpa, $att === '' ? null : (float) $att);
        if (($record['engagement'] ?? '') !== '') {
            $enrollmentModel->setEngagement($enrollmentId, (float) $record['engagement'],
                ($record['week'] ?? '') !== '' ? (int) $record['week'] : null);
        }
        (new PredictionModel())->refresh($enrollmentId, 'Final exam', $actorId);

        if ($email === '') {
            return null;
        }
        $users = new UserModel();
        $existing = $this->findAccount($email);
        if (!$existing) {
            $password = temp_password();
            $users->createStudentAccount($name, $email, password_hash($password, PASSWORD_DEFAULT));
            return ['name' => $name, 'email' => $email, 'temporary_password' => $password];
        }
        if ($existing['role'] !== 'student') {
            throw new RuntimeException('Email is no longer available for a student account.');
        }
        $users->updateName((int) $existing['id'], $name);
        return null;
    }

    public function applyRows(
        string $type, string $filename, array $valid, array $rejected, array $courseMap, int $userId
    ): array {
        $db = db();
        $db->beginTransaction();
        $createdAccounts = [];
        try {
            foreach ($valid as $record) {
                $courseId = $courseMap[$record['course']];
                if ($type === 'Final grades') {
                    $student = $this->findStudent((int) ($record['student_number'] ?? $record['id']));
                    $enrollment = $student ? $this->findEnrollment((int) $student['id'], $courseId) : null;
                    if (!$enrollment) {
                        throw new RuntimeException('Enrollment no longer exists.');
                    }
                    $final = parse_grade($record['final'], 100);
                    if ($final === null) {
                        throw new RuntimeException('Final grade is required.');
                    }
                    (new AssessmentModel())->saveFinalGrade($enrollment, (new SettingsModel())->getAll()['term'],
                        (int) round($final));
                    continue;
                }
                $account = $this->storeStudent($record, $courseId, $userId);
                if ($account) {
                    $createdAccounts[] = $account;
                }
            }
            ins('INSERT INTO imports (type, filename, rows_stored, rows_rejected, user_id) VALUES (?, ?, ?, ?, ?)',
                [$type, $filename, count($valid), count($rejected), $userId]);
            foreach ($rejected as $r) {
                (new AuditModel())->record('Import rejected',
                    mb_substr($type . ' row ' . $r['row'] . ': ' . implode('; ', $r['problems']), 0, 500));
            }
            $db->commit();
            return $createdAccounts;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
