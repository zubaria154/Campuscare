# CampusCare frontend

The Vue 3 client for the CampusCare API. It uses Vite, Vue Router, Pinia, Axios and Tailwind CSS.

## Run it

You need Node.js 22 or later, and the Laravel stack from the repository root on port 8080 (see [architecture](../docs/architecture.md)).

```sh
cd frontend
npm ci
npm run dev
```

Open the address that Vite prints. Vite forwards `/api` to `http://127.0.0.1:8080`. To use another address, set `CAMPUSCARE_API`, for example `CAMPUSCARE_API=http://127.0.0.1:8000 npm run dev`.

Sign-in and report pages need the auth and issue endpoints from [PR #11](https://github.com/zubaria154/Campuscare/pull/11) to [PR #13](https://github.com/zubaria154/Campuscare/pull/13).

## Check it

```sh
npm run lint
npm run format:check
npm test
npm run build
```

The [UI inventory](../docs/ui-inventory.md) lists the pages, components and stores.
