// The site attendance app's service worker: it lets the page install to the home screen.
// Attendance is always read from and saved to the server; offline, the app says so.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }
    event.respondWith(fetch(event.request).catch(() => new Response(
        '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        + '<title>Offline</title><body style="font-family:system-ui,sans-serif;padding:24px;color:#17181c">'
        + '<h1 style="font-size:20px">No internet connection</h1>'
        + '<p>Attendance is saved straight to the HRMS, so the app needs the internet. Connect and try again.</p>'
        + '<button onclick="location.reload()" style="margin-top:12px;padding:10px 16px;border:0;border-radius:8px;background:#DD2A1B;color:#fff;font-size:16px">Try again</button>',
        { headers: { 'Content-Type': 'text/html; charset=utf-8' } },
    )));
});
