# CampusCare API Contract (`/api/v1/`)

- **Base URL (local):** `http://localhost:8000/api/v1`
- **Auth:** Bearer token (Laravel Sanctum)
- **Format:** JSON (`Accept: application/json`, `Content-Type: application/json`)
- **Roles:** `student`, `staff`, `admin`

---

## 1. Authentication

### `POST /auth/register`
Creates a new student account.
- **Request:** `{ "name": "string", "email": "string", "password": "string", "password_confirmation": "string" }`
- **Response (`201`):** `{ "user": { "id": 1, "name": "...", "email": "...", "role": "student" }, "token": "..." }`

### `POST /auth/login`
- **Request:** `{ "email": "string", "password": "string" }`
- **Response (`200`):** `{ "user": { ... }, "token": "..." }`

### `POST /auth/logout` *(Auth required)*
- **Response (`200`):** `{ "message": "Logged out" }`

### `GET /auth/me` *(Auth required)*
- **Response (`200`):** `{ "id": 1, "name": "...", "email": "...", "role": "student" }`

---

## 2. Issues (CRUD & Queue)

### `GET /issues` *(Auth required)*
- **Query params:** `?status=open|in_progress|resolved&category=id&priority=low|medium|high&search=...&page=1`
- **Behavior:** Students see their own issues; Staff & Admin see assigned/all issues.
- **Response (`200`):** Paginated list of issues.

### `POST /issues` *(Auth required — `student`, `admin`)*
- **Request:** `multipart/form-data` or JSON:
  `{ "title": "string", "description": "string", "category_id": 1, "location": "string", "priority": "low|medium|high", "attachments": [file] }`
- **Response (`201`):** Created issue object with `status: "open"`.

### `GET /issues/{id}` *(Auth required)*
- **Response (`200`):** Full issue details, attachments, assignee, and status history.

### `PATCH /issues/{id}` *(Auth required — `staff`, `admin`, or owner before assignment)*
- **Request:** `{ "status": "in_progress|resolved", "priority": "high", "assigned_to": 2 }`
- **Response (`200`):** Updated issue object.

### `DELETE /issues/{id}` *(Auth required — `admin` or owner if still `open`)*
- **Response (`204`):** No content.

---

## 3. Comments & History

### `GET /issues/{id}/comments` *(Auth required)*
- **Response (`200`):** List of comments ordered chronologically.

### `POST /issues/{id}/comments` *(Auth required)*
- **Request:** `{ "body": "string" }`
- **Response (`201`):** Created comment object.

### `GET /issues/{id}/history` *(Auth required)*
- **Response (`200`):** Audit trail of status/assignee changes.

---

## 4. Admin Dashboard & Analytics

### `GET /analytics/summary` *(Auth required — `admin`)*
- **Response (`200`):**
  `{ "total_issues": 42, "open": 10, "in_progress": 12, "resolved": 20, "avg_resolution_hours": 18.5 }`

### `GET /analytics/by-category` *(Auth required — `admin`)*
- **Response (`200`):** `[ { "category": "IT", "count": 15 }, { "category": "Facilities", "count": 18 } ]`

### `GET /categories` *(Public or Auth)*
- **Response (`200`):** List of available issue categories.

---

## 5. Standard Error Responses
- `401 Unauthorized`: Missing or invalid token
- `403 Forbidden`: Insufficient role permissions
- `404 Not Found`: Resource does not exist
- `422 Unprocessable Entity`: `{ "message": "Validation failed", "errors": { "field": ["..."] } }`
