<?php
declare(strict_types=1);

class ResourceController
{
    private ResourceModel $model;

    public function __construct()
    {
        $this->model = new ResourceModel();
    }

    public function upload(): never
    {
        $u = need_role(['admin']);
        need_method('POST');

        $file = $_FILES['file'] ?? null;

        if (!is_array($file) ||
            ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
            !is_string($file['name'] ?? null) ||
            !is_string($file['tmp_name'] ?? null) ||
            !is_int($file['size'] ?? null)) {
            fail('Choose a document to upload.');
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            fail('Invalid uploaded document.');
        }

        if ($file['size'] >
            (int) cfg('upload_max_bytes', 10485760)) {
            fail('The document is larger than 10 MB.');
        }

        if ($file['size'] < 1) {
            fail('The uploaded document is empty.');
        }

        $original = basename($file['name']);

        if (mb_strlen($original) > 200) {
            fail('The document name is too long.');
        }

        $ext = strtolower(
            pathinfo($original, PATHINFO_EXTENSION)
        );

        if (!in_array($ext, ['pdf', 'docx', 'txt'], true)) {
            fail('Only PDF, DOCX and TXT documents are supported.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file(
            $file['tmp_name']
        );

        $allowedMime = [
            'pdf' => [
                'application/pdf',
                'application/x-pdf'
            ],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip'
            ],
            'txt' => [
                'text/plain'
            ]
        ];

        if (!in_array($mime, $allowedMime[$ext], true)) {
            fail(
                'The document content does not match its file extension.'
            );
        }

        $this->model->storeDocument(
            $original,
            $file['tmp_name'],
            $ext,
            $file['size'],
            (int) $u['id']
        );

        (new AuditModel())->record(
            'Resources',
            'Uploaded ' . $original
        );

        ok(['filename' => $original]);
    }

    public function delete(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = (int) i_in('id');

        $doc = $this->model->findDocument($id);

        if (!$doc) {
            fail('Document not found.', 404);
        }

        $this->model->deleteDocument(
            $id,
            $doc['stored_name']
        );

        (new AuditModel())->record(
            'Resources',
            'Deleted ' . $doc['filename']
        );

        ok();
    }

    public function passageSave(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = i_in('id');
        $title = s_in('title', 200);
        $text = s_in('text', 10000);

        if ($title === '' || $text === '') {
            fail('Enter both a passage source and its text.');
        }

        if ($id !== null) {

            if (!$this->model->findPassage($id)) {
                fail('Passage not found.', 404);
            }

            $this->model->updatePassage(
                $id,
                $title,
                $text
            );

        } else {

            $id = $this->model->createPassage(
                $title,
                $text
            );
        }

        (new AuditModel())->record(
            'Resources',
            'Saved advisor passage ' . $title
        );

        ok(['id' => $id]);
    }

    public function passageDelete(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = (int) i_in('id');

        if (!$this->model->findPassage($id)) {
            fail('Passage not found.', 404);
        }

        $this->model->deletePassage($id);

        (new AuditModel())->record(
            'Resources',
            'Deleted advisor passage'
        );

        ok();
    }
}
