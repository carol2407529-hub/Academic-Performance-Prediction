<?php
declare(strict_types=1);

class SettingsModel
{
    private static ?array $cache = null;
    private static string $baseModelLabel = 'APPS-v1.2';

    public function getAll(bool $reload = false): array
    {
        if (self::$cache === null || $reload) {

            $map = [];

            foreach (rows('SELECT k, v FROM settings') as $r) {
                $map[$r['k']] = $r['v'];
            }

            self::$baseModelLabel = (string) ($map['model_label'] ?? 'APPS-v1.2');
            $strategy = PredictionStrategyFactory::create();

            self::$cache = [
                'hi' => (int) ($map['hi'] ?? 60),
                'med' => (int) ($map['med'] ?? 72),
                'days' => (int) ($map['days'] ?? 7),
                'alerts' => ($map['alerts'] ?? '1') === '1',
                'term' => (string) ($map['term'] ?? 'Fall 2026'),
                'model' => $strategy->modelLabel(self::$baseModelLabel),
                'algorithm' => $strategy->key()
            ];
        }

        return self::$cache;
    }

    public function getBaseModelLabel(): string
    {
        $this->getAll();
        return self::$baseModelLabel;
    }

    public function set(string $key, string $value): void
    {
        q(
            'INSERT INTO settings (k, v)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE v = VALUES(v)',
            [$key, $value]
        );

        self::$cache = null;
    }

    public function updateSettings(
        int $hi,
        int $med,
        int $days,
        string $term,
        bool $alerts
    ): void {
        q(
            "INSERT INTO settings (k, v)
             VALUES
                 ('hi', ?),
                 ('med', ?),
                 ('days', ?),
                 ('term', ?),
                 ('alerts', ?)
             ON DUPLICATE KEY UPDATE v = VALUES(v)",
            [
                (string) $hi,
                (string) $med,
                (string) $days,
                $term,
                $alerts ? '1' : '0'
            ]
        );

        self::$cache = null;
    }
}
