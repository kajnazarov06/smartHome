---
name: solid-review
description: Review or design code against the SOLID principles (Single Responsibility, Open/Closed, Liskov Substitution, Interface Segregation, Dependency Inversion) and report prioritized, concrete refactors. Use when the user asks to check code, a class, folder, PR or design against SOLID, or asks whether a class does too much, is hard to extend, or is too coupled.
---

# SOLID Review

SOLID is a means to code that is easy to change and test, not a goal. Weigh every finding against KISS/YAGNI
(see the `dry-kiss-review` skill): an interface with one implementation and no test seam is usually noise.

## 1. Scope
- What to review: repo, folder, branch diff (`git diff main...HEAD`), or named classes.
- Skip vendor/generated code, framework boilerplate, migrations, config files.
- Start with the classes that change most (`git log --format= --name-only | sort | uniq -c | sort -rn | head -20`)
  and the largest ones — that is where SOLID problems cost money.

## 2. S — Single Responsibility
A class should have one reason to change (one actor/stakeholder it answers to).
Signals:
- Name with "And", "Manager", "Helper", "Util", "Handler" that does unrelated things.
- Methods that use disjoint subsets of properties (low cohesion); > ~7 constructor dependencies.
- Mixing layers: HTTP + business rules + persistence + external I/O + formatting in one place
  (e.g. a controller that queries, calls a device and shapes JSON).
- A change in one feature forces edits in a class owned by another.
Fix: extract by reason-to-change (service, action, client, DTO, Resource, FormRequest, policy). Don't split a cohesive
class just because it's long.

## 3. O — Open/Closed
Adding a new variant should mean adding code, not editing a central switch.
Signals:
- `switch`/`match`/`if instanceof` on a type or enum repeated in several places, each needing an edit per new case.
- Boolean/mode parameters that branch the whole behavior.
Fix: polymorphism (strategy per type, enum methods, a registry/map of handlers, Laravel container tagging).
Justified as-is: a single `match` on an enum in one place — that is the simplest correct design.

## 4. L — Liskov Substitution
Subtypes must honor the parent's/interface's contract.
Signals:
- An override throws `NotImplemented`/`LogicException`, or does nothing.
- Stricter preconditions (narrower accepted input) or weaker postconditions (different return shape, `null` where
  the parent never returns null, new exception types callers don't expect).
- Callers check `instanceof` a subtype before calling a method.
- Inheritance used only to reuse code (prefer composition/traits).
Fix: fix the hierarchy, split the interface, or replace inheritance with composition.

## 5. I — Interface Segregation
Clients shouldn't depend on methods they don't use.
Signals:
- Fat interfaces where implementers stub half the methods.
- A consumer receives a large service but calls one method of it.
Fix: split into role interfaces (`ReadsState`, `PushesAlarms`); inject the narrowest one. In PHP, an interface is
worth adding only when there are 2+ implementations or a real test/boundary seam.

## 6. D — Dependency Inversion
High-level policy shouldn't depend on low-level details; both depend on abstractions.
Signals:
- `new ConcreteClient()` / static calls / `app()` service location inside business logic.
- Domain services reading env, globals, or framework request objects directly.
- Hard-to-test code that needs real network/DB to run a unit of logic.
Fix: constructor injection (`readonly` promoted properties), bind contracts in a service provider, pass config values
in instead of reading them deep inside. In Laravel, injecting a concrete `final` class that the container can resolve
is fine when it can be faked at its boundary (e.g. `Http::fake()` for an HTTP client); don't add an interface just
for the principle.

## 7. Judge before flagging
For each candidate ask: *What concrete change or test is hard today because of this?* If you can't name one, it's
Low or not a finding. Name the cost of the fix (new classes, indirection) next to the benefit.

## 8. Report
1. **Summary**: scope covered, overall design health, top 3 refactors.
2. **Findings table**, ordered by impact:
   | # | Principle | Severity | Location (file:line) | Problem | Suggested refactor |
3. **Details** for High findings: the concrete pain (the change/test it blocks) and a short before/after sketch.
4. **Deliberately not flagged**: places that bend a principle for a good reason (simplicity, single variant,
   framework convention) and why.
5. **Next steps**: offer to apply refactors, highest value / lowest risk first.

Severity: High = blocks a likely change or makes core logic untestable, or an LSP break that causes bugs;
Medium = mixed responsibilities in a frequently changed class, repeated type switches; Low = minor coupling, naming.

## 9. Applying refactors (only if the user asks)
- One refactor at a time, behavior identical; run the test suite and linters after each.
- Prefer small moves (extract method → extract class → inject) over big rewrites.
- Summarize every changed file; never delete code without approval.
