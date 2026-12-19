<?php
declare(strict_types=1);

class InterventionModel
{
    public function getForStudent(int $id): array
    {
        return rows(
            "SELECT DATE_FORMAT(i.created_at, '%d %b %Y') AS d,
             i.text, COALESCE(u.name, '(deleted user)') AS who
             FROM app2_interventions i
             LEFT JOIN users u ON u.id = i.user_id
             WHERE i.enrollment_id = ?
             ORDER BY i.id DESC",
            [$id]
        );
    }

    public function getLog(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return array_map(fn($r) => [
            'id' => (int) $r['enrollment_id'],
            'text' => $r['text'],
            'date' => $r['date'],
        ], rows(
            "SELECT enrollment_id, text,
             DATE_FORMAT(created_at, '%d %b %Y') AS date
             FROM app2_interventions
             WHERE enrollment_id IN (" . marks($ids) . ")
             ORDER BY id DESC LIMIT 500",
            $ids
        ));
    }

    public function add(int $enrollmentId, int $userId, string $text): int
    {
        return ins(
            'INSERT INTO app2_interventions (enrollment_id, user_id, text)
             VALUES (?, ?, ?)',
            [$enrollmentId, $userId, $text]
        );
    }

    public function createPlan(int $enrollmentId, int $userId, array $passages): int
    {
        return ins(
            'INSERT INTO app2_advisor_plans (enrollment_id, user_id, passages)
             VALUES (?, ?, ?)',
            [
                $enrollmentId, $userId,
                json_encode($passages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            ]
        );
    }

    public function findPlan(int $id): ?array
    {
        return row(
            'SELECT id, enrollment_id, status FROM app2_advisor_plans WHERE id = ?',
            [$id]
        );
    }

    public function resolvePlan(array $plan, int $userId, string $status, string $text): bool
    {
        $db = db();
        $db->beginTransaction();

        try {
            $result = q(
                "UPDATE app2_advisor_plans SET status = ?
                 WHERE id = ? AND status = 'generated'",
                [$status, $plan['id']]
            );

            if ($result->rowCount() === 0) {
                $db->rollBack();
                return false;
            }

            if ($status === 'accepted') {
                $this->add((int) $plan['enrollment_id'], $userId, $text);
            }

            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function retrievePlan(array $s): array
    {
        $q = mb_strtolower(implode(' ', $s['factors']) . ' ' . $s['course']);
        $scored = [];
        foreach ((new ResourceModel())->getPassages(false) as $p) {
            $words = preg_split('/\W+/', mb_strtolower($p['text']), -1, PREG_SPLIT_NO_EMPTY);
            $hits = 0;
            foreach ($words as $w) {
                if (mb_strlen($w) > 4 && str_contains($q, $w)) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scored[] = ['hits' => $hits, 'doc' => $p['doc_title'], 'text' => $p['text']];
            }
        }
        usort($scored, fn($a, $b) => $b['hits'] <=> $a['hits']);
        return array_map(fn($x) => ['doc' => $x['doc'], 'text' => $x['text']], array_slice($scored, 0, 5));
    }
}
