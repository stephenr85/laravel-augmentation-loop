<?php

namespace Rushing\AugmentationLoop;

use RuntimeException;

/**
 * Thrown the instant a measure stage reports a *mandatory* failure. The loop aborts loud rather than
 * quietly returning a broken candidate — a mandatory verdict is a contract violation, not a quality knob.
 * Carries the offending {@see Verdict} and the honest log of every pass up to (and including) the abort.
 */
class MandatoryVerdictException extends RuntimeException
{
    /**
     * @param  list<IterationRecord>  $iterationLog
     */
    public function __construct(
        public Verdict $verdict,
        public array $iterationLog,
    ) {
        parent::__construct('Augmentation loop aborted on mandatory verdict: '.implode('; ', $verdict->mandatory));
    }
}
