<?php

namespace Rushing\AugmentationLoop;

/**
 * One honest line of the drain's ledger: exactly which stages ran on a pass, what they measured, the
 * candidate's score, and whether it became the new best. The log is truthful by construction — a stage
 * that degraded (was skipped because unregistered) is recorded with a `(skipped)` suffix, never omitted.
 */
class IterationRecord
{
    /**
     * @param  list<string>  $stagesRun  Stage names actually executed this pass, in order; a skipped
     *                                   stage appears as `name (skipped)`.
     * @param  array<string, float>  $metrics
     */
    public function __construct(
        public int $iteration,
        public array $stagesRun,
        public array $metrics,
        public float $score,
        public bool $best,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'iteration' => $this->iteration,
            'stages_run' => $this->stagesRun,
            'metrics' => $this->metrics,
            'score' => $this->score,
            'best' => $this->best,
        ];
    }
}
