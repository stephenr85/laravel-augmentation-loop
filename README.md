# rushing/laravel-augmentation-loop

An **engine-agnostic augmentation-loop kernel**: the reusable deterministic-core +
cacheable-AI-assets + measured-refine pattern. A domain-neutral interpreter drains a `LoopPlan` of
named popcorn stages (realize → measure → keep-best → refine) under a `FeedbackPolicy`, returning
an `AugmentationOutcome` with an honest iteration log. It knows only stage names, never a domain.

```bash
composer require rushing/laravel-augmentation-loop
```

The kernel, one file each under `src/`:

- `LoopPlan` — the named stages a domain supplies (as popcorn invocables);
- `AugmentationLoop` — the interpreter that drains the plan;
- `FeedbackPolicy` — when to refine, when to stop, what counts as better;
- `AugmentationOutcome` + `IterationRecord` — the honest log of what each pass did;
- `MandatoryVerdictException` — a measure stage that returns no verdict is a failure, loudly;
- `Contracts/` — the stage contracts a domain implements.

Engines keep their domain stages; this package keeps the loop. Start with
[`AGENTS.md`](AGENTS.md). Tests: `composer test`.
