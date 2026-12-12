# Chez Léa — Espace serveur (Android)

Standalone React Native client for restaurant servers. It talks **directly to
the Laravel API** (`/api/v1`) over HTTPS. There is no WebView, no Next.js UI,
and no `/mobile/*` route. The existing WebView shell in `apps/android` is kept
untouched during the transition.

- Package: `com.chezlea.serveur`
- App name: `Chez Léa Serveur`
- React Native `0.88.2`, TypeScript, Hermes, new architecture
- Minimum Android 7 (SDK 24), target SDK 37
- Brand colour `#d40f6d`, logo from `assets/logo.png`
- Launcher icon generated from the logo into `assets/icon.png`, then exported
  as legacy + adaptive assets (cream `#ffeec3` background)

## What the server can and cannot do

Allowed: sign in (password + 2FA), server-role gate, open orders grouped by
table, create dine-in/takeaway orders, add tables when the API permits it,
add complements, mark a preparation as **served**, print a table
ticket to the cash printer and preparation slips to the kitchen printer.

Never allowed from this app: cash operations, payment/refund, order
cancellation. The API remains the authority for roles, prices, stock,
validation and state transitions.

## Project layout

```
src/
  api/          HTTPS client, single-flight refresh, endpoints
  auth/         boot, offline session, OTP, server-role gate, logout
  cart/         durable per-scope carts (new order, complement of order N)
  components/   UI primitives, stock alert, photos, table picker, sync card
  data/         cache-first orders/catalog hooks
  domain/       pure stock, catalog filter and cart maths
  navigation/   root stack
  offline/      pure queue/dedupe/failure-classification helpers
  print/        ESC/POS encoder, raw TCP transport, job execution
  screens/      Login, OTP, Blocked, Orders, OrderDetail, Catalog, Cart,
                Tables, Printers, Account
  storage/      secure tokens + namespaced AsyncStorage
  sync/         durable outbox, print ledger, network/app-state triggers
  perf.ts       development performance marks
```

### Interface parity with the web workspace

The native screens reuse the web workspace's visual language: same brand
colour and surfaces, logo header with clock and account action, mobile bottom
navigation (Commandes, Tables, Imprimantes, Compte, Nouvelle commande),
page headings, cards and status badges. The goal is a native equivalent of
the responsive server web UI, not a WebView: TCP 9100 printing, durable
offline queues and direct HTTPS calls stay in the app.

On the **Tables** tab the central action opens the add-table sheet; elsewhere
it starts a new order. Tapping a table opens the catalogue with that table
already selected. Web-only administration remains on the web (catalogue
editing, users, payments/refunds, cancellations). The tablet exposes the
server flows it can perform safely and hides the rest.

## Requirements

- Node >= 22.11
- JDK 17
- Android SDK platform 37, build-tools 37.0.0, NDK 27.1.12297006
- A physical Android tablet for printer tests
- Epson TM-T20III printers reachable on the restaurant LAN (TCP 9100)

## Install and run

pnpm is the package manager for this app; `pnpm-lock.yaml` is the reference
lockfile and `package-lock.json` is kept only for compatibility with older
checkouts.

```sh
cd apps/serveur-mobile
pnpm install --frozen-lockfile

# Development, Metro + USB device/emulator
pnpm start
pnpm android

# Checks
pnpm exec tsc --noEmit
pnpm lint
pnpm test
```

`pnpm android` builds the debug variant, which loads JavaScript from Metro.
Keep `pnpm start` running and connect the device over USB (the CLI sets up
`adb reverse tcp:8081 tcp:8081`) or Wi-Fi. If the tablet shows **Unable to load
script**, start Metro, run `adb reverse tcp:8081 tcp:8081` for USB, then reload.
The release APK embeds `index.android.bundle` and does not need Metro.

The first screen asks for the server base URL. Enter only the origin, for
example `https://chelea.example.fr`; paths, query strings and embedded
credentials are rejected. Plain HTTP is rejected outside the local debug
exception (`localhost`, `127.0.0.1`, `10.0.2.2`). The address is remembered on
the device as soon as it is valid — even if sign-in fails or the app is closed —
and is pre-filled on the next launch or after logout.

### Release candidate APK

```sh
cd apps/serveur-mobile/android
JAVA_HOME=/path/to/jdk-17 ./gradlew assembleRelease \
  -PreactNativeArchitectures=arm64-v8a
# -> app/build/outputs/apk/release/app-release.apk
```

`-PreactNativeArchitectures=arm64-v8a` builds a tablet-ready RC in a reasonable
time. Omit it to include every ABI listed in `android/gradle.properties`; the
build then takes longer and produces a larger universal APK.

The ABI must match the target device: an `arm64-v8a` APK cannot be installed
on an x86_64 emulator or WayDroid (`INSTALL_FAILED_NO_MATCHING_ABIS`). Build
the emulator variant with `-PreactNativeArchitectures=x86_64`, or build a
universal APK when the same file must run on both. Keep the generated APKs
under distinct names (`app-arm64-v8a-release.apk`, `app-x86_64-release.apk`)
to avoid installing the wrong one.

The template currently signs release with the debug keystore so the APK can be
installed for field testing. **Do not publish it.** Generate a private
keystore and configure `signingConfigs.release` before distribution.

A local RC was produced on 2026-12-11 for `arm64-v8a`:

- `apps/serveur-mobile/android/app/build/outputs/apk/release/app-release.apk`
- 29 MB, package `com.chezlea.serveur`, version `1.0` (code 1)
- SHA-256 `7a7d6b07f09698172b7a9ebb68ec1087fa8b101d3d8367c8a10717c257e455cb`
- Debug certificate (field testing only)

The API is baked in by the user at login; no production server address or
secret is stored in the APK.

## API contract used

All requests use `Authorization: Bearer <access token>` and the workspace
middleware (`api:access`, supervisor read-only, cash session). Server accounts
do not operate cash, so the cash-session middleware does not block them.

- `POST /api/v1/auth/token`, `POST /auth/verify-otp`, `GET /auth/user`,
  `DELETE /auth/logout`, refresh token
- `GET /api/v1/articles?active=1`, `/families`, `/tables`
- `POST /api/v1/tables` (server has `tables.create`)
- `GET /api/v1/orders`, `/orders/{id}`, `POST /orders`
- `POST /api/v1/orders/{id}/complements`
- `PATCH /api/v1/preparations/{id}` with
  `{status:'served', expected_status:<current status>}`
- `POST /api/v1/printing/documents/resolve` — read-only, returns the same
  `layout`/`content`/`guard` as the server network worker without enqueueing a
  job. Added for this app with an API feature test.

Article prices are integer FCFA (not centimes). Photos come from
`GET /api/v1/articles/{id}/photo` and are requested with the bearer header;
nothing is scraped from HTML.

## Offline and sync semantics

- Catalog, carts, queue and print ledger live in AsyncStorage, namespaced by
  server hash + establishment + user. Access/refresh tokens live in
  `react-native-keychain`.
- Logging out or changing server **never** clears unsent requests or carts.
- Multiple orders can be queued; each keeps its original `cle_idempotence` and
  reuses it on every retry. Accepted-but-lost responses are therefore safe.
- `pending`/`uncertain` requests retry automatically on reconnect, app
  foreground and the manual sync action. `rejected` (business 4xx) stays
  visible with its reason until the server explicitly retries it.
- A rejected complement keeps its cart draft so the lines can be corrected.
  Resubmitting that complement supersedes the rejected entry for the same
  order (avoiding a later double add), and a confirmed complement updates the
  cached total, balance and article lines immediately.
- Transport/5xx/429 outcomes are marked uncertain; 401 asks for a new session;
  403 keeps the request for verification.
- A locally queued order is **never** displayed as confirmed by the API.
- Final tickets are only enqueued after the API confirms the order.
- There is no background worker dependency: requests survive process death and
  are retried when the app is next active.
- The consolidated connection/queue state lives in `SyncStatusCard`; it does
  not announce “0 commande en attente”.

## Printing

Printing is direct from the tablet to each printer over raw TCP (default port
9100). No browser, Windows relay or server-side worker is involved. ESC/POS is
generated in JS from the API `layout` blocks, with a text fallback from the API
`content`.

On validation:

- Initial order → `bon_cuisine` to **cuisine** and `ticket_table` to **caisse**.
- Complement → `bon_cuisine` to **cuisine** and `ticket_client` to **caisse**.

Each destination is an independent job. States are durable:

| State | Meaning |
| --- | --- |
| `pending` | Waiting for its turn |
| `sending` | TCP connection/write in progress |
| `sent` | Printer accepted the TCP write (not proof paper came out) |
| `failed` | Failed before/at connection; no bytes confirmed |
| `uncertain` | Connection opened or bytes written, then failed/timeout |
| `skipped` | API returned nothing for that destination (e.g. stock-tracked items only) |

A reprint always asks for confirmation and prepends `DUPLICATA`. An `uncertain`
job must be checked physically before any reprint. The app never claims that a
successful TCP write means the paper was printed.

### Printer configuration

In **Imprimantes**, configure each destination: enabled, IP, TCP port, paper
width (58 mm/32 columns or 80 mm/48 columns) and automatic cut. Separate
**Imprimer un test** buttons let you verify caisse and cuisine independently.

On Android 17 / SDK 37 the app declares `ACCESS_LOCAL_NETWORK` and requests it
at runtime before opening a printer socket. If denied, printing fails with a
message pointing to Android settings. Android cannot silently grant this
permission.

### TLS and local CA

`android/app/src/main/res/xml/network_security_config.xml` keeps cleartext
disabled and trusts system + user certificates. Install the restaurant-local
CA in Android settings if the API uses one. TLS verification is never
disabled. Debug builds override this resource from
`android/app/src/debug/res/xml/network_security_config.xml` so Metro can be
reached over plain HTTP on `localhost`, `10.0.2.2` or the workstation LAN IP.
That override exists only in the debug source set: release APKs keep the
strict configuration and never allow cleartext. Printer sockets never receive
cookies, bearer tokens or HTML.

## Stock alerts

Article `stock` and `stock_threshold` drive the native indicator:

- `0 < stock <= stock_threshold`: blinking red dot + “Seuil d’alerte atteint”
- `stock <= 0`: red dot + “Rupture de stock”
- `stock === null`: no alert
- System “reduce motion”: fixed red dot, same text

When offline, the catalog says the stock comes from the last sync and is not
guaranteed; the API revalidates when the order is sent.

## Performance

Use `scripts/perf-harness.sh`:

```sh
cd apps/serveur-mobile
./scripts/perf-harness.sh
```

It times a release JS bundle and runs pure JS benchmarks (catalog filter, cart
totals, order grouping, ESC/POS rendering). On-device procedure:

```sh
adb shell am force-stop com.chezlea.serveur
adb shell am start -W -n com.chezlea.serveur/.MainActivity
# Repeat 5 times; report median TotalTime/WaitTime.

adb logcat -s ReactNativeJS:I | grep '\[perf\]'
# app.mount, orders.first_data, catalog.first_data, cart.add
```

Report tablet model, Android version, build type, LAN/internet and the median
of 5 runs. Do not compare Metro numbers with release numbers and do not claim a
startup time without a device measurement.

## Automated checks

```sh
cd apps/serveur-mobile
pnpm exec tsc --noEmit
pnpm lint
pnpm test           # 41 tests: stock, queue/idempotency, cart, catalog,
                    # ESC/POS, URL validation, Android network policy,
                    # performance guardrails
./scripts/perf-harness.sh
```

API side:

```sh
cd apps/api
php artisan test --filter="resolves mobile print documents"
vendor/bin/pint --dirty --format agent
```

## Physical tablet/printer tests (not automated)

1. Install the APK on the tablet; configure the API origin over HTTPS with the
   restaurant CA installed. Confirm no “certificate” bypass appears.
2. Sign in with a server account, complete 2FA, and confirm a non-server
   account is blocked by the role gate.
3. Configure caisse and cuisine printers; run each test button separately and
   visually check paper, accents, width and cut.
4. Create a dine-in order with comments and a takeaway order; verify the table
   ticket goes only to caisse and the kitchen slip has descriptions/instructions
   but no amounts or stock-tracked items.
5. Mark a preparation as served; verify other transitions are refused and a
   stale `expected_status` returns a conflict/validation error.
6. Put the tablet in airplane mode, create two orders, restart the app, restore
   the network and confirm both are sent once with the same reference and no
   duplicate order appears.
7. Simulate a printer power loss between connection and paper: confirm the job
   becomes “incertain”, no automatic reprint occurs, and a confirmed
   `DUPLICATA` is required.
8. Deny the Android local-network permission once; confirm the error is
   explicit and printing resumes after granting it in settings.
9. Check the stock alerts on a low-stock and an out-of-stock article, with
   Android “remove animations” enabled as well.
10. Verify logout/server change keeps unsent requests and carts on the device.
