# BiyaheTrack

Real-time commuter tracking and transport information for Philippine local transport (jeepney, tricycle, bus, van/UV, e-trike).

```
biyahetrack/
├── backend/    PHP 8.1+ custom MVC API (MySQL/MariaDB) — runs on XAMPP
└── frontend/   Vue 3 + Vite + Pinia + Tailwind + Leaflet PWA
```

Demo data is for **Baliuag, Bulacan** (3 routes, 18 stops, 8 vehicles). Stop/route coordinates are approximate demo values — fix them in
**Admin → Routes** (click the map to redraw a line or move a stop). To use another municipality, redraw the 3 routes there, or ask for a new `seed.sql`.

---

## 1. Run it on XAMPP (Windows/macOS/Linux)

**Requirements:** XAMPP with PHP 8.1+ (Apache + MySQL/MariaDB), Node 18+.

### Backend
1. Copy `backend/` to `C:\xampp\htdocs\biyahetrack-backend` (the folder name matters for the URLs below).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel. In `php.ini` make sure `extension=fileinfo`, `extension=mbstring`, `extension=pdo_mysql` are enabled (they are by default).
3. Import the database (phpMyAdmin → Import, or CLI):
   ```
   C:\xampp\mysql\bin\mysql -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql -u root < database\seed.sql
   ```
4. `copy .env.example .env` and set `DB_*` if your MySQL root has a password. Keep `FRONTEND_ORIGIN=http://localhost:5173`.
5. Check: open <http://localhost/biyahetrack-backend/public/api/routes> — you should see JSON with 3 routes.

### Frontend
```
cd frontend
copy .env.example .env      # VITE_PROXY_TARGET already points at the XAMPP URL above
npm install
npm run dev                 # http://localhost:5173
```
The dev server proxies `/api` to Apache, so the browser sees one origin (cookies are same-site, no CORS needed).

### Demo accounts — password `password123`
| Role | Email |
|---|---|
| Admin | admin@biyahetrack.test |
| Operator (TODA/coop) | operator@biyahetrack.test |
| Drivers | driver1@ … driver3@biyahetrack.test |
| Commuters | commuter1@ … commuter5@biyahetrack.test |

**Change these before putting anything online.**

### Demo without real drivers — the simulator
```
cd backend
php simulator\run.php            # 8 vehicles move along the 3 routes; Ctrl+C to stop
php simulator\run.php --mult=5   # 5x faster
php simulator\run.php --stop     # end all simulated trips
```
Vehicles stop at stops (dwell 6–14 s), change speed, and flip seat status Empty/Few/Full. It writes to the same tables as the driver app,
so the live map, SSE stream, ETAs, arrival alerts and replays all behave like production. (It creates 5 `sim*@biyahetrack.test` drivers for unassigned vehicles.)

---

## 2. Testing GPS on a phone (needs HTTPS)

Browsers only give GPS to HTTPS pages (or `localhost`). Easiest path — tunnel the Vite dev server:
```
ngrok http 5173
```
Open the `https://….ngrok-free.app` URL on your phone. `vite.config.js` already has `allowedHosts: true`, and `/api` is proxied through the same tunnel, so
sessions work unchanged. Log in as `driver1@biyahetrack.test` → **Drive** → Start trip. Watch it move on a second device (or the admin live map).

Tip: on the phone, "Add to Home Screen" installs the PWA (production build only — the service worker is registered when built).

---

## 3. Tests & API collection
```
cd backend
composer install
vendor\bin\phpunit          # ETA/geometry, fare, auth/CSRF/validator tests
```
`backend/postman/BiyaheTrack.postman_collection.json` imports into **Postman** and **Thunder Client**. Run *GET csrf* first; re-run it after login/logout.

Cleanup cron (prunes GPS history older than `history_retention_days`, expired share links, stuck trips):
```
0 3 * * *  php /path/to/backend/scripts/cleanup_history.php        # Windows: Task Scheduler
```

---

## 4. Design decisions you asked me to justify

**Auth: PHP sessions (HttpOnly + SameSite cookie) + CSRF token — not JWT.** The app is a same-site PWA behind one origin, so cookies are the simplest safe option:
JS can't read the session (XSS can't steal it), suspending a driver takes effect on the *next request* (no unrevocable token), and it needs no extra infrastructure.
Every state-changing request must send `X-CSRF-Token` (fetched from `GET /api/csrf`). Passwords use argon2id when available, else bcrypt (cost 12).
Login is locked for 15 min after 5 failures per IP+email.

**Realtime: SSE with automatic polling fallback.** `GET /api/stream/vehicles` is plain HTTP, so it works on XAMPP/shared hosting with no daemon or open port
(WebSockets would need a long-running process). Each stream is **time-boxed to 25 s**: it re-queries MySQL every 2 s, only emits when the payload changed, then ends;
`EventSource` reconnects automatically. That frees PHP workers regularly and survives host timeouts. Trade-off: each viewer holds one Apache worker while connected,
so a small server tops out at roughly its `MaxRequestWorkers` concurrent viewers. If SSE is blocked or fails, the Vue client falls back to polling `/api/vehicles/live` every 3 s
and retries SSE every 30 s. Streams pause when the tab is hidden.

**ETA** = `remaining distance along the route ÷ vehicle speed`.
Vehicle and stop are snapped onto the route polyline (Haversine segment lengths); `remaining = along(stop) − along(vehicle)`; vehicles already past the stop are skipped.
Speed = mean of the last 5 moving speeds, never below `min_speed_kmh` (8), falling back to `avg_speed_kmh` (20). `eta_seconds = remaining / speed × 3600`.
Haversine: `a = sin²(Δφ/2) + cosφ₁·cosφ₂·sin²(Δλ/2)`, `d = 2R·asin√a`, `R = 6371.0088 km`. Code: `backend/app/Services/Geo.php`, `EtaService.php`.

**Fare** = `base_fare + per_km_fare × max(0, km − base_km)`; Student/Senior/PWD discount = `× (1 − discount_percent/100)`. `base_km` (default 4), discount (20 %) and defaults are in Admin → Settings.

**GPS validation** (`POST /api/location`): lat/lng ranges, accuracy > 200 m ignored, speed capped at 120 km/h, "teleport" fixes (implied > 150 km/h) ignored, batches up to 200 points
for offline sync (older points go to history only; live position only moves forward), 120 requests/min per driver.

**Extra schema beyond your list** (all additive): `search_history` (commuter search history), `lost_items.response`, `vehicles.status` includes `pending`, `lost_items.status`.
Routes are one-directional polylines (create a second route for the return direction) — documented in `EtaService`.

---

## 5. Where each of your 10 phases lives
1. Structure, schema, seed, `.env.example`, core classes → `backend/database`, `backend/app/Core`
2. Auth, roles, middleware → `AuthController`, `app/Middleware`, `Auth.php`
3. Routes/stops/vehicles CRUD + polyline editor → `AdminController`, `frontend/src/pages/AdminRoutesEditor.vue`
4. Trips, location broadcast, live endpoint, SSE → `DriverController`, `LiveService`, `StreamController`
5. Vue shell, auth pages, live map, smooth markers → `LiveMap.vue` (markers glide between fixes and rotate by heading), `useLiveVehicles.js`
6. Route finder, ETA, fare, stop arrivals → `RouteFinder.php`, `RouteFinder.vue`, `StopDetails.vue`
7. Driver dashboard (GPS, big seat buttons, offline IndexedDB queue, Wake Lock, SOS) → `DriverDashboard.vue`, `composables/`
8. Favorites + arrival alerts, ratings, reports (photo upload), lost & found, share ride → `CommuterController`, `Notifier.php`
9. Admin dashboard, analytics, replay, announcements, CSV/PDF export, audit log, settings → `Admin*.vue`, `AdminController`
10. PWA (manifest + service worker), EN/Filipino, dark mode, simulator, tests, README → `public/sw.js`, `src/i18n`, `simulator/`, `tests/`

## 6. Production notes
- `npm run build` → upload `frontend/dist/` to the web root (a `.htaccess` SPA fallback is included). Serve the API at the same origin under `/api` (point `/api` at `backend/public`), so cookies stay same-site.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `COOKIE_SECURE=true` (HTTPS), strong DB password, a real `APP_KEY`.
- Different origin for the API? Set `FRONTEND_ORIGIN` to the site URL, `COOKIE_SAMESITE=None`, `COOKIE_SECURE=true`, and build the frontend with `VITE_API_BASE`.
- Keep `storage/` writable but not web-served (uploads are stored there and only served to admins through `/api/admin/uploads/{name}`).
- On Apache, raise `MaxRequestWorkers` if many people watch the live map, or lengthen `sse_tick_seconds` in `config/app.php`.
- Delete or change the demo accounts, and remove `simulator/` on a live server.

## 7. What was verified
Backend: all PHP files lint on PHP 8.3; 11 unit tests pass; the API was exercised end-to-end against MariaDB 10.11 (login, CSRF, brute-force lock, route finder, ETA, simulator → live/SSE,
driver trip flow incl. teleport rejection, SOS, admin dashboard/analytics/replay/exports/route create/settings/audit). Frontend: production build compiles; it has **not** been clicked through
in a real browser or on a phone — expect to polish small UI details when you first run it.
