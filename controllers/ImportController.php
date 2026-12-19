<?php
declare(strict_types=1);

class ImportController
{
    private ImportModel $model;

    public function __construct()
    {
        $this->model = new ImportModel();
    }

    private function readCsv(string $type): array
    {
        $file = $_FILES['file'] ?? null;

        if (!is_array($file) ||
            ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
            !is_string($file['name'] ?? null) ||
            !is_string($file['tmp_name'] ?? null) ||
            !is_int($file['size'] ?? null) ||
            !is_uploaded_file($file['tmp_name'])) {
            fail('Choose a CSV file.');
        }

        if ($file['size'] > 2097152) {
            fail('CSV files must be 2 MB or smaller.');
        }

        if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
            fail('Upload a .csv file.');
        }

        $handle = fopen($file['tmp_name'], 'rb');
        if (!$handle) {
            fail('Could not read the uploaded CSV file.');
        }

        try {
            $records = $this->model->parseCsv($handle, $type);
        } catch (InvalidArgumentException $e) {
            fail($e->getMessage());
        } finally {
            fclose($handle);
        }
        return [
            'rows' => $records,
            'filename' => mb_substr(basename($file['name']), 0, 200),
        ];
    }

    private function prepare(): array
    {
        $type = s_in('type', 30);
        if (!in_array($type, ['Grades', 'Attendance', 'Activities', 'Demographics', 'Final grades'], true)) {
            fail('Unsupported import type.');
        }
        $csv = $this->readCsv($type);
        $courseMap = $this->model->getCourseMap();
        $result = $this->model->validateRows($csv['rows'], $type, $courseMap);
        return [
            'type' => $type,
            'filename' => $csv['filename'],
            'courseMap' => $courseMap,
            'valid' => $result['valid'],
            'rejected' => $result['rejected'],
        ];
    }

    public function preview(): never
    {
        need_role(['admin']);
        need_method('POST');
        $data = $this->prepare();

        ok([
            'valid' => count($data['valid']),
            'rejected' => $data['rejected'],
            'preview' => array_slice($data['valid'], 0, 5),
            'filename' => $data['filename'],
        ]);
    }

    public function apply(): never
    {
        $u = need_role(['admin']);
        need_method('POST');
        $data = $this->prepare();

        $accounts = $this->model->applyRows(
            $data['type'], $data['filename'], $data['valid'], $data['rejected'],
            $data['courseMap'], (int) $u['id']
        );

        (new AuditModel())->record(
            'Import',
            $data['type'] . ': stored ' . count($data['valid']) .
            ', rejected ' . count($data['rejected'])
        );

        ok([
            'stored' => count($data['valid']),
            'rejected' => array_map(fn($r) => [
                'row' => $r['row'], 'problems' => implode('; ', $r['problems'])
            ], $data['rejected']),
            'created_accounts' => $accounts,
        ]);
    }
}
