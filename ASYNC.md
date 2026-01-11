Short version:
**“Async PHP” means writing PHP code that can handle many tasks at the same time in a *single* long-running process using an event loop and non-blocking I/O, instead of the classic “one request = one blocking script” model.**

Let’s unpack that in human terms.

---

## 1. How “normal” PHP works (classic model)

Typical **PHP-FPM + Nginx/Apache** setup:

* Each HTTP request:

  * Starts a **new PHP process/request**.
  * Runs your script **top to bottom**, blocking on:

    * DB queries
    * HTTP calls
    * File I/O
  * When it finishes, PHP **dies** (no state kept, no event loop).
* Concurrency is achieved by:

  * **Many PHP-FPM workers** in parallel
    → 50 workers = up to ~50 requests at the same time
    (depending on CPU, memory, etc.)

So the model is:

```mermaid
flowchart LR
  A[HTTP request] --> B[PHP-FPM worker]
  B -->|Blocks on DB / HTTP / IO| C[Response]
  C --> D[Worker ready for next request]
```

This is **synchronous, blocking**. You *can* serve many requests (because you have many workers), but each worker handles exactly one thing at a time.

---

## 2. What “async” means in general

**Asynchronous programming** in web backends usually means:

* Use a **single long-running process** (or a few) with an **event loop**.
* I/O operations (DB, HTTP, file, sockets) are **non-blocking**:

  * When you start an I/O operation, the process does **not** wait doing nothing.
  * It registers a callback / promise / coroutine and continues to handle other tasks.
* The event loop:

  * Watches file descriptors / sockets.
  * When I/O is ready, it **resumes** the corresponding task.

Result:

* One process can handle **thousands** of concurrent connections
  (especially for I/O-heavy workloads like APIs, WebSockets, streaming).

This is what Node.js, Go (with goroutines), and many Rust async frameworks do.

---

## 3. So what is **async PHP** specifically?

In PHP context, **“async PHP”** usually refers to using:

* An **event loop** implemented in PHP or C
* **Non-blocking I/O** APIs
* **Promises / coroutines / fibers** (depending on library / PHP version)
* A **long-running worker / server** instead of “per-request” scripts

Common ecosystems (names you’ll see):

* **ReactPHP** – event-loop based async framework (HTTP server, TCP, etc.)
* **Amp** – async framework using coroutines
* **Swoole / OpenSwoole** – PHP extension adding async I/O, coroutines, HTTP server, WebSockets
* **RoadRunner** – Go server that keeps PHP workers “warm” and reuses them
* **FrankenPHP** – modern, Go-based PHP server with async features, HTTP/2, etc.

When people say “async PHP”, they basically mean:

> “Using PHP in a **Node-like** or **Go-like** way, with a long-running event loop and non-blocking I/O, instead of classic PHP-FPM ‘fire and forget’ scripts.”

---

## 4. Key concepts in async PHP

### a) Event loop

A central loop that:

* Keeps track of:

  * active connections
  * timers
  * pending I/O operations
* Repeatedly:

  * checks what is ready (e.g., socket readable)
  * calls the appropriate callbacks / resumes coroutines

In pseudo-PHP:

```php
$loop = new EventLoop();

$loop->onReadable($socket, function () use ($socket) {
    $data = fread($socket, 8192); // non-blocking
    // handle data...
});

$loop->run();
```

### b) Non-blocking I/O

Instead of:

```php
$result = $db->query("SELECT ..."); // blocks
```

you do something like:

```php
$promise = $db->queryAsync("SELECT ..."); // returns immediately

$promise->then(function ($result) {
    // handle result when ready
});
```

Or with coroutines/fibers style:

```php
$result = yield $db->queryAsync("SELECT ...");
// looks linear, but is non-blocking under the hood
```

### c) Fibers, coroutines, promises

* **Promises**: “I’ll give you the result later” objects (`then()`, `await` equivalent).
* **Coroutines / generators**: Use `yield` to suspend/resume a function.
* **Fibers** (PHP 8.1+): Lower-level primitive allowing cooperative multitasking, powering nicer async libraries (esp. Amp v3).

You don’t *have* to understand all the internals, but conceptually:

> Async PHP rewrites I/O operations so your script can **start multiple things and wait for them all** without blocking the whole process.

---

## 5. What async PHP is **not**

Important distinctions:

* **Not the same as “running many PHP-FPM workers”**

  * That is still *synchronous per request*, just in parallel processes.
* **Not magic parallel CPU**

  * Async helps mostly with **I/O-bound** workloads (network, DB).
  * Heavy CPU work is still limited by one core per process (unless you spawn more processes or use pthreads, etc.).

So:

* If your app spends most time doing *CPU* (e.g., big image processing), async won’t help much.
* If your app spends most time **waiting on I/O** (APIs, DB, Kafka, Redis, HTTP), async can give big gains.

---

## 6. When async PHP makes sense

**Good use cases:**

* **High-throughput API gateway / microservices** doing lots of HTTP calls to other services.
* **WebSockets / real-time apps** (chat, notifications, dashboards).
* **Kafka / RabbitMQ consumers** (long-running workers).
* **Streaming** data (SSE, file streaming, proxying other APIs).

**Less useful:**

* Small/medium classic websites with “request–DB–template–response”.
* Apps where complexity cost > performance benefit.

---

## 7. One sentence summary

> **Async PHP** = using PHP with an event loop, non-blocking I/O, and long-running processes (ReactPHP, Amp, Swoole, RoadRunner, FrankenPHP, etc.) so one PHP worker can handle many concurrent tasks, especially I/O-heavy ones, instead of the classic “one blocking script per request” model in PHP-FPM.

If you want, we can next map this directly to **Symfony** and look at how async runners like **FrankenPHP / RoadRunner / OpenSwoole / ReactPHP** change the runtime model of your Symfony app and when it’s worth migrating.


---

Nice, let’s ground this in something super concrete.

---

## Simple real-world use case

**Use case:**
You have a **REST API endpoint** `/dashboard` that must:

* Get **user profile** from Service A
* Get **orders** from Service B
* Get **recommendations** from Service C

All 3 are HTTP APIs.

### 1. Classic (sync) PHP-FPM

Each call is done **one after another**:

```php
// PSEUDO-CODE: classic blocking PHP

$profile = http_get('https://svc-a/profile/123');    // 200 ms
$orders = http_get('https://svc-b/orders/123');      // 300 ms
$recs    = http_get('https://svc-c/recs/123');       // 250 ms

// Total time ≈ 200 + 300 + 250 = 750 ms
return json_encode(compact('profile', 'orders', 'recs'));
```

* Request time = **sum of all latencies**
* Each PHP-FPM worker handles **1 request at a time**

**Flow:**

```mermaid
sequenceDiagram
    participant Client
    participant PHP
    participant A as Service A
    participant B as Service B
    participant C as Service C

    Client->>PHP: GET /dashboard
    PHP->>A: GET /profile
    A-->>PHP: profile
    PHP->>B: GET /orders
    B-->>PHP: orders
    PHP->>C: GET /recs
    C-->>PHP: recs
    PHP-->>Client: combined JSON
```

---

### 2. Async PHP version (parallel external calls)

Now use **async PHP** (example with **ReactPHP HTTP client** idea):

```php
<?php

use React\EventLoop\Factory;
use React\Http\Browser;

$loop = Factory::create();
$client = new Browser($loop);

$profilePromise = $client->get('https://svc-a/profile/123');
$ordersPromise  = $client->get('https://svc-b/orders/123');
$recsPromise    = $client->get('https://svc-c/recs/123');

$all = React\Promise\all([
    'profile' => $profilePromise,
    'orders'  => $ordersPromise,
    'recs'    => $recsPromise,
]);

$all->then(function ($responses) {
    // $responses['profile']->getBody() etc.
    echo json_encode([
        'profile' => (string) $responses['profile']->getBody(),
        'orders'  => (string) $responses['orders']->getBody(),
        'recs'    => (string) $responses['recs']->getBody(),
    ]);
});

$loop->run();
```

Key points:

* All 3 HTTP calls are **started at once**.
* Total time ≈ **max(200, 300, 250)** = **~300 ms**, not 750 ms.
* One async worker can keep **hundreds of such requests “in flight”**.

**Flow:**

```mermaid
sequenceDiagram
    participant Client
    participant AsyncPHP as Async PHP
    participant A as Service A
    participant B as Service B
    participant C as Service C

    Client->>AsyncPHP: GET /dashboard
    AsyncPHP->>A: GET /profile (non-blocking)
    AsyncPHP->>B: GET /orders (non-blocking)
    AsyncPHP->>C: GET /recs (non-blocking)
    A-->>AsyncPHP: profile ready
    C-->>AsyncPHP: recs ready
    B-->>AsyncPHP: orders ready (last)
    AsyncPHP-->>Client: combined JSON
```

---

## Why this is a **good async use case**

* **I/O-bound**: most time is waiting for other services.
* **Easy win**: parallelize external calls → lower latency.
* **Scales better**: fewer PHP processes can handle more concurrent users.

That’s the simplest mental model:
**“Any time your PHP app needs to wait on multiple slow I/O things, async lets you wait for all of them at once instead of one-by-one.”**

---

Good question, because “async PHP” sounds like some secret new PHP mode. It isn’t; it’s more like **different runtimes + libraries** on top of normal PHP.

Let’s break it down.

---

## 1. Is async PHP “a new PHP” or an extension?

There are **three main ways** to do async in PHP:

1. **Pure userland libraries** (no special extension required)

   * **ReactPHP** – event loop + non-blocking I/O in PHP. ([reactphp.org][1])
   * **Amp** – async framework using coroutines, promises, Fibers. ([amphp.org][2])
   * These are installed via **Composer**, not PECL.

2. **Native C extensions** (extra power)

   * **Swoole / OpenSwoole** – PHP extension adding async I/O, coroutines, HTTP server, WebSockets, etc. ([Open Swoole PHP][3])
   * Installed via **PECL** (`pecl install openswoole`), enabled in `php.ini`.

3. **Alternative servers / app runners**

   * **RoadRunner**, **FrankenPHP**, etc. These are **external servers** (often in Go/Rust).
   * They keep PHP workers **alive** and can integrate with async libs (ReactPHP/Amp) or extensions, but your PHP code is still “normal” PHP.

So:

* **You don’t get async magically “by enabling a flag in PHP”.**
* You get it by using **a library** (ReactPHP/Amp) and/or **an extension/server** (Swoole, OpenSwoole, RoadRunner, FrankenPHP).

---

## 2. Can async be done in *pure* PHP?

Short answer: **Yes, to a large extent.** But there are limits.

### How pure-PHP async works

Libraries like **ReactPHP** and **Amp** do this:

* Implement an **event loop** in PHP (using `stream_select`, `uv`, etc.). ([reactphp.org][1])
* Wrap sockets, timers, subprocesses, etc. into **non-blocking abstractions**.
* Provide:

  * **Promises** (`then()` style)
  * **Coroutines** (`yield` / Fibers) so code can look sequential. ([amphp.org][2])

With PHP 8.1+, they can also use **Fibers** to make async code look more like sync code: ([PHP][4])

```php
// Pseudo-style example with Amp (simplified):

$result = Amp\Future\await(Amp\Http\Client\request('https://api.example.com'));
// Looks blocking but actually runs on event loop in background
```

So yes:

* You can write fully async HTTP servers, clients, TCP servers, etc.
* **Only with Composer packages.** No PHP extension strictly required.

### The limitation

Some PHP APIs are **inherently blocking** and cannot be made non-blocking in pure userland:

* `PDO`/`mysqli` default drivers
* `file_get_contents()`
* Most of the classic standard library

You can work around this by:

* Using **async-specific clients** (e.g. `amphp/mysql`, `react/mysql`, async HTTP clients). ([Medium][5])
* Or offloading blocking work to **separate worker processes**.

But **you can’t turn `PDO::query()` into real non-blocking I/O purely in PHP**, because the C extension itself is blocking. ([Medium][5])

That’s where extensions like **OpenSwoole** shine: they provide **non-blocking drivers at C level** (e.g. async MySQL, Redis, HTTP client). ([Open Swoole PHP][3])

---

## 3. What exactly do ReactPHP / Amp add?

Think of them as **standard async toolbox** for PHP:

* **ReactPHP**:

  * Event loop
  * Non-blocking streams
  * TCP/UDP servers, HTTP server/client, DNS, process handling… ([reactphp.org][1])

* **Amp**:

  * Event loop
  * **Coroutines** + promises
  * Async HTTP client, MySQL, etc. ([amphp.org][2])

They are **libraries**, not special PHP modes.

So if you ask:

> “Do I *have* to use ReactPHP or Amp to do async?”

Practically:

* You **could** build your own event loop with `stream_select()` etc., but
* That’s like writing your own mini-Node.js.
* Using **ReactPHP/Amp** is the sane choice.

---

## 4. What do Swoole / OpenSwoole add?

These are **PHP extensions** written in C, plus an async server: ([Open Swoole PHP][3])

* Provide an **HTTP server** and **WebSocket server** directly in PHP.
* Built-in **async I/O**, **coroutines**, **Fibers integration**.
* Async drivers for:

  * MySQL (`Swoole\Coroutine\MySQL`)
  * Redis
  * HTTP client, etc.

Example shape (simplified):

```php
$server = new OpenSwoole\HTTP\Server("0.0.0.0", 9501);

$server->on("request", function ($req, $res) {
    // can use coroutines here to do parallel I/O
    $res->end("Hello async world");
});

$server->start();
```

So **with OpenSwoole**:

* You still write PHP.
* But the whole runtime is powered by a **native async engine** instead of pure PHP.

---

## 5. Where do Fibers fit?

* **Fibers** are a core PHP 8.1 feature, not a library. ([PHP][4])
* They allow **cooperative multitasking** (functions that can pause and resume without changing call sites).
* Async frameworks (Amp, ReactPHP, Framework X, FrankenPHP integrations) use Fibers to give you **“sync-looking” async code**. ([framework-x.org][6])

But:

* Fibers alone **do not give you non-blocking I/O**.
* You still need **an event loop + async I/O APIs** (ReactPHP/Amp/Swoole/FrankenPHP’s async integrations).

---

## 6. TL;DR in your language

* **Async PHP is not one built-in thing.**

* It’s:

  * **Libraries** like ReactPHP/Amp (pure PHP, Composer).
  * **Extensions** like OpenSwoole (PECL, C-level async).
  * **Runtimes** like RoadRunner / FrankenPHP that keep PHP alive and can cooperate with async libs.

* You **can** do async with *only* PHP + Composer (ReactPHP/Amp).

* But to make some things truly non-blocking (PDO, curl, etc.) you often want **custom async drivers** or **extensions**.

The interesting part for you as a dev is to decide:

* **“Pure PHP async stack?”** → ReactPHP / Amp.
* **“High-performance server with async built in?”** → OpenSwoole, RoadRunner, FrankenPHP, etc.

From there we can plug it into your Symfony / API Platform world and design a concrete stack (e.g. FrankenPHP + Amp + async DB/HTTP client).

[1]: https://reactphp.org/?utm_source=chatgpt.com "ReactPHP: Event-driven, non-blocking I/O with PHP - ReactPHP"
[2]: https://amphp.org/amp?utm_source=chatgpt.com "Coroutines, Futures, and Cancellations in PHP"
[3]: https://openswoole.com/?utm_source=chatgpt.com "Open Swoole: PHP Server with Async IO, Coroutines and ..."
[4]: https://www.php.net/manual/en/language.fibers.php?utm_source=chatgpt.com "Fibers - Manual"
[5]: https://medium.com/%40skowron.dev/stop-blocking-your-php-real-async-i-o-with-symfony-fibers-amp-and-frankenphp-step-by-step-929e8af1149b?utm_source=chatgpt.com "Stop Blocking Your PHP: Real Async I/O with Symfony, ..."
[6]: https://framework-x.org/docs/async/fibers/?utm_source=chatgpt.com "Fibers - Framework X documentation"
