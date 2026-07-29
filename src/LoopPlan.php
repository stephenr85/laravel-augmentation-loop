<?php

namespace Rushing\AugmentationLoop;

use Rushing\Popcorn\InvocableRegistry;

/**
 * The ordered stage-name bindings the interpreter drains — nothing but names, resolved late through the
 * popcorn {@see InvocableRegistry}. The kernel never imports a stage; it asks the
 * registry for one by name, so an unregistered name simply degrades (see {@see AugmentationLoop}).
 *
 * - **renderStages**: run in order; each receives the intent merged with every prior stage's output, and
 *   the merged array is the candidate. A single-element list is the common case ("just render").
 * - **measureStage**: judges the candidate → a {@see Verdict}. Null ⇒ every candidate passes blindly.
 * - **refineStage**: given the intent + the last verdict, returns a new intent for the next pass. Null ⇒
 *   the loop is single-pass (nothing to refine toward).
 */
class LoopPlan
{
    /**
     * @param  list<string>  $renderStages  Ordered render/realize stage names (at least one).
     */
    public function __construct(
        public array $renderStages,
        public ?string $measureStage = null,
        public ?string $refineStage = null,
    ) {}

    /** @return list<string> Every stage name this plan references, deduped, in declaration order. */
    public function stageNames(): array
    {
        $names = $this->renderStages;
        if ($this->measureStage !== null) {
            $names[] = $this->measureStage;
        }
        if ($this->refineStage !== null) {
            $names[] = $this->refineStage;
        }

        return array_values(array_unique($names));
    }
}
