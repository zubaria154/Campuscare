# CampusCare — Risk Log

| ID | Risk | Likelihood | Impact | Mitigation Owner | Mitigation Plan | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R01 | Integration mismatch between Laravel API & Vue 3 SPA | Medium | High | Tang / Phyu | Define API contract early; test endpoints in PRs | Open |
| R02 | CI pipeline fails due to missing `.env` or DB config | Medium | Medium | Agee | Use SQLite in-memory/file DB & `.env.example` in GitHub Actions | In Progress |
| R03 | Incomplete test coverage before W5 audit (`>= 70%`) | Medium | Medium | Agee | Write PHPUnit feature tests alongside every new sprint feature | Open |
| R04 | Schedule slip across 6-week timeline | Low | High | Zubaria | Track Gantt tasks weekly; flag blockers before M1/M2/M3 | Open |
| R05 | Unauthorized access / missing RBAC checks | Low | High | Tang / Agee | Add Auth & role-permission feature tests in W2 | Open |
