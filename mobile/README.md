# RiceFlow mobile

## Approved target

The approved mobile direction is Flutter/Dart for platform-level buyer accounts using the versioned REST API. Buyers may compare published offers across active sellers and check out across multiple sellers. Checkout creates independent seller orders with all-or-nothing initial stock reservation. Public catalog responses must expose only approved fields and coarse availability. See [DECISIONS.md](../docs/DECISIONS.md), [SPEC.md](../docs/SPEC.md), and [API.md](../docs/API.md).

## Current pilot implementation

The client in this checkout is an incomplete invitation-based pilot. Its existing flow uses membership-based business selection and reads a catalog containing exact availability. That access and stock-display behavior belongs to the existing pilot and conflicts with the approved public marketplace contract. Do not extend it as the public buyer model or treat it as evidence of the approved architecture. Cart checkout, multi-seller order creation, reservation-on-submission, order history, and status tracking are not established by this client slice. RF-001 and marketplace acceptance remain unverified.

The legacy `tool/catalog_smoke.dart` utility is scoped to the current pilot catalog. It logs in to a fictional account and can compare exact available grams. It is not a test of the approved public marketplace and its output is not acceptance evidence. It reads `DEMO_PASSWORD` and optionally `API_BASE_URL` and `EXPECTED_JASMINE_GRAMS` from the local process environment. No credential values belong in this file or in version control.

## Commands

The package manifest declares Flutter with Dart SDK constraint `^3.14.3`. The CI workflow selects Flutter `3.50.3` and runs these checks. The version declarations do not establish that they have been run locally.

From `mobile/`, after installing the declared Flutter toolchain and dependencies:

```sh
flutter pub get
dart format --output=none --set-exit-if-changed lib test tool
flutter analyze
flutter test
flutter build web --no-wasm-dry-run
```

To launch the current pilot against a reachable development API, supply that API's base URL using the existing compile-time option:

```sh
flutter run --dart-define=API_BASE_URL=https://your-development-host/api/v1
```

Replace the placeholder with an authorized development endpoint. Do not put credentials in the URL. The Android debug build permits local cleartext traffic for development; release traffic must use HTTPS. The local web origin and backend CORS settings must match the checked-in development configuration. No emulator, device, or successful test/build result is claimed here.

The current package uses Flutter's `material_ui` widgets and `http` for JSON transport. IBM Plex Sans and Bricolage Grotesque are bundled with their OFL licenses.
