# Prediction, Risk and Assessment Evaluation — Engy Amr (2024/03663)

Module of the MIU Academic Performance Prediction System (APPS), SWE320 Phase 2.
This README explains the prediction design, shows the hand calculation for 82 versus 86, and lists the evidence and limitations honestly.

**Important:** the predictions are a fixed demonstration formula, not a trained machine-learning model. Nothing here claims real predictive accuracy.

## Contents

1. [Files owned](#1-files-owned)
2. [Where this module sits](#2-where-this-module-sits)
3. [The baseline formula](#3-the-baseline-formula)
4. [Confidence](#4-confidence)
5. [Assessment blend](#5-assessment-blend)
6. [Target exclusion](#6-target-exclusion)
7. [Risk boundaries](#7-risk-boundaries)
8. [The Strategy pattern: two algorithms, same inputs](#8-the-strategy-pattern-two-algorithms-same-inputs)
9. [Hand calculation: 82 versus 86](#9-hand-calculation-82-versus-86)
10. [Storing and showing predictions](#10-storing-and-showing-predictions)
11. [Demonstration script](#11-demonstration-script)
12. [Test evidence](#12-test-evidence)
13. [Review findings](#13-review-findings)
14. [Likely discussion questions](#14-likely-discussion-questions)
15. [Known limitations](#15-known-limitations)

---

## 1. Files owned

| Area | Files |
|---|---|
| Strategies | `strategies/PredictionStrategy.php` (interface), `MetricsOnlyStrategy.php`, `AssessmentWeightedStrategy.php`, `PredictionStrategyFactory.php` |
| Model | `models/PredictionModel.php` |
| Controller | `controllers/PredictionController.php` |
| Pages | `html/predictions.html`, `html/at-risk.html`, `html/my-performance.html` |
| Tests | `tests/Unit/PredictionTest.php`, `tests/Unit/RiskClassificationTest.php`, `tests/Unit/DesignPatternTest.php` |

## 2. Where this module sits

```
Predictions page -> api/index.php (predictions.run) -> PredictionController
                                                          |
                                         PredictionModel (context)
                                          |             |
                              Strategy (pure maths)   MySQL: app2_enrollments, app2_predictions
```

- `PredictionController::run` is the only API action of this module (`predictions.run`). Allowed roles: **admin and instructor**. Instructors can only predict for students in courses they manage (403 for other courses, 404 for a student outside their scope).
- The target must be `Midterm` or `Final exam`. Anything else is refused.
- A run can cover one enrollment (individual mode) or all students filtered by course and/or group (group mode). If no student matches, the server answers 404.
- Predictions are also refreshed automatically when an instructor or admin saves an assessment score (`AssessmentController::score` calls `PredictionModel::refresh` for the final exam).
- Student view (`my-performance.html`) shows the student's own predicted grade, confidence, main factors, weekly engagement and assessment scores. Students cannot run predictions.
- At-risk view (`at-risk.html`) lists High and Medium risk students with a course and risk filter. Alerts and intervention notes on that page are handled by Salma's module.

## 3. The baseline formula

The baseline predicts a final grade out of 100 from three numbers:

```
formula = round( GPA x 12  +  attendance x 0.35  +  engagement x 0.25 )
```

then the result is clamped to the range 0 to 100.

| Input | Range | Weight in the formula | Maximum contribution |
|---|---|---|---|
| GPA | 0 to 4 | x 12 | 48 |
| Attendance (%) | 0 to 100 | x 0.35 | 35 |
| Engagement (%) | 0 to 100 | x 0.25 | 25 |

The maximum raw total is 108, so very strong students are capped at 100 by the clamp. The minimum is 0. The constants are fixed choices made for the demonstration. They were not fitted to data.

## 4. Confidence

Confidence says how complete the input data is. It is not a statistical probability.

- **Complete data:** `confidence = round( 70 + (attendance + engagement) / 20 )`, clamped to 0-100.
- **Incomplete data** (any of GPA, attendance or engagement was never actually entered): confidence is fixed at **62**.

An enrollment is "incomplete" when any of its three flags `has_gpa`, `has_att`, `has_eng` is 0. The flags are set only when a real value is saved, so a default value never looks like real data.

Example: attendance 80 and engagement 70 give `70 + 150/20 = 77.5`, which rounds to **78**.

The assessment-weighted strategy uses the same confidence as the baseline. Adding assessments changes the predicted grade, not the confidence.

## 5. Assessment blend

When the student already has graded assessments, the baseline is mixed with the student's actual results so far.

1. Take every assessment that has a score (and a maximum above 0), except the target (section 6).
2. `done` = sum of their weights (percent of the course grade already completed).
3. `earned` = sum of `weight x (score / max_score)`.
4. `assessment_pct = earned / done x 100` (how well the student did on what has been graded).
5. `blend = min( 0.5 , done / 100 x 2 )`.
6. `pred = round( formula x (1 - blend) + assessment_pct x blend )`, clamped to 0-100.

If nothing is graded yet (`done = 0`), the prediction equals the baseline and the blend is 0.

How the blend grows:

| Completed weight (`done`) | Blend |
|---|---|
| 0% | 0 (baseline only) |
| 10% | 0.2 |
| 20% | 0.4 |
| 25% or more | 0.5 (the cap) |

The blend never exceeds 0.5, so graded work can pull the prediction at most halfway from the baseline. A score of **0 counts as graded** (it lowers the prediction); only a missing (NULL) score is skipped.

## 6. Target exclusion

The assessment being predicted is left out of the blend. If you are predicting the *Final exam*, a recorded Final exam score must not be used to "predict" the Final exam: that would be circular.

The strategy skips an assessment when:

- its score is missing (NULL), or
- its `max_score` is 0 or less, or
- its name equals the prediction target, compared case-insensitively (`Final exam` or `Midterm`).

The unit test proves it with a Final exam score of 0 (weight 50) in the data: the prediction is unaffected by it.

## 7. Risk boundaries

Risk is decided from the predicted grade with two thresholds stored in settings (defaults **60** and **72**):

| Predicted grade `p` | Risk |
|---|---|
| `p < 60` | High |
| `60 <= p < 72` | Medium |
| `p >= 72` | Low |

The boundary values belong to the *higher* band: exactly 60 is Medium, exactly 72 is Low. The Settings page requires the high threshold to be lower than the medium threshold. The comparison also accepts decimals, so 59.99 is High.

## 8. The Strategy pattern: two algorithms, same inputs

Both algorithms implement the interface `PredictionStrategy` with one method, `calculate(gpa, att, eng, incomplete, assessments, target)`, and return the same keys: `pred`, `confidence`, `formula`, `assessment_pct`, `blend`, `completed_weight`. Strategies are pure calculations and never touch the database.

| Strategy | Key | Label | What it does |
|---|---|---|---|
| `MetricsOnlyStrategy` | `metrics_only` | `APPS-metrics-only-v1` | Baseline only |
| `AssessmentWeightedStrategy` | `assessment_weighted` (default) | default model label from settings | Baseline blended with graded assessments |

- `PredictionModel` is the context: it holds one strategy and calls it. `setStrategy()` swaps it at run time.
- `PredictionStrategyFactory::create()` chooses the strategy from `config.php` (`prediction_algorithm`). An unknown name throws an `InvalidArgumentException`.
- To switch the whole application, change one line in `config.php` (see `DESIGN_PATTERNS.md`). Old prediction history keeps the label of the algorithm used at that time.

Why this design: a third algorithm (for example a trained model later) only needs a new class and one line in the factory. The model, controller and pages do not change.

## 9. Hand calculation: 82 versus 86

Same student, same inputs for both strategies:

- GPA = 3.0, attendance = 80, engagement = 70, data complete
- Quiz: 18 out of 20, weight 25
- Final exam: 0 out of 100, weight 50 (this is the target)
- Homework: not graded, weight 25
- Target = Final exam

### Strategy A: metrics only

```
3.0 x 12   = 36.0
80  x 0.35 = 28.0
70  x 0.25 = 17.5
sum        = 81.5   ->  round  ->  82
```

**Prediction = 82.** Confidence: `70 + (80 + 70)/20 = 77.5 -> 78`. Risk: 82 is at least 72, so **Low**.

### Strategy B: assessment-weighted

1. Baseline from above: `formula = 82`.
2. Which assessments count?
   - Quiz: graded, not the target -> counts.
   - Final exam: it is the target -> **excluded** (its 0 is ignored).
   - Homework: no score -> **skipped**.
3. `done = 25`, `earned = 25 x (18/20) = 22.5`.
4. `assessment_pct = 22.5 / 25 x 100 = 90`.
5. `blend = min(0.5, 25/100 x 2) = min(0.5, 0.5) = 0.5`.
6. `pred = round( 82 x (1 - 0.5) + 90 x 0.5 ) = round(41 + 45) = 86`.

**Prediction = 86.** Confidence stays 78. Risk: **Low**.

### Why the two differ

The baseline sees only habits (GPA, attendance, engagement) and predicts 82. The student has actually scored 90% on the graded work, which is above the baseline, so the blend raises the prediction by 4 points to 86. If the student had scored badly on the quiz, the blend would lower it instead.

### Extra check (zero counts as graded)

Quiz 0 out of 20, weight 25: `assessment_pct = 0`, `blend = 0.5`, `pred = round(82 x 0.5 + 0 x 0.5) = 41`. This is also a unit test.

## 10. Storing and showing predictions

- Every run **inserts a row** in `app2_predictions` (enrollment, target, predicted, confidence, risk, formula score, assessment percent, blend weight, model label, who ran it, time). The history is kept, so earlier runs are never overwritten. `getHistory` returns the latest 20 for an enrollment.
- Only when the target is **Final exam** does the run also update the current `predicted` and `confidence` stored on the enrollment. These cached values feed the dashboards and the student page. A Midterm run is saved in history without changing the cached final prediction.
- Each run is written to the audit log (for example "Ran Final exam prediction for 12 student(s)").
- The Predictions page shows the results table (GPA, attendance, engagement, predicted, confidence, risk), marks incomplete data, names the algorithm and model label, and can export the results as CSV.

## 11. Demonstration script

Set up once: start XAMPP, import `database.sql` and `seed.sql`, sign in as admin (accounts and the demo password are in the header of `seed.sql`).

### A. Two strategies, same inputs

1. Open **Predictions**, choose individual mode, pick a student, target *Final exam*, run. Note the predicted value and the model label.
2. In `config.php`, change `'prediction_algorithm'` to `'metrics_only'`, reload, run the same student again. The label changes to `APPS-metrics-only-v1` and the value changes if the student has graded assessments.
3. Switch back to `'assessment_weighted'` when finished.
4. Show the 82 versus 86 numbers with the unit test (works without a database):
   ```bash
   vendor/bin/phpunit --filter PredictionTest
   ```
   or, if PHPUnit is the bundled phar: `php tests/phpunit.phar --filter PredictionTest`.

### B. Target exclusion

1. Give a student a Quiz score and a Final exam score.
2. Predict *Final exam*, then predict *Midterm*. Explain that the Final exam score is ignored for the first and counted for the second.

### C. Risk boundaries

1. In **Settings**, show thresholds 60 and 72.
2. Change a threshold and re-run to show the risk label moves. Restore the defaults afterwards.
3. Run `php tests/phpunit.phar --filter RiskClassificationTest` to show the exact-boundary cases.

### D. At-risk page and student view

1. Open **At-risk students**, filter by risk and course.
2. Sign in as a student and open **My performance** to show the personal view and the note that predictions are estimates.

## 12. Test evidence

What the tests in this module check:

| Test | What it proves |
|---|---|
| `testBaselinePredictionAndConfidence` | 3.0 / 80 / 70 gives prediction 82, formula 82, confidence 78, no assessment percent |
| `testPredictionBounds` | all zeros gives 0; maximum inputs give 100 (clamped) |
| `testIncompleteDataLowersConfidence` | incomplete data gives confidence 62 |
| `testWeightedStrategyExcludesTargetAndUngradedAssessments` | prediction 86, assessment percent 90.0, completed weight 25.0, blend 0.5; the Final exam target and the ungraded Homework are ignored; swapping to the baseline gives 82 with blend 0.0 and the same result keys |
| `testZeroScoreCountsAsCompleted` | a score of 0 counts: prediction 41, assessment percent 0.0 |
| `testUnknownStrategyIsRejected` | the factory throws for an unknown algorithm |
| `RiskClassificationTest` (8 data sets) | 0, 59.99, 60, 71.99, 72, 100, plus custom thresholds 65/80 |
| `testDatabaseSingletonDoesNotConnectDuringUnitTests` | one shared database object, private constructor, no connection opened |
| `testConfiguredStrategyFactory` | the factory builds both strategies and the model uses the configured one |

These 16 test cases need no MySQL server.

**Archived results.** The team's bundled report (`tests/results/TEST_RESULTS.md`, run 2026-12-18, PHP 8.5.13, PHPUnit 11.5.58) records the whole suite as **78 tests, 78 passed, 0 failed, 589 assertions**, and lists all 16 of these as passed.

**Fresh run: to be filled in by the module owner.** The report above has not been reproduced for this README. Run the tests and paste your own output:

```bash
bash tests/run_tests.sh --all
```

| Field | Value |
|---|---|
| Date and machine | |
| PHP and PHPUnit versions | |
| Tests / assertions / failures | |

I also recomputed the 82 and 86 examples by hand and with a short script while writing this document; both match the unit tests.

## 13. Review findings

Notes from reading the module (no code was changed):

- **Documentation and test do not fully match.** `DESIGN_PATTERNS.md` says the design-pattern test checks clone restrictions and interface implementations, but `DesignPatternTest` currently checks only object identity, the private constructor, the factory results and that no connection opens. Either extend the test or reword the document.
- **Target exclusion depends on the assessment name.** It matches the target text (`Final exam` or `Midterm`) against the assessment name. An assessment named differently (for example "Final Exam Paper") is not excluded.
- **Confidence does not reflect assessments.** Adding graded work changes the prediction but not the confidence.
- **Rounding is applied twice.** The baseline is rounded to a whole number before it is blended. In the worked example the result is 86 either way (81.5 x 0.5 + 45 = 85.75, which also rounds to 86), but in other cases the order could change the result by 1.
- **Constants are hard-coded** (12, 0.35, 0.25, 62, 70, the 0.5 cap and the factor 2). They are documented here, not configurable.
- **Calculation is duplicated** on the client for some display values (the SDD lists duplicated client/server accuracy calculations as a risk). The server is the source of truth.

## 14. Likely discussion questions

**What is the baseline?**
A fixed formula from GPA x 12, attendance x 0.35 and engagement x 0.25, rounded and limited to 0-100.

**What does confidence mean?**
How complete the data is: 62 if anything is missing, otherwise 70 plus a bonus for attendance and engagement. It is not a probability.

**Why blend at most 50%?**
So that a few graded items cannot completely override the student's overall record. The cap is reached when 25% of the course weight is graded.

**Why exclude the target assessment?**
To avoid predicting a score from itself.

**Why is 0 treated differently from a missing score?**
0 is a real result and lowers the prediction; a missing score means not graded yet and is skipped.

**Where exactly are the risk boundaries?**
Below 60 High, 60 up to 71.99 Medium, 72 and above Low, using the stored thresholds.

**Which design pattern is used and why?**
Strategy. The two algorithms are interchangeable behind one interface, selected by a factory, so a new algorithm needs no change elsewhere.

**Is this machine learning?**
No. Both algorithms are deterministic formulas for demonstration.

**Calculate 82 versus 86.**
See section 9.

## 15. Known limitations

- **Not a validated model.** The formula and constants were not fitted or tested against real outcomes. The SDD target of at least 15% lower error than a baseline and 80% at-risk recall (NFR7) has **not been measured**.
- **Confidence is a data-completeness indicator**, not a statistical measure.
- **Test evidence is archived, not freshly reproduced.** The SDD states that a fresh PHPUnit run in its review environment was blocked (missing PHP extensions and no MySQL server). The unit tests of this module do not need MySQL, so they can be run locally; fill in section 12 afterwards.
- **No test covers the database side of this module** (saving history rows, updating the cached prediction, the controller's role checks). Those paths are exercised only in manual or integration runs.
- **Exclusion by name only** (see section 13).
- **Prediction history stores the label of the model used**, but accuracy records are not recalculated when the strategy is switched.
- **Demo data:** `seed.sql` contains synthetic users and an invented sample of past terms for the accuracy report. Do not present them as real results.
- **Not measured:** performance for 5,000 students (NFR15), accessibility (NFR12) and cross-browser behaviour (NFR13) of the three pages.
