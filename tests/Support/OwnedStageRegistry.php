<?php

namespace Rushing\AugmentationLoop\Tests\Support;

use Rushing\Popcorn\Contracts\Invocable;
use Rushing\Popcorn\InvocableRegistry;
use Rushing\Popcorn\Registries\IsRegistry;
use Rushing\Popcorn\Registries\OnDuplicate;
use Rushing\Popcorn\Registries\Optionality;
use Rushing\Popcorn\Registries\RegistryArity;

/**
 * A stand-in for what a real host looks like AFTER registry-kernel ticket 40 — an owner that declares
 * its own root and describes into the index, instead of writing into the estate-wide shared pool.
 *
 * `rushing/audiostud`'s `MusicAugmentationServiceProvider` is the live case this models: five stages,
 * all under `music.*`, moving off `popcorn.invocables` onto a declared `music` root.
 */
#[IsRegistry(
    root: 'stages',
    of: 'augmentation stages owned by a host that declares its own root',
    arity: RegistryArity::PickOne,
    entryType: Invocable::class,
    onDuplicate: OnDuplicate::Supersede,
    optionality: Optionality::Optional,
)]
class OwnedStageRegistry extends InvocableRegistry {}
