<?php

namespace Rushing\AugmentationLoop\Tests\Support;

use Rushing\Popcorn\Binding;
use Rushing\Popcorn\Contracts\Invocable;

/**
 * A trivial closure-backed {@see Invocable} for driving the kernel with fake render/measure/refine
 * stages. Records every call so a test can assert the honest iteration log against what actually ran.
 */
class FakeStage implements Invocable
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $handler
     */
    public function __construct(
        private string $name,
        private $handler,
        private Binding $binding = Binding::Local,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function binding(): Binding
    {
        return $this->binding;
    }

    public function invoke(array $input): array
    {
        $this->calls[] = $input;

        return ($this->handler)($input);
    }
}
