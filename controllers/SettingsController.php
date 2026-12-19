<?php
declare(strict_types=1);

class SettingsController
{
    private SettingsModel $model;

    public function __construct()
    {
        $this->model = new SettingsModel();
    }

    public function save(): never
    {
        need_role(['admin']);
        need_method('POST');

        $hi = i_in('hi');
        $med = i_in('med');
        $days = i_in('days');
        $term = s_in('term', 60);
        $alerts = (bool) inp('alerts');

        if ($hi === null ||
            $med === null ||
            $hi < 1 ||
            $med > 100 ||
            $hi >= $med) {
            fail(
                'Risk thresholds must be from 1 to 100, with high lower than medium.'
            );
        }

        if ($days === null || $days < 1 || $days > 365) {
            fail(
                'Alert reminder days must be between 1 and 365.'
            );
        }

        if (!in_array(
            $term,
            ['Fall 2026', 'Spring 2027'],
            true
        )) {
            fail('Choose a supported current term.');
        }

        $this->model->updateSettings(
            $hi,
            $med,
            $days,
            $term,
            $alerts
        );

        (new AuditModel())->record(
            'Settings',
            'Risk thresholds and current term updated'
        );

        ok([
            'settings' => $this->model->getAll(true)
        ]);
    }
}
