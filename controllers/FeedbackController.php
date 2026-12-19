<?php
declare(strict_types=1);

class FeedbackController
{
    private FeedbackModel $model;

    public function __construct()
    {
        $this->model = new FeedbackModel();
    }

    public function save(): never
    {
        $u = need_role(['admin', 'instructor', 'student']);
        need_method('POST');

        $predictionId = i_in('prediction_id');
        if ($predictionId === null || $predictionId < 1) {
            fail('Choose a saved prediction to rate.');
        }
        $prediction = $this->model->findVisiblePrediction($predictionId, $u);
        if (!$prediction) {
            fail('Prediction not found or outside your course scope.', 404);
        }

        $accuracy = s_in('accuracy', 10);
        $useful = i_in('useful');
        $comments = s_in('comments', 5000);
        if (!in_array($accuracy, ['Yes', 'Partly', 'No'], true)) {
            fail('Choose an accuracy rating.');
        }
        if ($useful === null || $useful < 1 || $useful > 5) {
            fail('Usefulness must be between 1 and 5.');
        }
        $id = $this->model->create($predictionId, (int) $u['id'], $u['name'],
            $accuracy, $useful, $comments === '' ? null : $comments);
        (new AuditModel())->record('Feedback', 'Submitted feedback for prediction #' . $predictionId);
        ok(['id' => $id, 'prediction_id' => $predictionId]);
    }
}
