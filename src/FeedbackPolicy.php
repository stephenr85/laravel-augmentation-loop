<?php

namespace Rushing\AugmentationLoop;

/**
 * Resolution-by-intent for the drain: how long to keep going, when the result is good enough, and how to
 * rank two candidates. Domain-neutral — it scores a flat metric map, nothing more.
 *
 * The default model is **lower-is-better** across a set of thresholded metrics: a candidate is
 * {@see satisfied()} once every thresholded metric sits at or under its ceiling, and its {@see score()}
 * (a candidate's distance from perfect) is the sum of the thresholded metric values. A caller that needs
 * a different shape passes an explicit `$scorer`.
 */
class FeedbackPolicy
{
    /**
     * @param  int  $maxIters  Hard cap on drain iterations (always ≥ 1).
     * @param  array<string, float>  $thresholds  metric-name ⇒ maximum acceptable value.
     * @param  (callable(array<string, float>): float)|null  $scorer  Ranking function; lower is better.
     *                                                                Defaults to the sum of the thresholded metric values.
     */
    public function __construct(
        public int $maxIters = 1,
        public array $thresholds = [],
        private $scorer = null,
    ) {}

    public function maxIters(): int
    {
        return max(1, $this->maxIters);
    }

    /**
     * A candidate is admissible-enough to stop early when every thresholded metric is within its ceiling.
     * With no thresholds declared the loop never terminates early on quality — it runs to `maxIters`.
     *
     * @param  array<string, float>  $metrics
     */
    public function satisfied(array $metrics): bool
    {
        if ($this->thresholds === []) {
            return false;
        }

        foreach ($this->thresholds as $metric => $ceiling) {
            if (! array_key_exists($metric, $metrics) || $metrics[$metric] > $ceiling) {
                return false;
            }
        }

        return true;
    }

    /**
     * Rank a candidate — lower is better. Default: the sum of the thresholded metrics (or, if no
     * thresholds are declared, the sum of all metrics), so the best candidate is the one nearest perfect.
     *
     * @param  array<string, float>  $metrics
     */
    public function score(array $metrics): float
    {
        if (is_callable($this->scorer)) {
            return (float) ($this->scorer)($metrics);
        }

        $keys = $this->thresholds === [] ? array_keys($metrics) : array_keys($this->thresholds);

        $sum = 0.0;
        foreach ($keys as $metric) {
            $sum += (float) ($metrics[$metric] ?? 0.0);
        }

        return $sum;
    }

    /** True when candidate score `$a` is strictly better (lower) than the incumbent best `$b`. */
    public function isBetter(float $a, float $b): bool
    {
        return $a < $b;
    }
}
