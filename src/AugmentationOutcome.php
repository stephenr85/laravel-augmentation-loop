<?php

namespace Rushing\AugmentationLoop;

/**
 * What the drain returns: the best candidate it ever produced (monotone — never worse than a prior pass
 * by policy score), that candidate's {@see Verdict}, and the full honest {@see IterationRecord} log.
 *
 * `bestArtifact` is the opaque candidate payload (the merged render-stage output array). The kernel makes
 * no claim about its shape — the domain consumer that authored the render stages knows what lives inside.
 */
class AugmentationOutcome
{
    /**
     * @param  array<string, mixed>  $bestArtifact
     * @param  list<IterationRecord>  $iterationLog
     */
    public function __construct(
        public array $bestArtifact,
        public Verdict $verdict,
        public array $iterationLog,
    ) {}

    /** The number of drain passes that actually ran. */
    public function iterations(): int
    {
        return count($this->iterationLog);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'best_artifact' => $this->bestArtifact,
            'verdict' => [
                'mandatory' => $this->verdict->mandatory,
                'advisory' => $this->verdict->advisory,
                'metrics' => $this->verdict->metrics,
            ],
            'iteration_log' => array_map(fn (IterationRecord $r) => $r->toArray(), $this->iterationLog),
        ];
    }
}
