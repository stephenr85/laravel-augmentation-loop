<?php

namespace Rushing\AugmentationLoop;

use Rushing\Popcorn\InvocableRegistry;

/**
 * The domain-neutral augmentation-loop interpreter: the "deterministic-core + cacheable-AI-assets +
 * measured-refine" pattern as real code, knowing only stage *names*.
 *
 * The drain, per pass:
 *
 *   realize(renderStages) → measure(measureStage) → verdict{mandatory, advisory, metrics}
 *     mandatory        → abort loud
 *     keep best        → monotone by policy score (never returns a worse candidate)
 *     satisfied|maxIter→ stop
 *     else             → intent = refine(refineStage, intent, verdict); repeat
 *   → AugmentationOutcome{ bestArtifact, verdict, iterationLog }
 *
 * **Array protocol** (the only coupling between kernel and consumer):
 *   - a render stage receives the current intent merged with every prior render stage's output, and
 *     returns an array that is merged forward; the merged array is the candidate.
 *   - a measure stage receives the candidate and returns `{mandatory?, advisory?, metrics?}`
 *     (see {@see Verdict::fromArray()}).
 *   - a refine stage receives `{intent, verdict, metrics}` and returns `{intent}` for the next pass.
 *
 * **Degrade-not-fabricate**: a stage name the registry does not know is simply skipped (recorded as
 * `name (skipped)`), never turned into a mandatory failure. A render plan that degrades to nothing —
 * every render stage unregistered — is the one hard error, because there is no candidate to keep.
 */
class AugmentationLoop
{
    public function __construct(
        private InvocableRegistry $registry,
    ) {}

    /**
     * @param  array<string, mixed>  $intent  The opaque starting intent.
     */
    public function run(LoopPlan $plan, FeedbackPolicy $policy, array $intent): AugmentationOutcome
    {
        /** @var array<string, mixed>|null $best */
        $best = null;
        $bestScore = INF;
        $bestVerdict = Verdict::degraded('no candidate produced');
        /** @var list<IterationRecord> $log */
        $log = [];

        $maxIters = $policy->maxIters();

        for ($iter = 0; $iter < $maxIters; $iter++) {
            $stagesRun = [];

            $candidate = $this->realize($plan->renderStages, $intent, $stagesRun);
            $verdict = $this->measure($plan->measureStage, $candidate, $stagesRun);

            if (! $verdict->passes()) {
                $log[] = new IterationRecord($iter, $stagesRun, $verdict->metrics, INF, false);

                throw new MandatoryVerdictException($verdict, $log);
            }

            $score = $policy->score($verdict->metrics);
            $isBest = $best === null || $policy->isBetter($score, $bestScore);

            if ($isBest) {
                $best = $candidate;
                $bestScore = $score;
                $bestVerdict = $verdict;
            }

            // Decide termination before logging, so a pass that refines records the refine it ran.
            $stop = $policy->satisfied($verdict->metrics)
                || $iter === $maxIters - 1
                || $plan->refineStage === null;

            if (! $stop) {
                $intent = $this->refine($plan->refineStage, $intent, $verdict, $stagesRun);
            }

            $log[] = new IterationRecord($iter, $stagesRun, $verdict->metrics, $score, $isBest);

            if ($stop) {
                break;
            }
        }

        return new AugmentationOutcome($best ?? [], $bestVerdict, $log);
    }

    /**
     * Run the render stages in order, threading each stage's output forward. An unregistered render stage
     * degrades (skipped, logged) rather than aborting. Requires at least one render stage to actually run.
     *
     * @param  list<string>  $renderStages
     * @param  array<string, mixed>  $intent
     * @param  list<string>  $stagesRun  (by-ref) appended with each stage's execution record
     * @return array<string, mixed>
     */
    private function realize(array $renderStages, array $intent, array &$stagesRun): array
    {
        $payload = $intent;
        $ran = 0;

        foreach ($renderStages as $name) {
            if (! $this->registry->has($name)) {
                $stagesRun[] = "{$name} (skipped)";

                continue;
            }

            $output = $this->registry->invoke($name, $payload);
            $payload = array_merge($payload, $output);
            $stagesRun[] = $name;
            $ran++;
        }

        if ($ran === 0) {
            throw new \RuntimeException(
                'Augmentation loop cannot realize: no render stage was registered ('
                .implode(', ', $renderStages).').'
            );
        }

        return $payload;
    }

    /**
     * Judge the candidate. An unregistered (or absent) measure stage degrades to a neutral passing
     * verdict with one advisory — it never fabricates a mandatory failure.
     *
     * @param  array<string, mixed>  $candidate
     * @param  list<string>  $stagesRun  (by-ref)
     */
    private function measure(?string $measureStage, array $candidate, array &$stagesRun): Verdict
    {
        if ($measureStage === null) {
            return Verdict::degraded('no measure stage in plan');
        }

        if (! $this->registry->has($measureStage)) {
            $stagesRun[] = "{$measureStage} (skipped)";

            return Verdict::degraded("measure stage '{$measureStage}' unreachable");
        }

        $output = $this->registry->invoke($measureStage, $candidate);
        $stagesRun[] = $measureStage;

        return Verdict::fromArray($output);
    }

    /**
     * Produce the next intent from the last verdict. An unregistered refine stage degrades to the input
     * intent verbatim (the next pass simply re-realizes the same intent).
     *
     * @param  array<string, mixed>  $intent
     * @param  list<string>  $stagesRun  (by-ref)
     * @return array<string, mixed>
     */
    private function refine(string $refineStage, array $intent, Verdict $verdict, array &$stagesRun): array
    {
        if (! $this->registry->has($refineStage)) {
            $stagesRun[] = "{$refineStage} (skipped)";

            return $intent;
        }

        $output = $this->registry->invoke($refineStage, [
            'intent' => $intent,
            'verdict' => [
                'mandatory' => $verdict->mandatory,
                'advisory' => $verdict->advisory,
                'metrics' => $verdict->metrics,
            ],
            'metrics' => $verdict->metrics,
        ]);
        $stagesRun[] = $refineStage;

        return $output['intent'] ?? $intent;
    }
}
