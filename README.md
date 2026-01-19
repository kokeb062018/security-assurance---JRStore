
# My E-Commerce (PHP)

A small PHP-based e-commerce sample that demonstrates a simple shop frontend and a PHP backend with basic services for products, users, cart and orders.

**Core features**
- **XSS protection:** user-facing output is escaped/encoded to avoid injection in HTML templates and API responses.
- **CSRF protection:** state-changing endpoints require a server-generated CSRF token (checked on POST/PUT/DELETE requests).
- **Brute-force protection:** authentication endpoints include basic rate-limiting and account lockout patterns to reduce password-guessing attacks.
- **Simple service layer:** services are split under `src/php/services` for `ProductService`, `UserService`, `CartService`, and `OrderService`.

**Repository layout**
- `docker-compose.yml`, `Dockerfile` — containerized runtime for local development.
- `src/` — public HTML, assets, and server-side PHP code.
	- `src/php/api` — API endpoints (`products.php`, `users.php`, `cart.php`, `orders.php`).
	- `src/php/config` — configuration and environment loader utilities.
	- `src/php/services` — core business logic and service classes.
	- `src/php/tests` — PHPUnit tests and integration tests.
	- `src/php/seeders` — test data seeders (e.g., `seedProducts.php`).

Security notes
- XSS: templates and APIs sanitize and escape dynamic values before rendering.
- CSRF: protected endpoints validate CSRF tokens issued to logged-in sessions or forms.
- Brute-force: login endpoints include request throttling and optional temporary account lockout.

Requirements
- Docker and Docker Compose (or Docker CLI with `docker compose`) installed on your machine.

Quick start (Docker)
1. Build and start the containers:

```bash
docker compose up --build -d
```

2. View logs:

```bash
docker compose logs -f
```

Seeding sample data
- The `src/php/seeders/seedProducts.php` script inserts demo products for testing. Run it from inside the PHP container or via an entrypoint script if provided.

Configuration
- Environment and DB configuration is handled under `src/php/config` (see `Environment.php` and `EnvLoader.php`). Adjust `.env` or the environment variables provided to Docker Compose for DB credentials and SMTP settings.

**Integration Test: UserToOrderIntegrationTest**
- **File:** [src/php/tests/UserToOrderIntegrationTest.php](src/php/tests/UserToOrderIntegrationTest.php#L1)
- **Purpose:** End-to-end integration test that exercises the full user ordering flow and validates interactions between `UserService`, `ProductService`, `CartService`, and `OrderService`.
- **Key steps covered:**
	- User registration and email verification (creates a unique `integration_test_*` user and verifies using the stored verification code).
	- Login and basic session behavior (2FA is disabled for the test run).
	- Product creation (inserts multiple test products and verifies retrieval).
	- Cart operations (add products, update quantities, remove items, and verify persistence across calls).
	- Order creation from cart (creates an order, confirms cart is cleared, and verifies order line-items, subtotal, GST (10%), total and `pending` status).
	- Negative and edge-case checks: prevents creating an order with an empty cart, verifies cart persistence, and validates multi-product cart handling.
- **Implementation notes:**
	- The test interacts directly with the `Database` and performs cleanup queries to remove any `integration_test_*` users, their carts, orders, order_items, and test products.
	- Totals are compared with a small delta tolerance to account for rounding.
	- Outputs progress messages to the test runner for easier debugging.
- **How to run:** use PHPUnit (example):

```bash
docker compose exec <service> bash
vendor/bin/phpunit --configuration src/php/phpunit.xml --testsuite default
```

Replace `<service>` with the PHP service name from `docker-compose.yml` (for example `mi_php_app` if present).

