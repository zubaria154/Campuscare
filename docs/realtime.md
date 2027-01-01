# Private issue updates and release checks

The issue transaction raises IssueChanged for creation, a status transition or a comment. Laravel discovers RecordIssueNotifications. It writes inbox rows for active admins, the assigned staff member and the reporter, including the actor for other devices. Internal notes exclude students. Historical records contain no text, names or attachment links. The inbox uses the existing indexed notifications table. No new migrations are required.

After commit, Redis receives PublishInboxUpdate jobs in batches of at most 100 channels. Each job tries three times with 5 and 30 second backoffs. Only a refresh hint travels via Pusher. A failed enqueue or missed message leaves the inbox available. Monitor worker logs and queue depth. The overlay disables failed job storage because this schema has no failed_jobs table. There is no automatic replay of missed hints.

## Optional staging setup

1. Use the repository's normal .env setup and an isolated database. Keep APP_DEBUG=false, use a unique APP_KEY and configure the public HTTPS APP_URL. Keep the Redis and MySQL ports private. Inject PUSHER_APP_ID, PUSHER_APP_KEY, PUSHER_APP_SECRET and PUSHER_APP_CLUSTER from server-side secret storage. Use REDIS_CLIENT=predis. The default stack needs no Pusher credentials.
2. Run `docker compose -f compose.yaml -f compose.realtime.yaml config --quiet` and then the same prefix with `up -d --build --wait`. Follow the normal migration procedure on an empty staging database. Check the worker logs. Never run a destructive database reset against shared data.
3. Build frontend separately with npm ci and npm run build. Supply only the public VITE_PUSHER_APP_KEY and VITE_PUSHER_APP_CLUSTER at build time. Serve frontend/dist with SPA fallback and proxy /api to the existing web service on the same HTTPS origin. The base web image serves the API.
4. Echo subscribes when an active session is available and disconnects on logout. The page integration hook is the window event `campuscare:inbox-changed`. On that event, refresh the inbox and the visible issue or thread via the authenticated API. Coalesce rapid events and remove listeners on unmount. Existing page layouts and badges are untouched.
5. Before release, require backend and frontend CI, run composer audit and npm audit, verify the API health endpoint, and test a report through all six states with separate student and staff sessions. Confirm staff-only notes generate no student event. Check reconnects, worker restarts, rate limits and response times with realistic volumes. Verify private storage persistence, database backups and TLS before exposing any host.
6. To disable push, remove the Vite variables, rebuild the client, stop the optional worker and recreate the API with the base compose file and broadcasting disabled. Keep the database volumes. Redeploy the previous image pair if necessary.

## Local evidence

PHPUnit on SQLite passed 87 tests with 757 assertions. Vitest passed 33 tests. Frontend lint, formatting and build passed. The Vue API client exercised Laravel over HTTP with an isolated database. A real Redis worker sent eight events to a local Pusher HTTP test double during submission, five transitions and two comments. This does not certify live WebSocket delivery, Docker, MySQL or production capacity.
