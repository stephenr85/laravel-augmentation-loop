<?php

namespace Rushing\AugmentationLoop\Tests\Support;

use Rushing\Popcorn\Contracts\Invocable;
use Rushing\Popcorn\InvocableRegistry;
use Rushing\Popcorn\Registries\IsRegistry;
use Rushing\Popcorn\Registries\OnDuplicate;
use Rushing\Popcorn\Registries\Optionality;
use Rushing\Popcorn\Registries\RegistryArity;

/**
 * Models `rushing/audiostud` exactly: a host whose stage names are already a `music.*` prefix family,
 * declaring `music` as its root.
 *
 * The point of having this beside {@see OwnedStageRegistry} is that the root is a **prefix of names
 * that already existed**, so `music.render.midi` is the same absolute key it was when the stage lived
 * in the shared pool. A host with a true prefix family pays nothing to take its own root; one with a
 * flat vocabulary has a root stamped on and its keys move (registry-kernel ticket 41 D3/D4).
 */
#[IsRegistry(
    root: 'music',
    of: 'audiostud\'s music augmentation stages',
    arity: RegistryArity::PickOne,
    entryType: Invocable::class,
    onDuplicate: OnDuplicate::Supersede,
    optionality: Optionality::Optional,
)]
class MusicStageRegistry extends InvocableRegistry {}
