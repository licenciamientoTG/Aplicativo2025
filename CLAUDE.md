# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## About This Application

TotalGas is a custom PHP MVC web application for managing fuel/gas station operations across 40+ locations. It handles supply chain, accounting, sales, HR, operations, and administrative functions with multi-database support (one central DB + one per station).

## Running the Application

**Local development (PHP built-in server):**
```bash
php -S localhost:8000 router.php
```

**Production:** Hosted on IIS — URL rewriting is handled by `web.config` (rewrites all requests to `index.php?url={R:1}`).

**Install dependencies:**
```bash
composer install
```

No build step, no npm, no test framework exists in this project.

## Architecture

### Request Flow

```
Browser → index.php (front controller)
  → Reads ?url param
  → Loads _assets/classes/header.class.php (constants, DB config)
  → Checks session auth
  → Instantiates controller class from _assets/controllers/
  → Calls method on controller
  → Controller uses models from _assets/models/
  → Renders Twig template from views/
```

Dispatch goes through the explicit routes first (see "Routing"). Legacy fallback pattern, for controllers not yet migrated:
`/[controller]/[method]/[optional-params]`, e.g. `/supply/add_payment` → `Supply::add_payment()`

### Key Files

| File | Purpose |
|------|---------|
| `index.php` | Front controller — routing, auth check, Twig init |
| `router.php` | Routes static assets vs dynamic requests for PHP built-in server |
| `routes.php` + `routes/*.php` | Rutas explícitas (estilo Django), un archivo por controlador |
| `_assets/classes/Router.class.php` | Router: `route()`, `group()`, `url()` en Twig, `routeUrl()` en JS |
| `tools/routes.php` | `list` / `lint` / `legacy-hits` de rutas |
| `_assets/classes/header.class.php` | App constants, DB credentials, base URL, timezone |
| `_assets/classes/common/MySqlPdoHandler.class.php` | Singleton DB connection — `::getInstance()` |
| `_assets/models/Model.php` | Base model — all domain models extend this |
| `_assets/classes/twig_functions.php` | Custom Twig extension functions |
| `_assets/classes/php_functions.php` | Global utility functions (included everywhere) |
| `_assets/includes/validate.inc.php` | Login POST handler, session creation |

### Routing

`index.php` tries the explicit router first (`routes.php` → `routes/*.php`) and falls back to `/controller/method/params` only while `ROUTER_LEGACY_FALLBACK` (header.class.php) is `true`.

```php
// routes/supply.php
return [
    group('supply/', [
        route('payments/<int:id>/', [Supply::class, 'show_payment'],
            name: 'supply.payment', methods: ['GET'], permission: 112,
            alias: ['supply/show_payment/<int:id>']),   // URL vieja, mismo método
    ]),
];
```

- Converters: `<int:x>` (cast to int), `<str:x>` (default), `<slug:x>`, `<path:x>` (may contain `/`).
- `alias` URLs are absolute, must declare the same params in the same order, and are logged to `logs/legacy_routes.log`.
- Links: `{{ url('supply.payment', {id: 15}) }}` in Twig, `routeUrl('supply.payment', {id: 15})` in JS (never hardcode migrated URLs).
- Files in `routes/` load alphabetically and the first match wins. Inside a file, declare specific routes (`pay/new/`) before general ones (`pay/<str:id>/`); `tools/routes.php lint` reports any route shadowed by an earlier one.
- Checks: `php tools/routes.php lint` (conflicts, missing handlers, unknown `url('x')` names), `php tools/routes.php list`, `php tools/routes.php legacy-hits`.
- Tests (no framework): `php tests/RouterTest.php`, `php tests/RouteLogTest.php`, `php tests/RouteUsageTest.php`, `php tests/ErrorsTest.php`, `node tests/route_url_test.js`.
- RFC/correos (reglas del SAT, PHP y JS espejo con casos compartidos en `tests/fixtures/validacion_fiscal_casos.json`): `php tests/ValidacionFiscalTest.php`, `node tests/validacion_fiscal_test.js`.

### Database

- **Primary DB:** `TG` on `192.168.0.6` — central application data
- **Secondary DB:** `SG12` on same host — station regional data
- **Station DBs:** Each of the 40+ gas stations has its own SQL Server instance (IP range `192.168.2.101`–`192.168.40.101`) accessed via linked servers
- **Driver:** PDO with `sqlsrv` driver (`TrustServerCertificate=yes`)
- **Connection:** `MySqlPdoHandler::getInstance()` returns the Singleton PDO wrapper

**Model query methods:**
```php
$this->db->select($query, $params)
$this->db->insert($query, $params)
$this->db->update($query, $params)
$this->db->delete($query, $params)
$this->db->executeStoredProcedure($name, $params)
$this->db->beginTransaction() / commit() / rollBack()
```

### MVC Conventions

- **Controllers** live in `_assets/controllers/` — one file per business domain (e.g., `supply.php`, `accounting.php`)
- **Models** live in `_assets/models/` — one per domain, named `[Domain]Model.php`
- **Views** live in `views/[controller-name]/[method-name].html` — Twig templates
- Controller constructors receive a `$twig` instance and instantiate any needed models
- Controllers render views via `$this->twig->render('module/template.html', $data)`

### Authentication & Authorization

- Session-based: login calls stored procedure `sp_usuario_login`
- User permissions stored in `$_SESSION['tg_user']['permissions']` as a comma-separated string of permission IDs (checked via `authorized($id)`, which does `in_array($id, explode(",", ...))` — see `authorized()` in `_assets/classes/php_functions.php`)
- `index.php` checks session before dispatching to controllers
- Logout handled by `_assets/includes/logout.inc.php`

### Frontend

- Controller-specific JS files mirror the controller name (e.g., `_assets/js/supply.js`)
- No JS bundler or transpiler — files are served directly

## Adding New Features

1. Create/update model in `_assets/models/` extending `Model`
2. Add method to the relevant controller in `_assets/controllers/`
3. Create Twig template in `views/[controller]/[method].html`
4. Declare the route in `routes/{controller}.php` (see "Routing" below); controllers not yet migrated still resolve through the old `/controller/method` convention while `ROUTER_LEGACY_FALLBACK` is true
