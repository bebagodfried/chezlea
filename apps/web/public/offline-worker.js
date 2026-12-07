const CACHE = "chezlea-order-shell-v3";
const SHELL = "/order-shell";
const PUBLIC = [
  "/images/brand-logo-2x.png",
  "/images/placeholder.jpg",
  "/offline/store.mjs",
];
const assetsIn = (text) =>
  [...text.matchAll(/\/_next\/static\/[^\s"'\\<>]+?\.(?:js|css|woff2?)/g)].map(
    (match) => match[0],
  );
async function cachePublic(cache, path) {
  const response = await fetch(path, { credentials: "omit", cache: "reload" });
  if (!response.ok || new URL(response.url).origin !== self.location.origin)
    throw new Error("Application download failed");
  const dependencies = path.endsWith(".css")
    ? assetsIn(await response.clone().text())
    : [];
  await cache.put(path, response);
  return dependencies;
}
self.addEventListener("install", (event) =>
  event.waitUntil(
    (async () => {
      const cache = await caches.open(CACHE);
      const response = await fetch(SHELL, {
        credentials: "omit",
        cache: "reload",
      });
      if (!response.ok) throw new Error("Application shell unavailable");
      const html = await response.clone().text();
      const assets = [...new Set([...PUBLIC, ...assetsIn(html)])];
      if (!assets.some((path) => path.endsWith(".js")))
        throw new Error("Application scripts unavailable");
      const nested = (
        await Promise.all(assets.map((path) => cachePublic(cache, path)))
      ).flat();
      await Promise.all(
        [...new Set(nested)].map((path) => cachePublic(cache, path)),
      );
      // The shell is the completion marker: never expose an incompletely prepared UI.
      await cache.put(SHELL, response);
      await self.skipWaiting();
    })(),
  ),
);
self.addEventListener("activate", (event) =>
  event.waitUntil(
    (async () => {
      for (const key of await caches.keys())
        if (
          (key.startsWith("chezlea-offline-shell-") ||
            key.startsWith("chezlea-order-shell-")) &&
          key !== CACHE
        )
          await caches.delete(key);
      await self.clients.claim();
    })(),
  ),
);
self.addEventListener("fetch", (event) => {
  const request = event.request,
    url = new URL(request.url);
  if (request.method !== "GET" || url.origin !== self.location.origin) return;
  if (url.pathname === "/offline/index.html") {
    event.respondWith(
      Response.redirect(new URL("/orders", self.location.origin), 302),
    );
    return;
  }
  if (
    PUBLIC.includes(url.pathname) ||
    url.pathname.startsWith("/_next/static/")
  ) {
    event.respondWith(
      (async () => {
        const cache = await caches.open(CACHE),
          saved = await cache.match(url.pathname);
        if (saved) return saved;
        const response = await fetch(request);
        if (
          response.ok &&
          new URL(response.url).origin === self.location.origin
        )
          await cache.put(url.pathname, response.clone());
        return response;
      })(),
    );
    return;
  }
  if (
    request.mode !== "navigate" ||
    !(
      url.pathname === "/" ||
      url.pathname === "/orders" ||
      url.pathname === "/orders/create" ||
      /^\/orders\/[1-9][0-9]*\/complement\/?$/.test(url.pathname)
    )
  )
    return;
  event.respondWith(
    (async () => {
      const controller = new AbortController(),
        timeout = setTimeout(() => controller.abort(), 5000);
      try {
        const response = await fetch(request, { signal: controller.signal });
        if (response.status < 500) return response;
      } catch {
        /* Render the usual order screens from the prepared application. */
      } finally {
        clearTimeout(timeout);
      }
      return (await caches.open(CACHE)).match(SHELL);
    })(),
  );
});
