# CHANGELOG for 2.x

## [Unreleased](https://github.com/php-flasher/php-flasher/compare/v2.6.5...2.x)

### Fixed

* fix [Laravel] Print the notifications where `@flasher_render` is. The directive printed nothing and the notifications were lost. Run `php artisan view:clear` after the update, a view compiled before keeps the old directive.
* fix [Symfony] Open no session for a new visitor without notification. Each HTML page sent a session cookie to a new visitor, and a public page became private. When a cache holds a public page, a notification now waits for the next page the application renders.
* fix [Flasher] Give the script printed by `@flasher_render`, `<x-flasher />` and `flasher_render()` the nonce of the Content Security Policy. The browser refused it, and no notification was shown.
* fix [Flasher] Give the nonce on every page that prints the notifications in its template: error pages, refused forms, `excluded_paths`, and applications where `inject_assets` is `false`. A streamed page takes its notifications in the controller. In Laravel, a page that a middleware returns itself needs its `Content-Type`, and a policy set by a global middleware or by one of the `web` group is not seen: see [Placement and Caching](https://php-flasher.io/laravel/#placement).
* fix [Flasher] Add a nonce when the policy has `'strict-dynamic'`: the browser then ignores `'unsafe-inline'`.
* fix [Flasher] Add the notifications to the page itself, and to the script printed by its template. A page that holds `</head>` in a script or in a comment was broken.
* fix [Flasher] Show a notification on the page of a refused form, sent with the status 422. It waited for the next page.
* fix [Flasher] Keep a notification for the next page when Turbo loads a frame. It was lost. When your template prints the notifications, see [Hotwire / Turbo Drive](https://php-flasher.io/installation/#hotwire--turbo-drive).
* fix [Flasher] Show a message that is not valid UTF-8. The page, or the Livewire update, failed and its notifications were lost.
* fix [Flasher] Remove the `Content-Length` header when a notification is added to the page. The end of the page was cut.
* fix [Flasher] Keep each Content Security Policy of a response that has several.
* fix [Flasher] Ignore the headers `X-PHPFlasher-Script-Nonce` and `X-PHPFlasher-Style-Nonce` of the request for a page. Only a request with `X-Requested-With: XMLHttpRequest` and a Livewire update can use them, with values that are nonces.
* fix [Flasher] Mark a response `private` when a nonce is added to it or when it shows a notification, and remove its `ETag` and `Last-Modified` headers. With a notification, `max-age` becomes `no-cache`.
* fix [Symfony] Keep the options of a configuration file when another file has a `flasher` section. The second one put the default values back.
* fix [Symfony] Use the `criteria`, `presenter` and `context` of the `flasher` component. They were ignored.
* fix [Symfony] Leave the notifications to the next page when the profiler is opened on a site in a folder. The profiler showed them. If your `config/packages/flasher.yaml` lists `excluded_paths`, write there the new expressions `'#^[^?]*/_profiler(/|\?|$)#'` and `'#^[^?]*/_fragment(/|\?|$)#'`.
* fix [Symfony] Replace the parameters of a message that has no translation.
* fix [Symfony] Replace `:name` with the parameter `name` in a message that has a translation.
* fix [Symfony] Forget the notifications added without a session once the response is sent, with FrankenPHP, Swoole or RoadRunner.
* fix [Symfony] Handle the Content Security Policy of the page that follows a page that disabled it, with the same servers.
* fix [Symfony] Show the notifications added in a sub-request that has no session.
* fix [Symfony] Accept `public_path: ~`: it stands for the default value.
* fix [Flasher] Accept a `flash_bag` that is `null`: it stands for the default value.
* fix [Flasher] Show a notification that has a `view` when it is added after the template is rendered. It was lost.
* fix [Flasher] Show a notification of several hops once on each page. A page that prints the notifications in its template, or in two places, showed it twice.
* fix [Flasher] Keep the default presets (`created`, `updated`, `saved` and `deleted`) when the application defines its own, and what it does not define in one of them.
* fix [Laravel] Send the notifications of a Livewire update when the component prints them in its view. They were lost.
* fix [Laravel] Show no notification a second time on the back button with `wire:navigate`.
* fix [Laravel] Run the action of a notification once in a Livewire component after a visit with `wire:navigate`. It ran once per page visited when the pages print the notifications in their body.
* fix [Laravel] Drop a stored notification that cannot be read. Each page of the visitor failed until the end of the session.
* fix [Laravel] Run the action of a notification only in the Livewire component whose update brought it. It ran in all the components of the page that have the same name.
* fix [Laravel] Keep for the next page the notification of a Livewire component updated after another one that redirects. It was lost.
* fix [Laravel] Give the scripts for Livewire the nonce of the Content Security Policy.
* fix [Laravel] Install the package in an application that has no `web` middleware group.
* fix [Laravel] Show the notifications when the configuration was cached before the package was installed, or by an old release. Each page could fail, and `php artisan config:clear` too with Livewire.
* fix [Flasher] Show the notification of a page that Turbo loads. It went in the page that Turbo leaves, and came back there with the back button.
* fix [Flasher] Show no notification a second time on the back button with Turbo.
* fix [Flasher] Count in a `limit` the notifications that are shown, and not the ones the page already holds.
* fix [Notyf] Show the notifications after a navigation with Turbo or with `wire:navigate`. Nothing was shown once the first page had shown one.
* fix [Laravel] Show no notification of Notyf, Noty, SweetAlert or Toastr a second time on the back button with `wire:navigate`. It stayed on the page.
* fix [Flasher] Read a `flash_bag` that still has the keys `enabled` and `mapping` of v1. Each page failed with `foreach() argument must be of type array|object, bool given` ([#287](https://github.com/php-flasher/php-flasher/issues/287)). See [PR #308](https://github.com/php-flasher/php-flasher/pull/308) by [CalisServices](https://github.com/CalisServices)

### Deprecated

* [Symfony] The class `Flasher\Symfony\EventListener\WorkerListener` and the service `flasher.worker_listener`: the services of PHPFlasher are reset without them.

## [v2.6.5](https://github.com/php-flasher/php-flasher/compare/v2.6.4...v2.6.5) - 2026-12-29

### Fixed

* fix [Flasher] Escape `<` and `>` in the inline JSON payload. A message containing `<!--<script>` no longer hides the rest of the page. See [PR #303](https://github.com/php-flasher/php-flasher/pull/303) by [nurulanam](https://github.com/nurulanam)
* fix [Flasher] Remove closed notifications from the page when the visitor prefers reduced motion. They stayed there, invisible, and pushed new notifications out of place. See [PR #304](https://github.com/php-flasher/php-flasher/pull/304) by [nurulanam](https://github.com/nurulanam)
* fix [Flasher] Pass the argument to arrow functions written without parentheses in options, such as `value => value.length`. Text that only looks like a function, such as `Buy now => 50% off`, stays text. See [PR #305](https://github.com/php-flasher/php-flasher/pull/305) by [nurulanam](https://github.com/nurulanam)
* fix [Notyf] Send the `flasher:notyf:click` and `flasher:notyf:dismiss` events, and remove the `notyf.on is not a function` error from the console. See [PR #306](https://github.com/php-flasher/php-flasher/pull/306) by [nurulanam](https://github.com/nurulanam)
* fix [Flasher] Wait for the main script before rendering. Notifications were lost when a page had several PHPFlasher script blocks or loaded the main script with `async`. See [PR #307](https://github.com/php-flasher/php-flasher/pull/307) by [nurulanam](https://github.com/nurulanam)

## [v2.6.0](https://github.com/php-flasher/php-flasher/compare/v2.5.2...81f8e18d) - 2026-04-13

### Added

* feature [Flasher] Add `public_path` configuration option to prefix every flasher asset URL. Fixes asset 404s when the app is served from a subdirectory (e.g. `/Symfony` on IIS or behind a reverse-proxy subpath) and also enables serving assets from a separate host or CDN (e.g. `https://cdn.example.com`). Defaults to `""`, so existing document-root deployments are unaffected ([#298](https://github.com/php-flasher/php-flasher/issues/298)).
  - [Symfony] Configurable via `flasher.public_path` in `config/packages/flasher.yaml`.
  - [Laravel] Configurable via `'public_path'` in `config/flasher.php`.

### Fixed

* fix [Flasher] Fix hardcoded asset URLs (`/vendor/flasher/flasher.min.js` and friends) ignoring the application's base path, causing `404 Not Found` when PHPFlasher was deployed in a subdirectory. Asset URL resolution is now idempotent and leaves absolute, protocol-relative, and `data:` URLs untouched.

## [v2.5.2](https://github.com/php-flasher/php-flasher/compare/v2.5.1...v2.5.2) - 2026-04-05

### Fixed

* fix [Theme] Fix Amazon theme ignoring dynamic title from envelope and always displaying static hardcoded titles

## [v2.5.1](https://github.com/php-flasher/php-flasher/compare/v2.5.0...v2.5.1) - 2026-03-28

### Fixed

* fix [Laravel] Fix Laravel 13 JSON session serialization compatibility - StorageManager now handles both array and object formats returned by session

## [v2.5.0](https://github.com/php-flasher/php-flasher/compare/v2.1.4...v2.5.0) - 2026-03-07

### Added

* feature [Laravel] Improve Laravel Octane support by resetting FallbackSession static storage between requests to prevent notification leakage
* feature [Symfony] Add FrankenPHP/Swoole/RoadRunner support with WorkerListener that implements ResetInterface and is tagged with kernel.reset
* feature [Symfony] Add reset() method to FallbackSession for long-running process support
* feature [Flasher] Add Hotwire/Turbo Drive support with turbo:before-cache event listener to clean up notifications before page caching
* feature [Flasher] Add event dispatching system for all notification adapters and themes with Livewire integration:
  - [Toastr] Dispatch events: `flasher:toastr:click`, `flasher:toastr:close`, `flasher:toastr:show`, `flasher:toastr:hidden`
  - [Noty] Dispatch events: `flasher:noty:click`, `flasher:noty:close`, `flasher:noty:show`, `flasher:noty:hover`
  - [Notyf] Dispatch events: `flasher:notyf:click`, `flasher:notyf:dismiss`
  - [Themes] Dispatch events: `flasher:theme:click` (generic) and `flasher:theme:{name}:click` (specific)
  - [Laravel] Add LivewireListener classes for all adapters and themes to enable Livewire event handling
* feature [Flasher] Add 16 notification themes: Amazon, Amber, Jade, Crystal, and more
* feature [DX] Add `@method` annotations to FlasherInterface and NotificationFactoryInterface for better IDE autocompletion
* feature [DX] Add Type::all() and Type::isValid() helper methods with PHPStan type narrowing
* feature [DX] Add `@throws` annotations to FlasherContainer methods for better exception documentation
* feature [DX] Add FlasherContainer::setContainer() method as convenient alias for testing
* feature [DX] Add PHPStan type alias `NotificationType` for valid notification types

### Fixed

* fix [SweetAlert] Fix SweetAlertBuilder::question() bug where options parameter was being ignored
* fix [Flasher] Fix potential runtime error in Envelope::toArray() when no PresentableStampInterface stamps exist
* fix [Flasher] Use more specific \Random\RandomException in IdStamp instead of broad \Exception
* fix [Flasher] Update Livewire navigation cleanup to use correct .fl-wrapper selector instead of unused .fl-no-cache class
* fix [Flasher] Fix FilterCriteria uninitialized property error when constructed with empty array
* fix [Flasher] Fix null comparison issues in PriorityCriteria, HopsCriteria, and DelayCriteria that relied on PHP's implicit null-to-0 coercion
* fix [Flasher] Add type validation for callable factory return values in NotificationFactoryLocator with descriptive error messages
* fix [Flasher] Add error handling for invalid regex patterns in ResponseExtension::isPathExcluded()
* fix [Flasher] Fix ContentSecurityPolicyHandler parsing of CSP headers with trailing semicolons creating empty directive keys
* fix [Flasher] Add reset() method to ContentSecurityPolicyHandler to fix CSP state leak in long-running processes (Octane, FrankenPHP)
* fix [Flasher] Fix FilterEvent::setFilter() type inconsistency - now accepts FilterInterface instead of concrete Filter class
* fix [Flasher] Remove redundant callable check in FlasherContainer::getContainer()
* fix [Flasher] Fix NotificationStorageMethods::resolveResourceName() return type from ?string to string (never returns null)
* fix [Flasher] Fix parameter name inconsistency in NotificationBuilderInterface::options() - changed $merge to $append to match implementation
* fix [Flasher] Add type validation for callable presenter return values in ResponseManager with descriptive error messages
* fix [Flasher] Fix FlasherPlugin::normalizePlugins() losing scripts/styles when both top-level and plugin-level configs are provided - replaced array union operator with array_merge
* fix [Flasher] Simplify FlasherPlugin::normalizeFlashBag() by replacing redundant array union with direct array_merge
* fix [Flasher] Fix array_merge() syntax in InstallCommand by removing unnecessary empty array
* fix [Flasher] Add return type validation in FilterCriteria::apply() with proper exception handling

### Changed

* refactor [Flasher] Reduce theme configuration duplication by generating themes programmatically
* refactor [Flasher] Standardize exception message format in PresetNotFoundException to use brackets like other exceptions
* refactor [Flasher] Standardize exception message wording in CriteriaNotRegisteredException to use "not found" instead of "is not found"
* refactor [SweetAlert] Replace @phpstan-ignore-line suppressions with proper @var annotations

## [v2.1.3](https://github.com/php-flasher/php-flasher/compare/v2.1.2...v2.1.3) - 2025-01-25

* bug [#208](https://github.com/php-flasher/php-flasher/issues/208) [Flasher] Add GitHub workflow for automatic publishing of assets to NPM. See [PR #211](https://github.com/php-flasher/php-flasher/pull/211) by [ToshY](https://github.com/ToshY)

## [v2.1.2](https://github.com/php-flasher/php-flasher/compare/v2.1.1...v2.1.2) - 2025-01-18

* bug [#208](https://github.com/php-flasher/php-flasher/issues/208) [Flasher] Allow `main_script` to be nullable. See [PR #209](https://github.com/php-flasher/php-flasher/pull/209) by [yoeunes](https://github.com/yoeunes)

## [v2.1.1](https://github.com/php-flasher/php-flasher/compare/v2.1.0...v2.1.1) - 2024-10-20

* feature [Laravel] Add `excluded_paths` option. See [PR #203](https://github.com/php-flasher/php-flasher/pull/203) by [yoeunes](https://github.com/yoeunes)

## [v2.1.0](https://github.com/php-flasher/php-flasher/compare/v2.0.4...v2.1.0) - 2024-10-19

* feature [Flasher] Update laravel and symfony configuration documentation . See [PR #201](https://github.com/php-flasher/php-flasher/pull/201) by [yoeunes](https://github.com/yoeunes)
* feature [Flasher] Improve Type Safety and IDE Support with Enhanced PHPDoc Annotations and Stricter PHPStan Validations. See [PR #200](https://github.com/php-flasher/php-flasher/pull/200) by [yoeunes](https://github.com/yoeunes)
* feature [Symfony] Improve configuration descriptions and add examples. See [PR #199](https://github.com/php-flasher/php-flasher/pull/199) by [yoeunes](https://github.com/yoeunes)
* feature [Symfony] Add Symfony Profiler integration for PHPFlasher. See [PR #198](https://github.com/php-flasher/php-flasher/pull/198) by [yoeunes](https://github.com/yoeunes)

## [v2.0.4](https://github.com/php-flasher/php-flasher/compare/v2.0.3...v2.0.4) - 2024-09-22

* bug [laravel] Changed HttpKernel import from `Illuminate\Foundation\Http\Kernel` to `Illuminate\Contracts\Http\Kernel` to use the contract interface instead of the concrete implementation. See [PR #197](https://github.com/php-flasher/php-flasher/pull/197) by [yoeunes](https://github.com/yoeunes)

## [v2.0.3](https://github.com/php-flasher/php-flasher/compare/v2.0.2...v2.0.3) - 2024-09-21

* remove border from flasher container by [yoeunes](https://github.com/yoeunes) 

## [v2.0.2](https://github.com/php-flasher/php-flasher/compare/v2.0.1...v2.0.2) - 2024-09-19

* feature [Flasher] add escapeHtml option for secure HTML escaping in notifications. See [PR #196](https://github.com/php-flasher/php-flasher/pull/196) by [yoeunes](https://github.com/yoeunes)
* feature [Flasher] add Default configuration options. See [PR #183](https://github.com/php-flasher/php-flasher/pull/183) by [AhmedGamal](https://github.com/AhmedGamal)
* feature [Laravel] Refactor middleware to use Symfony's base response class, addressing compatibility issues. See [PR #184](https://github.com/php-flasher/php-flasher/pull/184) by [yoeunes](https://github.com/yoeunes)

## [v2.0.1](https://github.com/php-flasher/php-flasher/compare/v2.0.0...v2.0.1) - 2024-05-23

* bug [#176](https://github.com/php-flasher/php-flasher/issues/176) [Laravel] Correctly disable FlasherMiddleware when `inject_assets` is set to false. See [PR #177](https://github.com/php-flasher/php-flasher/pull/177) by [yoeunes](https://github.com/yoeunes)
* bug [#176](https://github.com/php-flasher/php-flasher/issues/176) [Flasher] Ensure global `timeout` option applies to all requests. See [PR #180](https://github.com/php-flasher/php-flasher/pull/180) by [yoeunes](https://github.com/yoeunes)
* bug [#176](https://github.com/php-flasher/php-flasher/issues/176) [Laravel] Allow disabling of default flash replacement by setting `flash_bag` to false. See [PR #181](https://github.com/php-flasher/php-flasher/pull/181) by [yoeunes](https://github.com/yoeunes)
* bug [#176](https://github.com/php-flasher/php-flasher/issues/176) [Flasher] Ensure `flash_bag` option overrides default values instead of appending. See [PR #182](https://github.com/php-flasher/php-flasher/pull/182) by [yoeunes](https://github.com/yoeunes)
