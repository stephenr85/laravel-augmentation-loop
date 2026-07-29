<?php

namespace Rushing\AugmentationLoop;

/**
 * The measured judgement of a single realized candidate, domain-neutral.
 *
 * - **mandatory**: hard failures that must abort the loop loud (empty ⇒ the candidate is admissible).
 * - **advisory**: soft notes that never block (e.g. a degraded sidecar announcing itself).
 * - **metrics**: the numeric readout the {@see FeedbackPolicy} scores and thresholds against.
 *
 * A measure stage returns a plain array; {@see Verdict::fromArray()} normalizes it so the kernel never
 * has to guess the shape a domain sidecar chose.
 */
class Verdict
{
    /**
     * @param  list<string>  $mandatory
     * @param  list<string>  $advisory
     * @param  array<string, float>  $metrics
     */
    public function __construct(
        public array $mandatory = [],
        public array $advisory = [],
        public array $metrics = [],
    ) {}

    /**
     * Normalize a measure stage's raw array output into a Verdict. Accepts `mandatory` as either a
     * list of failure messages or a bool (`true` ⇒ a single generic failure); missing keys degrade to
     * empty — never fabricated into a failure.
     *
     * @param  array<string, mixed>  $output
     */
    public static function fromArray(array $output): self
    {
        $mandatory = $output['mandatory'] ?? [];
        if (is_bool($mandatory)) {
            $mandatory = $mandatory ? ['mandatory failure'] : [];
        }

        $metrics = [];
        foreach (($output['metrics'] ?? []) as $key => $value) {
            if (is_numeric($value)) {
                $metrics[(string) $key] = (float) $value;
            }
        }

        return new self(
            mandatory: array_values(array_map('strval', (array) $mandatory)),
            advisory: array_values(array_map('strval', (array) ($output['advisory'] ?? []))),
            metrics: $metrics,
        );
    }

    /** A neutral, passing verdict — used when a measure stage is unreachable (degrade-not-fabricate). */
    public static function degraded(string $note): self
    {
        return new self(advisory: [$note]);
    }

    /** True when there are no mandatory failures — the candidate may be kept. */
    public function passes(): bool
    {
        return $this->mandatory === [];
    }
}
