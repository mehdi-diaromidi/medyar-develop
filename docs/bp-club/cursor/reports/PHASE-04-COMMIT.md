# PHASE-04 commit evidence

## Pre-commit cleanup (REVIEW-v2)
- Expired on develop: course **4** (closed→expired, doctor_id=2 missing), **7** (doctor_id=5), **8** (doctor_id=6). Sample after: 7/8=`expired`, 9/10=`closed`, `open_left=[]`.
- Expire script `mhc-p4-expire-v3.php` run then deleted from server.
- `club.js` non-JSON pay → «پرداخت انجام نشد، دوباره تلاش کنید.» + clear loading.

## Author / hash / push
- `git log -1 --format="%an <%ae>"` → `M.Mehdi <mehdidiaromidi@gmail.com>`
- Commit: `9949c9a0c1b0b8310ffd6b1e2f5b761e3d54dfd1`
- Message: `BP club: phase 04 — patient signup, rules, course, payment, assignment`
- Push: `0e41810..9949c9a  main -> main` (HTTPS with DNS resolve workaround)

## git diff --cached --stat (at commit time)
See commit `9949c9a` (180 files; MHC plugin + docs/bp-club phase 04 reports/reviews).
