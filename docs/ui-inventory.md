# UI inventory

This lists the pages, components and stores of the Vue client in `frontend/src`. Update it in the same pull request as any change to them. The layouts follow the wireframes in this folder.

## Pages

| Address | View | Who can open it | API | Wireframe |
| --- | --- | --- | --- | --- |
| `/sign-in` | `SignInView` | Signed out | `POST /auth/login` | 01 |
| `/register` | `RegisterView` | Signed out | `GET /departments`, `POST /auth/register` | 02 |
| `/reports` | `ReportListView` | All roles | `GET /issues?page=` | 03, 13 |
| `/reports/new` | `ReportFormView` | Students | `GET /categories`, `POST /issues` | 04, 14 |
| `/reports/:id` | `ReportDetailView` | All roles, if the API allows the report | `GET /issues/{id}`, signed photo link, `GET` and `POST /issues/{id}/comments`, `POST /issues/{id}/feedback` | 05, 06, 09, 24 |
| `/notifications` | `NotificationsView` | All roles | `GET /notifications?page=`, `PATCH /notifications/{id}/read` | 07 |
| `/no-access` | `NoAccessView` | Signed in | None | None |
| Any other | `NotFoundView` | Everyone | None | None |

Page access is set once in `router/index.js` with `meta.roles` and `meta.guest`. It only decides what to show. The API authorizes every request.

## Components

| Component | Purpose |
| --- | --- |
| `AppHeader` | Logo, main navigation, unread badge, role and sign-out |
| `GuestLayout` | Introduction beside the sign-in and registration forms |
| `PageHeader` | Page heading with an optional action |
| `BaseButton` | Filled or outlined button, or a link that looks like one |
| `FormField` | Label, hint and error, linked to the input for screen readers |
| `FormAlert` | Form-level error that takes focus, so it is not missed on a phone |
| `PhotoPicker` | Add, preview, change and remove one photo |
| `IssuePhoto` | Loads a private photo with the session token |
| `StatusBadge` | Issue status |
| `CommentThread` | Comments with their replies, and the form to add one. `internal` shows staff notes instead. |
| `CommentItem` | One comment with its author, role and time |
| `CommentForm` | Text box for a comment, reply or note. It keeps the text if sending fails. |
| `ResolutionRating` | Rating form for a resolved report, or the saved rating |
| `BellIcon` | Notification icon |

## Stores

| Store | Holds |
| --- | --- |
| `session` | Account and API token. The token lives in the tab, or on the device with Remember me. |
| `categories` | Active categories, loaded once |
| `reportDraft` | The unfinished report. It survives page changes and a new sign-in, but not a reload. |
| `notifications` | Notifications, newest first, and the unread count. Cleared when the account changes. |

## Composables

| Composable | Purpose |
| --- | --- |
| `useComments` | Loads and posts the comments of one issue, split into public comments and internal notes |
| `useInboxUpdates` | Refreshes the inbox after a push message, every minute and when the tab is shown again |
| `useInboxChange` | Tells a page that an issue changed, so it can refresh in the background |

## Shared styles

Colours come from the wireframes and are defined once in `assets/app.css`: `ink`, `action`, `muted`, `line`, `edge`, `tint`, `page` and `danger`. The shared classes are `control` for inputs, `panel` for cards and `text-link` for links.

## Differences from the wireframes

- **Building and floor** are text fields, because the API has no list of buildings.
- **Photos** are resized to a JPEG in the browser, because the API accepts at most 750 KB.
- **Replies** appear one level deep, under the comment that started the thread.
- **Ratings** are on the report page, not a separate page.
- **Notifications** show the issue number without its title, and have no Mark all as read. The API does not offer these yet.
- **Following** is not built, because the API cannot follow or unfollow an issue yet.
- **Not built yet:** search and filters, editing, staff and admin pages.
