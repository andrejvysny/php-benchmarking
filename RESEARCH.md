High-Performance Symfony Runtimes: ReactPHP vs FrankenPHP vs OpenSwoole vs RoadRunner
Overview – Replacing Traditional PHP-FPM
Modern Symfony applications (especially API services and microservices) can achieve lower latency and higher throughput by using alternative PHP runtimes instead of the classic PHP-FPM model. PHP-FPM spawns a new PHP process (or reuses a pool) for each request, reloading the entire Symfony kernel and all services on every request. By contrast, runtimes like ReactPHP, FrankenPHP, OpenSwoole, and RoadRunner keep the application (or parts of it) in memory between requests
. This avoids repetitive bootstrapping overhead and allows handling more requests with less latency and resource usage
. All of these options are compatible with Docker/Kubernetes deployment (each can run inside a container listening on a port), but they differ in architecture and suitability for various use cases. Below, we compare these four technologies in the context of Symfony – focusing on API/microservice use, performance, container orchestration, and compatibility with tools like Doctrine ORM and API Platform.
ReactPHP – Event-Loop Library in Pure PHP
ReactPHP is an event-driven, non-blocking I/O library for PHP. Unlike the other solutions, ReactPHP is not a full-fledged server by itself but a low-level toolkit to build asynchronous applications (similar to Node.js’s event loop, but within PHP)
. You can use ReactPHP to create a custom HTTP server that runs your Symfony application. Symfony’s Runtime component even supports running on ReactPHP (and similar loops) without changes to your code
.
Architecture: Runs PHP in a single long-lived process with an event loop (no new process per request). This means the Symfony kernel can be booted once and handle many requests sequentially or concurrently (if I/O is non-blocking). It’s pure PHP (no extensions needed), making it easy to use in any Docker container with PHP.
Performance: Because it keeps the app in memory, it avoids repeated bootstrap overhead. However, concurrency is limited by PHP’s single-threaded nature – one ReactPHP loop can handle only one CPU core and one request at a time unless your code uses asynchronous, non-blocking calls to yield control. In a typical Symfony app (with blocking database calls via Doctrine, etc.), a ReactPHP server would essentially process one request after another
. True parallelism requires running multiple ReactPHP processes or using techniques like fibers for I/O concurrency. In practice, ReactPHP shows performance gains mainly by skipping kernel reinitialization, not by handling thousands of simultaneous connections as efficiently as Swoole. It also requires careful memory management (clearing objects after each request) if you don’t fully reboot the kernel on each loop iteration
.
Developer Experience: Using ReactPHP with Symfony often means writing a custom server script (or using a tool like PHP-PM which was built on React). This is more involved than using Symfony’s built-in HTTP server or FPM. You need to integrate the Symfony HTTP kernel with React’s Http component or similar, and ensure each request is properly handled and then the environment is reset (e.g. clear Doctrine Unit of Work, close open streams). Debugging can be tricky because a memory leak in one request can affect subsequent ones.
Use Cases: ReactPHP is a good fit for specialized microservices that need long-lived processes or real-time capabilities (e.g. handling WebSockets or SSE), where you might intermix Symfony code with asynchronous operations. It’s also an option if you prefer a pure-PHP solution without extensions. However, it’s not the easiest or most common choice for high-throughput APIs because other solutions (FrankenPHP, RoadRunner, Swoole) provide more turnkey concurrency. In summary, ReactPHP offers flexibility but at the cost of requiring a different programming model (explicit async handling) and typically doesn’t outperform the others in raw throughput for typical web APIs.
FrankenPHP – Modern App Server Embedded in Caddy (Go)
FrankenPHP is a new application server for PHP, created by Symfony/API-Platform developers. It embeds the PHP runtime into the Go-based Caddy web server
. In effect, Caddy + PHP become a single server process. FrankenPHP can run in two modes:
Classic mode: behaves like a drop-in replacement for PHP-FPM (you can use it with minimal/no code changes, just like FPM)
. Caddy will manage PHP processes (or threads) similarly to how FPM does, but more efficiently.
Worker mode: the Symfony app boots once and stays in memory, and each request is handled by reusing that in-memory kernel (no reloading)
. This mode provides maximum performance – drastically reducing latency per request and CPU usage by avoiding repeated service construction
. In worker mode, FrankenPHP essentially spawns a pool of threads within the Caddy process, each handling PHP requests with the fully loaded Symfony kernel available in memory.
Performance: FrankenPHP’s worker mode has shown significantly better throughput and latency than PHP-FPM. Benchmarks on a real Symfony app found that FrankenPHP handled ~50% more requests per second than PHP-FPM under high load, with far lower latency at equivalent throughput
. Under stress (e.g. 2000+ RPS), FPM’s average response times degraded into the seconds while FrankenPHP stayed in the single-digit milliseconds
. The benefit comes from eliminating the “cold start” on each request – “every single request reboots the entire framework” under FPM, whereas FrankenPHP’s workers remove that cost entirely
. Also, because FrankenPHP runs within Caddy, it natively supports modern protocols like HTTP/3 and can terminate TLS, etc. without an external proxy
 (this is useful in Kubernetes if you want to use Caddy’s robust features, though many will still use an ingress controller for TLS). Compatibility & Tooling: In classic mode, “it works out of the box” with existing Symfony code
. In worker mode, you might need minor adaptations to ensure request-specific data is reset. Symfony has official integration for FrankenPHP – Symfony’s Docker skeleton now uses FrankenPHP by default, and the framework is designed to support it. This means things like clearing the Doctrine EntityManager between requests are handled (DoctrineBundle will clear the EM after each HTTP request to prevent memory leaks in worker mode
). According to the Symfony team, FrankenPHP “makes your Laravel and Symfony projects faster than ever thanks to their official integrations with the worker mode.”
. It also has built-in support for real-time “push” features (like server-sent events or websockets) and Mercure, which are useful for live APIs
. Developer Experience: FrankenPHP is fairly easy to adopt if you’re already using Docker and Symfony. Switching from FPM to FrankenPHP can be as simple as using the Symfony Docker setup which comes with FrankenPHP configured. In worker mode, you may use env vars (like APP_RUNTIME=Runtime\FrankenPhpSymfony\Runtime) to enable the custom runtime
. Configuration is moderate – you might tune thread counts or memory limits, but you don’t have to rewrite your app. On the downside, FrankenPHP is very new. It’s “emerging, not yet widely battle-tested”
. The community is growing (it’s backed by the PHP Foundation now
), but it’s smaller compared to more mature solutions. Early adopters report good results, but being an early technology means you may encounter edge-case bugs. Docker deployment is straightforward – FrankenPHP provides a single binary (you can curl it into a PHP image as shown in the docs) and a Caddyfile for config
. Use Cases: FrankenPHP is ideal if you want speed-up in a mostly traditional Symfony app. For a Symfony API Platform project or any API backend, FrankenPHP can boost throughput significantly with minimal changes – you get faster responses per instance, which means you can handle more load with fewer pods/containers. It’s also a great choice when you want modern web features (HTTP/2, HTTP/3, TLS) in your PHP server out-of-the-box
. If you have legacy Symfony apps or monoliths you want to scale, FrankenPHP (especially in classic mode) offers a gentle path: you can drop it in to replace FPM and instantly get some performance gains without code changes
, then optionally move to worker mode for even more improvement. The main caution is simply its newness – you should perform testing for memory leaks or unusual behaviors, though none have been show-stoppers so far in reported use.
OpenSwoole – Asynchronous PHP Extension (Swoole)
OpenSwoole (often just called Swoole) is a PHP extension that provides an asynchronous, coroutine-based runtime for PHP
. It fundamentally changes the PHP execution model by introducing an event loop and lightweight threads (coroutines) at the extension level. With Swoole, you typically write a PHP script that creates an HTTP server which can handle thousands of connections in one process using non-blocking I/O. Swoole has been in development for years and is quite popular in Asia for building high-performance network services
.
Concurrency Model: Single-threaded event loop, augmented by coroutines for concurrent tasks within that single thread
. It’s similar to Node.js’s model but even allows concurrent execution via coroutines (somewhat like async/await or fibers). Swoole can also spawn multiple worker processes (multi-process) to utilize multiple CPU cores. The result is extremely high concurrency per machine – a single Swoole server can handle a very large number of simultaneous requests or long-lived connections without spawning new OS processes for each.
Performance: Among these options, Swoole offers very high throughput. In benchmarks focused on raw performance, Swoole often tops the charts. For example, comparisons of Symfony runtimes have shown “the superiority of OpenSwoole and Swoole” in achieving low latency and high RPS (requests per second) under heavy load
. It excels in scenarios with real-time features (websockets, chats, streaming) where maintaining many concurrent connections is required
. However, to fully utilize Swoole’s power in a Symfony app, you need to ensure you’re not blocking the event loop with long synchronous operations – otherwise Swoole will still process things one at a time during those blocks. Swoole provides async clients for MySQL, Redis, HTTP, etc., but most PHP libraries (like Doctrine or Guzzle) are built for synchronous use and won’t automatically yield to the loop
. That means out-of-the-box, a Symfony+Doctrine app on Swoole might work, but each DB query will block the entire server thread. You would either accept that (and run multiple worker processes), or need to adopt coroutine-friendly database clients or other optimizations to see huge gains.
Compatibility & Code Changes: Swoole requires a different coding model for best results
. Standard Symfony code will run on Swoole, but you may encounter issues with libraries that assume a request/response lifecycle ends with script termination. For instance, static caches or singletons persist across requests. You must reset the application state (services, EntityManager, etc.) after each request to avoid leaks or data pollution. There are community bundles (e.g. K911’s Swoole bundle) to integrate Symfony with Swoole, and they handle some of this (resetting kernel, clearing Doctrine, etc.). Still, not all bundles or libs have been tested in this environment. As the Icinga comparison notes, Swoole’s compatibility with traditional PHP libraries is “low” – many will not work unless you refactor them or use special adapters
. The learning curve is steeper if you’re new to async programming
. For example, using coroutine-based libraries, understanding how Swoole’s event loop differs from typical PHP execution, and dealing with things like channel or timer APIs.
Deployment: Using Swoole in Docker/K8s means using a PHP image with the Swoole extension installed (there are official images for Swoole, or you can pecl install openswoole). You’ll run the PHP script that starts the Swoole HTTP server listening on a port. One consideration: if you want multiple replicas or processes, you might either run multiple Swoole workers within one container (configured via Swoole’s settings), or simply run one Swoole server per container and scale pods horizontally. Both approaches work. Swoole has no problem running in Kubernetes or Swarm – it’s just a server on a port.
Use Cases: OpenSwoole shines for real-time, highly concurrent systems – e.g. a Symfony-based websocket server, chat service, game server, or a microservice that needs to handle tons of simultaneous requests (especially if they are I/O-bound). It’s perhaps overkill for a simple REST API that mainly does short database queries, because in such cases RoadRunner or FrankenPHP can already give you great performance without the complexity. But for cutting-edge performance needs, Swoole can deliver. Notably, Swoole (original proprietary version and OpenSwoole fork) has been used at large scale by companies (it’s “widely adopted, especially in Asia”
). Developer feedback often praises the ability to do things “you won’t want to go back” from once you see PHP doing true async
. At the same time, others note that RoadRunner has better documentation and Symfony bundle support than Swoole
, which can influence developer experience. If your team is comfortable with async patterns or you have a use-case that demands maximum concurrency, OpenSwoole is a strong option.
RoadRunner – Go-Powered PHP Application Server
RoadRunner is a high-performance application server written in Go that runs PHP worker processes underneath
. Think of it as a replacement for the “web server + FPM” combo – RoadRunner itself is a server (handling incoming HTTP, among other things), and it manages a pool of persistent PHP worker processes that execute your application code. Each worker loads your Symfony app kernel once, and then RoadRunner feeds it multiple requests via an efficient IPC (no slow CGI overhead)
. This model is somewhat similar to FrankenPHP’s worker mode, but RoadRunner runs as a separate binary (outside of PHP) and communicates with PHP processes, whereas FrankenPHP/Caddy runs within one process.
Performance: RoadRunner eliminates the per-request startup overhead just like FrankenPHP and Swoole do – it “keeps your app loaded in memory” and thus avoids the bootstrap on each request
. Concurrency is achieved by running multiple PHP workers in parallel (multi-process model). Each worker still handles one request at a time (PHP remains single-threaded per worker), but with (for example) 8 workers you can handle 8 concurrent requests in one RoadRunner instance, and so on. Because the coordination is done in a fast Go process, RoadRunner can distribute load to workers very efficiently. Users have reported major improvements in throughput and latency by switching from Nginx+PHP-FPM to RoadRunner. For instance, one team saw average response times drop by 60% (e.g. 200ms down to 40ms) and were able to handle 1000+ RPS with ease after moving to RoadRunner
. Another report mentioned “almost cut our response times in half” at a few hundred RPS, with RoadRunner handling it without issues
. Under the hood, RoadRunner also tends to use less memory and CPU under load because of reduced overhead and better resource sharing
. It also has a preloading advantage: even if you had PHP-FPM with Opcache preloading, RoadRunner’s always-warm workers keep all the used code and data in memory, which proved more effective in practice
.
Features & Ecosystem: RoadRunner comes with a rich plugin system (being a Go application). It can serve static files, manage gRPC servers, run queue consumers, timers, etc., all integrated in one binary
. For Symfony/Laravel, there are community bundles that make integration easier – for example, the Baldinof RoadRunner Bundle for Symfony provides features like automatically resetting Doctrine’s EntityManager and other services between requests
. This addresses issues like Doctrine’s identity map growing over multiple requests (similar to how Symfony’s kernel.reset mechanism works for services) so that long-running workers don’t accumulate state. With such bundles, compatibility is quite good: you typically don’t need to modify your Symfony code; you just ensure that your services are stateless between requests or are properly reset. RoadRunner is considered to “integrate well with frameworks like Laravel or Symfony”
. Indeed, Symfony’s Runtime component can detect RoadRunner and work seamlessly with it
. Developer feedback on RoadRunner is positive regarding documentation and support – as one user noted, it’s better documented and has more configuration options than Swoole, making it easier to get running in Symfony
.
Deployment: Running RoadRunner in Docker/K8s is relatively straightforward. You need the RoadRunner binary (available on GitHub releases) and PHP CLI in the container. Typically, you’d build an image that includes your PHP code and the rr binary, along with a config file (.rr.yaml). RoadRunner can fully replace a web server – it listens on a port for HTTP. In Kubernetes, you might run one RoadRunner process per pod (with multiple PHP workers internally). You do not need a separate Nginx sidecar for PHP – in fact, many use RoadRunner to simplify infrastructure (e.g. one container instead of an Nginx container + FPM container)
. This reduces overhead and makes scaling easier. RoadRunner’s built-in process manager will ensure the PHP workers stay alive and recycle them after a certain number of requests (to avoid memory bloat, similar to FPM’s max_requests).
Use Cases: RoadRunner is a great general-purpose high-performance runtime for APIs, microservices, and backend workers. It’s explicitly “well suited for APIs, microservices, and applications with high throughput”
. If you have a Symfony API that needs to handle a lot of traffic with low latency, RoadRunner is an excellent choice – as evidenced by multiple teams achieving large performance and cost gains
. Additionally, if your app also needs background job processing, RoadRunner can unify that (with its queue plugin, you could run workers that pick up jobs without needing a separate RabbitMQ consumer process – though Symfony’s Messenger would need an adapter). Compared to FrankenPHP, RoadRunner is more mature (it’s been used in production for a few years and is actively developed)
. It’s also at a stable release (the latest RoadRunner 3.x is solid). The downside is a bit more complexity in setup and debugging; since there’s an extra layer (the Go server), you might need to learn its configuration and be careful with things like how you deploy updates (you generally restart the pod or send a signal to RoadRunner to reload workers). That said, feedback from high-scale users is very positive – they report that once it’s set up, it runs smoothly and even reduces infrastructure complexity and costs
.
Key Comparison and Recommendations
Each of these runtimes can be “the best” depending on your Symfony project’s needs. Here’s a comparison of critical factors and recommendations:
Performance & Scalability: All four outperform traditional PHP-FPM for high-throughput scenarios by reusing the app between requests. If raw throughput and concurrency is your top priority (e.g. needing the absolutely lowest latency at thousands of RPS), OpenSwoole has the edge with its coroutine concurrency – it can handle the most connections in a single process
. RoadRunner and FrankenPHP also deliver excellent throughput and are more than enough for most API/microservice needs, often yielding 2x performance improvements over FPM
. ReactPHP can improve latency by avoiding bootstrapping, but to scale beyond one core or handle truly high concurrency, you’d need to run multiple processes or ensure non-blocking I/O, which is a more manual effort. In practice, RoadRunner and FrankenPHP provide a great balance of high performance with easier integration. For example, one high-scale Symfony API saw ~60% latency reduction after moving to RoadRunner
, and FrankenPHP shows similar gains in benchmarks
 – these will cover the needs of most projects.
Compatibility (Doctrine ORM, API Platform, etc.): If your Symfony app uses Doctrine ORM, API Platform, or other common bundles, the safest choices are FrankenPHP or RoadRunner. Both are designed to work with standard Symfony apps with minimal tweaks. They preserve the “shared-nothing” request model logically (each request eventually terminates and resets the app state, even though the process persists). Symfony has official or de-facto support for these (e.g. API Platform’s Docker is FrankenPHP by default; Symfony has a RoadRunner bundle). Doctrine can be used in all these environments, but you must clear the Entity Manager after each request to avoid identity map issues. This is handled automatically in Symfony’s Doctrine bundle or by bundles like Baldinof’s for RoadRunner
. RoadRunner’s bundle and Symfony’s runtime will ensure Doctrine\ORM\EntityManager#clear() is called and connections are reset if needed. FrankenPHP likewise has had issues raised and addressed regarding Doctrine persistence (e.g. ensuring persistent connections don’t break, and using Symfony’s built-in reset mechanisms)
. OpenSwoole, on the other hand, is less compatible out-of-the-box with things like Doctrine and API Platform. They can run, but you might hit issues: e.g. Doctrine’s default DB connections are blocking (stalling Swoole’s loop) and its UnitOfWork might retain entities – you would need to manually clear or use community workarounds. Also, API Platform (which heavily relies on Symfony conventions, Doctrine, serializers) would mostly work on Swoole, but any part that assumes request isolation might need review. ReactPHP falls in a similar camp: you can run Symfony, Doctrine, etc., but you’ll rely on Symfony’s runtime to handle interface and you must be careful to reset state. In summary, for a typical Symfony API/microservice using Doctrine and API Platform, FrankenPHP or RoadRunner will give you the least headache and most immediate benefit. Swoole is powerful but likely overkill unless you’re specifically pushing the concurrency limits or needing async workflows. ReactPHP would not be the first choice unless you have a niche scenario that demands it (or you want to avoid extensions/Go binaries entirely).
Developer Experience & Community: RoadRunner and OpenSwoole are mature – RoadRunner has an active community and is used in production by many (including Laravel Octane users)
, and Swoole has been battle-tested (especially in non-Western markets)
. FrankenPHP is new and evolving, but it has strong backing (PHP Foundation, Symfony team) and is rapidly improving. It might have fewer community answers available today, but it’s likely to grow quickly given its official endorsements. ReactPHP is somewhere in between: it’s been around for many years (mature as a library), but its community is more niche (folks building custom async solutions). If your team is already familiar with async programming (Promises, event loops), Swoole or ReactPHP can be reasonable, but if not, there will be a learning curve – whereas RoadRunner/FrankenPHP let developers mostly write code the same way as with FPM. As one developer noted about Swoole vs RoadRunner: “RoadRunner [is] better documented, with more config options and integrated bundle”
. This can mean faster onboarding and easier debugging. The Symfony ecosystem support tilts toward FrankenPHP and RoadRunner. Symfony’s maintainers explicitly support those runtimes now, so you can expect continued improvements in compatibility. For instance, Symfony’s HttpKernel has Kernel::terminate() and reset logic that these runtimes leverage to clean up between requests, and Symfony will likely address any edge cases (like the Doctrine issue) at the framework level
.
Docker/Kubernetes Deployment: All four can be containerized and orchestrated, but their deployment patterns differ:
FrankenPHP: Easiest if you use the Symfony Docker setup – it now defaults to FrankenPHP, so you get a Docker Compose with Caddy/FrankenPHP configured. In Kubernetes, you’d run FrankenPHP as your app container; since it’s built on Caddy, it can handle TLS and HTTP/3 if you expose it directly (or you can put it behind an Ingress/Nginx if preferred). Scaling is as usual (multiple pods). Each FrankenPHP process can spawn multiple PHP threads internally, so you might not need as many replicas as with FPM.
RoadRunner: You can use the official RoadRunner Docker image or roll your own. One container running rr serve can replace an Nginx+FPM pair. In Kubernetes, that simplifies pod architecture (you don’t need two containers per pod). RoadRunner’s YAML config lets you fine-tune worker counts to match CPU limits. It’s well-suited for container environments – users have reported more predictable resource usage and easier scaling after switching to RoadRunner in Kubernetes
.
OpenSwoole: Requires a custom PHP build or image with the extension. There are Docker images maintained by the Swoole community. In K8s, you typically treat it similarly to RoadRunner: one container running the Swoole HTTP server on a port. Swoole can use multiple processes if configured (worker_num), but many prefer one process per container and scale horizontally. Keep in mind, Swoole being an extension means you can’t hot-reload it easily – you’d restart the container to deploy new code (same as others, really).
ReactPHP: Very straightforward to containerize (just PHP code), but you might still want an external process manager. Often, people run multiple instances of a ReactPHP server behind a load balancer if one instance isn’t enough. You might use something like Supervisord or simply rely on Kubernetes to manage multiple pods each running one ReactPHP server. There’s no special integration required – just ensure your container runs the PHP script (which starts the loop) on startup.
Use-Case Recommendations:
For a classic API Platform or Symfony API service where the goal is to maximize request throughput and minimize latency with minimal refactoring: RoadRunner or FrankenPHP are top choices. RoadRunner has a longer track record and robust features (good for complex microservices needing queues, etc. in one runtime). FrankenPHP is catching up fast and offers a very convenient path if you’re already in Symfony’s orbit (plus cutting-edge features like HTTP/3 support out-of-box). Both will work well on Docker/K8s and support Doctrine, Messenger, etc., with proper bundles.
If your application is more of a real-time system, uses websockets, or needs to handle tens of thousands of concurrent connections (e.g. a chat server, live gaming, or high-frequency trading system), OpenSwoole might be more appropriate. It excels in scenarios where holding many connections and doing asynchronous I/O is the bottleneck. It’s also a fit if you want to leverage PHP for async processing (e.g. making many outbound HTTP calls concurrently within one process – Swoole can do that efficiently while FPM/RoadRunner would require multiple processes).
If you are building a specialized service or daemon in Symfony and want full control over async operations (or prefer not to add extensions or Go binaries), you might choose ReactPHP. For example, a lightweight microservice that streams data from one source to another, or a long-running CLI that uses Symfony components and needs asynchronous timers or events, could use ReactPHP. It’s also an option for development experimentation, as it runs anywhere PHP runs.
If you have a legacy Symfony app (monolith) and just want a quick performance boost without changing code, FrankenPHP in classic mode is very appealing. As noted, FrankenPHP can act as a “drop-in replacement for PHP-FPM, offering immediate performance improvements without changing your code”
. Over time, you can consider switching it to worker mode.
For maximum stability and support, some may still choose to stick with PHP-FPM in containers and scale horizontally – but the trend in 2024 and beyond is that these alternative runtimes are becoming stable enough for production and provide tangible gains in efficiency
. Many teams have already used them at scale (1k+ RPS) with success
. RoadRunner’s and FrankenPHP’s ability to cut infrastructure cost by doing more with each container is a compelling reason to adopt them
.
Conclusion
Moving away from the traditional “shared-nothing” PHP request model can yield significant performance improvements for Symfony applications, particularly APIs and microservices where throughput and latency are critical. ReactPHP, FrankenPHP, OpenSwoole, and RoadRunner each offer a path to persistent, high-performance PHP:
ReactPHP – a flexible library for async PHP; great for custom realtime microservices, but requires more developer control and is less plug-and-play for standard apps.
FrankenPHP – the new Go-powered app server (with Caddy) that’s Symfony-friendly. Easiest drop-in for legacy apps (classic mode) and powerful in worker mode. It’s modern and promising, with slightly less “battle history” so far.
OpenSwoole – the powerhouse for extreme concurrency and async genius. Best for specialized high-concurrency scenarios or if you need the absolute lowest overhead per connection, but demands an async-aware coding approach.
RoadRunner – a proven high-performance runtime with a good balance of speed and practicality. Very suitable for Symfony APIs with heavy load, already used in production to cut response times and costs
. Offers rich features via plugins and has strong community support.
In the context of Docker/Kubernetes, all these can be containerized and orchestrated effectively. They allow you to run fewer, more efficient containers handling higher traffic per instance, which can simplify scaling (e.g. no separate web server needed in many cases) and reduce resource usage
. Doctrine ORM and API Platform compatibility is largely solved for FrankenPHP and RoadRunner through official integration – you can confidently run a Doctrine-heavy API on these, as long as you use the provided middleware to clear the EntityManager and avoid static memory accumulation
. Swoole and ReactPHP might need a bit more tweaking for such full-stack frameworks, but they are not incompatible – they just require you to be aware of the pitfalls (e.g. manual resets, using coroutine-friendly clients for I/O, etc.)
. In summary, for most Symfony API and microservice projects, RoadRunner and FrankenPHP emerge as the top choices due to their combination of performance, ease of integration, and growing support. OpenSwoole is the go-to when you truly need what it offers (massive concurrency or real-time async processing). ReactPHP remains a powerful tool for specific cases but is less commonly the first choice for general Symfony app deployment. Adopting any of these runtimes means thinking of PHP as a long-running application server rather than a per-request script, which is a paradigm shift the PHP community is increasingly embracing
. The payoff is substantial – lower latencies, higher throughput, and more efficient use of resources – which is exactly what high-performance Symfony applications in 2025 demand. Sources:
Comparative overview of FrankenPHP, RoadRunner, and OpenSwoole (architecture, pros/cons, use cases)
Icinga Blog – “Alternatives to PHP-FPM: RoadRunner, Swoole and FrankenPHP” (Quick comparison table of setup complexity, performance, compatibility, concurrency model, etc.)
Medium – “FrankenPHP vs PHP-FPM: Symfony Under Real Load” (benchmark showing ~50% higher RPS and drastically lower latency with FrankenPHP worker mode vs FPM)
Reddit – real-world feedback from Symfony users (@ akie and @ austerul) on RoadRunner in production (reporting 50-60% reduction in response times and easier scaling in K8s)
Symfony Doctrine issue thread – discussion on using Doctrine ORM with long-running runtimes (consensus that clearing the EntityManager each request prevents memory issues, as done in RoadRunner bundle)
Symfony Runtime docs – note that Symfony can run on PHP-PM, ReactPHP, Swoole, FrankenPHP “without any changes” (thanks to the Runtime component)
, underscoring official support for these runtimes.
Citácie

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

FrankenPHP vs PHP-FPM (Part 2): Symfony Under Real Load and Why Workers Win | Medium

https://vulke.medium.com/frankenphp-vs-php-fpm-part-2-symfony-real-workloads-and-bigger-projects-9ee2f2025350

FrankenPHP vs PHP-FPM (Part 2): Symfony Under Real Load and Why Workers Win | Medium

https://vulke.medium.com/frankenphp-vs-php-fpm-part-2-symfony-real-workloads-and-bigger-projects-9ee2f2025350

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

The Runtime Component (Symfony Docs)

https://symfony.com/doc/current/components/runtime.html

Symfony in an event loop? · Issue #10810 - GitHub

https://github.com/symfony/symfony/issues/10810

Comparing PHP FPM, PHP PPM, Nginx Unit, ReactPHP, and RoadRunner

https://mrsuh.com/articles/2019/comparing-php-fpm-php-ppm-nginx-unit-react-php-and-road-runner/

Comparing PHP FPM, PHP PPM, Nginx Unit, ReactPHP, and RoadRunner

https://mrsuh.com/articles/2019/comparing-php-fpm-php-ppm-nginx-unit-react-php-and-road-runner/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

FrankenPHP vs PHP-FPM (Part 2): Symfony Under Real Load and Why Workers Win | Medium

https://vulke.medium.com/frankenphp-vs-php-fpm-part-2-symfony-real-workloads-and-bigger-projects-9ee2f2025350

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

FrankenPHP is now officially supported by the PHP Foundation (common announcement by the PHP Foundation, Les-Tilleuls.coop and the Caddy team) : r/PHP

https://www.reddit.com/r/PHP/comments/1kn4onq/frankenphp_is_now_officially_supported_by_the_php/

the modern PHP app server - FrankenPHP

https://frankenphp.dev/docs/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Wars of Symfony Runtimes: A Performance Odyssey | by Emre Çalışkan | Beyn Technology | Medium

https://medium.com/beyn-technology/wars-of-symfony-runtimes-a-performance-odyssey-7b0120e8f9e1

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

FrankenPHP Is Now Officially Supported by The PHP Foundation

https://thephp.foundation/blog/2025/05/15/frankenphp/

Wars of Symfony Runtimes: A Performance Odyssey | by Emre Çalışkan | Beyn Technology | Medium

https://medium.com/beyn-technology/wars-of-symfony-runtimes-a-performance-odyssey-7b0120e8f9e1

Wars of Symfony Runtimes: A Performance Odyssey | by Emre Çalışkan | Beyn Technology | Medium

https://medium.com/beyn-technology/wars-of-symfony-runtimes-a-performance-odyssey-7b0120e8f9e1

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Wars of Symfony Runtimes: A Performance Odyssey | by Emre Çalışkan | Beyn Technology | Medium

https://medium.com/beyn-technology/wars-of-symfony-runtimes-a-performance-odyssey-7b0120e8f9e1

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Anyone here using Swoole as Symfony runtime? - Reddit

https://www.reddit.com/r/symfony/comments/16047x6/anyone_here_using_swoole_as_symfony_runtime/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Doctrine left in non-operable state when used with Swoole/FrankenPHP · Issue #51661 · symfony/symfony · GitHub

https://github.com/symfony/symfony/issues/51661

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Do you have any examples of FrankenPHP, Swoole, or RoadRunner at high scale? : r/PHP

https://www.reddit.com/r/PHP/comments/1g00h6f/do_you_have_any_examples_of_frankenphp_swoole_or/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Persistent DB connections #1347 - php frankenphp - GitHub

https://github.com/dunglas/frankenphp/discussions/1347

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

FrankenPHP is now officially supported by the PHP Foundation (common announcement by the PHP Foundation, Les-Tilleuls.coop and the Caddy team) : r/PHP

https://www.reddit.com/r/PHP/comments/1kn4onq/frankenphp_is_now_officially_supported_by_the_php/

FrankenPHP is now officially supported by the PHP Foundation (common announcement by the PHP Foundation, Les-Tilleuls.coop and the Caddy team) : r/PHP

https://www.reddit.com/r/PHP/comments/1kn4onq/frankenphp_is_now_officially_supported_by_the_php/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/

Alternatives to PHP-FPM: RoadRunner, FrankenPHP & More

https://icinga.com/blog/alternatives-to-php-fpm/