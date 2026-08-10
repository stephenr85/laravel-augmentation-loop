> You are in **rushing/laravel-augmentation-loop** — an engine-agnostic augmentation-loop kernel: the reusable deterministic-core + cacheable-AI-assets + measured-refine pattern.

A domain-neutral interpreter drains a `LoopPlan` of named popcorn stages (realize -> measure -> keep-best -> refine) under a `FeedbackPolicy`, returning an `AugmentationOutcome` with an honest iteration log. Knows only stage names, never a domain.

## Vendored family-package conventions

Any repo that vendors another family repo's code (composer `vendor/<vendor>/<pkg>/`, npm
`node_modules/<vendor>/<pkg>/`) checks that vendored repo's own `AGENTS.md` for conventions it
ships with itself before editing through into it.
