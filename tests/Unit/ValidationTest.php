<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    private function importModel(): ImportModel
    {
        // Stub only data lookups. All CSV parsing/validation is the real production code.
        return new class extends ImportModel {
            public function findStudent(int $number): ?array
            {
                return $number === 2023001
                    ? ['id' => 1, 'name' => 'Fixture Student', 'email' => 'fixture@' . cfg('email_domain')]
                    : null;
            }
            public function findEnrollment(int $studentId, int $courseId): ?array
            { return $studentId === 1 && $courseId === 1 ? ['id' => 1] : null; }
            public function emailClash(string $email, int $studentId): bool
            { return $email === 'fixture@' . cfg('email_domain') && $studentId !== 1; }
            public function findAccount(string $email): ?array
            { return $email === 'educator@' . cfg('email_domain') ? ['role' => 'instructor'] : null; }
        };
    }

    public static function validNumbers(): array
    {
        return [
            'GPA minimum' => ['0', 4.0, 0.0],
            'GPA maximum' => ['4', 4.0, 4.0],
            'GPA decimal' => ['3.75', 4.0, 3.75],
            'attendance minimum' => [0, 100.0, 0.0],
            'attendance maximum' => ['100', 100.0, 100.0],
            'assessment decimal' => ['18.5', 20.0, 18.5],
            'explicit null' => [null, 100.0, null],
            'explicit empty' => ['  ', 100.0, null],
        ];
    }

    #[DataProvider('validNumbers')]
    public function testValidNumericValues(mixed $input, float $max, ?float $expected): void
    {
        self::assertSame($expected, parse_grade($input, $max));
    }

    public static function invalidNumbers(): array
    {
        return [
            'GPA too high' => ['4.01', 4.0],
            'GPA negative' => ['-0.01', 4.0],
            'attendance too high' => [101, 100.0],
            'attendance negative' => [-1, 100.0],
            'assessment above maximum' => [21, 20.0],
            'text' => ['oops', 100.0],
            'array' => [[], 100.0],
            'boolean' => [true, 100.0],
            'infinity' => [INF, 100.0],
            'not a number' => [NAN, 100.0],
            'numeric overflow' => ['1e999', 100.0],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function testInvalidInputCannotSilentlyClearGrade(mixed $input, float $max): void
    {
        $this->expectException(InvalidArgumentException::class);
        parse_grade($input, $max);
    }

    public static function csvMetrics(): array
    {
        return [
            'valid GPA' => ['Grades', 'gpa', '3.5', true],
            'invalid GPA' => ['Grades', 'gpa', '5', false],
            'blank GPA' => ['Grades', 'gpa', '', false],
            'valid attendance' => ['Attendance', 'attendance', '100', true],
            'invalid attendance' => ['Attendance', 'attendance', '-1', false],
            'blank attendance' => ['Attendance', 'attendance', '', false],
            'valid engagement' => ['Activities', 'engagement', '0', true],
            'invalid engagement' => ['Activities', 'engagement', '101', false],
        ];
    }

    #[DataProvider('csvMetrics')]
    public function testCsvMetricValidation(string $type, string $field, string $value, bool $valid): void
    {
        $result = $this->importModel()->validateRecord(
            ['student_number' => '9000001', 'name' => 'New Fixture', 'course' => 'Networks', $field => $value],
            $type, ['Networks' => 1]
        );
        self::assertSame($valid, $result === [], implode('; ', $result));
    }

    public function testCsvRejectsMissingAndDuplicateColumns(): void
    {
        $model = $this->importModel();
        foreach ([
            ['student_number', 'name', 'gpa'],
            ['student_number', 'name', 'course', 'gpa', 'gpa'],
            ['student_number', 'id', 'name', 'course', 'gpa'],
        ] as $headers) {
            try {
                $model->validateHeaders($headers, 'Grades');
                self::fail('Invalid column set accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testDuplicateEmailAndEnrollmentAcrossCsvRows(): void
    {
        $email = 'new@' . cfg('email_domain');
        $csv = "student_number,name,email,course,gpa\n"
            . "9001,New Fixture,$email,Networks,3\n"
            . "9001,New Fixture,$email,Algorithms,3\n"
            . "9001,New Fixture,$email,Algorithms,3\n"
            . "9002,Other Fixture,$email,Networks,3\n";
        $handle = fopen('php://temp', 'w+');
        fwrite($handle, $csv);
        rewind($handle);
        $model = $this->importModel();
        try { $records = $model->parseCsv($handle, 'Grades'); }
        finally { fclose($handle); }
        $result = $model->validateRows($records, 'Grades', ['Networks' => 1, 'Algorithms' => 2]);
        self::assertCount(2, $result['valid']);
        self::assertCount(2, $result['rejected']);
    }

    public function testFinalGradeRequiresEnrollmentAndRejectsEmptyValue(): void
    {
        $model = $this->importModel();
        $record = ['student_number' => '2023001', 'course' => 'Networks', 'final' => '0'];
        $map = ['Networks' => 1, 'Algorithms' => 2];
        self::assertSame([], $model->validateRecord($record, 'Final grades', $map));
        self::assertNotEmpty($model->validateRecord(array_replace($record, ['final' => '']), 'Final grades', $map));
        self::assertNotEmpty($model->validateRecord(array_replace($record, ['course' => 'Algorithms']), 'Final grades', $map));
    }
}
