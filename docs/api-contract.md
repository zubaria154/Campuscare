# CampusCare API integration

Use the [OpenAPI contract](openapi.yaml) for all 42 operations, payloads and responses. The local Compose base URL is `http://127.0.0.1:8080/api/v1`. The [installation guide](paul/installation.md) and [test instructions](paul/testing.md) cover the database, Postman and Swagger.

## Sessions and permissions

1. Send `Accept: application/json` and a same-origin Origin or Referer. Start at `GET /sanctum/csrf-cookie` outside the API prefix. Keep the cookie jar and send the current URL-decoded XSRF-TOKEN value as the X-XSRF-TOKEN header on writes.
2. Use `POST /register` for student registration. The account needs approval. An active user can send email and password to `POST /login`. A successful login returns 204 and starts a session. Read the profile at `GET /me` and end the session with `POST /logout`.
3. Use `GET /health` for a public availability check. Protected reads return JSON 401 for guests even with a wildcard or missing Accept header. Check permissions on 403, session and CSRF on 419, and validation details on 422.

## Reports and workflow

- Students see their own reports, staff see their assignments and administrators see all reports. Soft-deleted reports are excluded. Directory reads such as `GET /categories` require an active session.
- Students submit reports to `POST /issues` with title, description, category_id, priority, location_building, location_floor and location_room. A single optional photo uses multipart form data. The server assigns the reporter and initial submitted status.
- Use `GET /issues/{id}` to read a report. The reporter can replace all editable fields with PUT or send a non-empty subset with PATCH while the report is active. A change writes one audit record. Retrying identical data leaves the audit count unchanged. Only an administrator may delete a report.
- Use `PATCH /issues/{id}/status` for authorised workflow and assignment changes. Read status history at `GET /issues/{id}/history`. This history is separate from the administrative audit log. Comments, following, feedback and signed photos retain the session permissions documented in OpenAPI.

## Queue and analytics

- `GET /issues?status=open` is the compatibility alias for submitted reports. Use `GET /issues?status_group=active` to match the dashboard's open count across submitted, acknowledged, assigned and in-progress reports. Do not combine status and status_group.
- Use q or search for keywords and category_id or category for a category. Conflicting aliases fail validation. Department, building and day filters are shared with the dashboard. With the same filters the dashboard previews up to eight active reports. The paginated active queue defaults to the same priority and age order.
- Staff dashboards cover their assignments. Administrators can use `GET /analytics/summary` and `GET /analytics/by-category` for campus-wide metrics. Resolved and closed reports both count as finished. A missing or invalid resolution interval does not contribute to mean resolution time.
