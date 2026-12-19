<?php
declare(strict_types=1);

class ForumController
{
    private ForumModel $model;

    public function __construct()
    {
        $this->model = new ForumModel();
    }

    public function topicSave(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $title = s_in('title', 200);
        $message = s_in('message', 10000);
        $resource = s_in('resource', 200);

        if ($title === '' || $message === '') {
            fail('Enter a discussion title and message.');
        }

        if ($resource !== '') {
            if ($u['role'] !== 'admin') {
                fail('Only administrators can attach resources.', 403);
            }

            if (!$this->model->resourceExists($resource)) {
                fail('The selected resource is no longer available.');
            }
        }

        $id = $this->model->createTopic(
            $title,
            (int) $u['id'],
            $u['name'],
            $message,
            $resource === '' ? null : $resource
        );

        (new AuditModel())->record('Forum', 'Created topic ' . $title);

        ok(['id' => $id]);
    }

    public function topicUpdate(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = (int) i_in('id');

        $topic = $this->model->findTopic($id);

        if (!$topic) {
            fail('Topic not found.', 404);
        }

        $field = s_in('field', 20);

        if ($field === 'pin') {
            $this->model->togglePin($id);

        } elseif ($field === 'lock') {
            $this->model->toggleLock($id);

        } else {
            fail('Unsupported topic update.');
        }

        (new AuditModel())->record('Forum', 'Updated topic ' . $id);

        ok();
    }

    public function topicDelete(): never
    {
        need_role(['admin']);
        need_method('POST');

        $id = (int) i_in('id');

        if (!$this->model->findTopic($id)) {
            fail('Topic not found.', 404);
        }

        $this->model->deleteTopic($id);

        (new AuditModel())->record('Forum', 'Deleted discussion topic');

        ok();
    }

    public function reply(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $topicId = (int) i_in('topic_id');
        $body = s_in('body', 10000);

        $topic = $this->model->findTopic($topicId);

        if (!$topic) {
            fail('Discussion not found.', 404);
        }

        if ($topic['locked']) {
            fail('This discussion is locked.', 409);
        }

        if ($body === '') {
            fail('Reply cannot be empty.');
        }

        $id = $this->model->addPost(
            $topicId,
            (int) $u['id'],
            $u['name'],
            $body
        );

        (new AuditModel())->record(
            'Forum',
            'Replied to discussion ' . $topicId
        );

        ok(['id' => $id]);
    }

    public function postUpdate(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $postId = (int) i_in('id');

        $post = $this->model->findPost($postId);

        if (!$post) {
            fail('Post not found.', 404);
        }

        if ($u['role'] !== 'admin' &&
            (int) $post['user_id'] !== (int) $u['id']) {
            fail('You can only edit your own posts.', 403);
        }

        $body = s_in('body', 10000);

        if ($body === '') {
            fail('Post cannot be empty.');
        }

        $this->model->updatePost(
            $postId,
            $body
        );

        (new AuditModel())->record(
            'Forum',
            'Edited forum post ' . $postId
        );

        ok();
    }

    public function postDelete(): never
    {
        $u = need_role(['admin', 'instructor']);
        need_method('POST');

        $postId = (int) i_in('id');

        $post = $this->model->findPost($postId);

        if (!$post) {
            fail('Post not found.', 404);
        }

        if ($u['role'] !== 'admin' &&
            (int) $post['user_id'] !== (int) $u['id']) {
            fail('You can only delete your own posts.', 403);
        }

        $this->model->deletePost($postId);

        (new AuditModel())->record(
            'Forum',
            'Deleted forum post ' . $postId
        );

        ok();
    }
}
