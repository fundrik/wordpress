# Testing Conventions

- `tests/unit/Integration/` is **not** a real integration-test suite.
- Tests under `tests/unit/Integration/` are isolated unit tests for classes in the `Fundrik\WordPress\Integration` namespace.
- Real integration tests that use a real WordPress runtime and database belong in `tests/integration/`.
- If `phpunit` fails because `mbstring` is missing, run PHPUnit with `php -c .tmp/php.ini vendor/bin/phpunit`.
- If another PHP-based project command fails because a required extension is missing, use `.tmp/php.ini` for that command too. For Composer scripts, set `PHPRC` to the absolute `.tmp` directory and run `composer run <script>`.
- Do not call private/protected methods via reflection in tests to force coverage.
- If target lines cannot be reached through the public API, report this explicitly and align on refactoring or coverage exclusions instead of testing internals directly.
- Test `do_action` with `Brain\Monkey\Actions\expectDone` and `apply_filters` with `Brain\Monkey\Filters\expectApplied` instead of aliasing hook functions manually.
- When tests need fake/dummy classes, create them in `tests/unit/Fixtures/` instead of declaring ad-hoc anonymous/helper classes inside test files.

# Exception Message Policy

- Keep exception message text developer-focused, concise, and in English.
- Use stable templates:
  - Validation: `<Field> must <constraint>. Given: <value>.`
  - Business rule: `Cannot <action> <entity> "<id>": <reason>.`
  - Infrastructure/read failures: `Failed to <action> <entity> "<id>".`
  - Post-action side-effect failures: `<Entity> "<id>" was <past participle>, but <side effect> failed.`
- End every exception message with a period.
- Do not build logic on `message` text.
- Use exception class as the primary discriminator.
- Add `stage`/`reason` only when there are 2+ meaningful failure branches that require different handling.
- Preserve low-level details via `previous` exceptions, not by concatenating nested messages into the top-level message.

# Exception Output and Suppression Policy

- Treat exception messages and every `previous` as diagnostic data that may contain untrusted text. Do not HTML-escape them when constructing exceptions.
- At plugin-owned output boundaries, escape HTML for its exact context. Return stable public text for unexpected REST errors while keeping the original exception in diagnostic context. Validation errors may include input values in JSON only when that is an intentional API contract; render them as text in clients.
- Before adding or changing an exception or an `ExceptionNotEscaped` suppression, trace the affected exception through callers to REST responses, admin output, hook and event consumers, logs, and public PHP functions. Recheck the affected paths when adding a caller or output boundary, including `getMessage()`, string conversion, and every `previous`.
- Suppress `WordPress.Security.EscapeOutput.ExceptionNotEscaped` only at the specific `throw` or flagged argument after its output paths are accounted for. Give a short reason beside the suppression. Do not disable the rule for a whole file or globally, and do not claim that a safe top-level message makes the `previous` chain safe.
- Keep focused tests for changed plugin-owned output boundaries: untrusted exception messages and `previous` chains must not reach unexpected REST responses or HTML. Public PHP functions may propagate exceptions to their callers; do not describe host-controlled fatal-error display as a plugin guarantee.

# Editing Conventions

- When editing files in this repository, preserve Windows line endings (`CRLF`).
- Do not add runtime no-op code like `unset( $unused )` only to silence linting for fixed callback signatures; prefer a targeted `phpcs:ignore` with a short reason instead.
- When a method overrides a parent class method or implements an interface method, add the `#[Override]` attribute.

# Docblock Conventions

- Treat docblocks as concise API reference text, not prose paragraphs.
- Keep class/interface/enum/trait summary lines as one sentence in present tense, ending with a period.
- Prefer stable summary verbs by artifact role:
  - `Represents ...` for value objects, DTOs, commands, and read models.
  - `Provides ...` for services, factories, and ports when they expose an entry point or capability.
  - `Thrown when ...` for concrete exception classes.
  - `Serves as the base exception for ...` for abstract/base exception classes.
  - `Marks ...` for exception marker interfaces.
  - `Creates ...`, `Returns ...`, `Checks ...`, `Formats ...`, `Converts ...` for methods, based on what they do.
- For port interfaces, use the standard summary wording `Provides the <inbound|outbound> port for ...`.
- In `@param`, `@return`, and `@throws` descriptions, use short noun phrases or outcome phrases, not full explanatory sentences.
- Do not start `@param`, `@return`, or `@throws` descriptions with `The`; prefer `Campaign ID.` over `The campaign ID.`.
- Prefer `ID` over `identifier` in docblocks when referring to concrete IDs or HTML `id` attributes.
- Keep tag descriptions in sentence case and end them with a period.
- For booleans in `@return`, prefer `True when ...`.
- For nullable values, prefer explicit endings such as `..., if configured.` or `..., null otherwise.`.
- For dependency `@param` docblocks, keep one-line descriptions that state the dependency role and purpose, such as `Writes structured boot-unit logs.` or `Provides registered block types.`.

# Architecture Conventions

- `Infrastructure` contains technical implementations of system ports and orchestration that should remain platform-agnostic where possible.
- `Application` contains WordPress-specific application policy and derived state.
- `Presentation` contains renderers, view models, and formatters for WordPress-facing output.
- `Integration` contains WordPress-facing adapters and wiring, including public functions, settings exposure, WordPress API hooks (`do_action`, `add_action`, `WP_*`, REST hooks, etc.), and data mapping into presentation models.
- Keep application policy out of presentation renderers; compute it in application services or mappers and pass render-ready data into presentation.
- Do not catch exceptions from `RuntimeContainer::get()` or container `make()` in public integration functions such as `fundrik_get_*`/`fundrik_the_*`; treat container access and service resolution failures as critical plugin failures.
- Port interface docblocks should use the standard wording `Provides the <inbound|outbound> port for ...` for consistency across the codebase.

# Type Boundary Conventions

- Choose validation by the input contract, not by whether the value is used later.
- Use `TypeCaster` at raw-data boundaries when the contract explicitly accepts multiple scalar representations (for example, an integer or its decimal string) and needs one normalized value. Handle cast failures at that boundary.
- Use `is_*`, `instanceof`, or a shape validator when the contract requires the exact incoming type or shape, or when an invalid result selects a fallback. Do not silently accept another representation of a declared WordPress hook or filter return type.
- A strict `TypeCaster` method may also assert a type when failure must throw; prefer a direct type check when the caller branches or returns a fallback. In particular, `TypeCaster::to_string()` accepts only strings.
- Validate domain constraints separately after type normalization; a valid scalar type does not prove that an ID, amount, or other domain value is valid.

# Project Scripts

- Source of truth for runnable project commands is the `scripts` section in `composer.json` and `package.json`.
- Before running lint/tests/build/e2e/integration commands, read scripts from those files and execute via `composer run <script>` or `npm run <script>`.
