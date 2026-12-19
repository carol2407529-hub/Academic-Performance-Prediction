<?php
declare(strict_types=1);

class ResourceModel
{
    public function getDocuments(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'filename' => $r['filename']
        ], rows(
            'SELECT id, filename FROM documents ORDER BY id'
        ));
    }

    public function findDocument(int $id): ?array
    {
        return row(
            'SELECT id, filename, stored_name
             FROM documents WHERE id = ?',
            [$id]
        );
    }

    public function documentExists(string $filename): bool
    {
        return (bool) row(
            'SELECT id FROM documents WHERE filename = ?',
            [$filename]
        );
    }

    public function storeDocument(
        string $original,
        string $tmpName,
        string $ext,
        int $size,
        int $userId
    ): void {
        $dir = (string) cfg('storage_dir');

        if (!is_dir($dir) &&
            !mkdir($dir, 0750, true) &&
            !is_dir($dir)) {
            throw new RuntimeException(
                'Unable to create the resource storage directory.'
            );
        }

        $stored = bin2hex(random_bytes(24)) . '.' . $ext;
        $path = $dir . DIRECTORY_SEPARATOR . $stored;

        if (!move_uploaded_file($tmpName, $path)) {
            throw new RuntimeException(
                'Unable to store uploaded resource.'
            );
        }

        try {
            ins(
                'INSERT INTO documents
                 (filename, stored_name, size_bytes, uploaded_by)
                 VALUES (?, ?, ?, ?)',
                [$original, $stored, $size, $userId]
            );

        } catch (Throwable $e) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $e;
        }
    }

    public function deleteDocument(
        int $id,
        ?string $storedName
    ): void {
        q(
            'DELETE FROM documents WHERE id = ?',
            [$id]
        );

        if ($storedName) {
            $path = (string) cfg('storage_dir')
                . DIRECTORY_SEPARATOR
                . basename($storedName);

            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException(
                    'Document row was removed but its stored file could not be deleted.'
                );
            }
        }
    }

    public function getPassages(bool $newestFirst = true): array
    {
        $order = $newestFirst ? 'DESC' : 'ASC';

        return rows(
            'SELECT id, doc_title, text
             FROM passages ORDER BY id ' . $order
        );
    }

    public function findPassage(int $id): ?array
    {
        return row(
            'SELECT id, doc_title, text
             FROM passages WHERE id = ?',
            [$id]
        );
    }

    public function createPassage(
        string $title,
        string $text
    ): int {
        return ins(
            'INSERT INTO passages (doc_title, text)
             VALUES (?, ?)',
            [$title, $text]
        );
    }

    public function updatePassage(
        int $id,
        string $title,
        string $text
    ): void {
        q(
            'UPDATE passages
             SET doc_title = ?, text = ?
             WHERE id = ?',
            [$title, $text, $id]
        );
    }

    public function deletePassage(int $id): void
    {
        q(
            'DELETE FROM passages WHERE id = ?',
            [$id]
        );
    }
}
