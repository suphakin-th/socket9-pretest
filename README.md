# Flash Sale Platform

A high-concurrency flash sale API built on **PHP 8.2 / Laravel 10 / MySQL 8 / Redis 7**.

---

## Quick Start (under 5 minutes)

```bash
git clone https://github.com/suphakin-th/socket9-pretest.git
cd socket9-pretest

cp .env.example .env

docker compose up -d --build

docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

The API is available at `http://localhost:8000`.
Laravel Telescope is at `http://localhost:8000/telescope`.
Laravel Horizon is at `http://localhost:8000/horizon`.

---

## Architecture Overview

```
HTTP Request
    |
    v
[ Controller ]   -> validates input, delegates, returns response
    |
    v
[ Service ]      -> orchestrates business logic, owns transactions
    |
    v
[ Repository ]   -> all database access, no business logic here
    |
    v
[ Model / DB ]
```

Each layer has one job. Controllers never touch the DB. Services never build SQL. Repositories never know about HTTP.

Dependencies are bound in `RepositoryServiceProvider` so each layer depends on an interface, not a concrete class.

---

## API Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | /api/register | No | Register and receive a Sanctum token |
| POST | /api/login | No | Login and receive a Sanctum token |
| POST | /api/logout | Yes | Revoke current token |
| GET | /api/products | Yes | List products (supports `?q=keyword`) |
| GET | /api/products/{id} | Yes | Get a product |
| GET | /api/sale-events | Yes | List sale events |
| GET | /api/sale-events/{id} | Yes | Get a sale event |
| POST | /api/orders | Yes | Place an order |
| GET | /api/orders/{id} | Yes | Get an order |
| GET | /api/dashboard | Yes | Paginated order dashboard (Redis cached) |

All authenticated endpoints require `Authorization: Bearer {token}`.

---

## Database Indexing Decisions

### Q1 — Composite vs single-column index on orders

**Query:** `SELECT * FROM orders WHERE user_id = ? AND status = ? ORDER BY created_at DESC`

I use a **composite index** `(user_id, status, created_at)`:

```sql
INDEX idx_orders_user_status_created (user_id, status, created_at)
```

**Why not a single-column index on `user_id`?**

A single-column index on `user_id` narrows the result to one user's rows but still requires MySQL to:
- Filter those rows again for `status = ?`
- Sort the remainder by `created_at DESC` — an extra filesort

A composite index with columns in this exact order handles all three operations from the index alone:
1. `user_id` — equality filter (highest selectivity, placed first)
2. `status` — equality filter on the already-narrow set
3. `created_at` — the ORDER BY is satisfied by the index order, no filesort

This makes the query a pure index scan with no back-to-table lookup for the sort.

---

### Q2 — Where an index can cause a deadlock

**Table: `orders`, index: `idx_orders_unique_user_product_event`**

This unique composite index enforces the one-order-per-user-per-product-per-event rule. Under a flash sale, thousands of concurrent INSERT statements hit this index at the same time.

InnoDB uses gap locks on unique indexes to prevent phantom reads during concurrent inserts. If Transaction A inserts a row and locks the gap before `(user_id=5, product_id=3, sale_event_id=1)`, and Transaction B is inserting a row in an overlapping gap in a different order — for example, it first touched `sale_event_id` from a different query — both transactions wait for each other's gap lock. InnoDB detects the cycle and kills one of them.

The mechanism: gap locks on unique secondary indexes interact with the clustered primary key locks that the concurrent stock-decrement UPDATE also holds. Two transactions that acquire these locks in different sequences create a deadlock cycle.

**Mitigation:** Ensure all transactions acquire locks in the same order (always decrement stock before inserting the order, never the reverse), and keep transactions as short as possible.

---

### Q3 — A useless or counterproductive index

An index on `orders.status` alone:

```sql
INDEX idx_orders_status (status)
```

`status` is an ENUM with four values (`pending`, `confirmed`, `cancelled`, `refunded`). With 100,000 orders and ~60% being `confirmed`, a query like `WHERE status = 'confirmed'` would match ~60,000 rows.

MySQL/InnoDB's query optimizer calculates the selectivity of an index. When an index points to more than roughly 20–30% of rows, the optimizer concludes that a full table scan is cheaper than the random I/O cost of following 60,000 index pointers back to the actual rows. The index is created, takes up disk space, slows down every INSERT/UPDATE, and is never used.

Status is only useful as the **second column** in a composite index where a high-selectivity column comes first — as in `(user_id, status, created_at)`.

---

### Q4 — Covering index

A covering index is one where **all columns the query needs are in the index itself**. MySQL can satisfy the entire query from the index without touching the actual table rows (no "back to base table" lookup). This is the fastest possible index access.

**Example from this project:**

```sql
SELECT order_id, action, created_at
FROM order_logs
WHERE order_id = ?
ORDER BY created_at ASC
```

A covering index on `(order_id, action, created_at)` means MySQL reads only the index pages. The three columns are already there — no need to reach back to the clustered row data.

Without the covering index, MySQL uses the existing `idx_order_logs_order_id` index to find the matching rows, then does a separate random read per row to fetch `action` and `created_at` from the table. With the covering index, that second read disappears entirely.

---

## Queue & Horizon Decisions

### Synchronous vs Asynchronous — Order Placement Flow

| Step | Sync / Async | Reason |
|------|-------------|--------|
| 1. Validate request | Sync | User needs to know immediately if the request is valid |
| 2. Decrement stock | Sync | Must confirm stock exists before creating the order |
| 3. Create order record | Sync | User needs the order ID in the response |
| 4. Send confirmation email | Async (`emails` queue) | Email delivery does not block the purchase |
| 5. Write to order_logs | Sync | Audit log must be written in the same DB transaction as the order |
| 6. Push real-time notification | Async (`notifications` queue) | Browser notification is best-effort |
| 7. Update dashboard cache | Async (`analytics` queue) | Cache staleness is acceptable; deduplicated via `ShouldBeUnique` |
| 8. Trigger analytics webhook | Async (`analytics` queue) | Third-party call; failure must not affect the user |

---

### Q1 — Should stock decrement go through a queue?

No. Queuing the stock decrement creates a window between the order being created and the stock being decremented — during which the same stock could be sold again. Worse, if the queue worker crashes, the order exists but stock was never decremented.

Instead, I use a single atomic SQL UPDATE:

```sql
UPDATE products SET stock = stock - 1 WHERE id = ? AND stock >= 1
```

If this returns 0 affected rows, stock is insufficient. No transaction, no race condition, no queue needed.

---

### Q2 — Over-queuing makes things worse

If the stock decrement were queued, a user's order placement would return `201 Created` while the actual stock check had not yet happened. Ten milliseconds later the queue worker finds that stock is 0 and the order must be cancelled. The user sees "Order Confirmed" and then gets a cancellation email. That is a worse experience than an immediate `422 Insufficient Stock` response.

The rule: **queue work that is invisible to the user in the current request. Never queue work that determines the outcome the user is waiting for.**

---

### Q3 — Emails queue has 50,000 backlog during a flash sale

1. Check Horizon dashboard: confirm `emails` queue backlog, not a processing failure.
2. Check worker count: if `minProcesses` is 5, 5 workers processing say 200 jobs/min = 4 hours to drain 50k. Scale `maxProcesses` up immediately.
3. Check failed jobs: if workers are failing repeatedly, identify the error (mail server rate limit, timeout). Pause the queue, fix the root cause, then retry.
4. Check mail server limits: batch emails through a provider with high throughput (SES, SendGrid). If rate-limited, add a sleep/delay or use a dedicated mailer queue with throttling.
5. If the backlog is simply volume: add temporary workers (`php artisan horizon:work --queue=emails --processes=20`) and notify the team. Post-event, update `maxProcesses` in `horizon.php` to handle next sale.
6. Monitor until drained; add a Horizon metric alert for queue depth > 10,000.

---

### Q4 — When to use ShouldBeUnique

Use `ShouldBeUnique` when the job's outcome is idempotent and duplicate jobs waste resources or create incorrect state.

**Concrete example:** `UpdateDashboardCache`. During a flash sale, 10,000 orders might be placed in 30 seconds, each dispatching this job. Without `ShouldBeUnique`, 10,000 cache-rebuild jobs queue up. Each one does the same work — flush and rebuild the cache. With `ShouldBeUnique` and `uniqueFor = 10`, only one job processes per 10-second window regardless of how many orders arrive. The dashboard is rebuilt once, not 10,000 times.

---

## Performance Optimisation — Before/After Query Count

### Original code (Task 3 broken version)

```
Events: 1 query (SaleEvent::all)
For each event:
  Orders: 1 query (Order::where sale_event_id)
  For each order:
    User:    1 query (User::find)
    Product: 1 query (Product::find)

Total with 10 events, 50 orders each: 1 + 10 + (50*2*10) = 1,011 queries
This gets worse linearly with every event and order added.
```

### Fixed code

```
1 query: paginate orders with eager-loaded user, product, sale_event
Total: 4 queries (1 count, 1 orders, 1 users IN(...), 1 products IN(...))
```

Verified via `DB::enableQueryLog()` in local environment + Laravel Telescope query panel.

---

## When to use DB::raw() aggregate queries instead of Eloquent models

Use `DB::raw()` aggregates when:

1. **You only need computed values, not model instances.** For example, `SUM(total_price)`, `COUNT(*)`, or `AVG(unit_price)` per event. Loading Eloquent models just to sum a column wastes memory.

2. **The aggregation is complex.** Window functions, subqueries, or multi-table JOINs with GROUP BY are cleaner in raw SQL than chained Eloquent scopes.

3. **Performance is critical and the query is read-only.** Raw queries skip model hydration entirely.

Avoid `DB::raw()` for writes (risk of injection if parameters are not bound correctly) and for queries where you need relations, model events, or casts.

---

## Bonus — Team Lead Scenario: Pessimistic Locking

**Scenario:** A senior developer insists on `SELECT ... FOR UPDATE` everywhere.

My response:

Pessimistic locking (`lockForUpdate()`) is correct and necessary in one specific situation in this system: when you need to read a value, apply business logic that depends on that value, and then write — and you cannot express the logic as a single atomic SQL statement.

Example where it is appropriate here: issuing a refund that requires checking both the order status and the current balance in the same transaction.

But using it everywhere causes real problems in a flash-sale context:

- Every `lockForUpdate()` holds a row-level exclusive lock until the transaction commits. Under thousands of concurrent order requests, this creates a lock queue behind every product row. Throughput drops sharply.
- The atomic `UPDATE products SET stock = stock - 1 WHERE stock >= 1` is faster because it acquires and releases the lock in a single statement — no round-trip to application code while the lock is held.
- `lockForUpdate()` on high-contention rows increases the probability of deadlocks (two transactions waiting for each other's locks).

The principle I apply: use the most specific lock that solves the problem. An atomic SQL UPDATE is a lock, decrement, and release in one operation. `lockForUpdate()` is a lock held open across a network round-trip. Choose the narrower one.

---

## Concurrency Stress Test (Bonus)

Simulates 500 concurrent order requests for a product with only 10 units:

```bash
docker compose exec app php artisan sale:stress-test --stock=10 --concurrent=500
```

Expected output:
```
Stock correct? YES (final stock = 0)
Orders correct? YES (confirmed orders = 10)
```

---

## Running Tests

```bash
docker compose exec app php artisan test
docker compose exec app php artisan test --coverage
```

---

## Code Review — Task 5

> Original file: `ProductService.php` (junior developer's submission)
> Corrected version: `app/Services/ProductService.php` + `app/Repositories/ProductRepository.php`

---

### `reduceStock(int $productId, int $qty): bool`

**[Naming — Abbreviation]**

`$qty` is an abbreviation. Convention: no abbreviations unless universally understood (`id`, `url`). Rename to `$quantity` throughout — parameter, interface, and implementation.

**[Bug — Fatal Error]**

`Product::find()` returns `null` when the product does not exist. The next line accesses `$product->stock` which throws a fatal error on null. Use `findOrFail()` or add an explicit null check.

**[Bug — Race Condition / Overselling — CRITICAL]**

Classic read-then-write race condition:

```
Thread A: reads stock = 1, passes the check
Thread B: reads stock = 1, passes the check
Thread A: saves stock = 0
Thread B: saves stock = 0  <- oversold
```

Fix: one atomic SQL statement that checks and decrements together — no gap between read and write:

```php
// ProductRepository::decrementStock
return Product::where('id', $productId)
    ->where('stock', '>=', $quantity)
    ->decrement('stock', $quantity) > 0;
```

Zero affected rows means insufficient stock. No transaction needed. No race condition possible.

The calling `ProductService::reduceStock` becomes `void` — the only failure path is throwing `InsufficientStockException`, so a bool return type is misleading:

```php
public function reduceStock(int $productId, int $quantity): void
{
    if (!$this->products->decrementStock($productId, $quantity)) {
        throw new InsufficientStockException("Product #{$productId} has insufficient stock.");
    }
}
```

---

### `getTopSellingProducts()`

**[Performance — Will Kill Production]**

`Order::all()` loads every order row into PHP memory. With 100k+ orders this allocates hundreds of MB just to count product IDs in a foreach. Push the aggregation to MySQL:

```php
Order::select('product_id', DB::raw('COUNT(*) as order_count'))
    ->where('status', 'confirmed')
    ->with('product:id,name,price,sku')
    ->groupBy('product_id')
    ->orderByDesc('order_count')
    ->limit($limit)
    ->get();
```

One query. Zero PHP memory for order rows. The `->with()` eager-loads product data in a second query instead of the N separate `find()` calls below.

**[Performance — N+1 Query]**

`foreach ($topIds as $id) { Product::find($id); }` fires 10 separate queries for the top 10 IDs. The fix above eliminates this entirely by eager-loading via `->with('product:...')` on the aggregation query itself — no separate product lookup loop needed.

**[Logic — Missing Status Filter]**

Cancelled orders count as sales and inflate the numbers. Filter by `status = confirmed`.

**LGTM!! ... just kidding. Please fix before merge.**

---

### `searchProducts(Request $request)`

**[Security — SQL Injection — CRITICAL, SHIP BLOCKER]**

```php
"SELECT * FROM products WHERE name LIKE '%" . $keyword . "%'"
```

`$keyword` is concatenated directly into SQL. Fix: use the Eloquent query builder which uses PDO parameter binding automatically:

```php
Product::where('name', 'like', '%'.$keyword.'%')->get()
```

**[Architecture — Service Must Not Depend on Request]**

Injecting `Illuminate\Http\Request` into a Service breaks the layered architecture. The Controller should extract `$keyword` and pass it as a plain string. This also makes the method callable from an Artisan command or test without mocking an HTTP request.

**[Consistency — stdClass vs Eloquent]**

`DB::select()` returns `stdClass` objects while the rest of the codebase uses Eloquent Models. Anything that calls model methods (`->save()`, relations, resource transformers) on the result will fail.

---

## Slow Query Log

The MySQL container writes slow queries (> 1s) to `/var/lib/mysql/slow.log`.

```bash
docker compose exec mysql tail -f /var/lib/mysql/slow.log
```

To get an EXPLAIN for any query:

```bash
docker compose exec mysql mysql -u sail -ppassword flash_sale \
  -e "EXPLAIN SELECT * FROM orders WHERE user_id = 1 AND status = 'confirmed' ORDER BY created_at DESC;"
```
