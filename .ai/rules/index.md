# ســـیــمـا Project Conventions

Rules discovered via `infer-conventions` skill. Each rule is path-scoped to where the pattern actually lives. Re-run the skill after significant refactoring to refresh.

## Validation & HTTP input
- [Validation entry point](validation-entry-point.md) — Inline `$this->validate()` / `$request->validate()`, no Form Request classes
- [Custom rules](validation-custom-rules.md) — No custom rule objects; inline closures or `Validator::extend()` in providers

## Controllers & routing
- [Controller shape](controller-shape.md) — Multi-method resource controllers; delegate business logic to Services
- [Response shape](response-shape.md) — `response()->json([...])` arrays, not API Resource classes

## Authorization
- [Authorization home](authorization-home.md) — Gates via closures in `AuthServiceProvider`, no Policy classes
- [Authorization call site](authorization-call-site.md) — `$this->authorize('gate.name')` in controllers

## Eloquent & models
- [Mass assignment](model-mass-assignment.md) — `$fillable` allow-lists, not `$guarded`
- [Accessors/mutators](model-accessors.md) — Legacy `getXxxAttribute()` / `setXxxAttribute()` magic methods, not the `Attribute` class

## Architecture & organization
- [Domain modules](architecture-modules.md) — Domain-specific folders under `app/Modules/` (HR, Chat, Assessment)
- [Services pattern](architecture-services.md) — Business logic in `app/Services/*`, controllers call services via constructor injection
- [Query layer](architecture-query-layer.md) — Eloquent directly in controllers; no repository or query-object layer

## Testing
- [Test framework](test-framework.md) — Pest with `RefreshDatabase` trait
- [DB reset](test-db-reset.md) — `RefreshDatabase` in base `TestCase` for isolated tests

## Dates
- [Date handling](dates.md) — `now()` helper, ISO 8601 strings for timestamps