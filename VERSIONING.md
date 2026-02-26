# Versioning Guide — WPFOSS

## Format
Semantic Versioning: MAJOR.MINOR.PATCH

| Part  | When to increment | Example |
|-------|-------------------|---------|
| PATCH | Bug fixes, small tweaks, copy changes | 0.9.0 → 0.9.1 |
| MINOR | New feature added, backwards compatible | 0.9.1 → 0.10.0 |
| MAJOR | Breaking change, major redesign, new product direction | 0.x.x → 1.0.0 |

Current version: **0.9.0**

---

## Files to Update on Every Release

1. `document-management/package.json` — `"version"` field
2. `php-server/composer.json` — `"version"` field

Both must always match.

---

## Release Process

### Step 1 — Make and commit your changes
```bash
git add <changed files>
git commit -m "Brief description of what changed"
```

### Step 2 — Update version numbers
Edit `document-management/package.json` and `php-server/composer.json`:
```json
"version": "0.9.1"
```

### Step 3 — Commit the version bump
```bash
git add document-management/package.json php-server/composer.json
git commit -m "Bump version to 0.9.1"
```

### Step 4 — Tag the release
```bash
git tag -a v0.9.1 -m "v0.9.1 — describe what changed"
git push origin main
git push origin v0.9.1
```

---

## Version History

| Version | Date       | Description |
|---------|------------|-------------|
| 0.9.0   | 2026-02-25 | Initial versioned release. Auth, orgs, Drive sync, archive, feedback. |

---

## When to go 1.0.0
Release 1.0.0 when:
- All core features are stable and tested in production
- At least one paying customer is actively using it
- No known critical bugs
