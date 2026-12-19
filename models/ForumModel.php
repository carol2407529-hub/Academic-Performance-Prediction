<?php
declare(strict_types=1);

class ForumModel
{
    public function getAll(): array
    {
        $topics = rows(
            'SELECT id, title, author_name, pinned,
                    locked, resource, user_id, created_at
             FROM forum_topics
             ORDER BY pinned DESC, id DESC'
        );

        foreach ($topics as &$topic) {
            $topic['id'] = (int) $topic['id'];
            $topic['pin'] = (int) $topic['pinned'];
            $topic['lock'] = (int) $topic['locked'];
            $topic['t'] = $topic['title'];
            $topic['by'] = $topic['author_name'];

            $topic['posts'] = $this->getPosts($topic['id']);
        }

        unset($topic);

        return $topics;
    }

    public function getPosts(int $topicId): array
    {
        $posts = rows(
            'SELECT id, author_name, body, user_id
             FROM forum_posts
             WHERE topic_id = ?
             ORDER BY id',
            [$topicId]
        );

        return array_map(fn($p) => [
            $p['author_name'],
            $p['body'],
            (int) $p['id'],
            (int) $p['user_id']
        ], $posts);
    }

    public function findTopic(int $id): ?array
    {
        return row(
            'SELECT id, locked FROM forum_topics WHERE id = ?',
            [$id]
        );
    }

    public function findPost(int $id): ?array
    {
        return row(
            'SELECT id, user_id FROM forum_posts WHERE id = ?',
            [$id]
        );
    }

    public function resourceExists(string $filename): bool
    {
        return (new ResourceModel())->documentExists(
            $filename
        );
    }

    public function createTopic(
        string $title,
        int $userId,
        string $authorName,
        string $message,
        ?string $resource
    ): int {
        $db = db();
        $db->beginTransaction();

        try {
            $id = ins(
                'INSERT INTO forum_topics
                 (title, user_id, author_name, resource)
                 VALUES (?, ?, ?, ?)',
                [$title, $userId, $authorName, $resource]
            );

            $this->addPost(
                $id,
                $userId,
                $authorName,
                $message
            );

            $db->commit();

            return $id;

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    public function addPost(
        int $topicId,
        int $userId,
        string $authorName,
        string $body
    ): int {
        return ins(
            'INSERT INTO forum_posts
             (topic_id, user_id, author_name, body)
             VALUES (?, ?, ?, ?)',
            [$topicId, $userId, $authorName, $body]
        );
    }

    public function togglePin(int $id): void
    {
        q(
            'UPDATE forum_topics
             SET pinned = 1 - pinned
             WHERE id = ?',
            [$id]
        );
    }

    public function toggleLock(int $id): void
    {
        q(
            'UPDATE forum_topics
             SET locked = 1 - locked
             WHERE id = ?',
            [$id]
        );
    }

    public function deleteTopic(int $id): void
    {
        q(
            'DELETE FROM forum_topics WHERE id = ?',
            [$id]
        );
    }

    public function updatePost(int $id, string $body): void
    {
        q(
            'UPDATE forum_posts
             SET body = ?, edited_at = NOW()
             WHERE id = ?',
            [$body, $id]
        );
    }

    public function deletePost(int $id): void
    {
        q(
            'DELETE FROM forum_posts WHERE id = ?',
            [$id]
        );
    }
}
