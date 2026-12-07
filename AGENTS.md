# AGENTS.md

## Project overview

calmPress is a content management system forked from WordPress 6.9. It aims to remain compatible with the WordPress database schema and with the public APIs used by WordPress plugins and themes.

The repository retains the WordPress development layout and much of its tooling:

- `src/` contains the source code.
- `build/` is generated distribution output.
- `tests/phpunit/` contains the PHP test suite.
- `tests/qunit/` and the browser-test directories are inherited from WordPress.
- `tools/`, `Gruntfile.js`, and related configuration provide build and development tooling.

Make changes in `src/`, not generated `build/` output, unless a task explicitly concerns generated artifacts.

## Architecture

Server-side PHP is the source of truth.

Business rules, authorization, validation, persistence, state transitions, and stable public behavior must be implemented in PHP. JavaScript, HTML, and CSS provide the required user experience and presentation; they must not be the sole implementation of essential behavior.

For interactive features, prefer a stable, tested PHP or REST API contract that supplies the UX. Avoid moving authoritative behavior into client-side code.

calmPress adds first-party functionality beyond standard WordPress, including components under `src/wp-includes/calmpress/`. These components use namespaces and typed PHP where appropriate while continuing to integrate with WordPress hooks and APIs.

## WordPress compatibility

Preserve compatibility with the WordPress 6.9 database, plugin API, and theme API unless a change explicitly intends to diverge.

When changing inherited WordPress behavior:

- Consider existing plugins and themes before changing hooks, filters, globals, database structures, function signatures, return values, or observable side effects.
- Preserve public WordPress APIs and established data formats whenever practical.
- Do not introduce unnecessary database incompatibilities.
- Keep compatibility behavior on the server side rather than relying on a particular admin UI.
- Distinguish intentional calmPress behavior from accidental divergence from WordPress.

References to WordPress are appropriate when discussing:

- WordPress API or database compatibility;
- WordPress coding standards or upstream documentation;
- wordpress.org;
- the WordPress plugin or theme repositories; or
- behavior intentionally inherited from WordPress.

Documentation for code or behavior changed or introduced by the fork should use â€œcalmPressâ€ unless it is explicitly referring to one of those WordPress contexts.

The product name is deliberately styled `calmPress`. Preserve this capitalization in documentation and use `@package calmPress` in PHP docblocks.

## Coding standards and conformance

Follow the latest official [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/) by default for new and modified code. Explicit project rules in this file and user instructions override those standards where they differ. Use the repository’s WordPress Coding Standards configuration as additional guidance, and match surrounding conventions where consistent with these rules.

In particular:

- Use tabs for indentation except where repository configuration specifies otherwise.
- Align assignment operators in consecutive related PHP assignments, following WordPress spacing conventions.
- Use `[]` notation for arrays in new PHP code, rather than `array()`.
- For new calmPress extension points, use the observer and mutator classes instead of WordPress actions and filters, unless WordPress compatibility requires the hook API.
- Always use braces for new PHP control-flow code, including templates. Do not use alternative syntax such as `if (...): ... endif;`, `foreach (...): ... endforeach;`, or `switch (...): ... endswitch;`.
- Do not declare classes or methods `final` unless a concrete design requirement justifies preventing extension.
- In calmPress-specific PHP, use the existing `calmpress` namespaces, class-file naming scheme, and autoloading structure.
- Use scalar parameter types and return types where they fit the surrounding API and do not break compatibility.
- Require callers to pass every argument explicitly. Add a parameter default only with the user's approval.
- Sanitize input, validate it on the server, escape output for its context, and enforce capabilities and nonces for privileged actions.
- When creating or adding errors to `WP_Error`, give each distinct failure its own error code. Do not group different failures under a field name or shared category code, even when their messages are similar.
- Use prepared database queries and existing WordPress database APIs.
- Do not edit bundled third-party code unless the task explicitly requires it.
- Do not hand-edit generated or minified files when a source file and build process exist.
- Use `.editorconfig` as the baseline for whitespace and line endings.
- Include `@since` in PHP docblocks for new or modified declarations, including test classes, test methods, and test helpers.
- In inherited WordPress core code, mark calmPress changes with `@since calmPress 1.0.0` so the fork-specific change is clear.
- Separate `@param`, `@return`, and `@throws` groups with blank docblock lines.
- Separate distinct sentences in explanatory comments and docblocks with a blank comment line for readability.
- Use block comments (`/* ... */`) for explanatory comments containing more than one sentence.
- Describe classes and modules by what they represent, using a noun phrase as the opening description. Describe functions and methods by the actions they perform. Do not use a list of possible actions as the primary description of a class or module.
- Describe what functions and methods do. Mention what they do not do only when that distinction explains their implemented behavior or functionality.
- Leave a blank line between preceding code and a docblock or block comment.
- Every test method must have a docblock describing the behavior being tested and an `@since` tag; a descriptive method name does not replace the docblock.
- Leave a blank line before the start of a control-flow block when it follows other statements. Do not add blank lines solely to separate closing braces. Keep `else`, `elseif`, `catch`, and `finally` attached to the preceding closing brace.
- Use ternary expressions only when the condition and both outcomes are short and easy to read; use `if` for longer cases.
- Use `snake_case` for function names in new or modified JavaScript, matching PHP function naming.
- In JavaScript, keep loops and iteration callbacks such as `forEach` focused on what is done to each item. Define utility functions outside the loop.
- In calmPress-specific modules, use `@since 1.0.0` without the product name. In inherited WordPress core files, retain `@since calmPress 1.0.0` to identify fork-specific changes.

Automated coding-standard, compatibility, and formatting tools are run only on demand. Do not run repository-wide PHP_CodeSniffer, compatibility analysis, or automated formatting unless explicitly requested.

When a conformance check is requested, keep it scoped to the relevant files where practical. Do not change unrelated code merely to make an analyzer or formatter pass.

## Testing

PHPUnit is available directly on the local development `PATH`. Run tests from the repository root with standard PHPUnit commands and switches. The root `phpunit.xml.dist` is the default configuration.

Examples:

```sh
phpunit
phpunit --filter TestName
phpunit --group group-name
phpunit --testsuite default
phpunit tests/phpunit/tests/path/to/test.php
```

Use the narrowest relevant test command during development, then expand verification in proportion to the risk of the change.

The PHPUnit bootstrap installs and manipulates a test WordPress database. Use only the dedicated disposable database configured in `wp-tests-config.php`; never point the test suite at production or shared data.

Testing priorities are:

- PHP business and domain logic;
- authorization and security rules;
- validation and error handling;
- persistence and state transitions;
- compatibility-sensitive behavior; and
- stable REST API contracts used by the UX.

Direct tests of frequently changing UX markup or decoration are generally not required. QUnit, Playwright, performance, and visual-regression infrastructure is inherited from WordPress and is not actively maintained as part of the primary calmPress testing strategy. Do not treat the presence of those tools as a requirement to add JavaScript or browser tests for ordinary calmPress changes.

Add or update PHP tests when changing stable server behavior or fixing a server-side regression.

Avoid PHPUnit assertions tied to user-facing wording unless the wording itself is a requirement. Assert behavior, error codes, and relevant data instead, so editorial changes do not require test updates.

Organize tests by the class and API they exercise, with file and class names identifying the subject. Name each test method for the API under test and the behavior it verifies, so the tested API is clear without reading the test body. Test public behavior and nontrivial protected or private methods when direct coverage is useful; visibility alone is not a reason to omit a test. Avoid tests that merely mirror trivial implementation details. Keep each class’s tests together rather than grouping unrelated APIs by the change that introduced them.

## Rules for most changes

- Inspect existing behavior, nearby code, and relevant tests before editing.
- Preserve unrelated work already present in the worktree.
- Keep changes focused on the requested behavior.
- Prefer existing calmPress and WordPress APIs over parallel abstractions.
- Keep essential behavior in PHP and expose stable server contracts to the UX.
- Maintain database, plugin, and theme compatibility unless divergence is explicit.
- Preserve existing hooks and filters; add extensibility through established WordPress patterns when needed.
- Add tests for stable server-side behavior, not transient presentation details.
- Update relevant documentation when public behavior or configuration changes.
- Do not install dependencies, rebuild generated artifacts, modify databases, or perform destructive operations unless the task requires and authorizes it.
- Report verification performed and identify anything that could not be verified.
