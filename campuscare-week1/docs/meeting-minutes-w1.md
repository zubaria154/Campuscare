# CampusCare — Week 1 Meeting Minutes

- **Project:** CampusCare (6-Week Agile Roadmap)
- **Phase:** Phase 1 — Foundation & Setup (W1)
- **Attendees:** Zubaria (PM / Frontend Lead), Tang (Tech Lead / Backend), Paul (DB & Backend Dev), Phyu (Frontend & API Dev), Agee (Full-Stack / QA & DevOps)

## Agenda & Decisions
1. **Role Ownership Confirmed:**
   - Zubaria: Project plan, Gantt, wireframes, Vue layouts
   - Tang: Architecture diagram, Laravel setup, Sanctum auth & RBAC
   - Paul: 12-table ERD, migrations, factories, seeders
   - Phyu: Vue 3 SPA, Router, Pinia stores, API integration
   - Agee: Meeting minutes, risk log, test plan, CI/CD & QA
2. **Branching Strategy:** `main` (production/stable), `develop` (integration), feature branches (`feature/*`, `docs/`).
3. **Milestone 1 Target (End of W2):** Foundation Approved — repo ready, baseline docs committed, CI pipeline running on PRs.

## Action Items for Week 2
- [ ] All members push W1–W2 deliverables to assigned branches.
- [ ] Agee sets up GitHub Actions CI (`ci.yml`) and PR template.
- [ ] Agee adds Auth & CRUD PHPUnit feature test scaffold once Tang & Paul merge Sanctum/DB migrations.
