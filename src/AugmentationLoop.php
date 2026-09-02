<?php

namespace Rushing\AugmentationLoop;

use Rushing\Popcorn\Contracts\Invocable;
use Rushing\Popcorn\Laravel\PopcornManager;

/**
 * The domain-neutral augmentation-loop interpreter: the "deterministic-core + cacheable-AI-assets +
 * measured-refine" pattern as real code, knowing only stage *names*.
 *
 * The drain, per pass:
 *
 *   realize(renderStages) → measure(measureStage) → verdict{mandatory, advisory, metrics}
 *     mandatory        → abort loud
 *     keep best        → monotone by policy score (never returns a worse candidate)
 *     satisfied|maxIter|no metrics → stop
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
        private PopcornManager $popcorn,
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
            // A verdict with NO metrics (the measure stage absent or silent) has nothing to refine
            // toward: re-realizing the same intent maxIters times would burn passes and report each
            // as an iteration — so the loop stops, degrade-not-fabricate on the refine leg too.
            $stop = $policy->satisfied($verdict->metrics)
                || $verdict->metrics === []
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
     * Resolve one stage by name, or `null` when nothing answers for it.
     *
     * ## Routed through the index, not asked of a shared pool
     *
     * A stage name is a KEY, and the registry that answers is whichever owner declared a root that
     * prefixes it — found by longest prefix, with no participant naming another (registry-kernel
     * ticket 40). This kernel used to hold a `Rushing\Popcorn\InvocableRegistry` directly, which meant
     * it could only ever see stages written into the estate-wide shared pool; a host that declared its
     * own root became invisible to it.
     *
     * That failure mode was **silent**, which is why it is worth spelling out. Every caller below
     * treats an unresolvable stage as a skip — degrade-not-fabricate, deliberately — so a host
     * re-homing its stages would not have produced an error. It would have produced a loop that ran
     * zero stages and reported a clean degraded outcome. (The render leg throws on zero; the measure
     * and refine legs do not.) `rushing/audiostud` is the live case: five `music.*` stages moving off
     * `popcorn.invocables` onto a declared `music` root.
     *
     * `tryPop()` rather than `pop()` because a miss is this kernel's designed-for case. **Ambiguity
     * still throws** — `tryPop()` softens the miss and not the ambiguity, which is right: a stage name
     * two registries both claim is a wiring fault, and skipping it would hide that fault behind the
     * same degradation that hides an honest absence.
     *
     * A resolved entry that is not an {@see Invocable} throws for the SAME reason. Folding it into
     * the null return would put a wiring fault — a stage name routed to a registry holding something
     * else — down the identical path as an honest absence, which is the exact defect this method's
     * routing exists to end. Absence degrades; a wrong answer does not.
     */
    private function stage(string $name): ?Invocable
    {
        $entry = $this->popcorn->tryPop($name);

        if ($entry === null || $entry instanceof Invocable) {
            return $entry;
        }

        throw new \RuntimeException(sprintf(
            'Stage "%s" resolved to %s, which is not an Invocable — the key is routed to a registry '
            .'that does not hold stages.',
            $name,
            get_debug_type($entry),
        ));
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
            $stage = $this->stage($name);

            if ($stage === null) {
                $stagesRun[] = "{$name} (skipped)";

                continue;
            }

            $output = $stage->invoke($payload);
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

        $stage = $this->stage($measureStage);

        if ($stage === null) {
            $stagesRun[] = "{$measureStage} (skipped)";

            return Verdict::degraded("measure stage '{$measureStage}' unreachable");
        }

        $output = $stage->invoke($candidate);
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
        $stage = $this->stage($refineStage);

        if ($stage === null) {
            $stagesRun[] = "{$refineStage} (skipped)";

            return $intent;
        }

        $output = $stage->invoke([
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
