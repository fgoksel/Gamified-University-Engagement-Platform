// Campus Engage service worker (Sprint 5, U4). It makes the app installable on phones and is the
// place web push will live later. It caches nothing: every page and every code comes fresh from the
// server, so a QR passport or a leaderboard is never shown out of date.
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) => event.waitUntil(self.clients.claim()));
self.addEventListener("fetch", () => {
    // Let the browser fetch as usual.
});
