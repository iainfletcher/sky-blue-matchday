# Checkpoint
- `main` = 0.1.0 alpha (manual thread + fixture IDs, 30 s polling). `task/matchday-zero-cost` = 0.2.0 alpha, the most complete: auto node/prefix mode, free-tier quota, fixture discovery, event markers, replay, ratings. `task/matchday-free-first` is a superseded fragment.
- Full review with bug list and next steps: `docs/REVIEW.md` (4 Dec 2026). Base further work on `zero-cost`; fix B1–B4, B8 first.
- Forum facts: automated match threads are by user "Nick", node 7, prefix 4 ("Match Thread").
- Nothing has run inside XenForo or against a real API response. No tests are committed (README's `tests/` references are stale).
