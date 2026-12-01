# PHASE-01 commit evidence

## `git diff --cached --stat` (at commit time)

```
 .cursor/rules/bp-club.mdc                          |   18 +
 .gitignore                                         |    1 +
 docs/MEDYAR-REAPPLY-PATCHES-AFTER-UPDATE.md        |    2 +
 docs/MHC-PATCHES-AFTER-UPDATE.md                   |   17 +
 docs/bp-club/...                                   | (cursor docs, mockups, reports, reviews)
 wp-content/plugins/medyar-health-clubs/...         | (new plugin)
 .../public/class-mns-nav-groups.php                |    1 +
 197 files changed, 6602 insertions(+)
```

Full cached stat was captured before commit `65ebde6`. MNS staged path: only `class-mns-nav-groups.php` (+1 line `'bp-club' => 'panels'`).

## Notes
- `.gitignore`: added `!/wp-content/plugins/medyar-health-clubs/` so the plugin can be versioned.
- No other MNS files, no `.ftp.env`, no secrets.
- Excluded `__pycache__`.

## `git log -1 --format="%an <%ae>"`

```
M.Mehdi <mehdidiaromidi@gmail.com>
```

## `git push origin main`

```
To https://github.com/mehdi-diaromidi/medyar-develop.git
   36761a4..65ebde6  main -> main
```
