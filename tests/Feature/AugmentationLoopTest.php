<?php

use Rushing\AugmentationLoop\AugmentationLoop;
use Rushing\AugmentationLoop\FeedbackPolicy;
use Rushing\AugmentationLoop\LoopPlan;
use Rushing\AugmentationLoop\MandatoryVerdictException;
use Rushing\AugmentationLoop\Tests\Support\FakeStage;
use Rushing\Popcorn\InvocableRegistry;

beforeEach(function () {
    $this->registry = app(InvocableRegistry::class);
    $this->loop = app(AugmentationLoop::class);
});

it('drains render -> measure -> refine end-to-end with a truthful iteration log', function () {
    // A render stage that turns the intent's `error` knob into a candidate whose drift equals that knob.
    $this->registry->register(new FakeStage('render', fn (array $in) => [
        'artifact' => "mix@error={$in['error']}",
        'error' => $in['error'],
    ]));
    // Measure reads the candidate's error back out as a metric.
    $this->registry->register(new FakeStage('measure', fn (array $in) => [
        'metrics' => ['drift' => (float) $in['error']],
    ]));
    // Refine halves the error each pass — the loop should converge.
    $refine = new FakeStage('refine', fn (array $in) => [
        'intent' => ['error' => $in['intent']['error'] / 2],
    ]);
    $this->registry->register($refine);

    $plan = new LoopPlan(['render'], 'measure', 'refine');
    $policy = new FeedbackPolicy(maxIters: 5, thresholds: ['drift' => 3.0]);

    $outcome = $this->loop->run($plan, $policy, ['error' => 16.0]);

    // 16 -> 8 -> 4 -> 2 : satisfied at drift=2 on the 4th pass.
    expect($outcome->iterations())->toBe(4)
        ->and($outcome->verdict->metrics['drift'])->toBe(2.0)
        ->and($outcome->bestArtifact['artifact'])->toBe('mix@error=2')
        ->and($refine->calls)->toHaveCount(3); // refine runs between passes, not after the last

    // Honest log: each pass names the exact stages it ran, and drift strictly decreases.
    $drifts = array_map(fn ($r) => $r->metrics['drift'], $outcome->iterationLog);
    expect($drifts)->toBe([16.0, 8.0, 4.0, 2.0])
        ->and($outcome->iterationLog[0]->stagesRun)->toBe(['render', 'measure', 'refine'])
        ->and($outcome->iterationLog[3]->stagesRun)->toBe(['render', 'measure']); // last pass: no refine
});

it('keeps the best candidate monotone even when a later pass regresses', function () {
    // Error path goes 10 -> 20 -> 5: the middle pass is worse, the last is best.
    $sequence = [10.0, 20.0, 5.0];
    $this->registry->register(new FakeStage('render', function (array $in) use ($sequence) {
        $e = $sequence[$in['pass']];

        return ['artifact' => "e={$e}", 'measured' => $e];
    }));
    $this->registry->register(new FakeStage('measure', fn (array $in) => [
        'metrics' => ['drift' => (float) $in['measured']],
    ]));
    $this->registry->register(new FakeStage('refine', fn (array $in) => [
        'intent' => ['pass' => $in['intent']['pass'] + 1],
    ]));

    $plan = new LoopPlan(['render'], 'measure', 'refine');
    // No threshold reachable -> runs the full 3 passes.
    $policy = new FeedbackPolicy(maxIters: 3, thresholds: ['drift' => 0.0]);

    $outcome = $this->loop->run($plan, $policy, ['pass' => 0]);

    expect($outcome->iterations())->toBe(3)
        ->and($outcome->bestArtifact['artifact'])->toBe('e=5') // the best, not the last-run
        ->and($outcome->verdict->metrics['drift'])->toBe(5.0);

    // The regressing middle pass is never flagged best; the final improving pass is. A new incumbent
    // may be flagged more than once (pass 0 establishes it, pass 2 improves it) — what monotone means is
    // that a *worse* candidate is never kept, and the scores among best-flagged passes strictly decrease.
    expect($outcome->iterationLog[0]->best)->toBeTrue()
        ->and($outcome->iterationLog[1]->best)->toBeFalse()
        ->and($outcome->iterationLog[2]->best)->toBeTrue();

    $bestScores = array_map(fn ($r) => $r->score, array_values(array_filter($outcome->iterationLog, fn ($r) => $r->best)));
    expect($bestScores)->toBe([10.0, 5.0]);
});

it('aborts loud on a mandatory verdict', function () {
    $this->registry->register(new FakeStage('render', fn () => ['artifact' => 'x']));
    $this->registry->register(new FakeStage('measure', fn () => [
        'mandatory' => ['drift exceeds physical bound'],
        'metrics' => ['drift' => 999.0],
    ]));

    $plan = new LoopPlan(['render'], 'measure');
    $policy = new FeedbackPolicy(maxIters: 3);

    expect(fn () => $this->loop->run($plan, $policy, []))
        ->toThrow(MandatoryVerdictException::class);
});

it('degrades-not-fabricates when the sampler is unregistered (falls back to the base render)', function () {
    // Only the base render is registered; the "sampler" and "measure" names are absent.
    $this->registry->register(new FakeStage('music.render.midi', fn () => ['artifact' => 'midi-preview']));

    $plan = new LoopPlan(['music.render.midi', 'music.render.sampler'], 'music.measure', 'music.refine');
    $policy = new FeedbackPolicy(maxIters: 1);

    $outcome = $this->loop->run($plan, $policy, []);

    expect($outcome->bestArtifact['artifact'])->toBe('midi-preview')
        ->and($outcome->verdict->passes())->toBeTrue() // absent measure never fabricates a mandatory fail
        ->and($outcome->iterationLog[0]->stagesRun)->toBe([
            'music.render.midi',
            'music.render.sampler (skipped)',
            'music.measure (skipped)',
        ]);
});

it('errors hard only when no render stage is registered (no candidate to keep)', function () {
    $plan = new LoopPlan(['music.render.midi'], 'music.measure');
    $policy = new FeedbackPolicy(maxIters: 1);

    expect(fn () => $this->loop->run($plan, $policy, []))
        ->toThrow(RuntimeException::class, 'no render stage was registered');
});
