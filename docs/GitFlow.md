# Git Flow: Contribution Guide

> **Golden rule:** nobody touches `main`. Work only on `feature/feature-name` branches, merge into `develop` through a Pull Request, and `develop` goes to `main` only after a review where you approve it. Feature branches are **never deleted**; keep them for traceability.

```
main     o-----------------------------------------o  v1.0.0
         |                                         ^
         |                              review: approve
develop  -----o---------------o----------------o---+
               \             /   PR + review
feature/*       o---o---o---+
                feat commits
```

---

## 1. Branches

| Branch | Purpose | Created from | Merged into |
|---|---|---|---|
| `main` | Stable, production-ready code. Protected: no direct push. | - | - |
| `develop` | Integration branch. All finished work lands here. | `main` | `main` (after review) |
| `feature/feature-name` | One branch per feature. Example: `feature/user-authentication` | `develop` | `develop` |
| `fix/bug-name` | Bug fix found during development. Example: `fix/login-null-error` | `develop` | `develop` |
| `hotfix/name` | Urgent fix for a bug in production. Example: `hotfix/payment-crash` | `origin/main` | `main` and `develop` |

---

## 2. Rules for main

- No direct push to `main`, ever.
- The only branch allowed to merge into `main` is `develop` (plus an approved `hotfix/*`).
- `develop` is merged into `main` only after a review where **you approve** it.
- The merge is done with a Pull Request `develop` → `main` on the remote, then the release is tagged, for example `v1.0.0`.
- Feature, fix and hotfix branches are **never deleted** after merging. Keep them locally and on the remote so each feature stays traceable.

**Tag the release after the merge**

```bash
git fetch origin
git tag -a v1.0.0 origin/main -m "Release v1.0.0"
git push origin v1.0.0
```

---

## 3. Daily workflow

**1. Update develop**

```bash
git checkout develop
git pull origin develop
```

**2. Create your branch**

```bash
git checkout -b feature/feature-name
```

**3. Code and commit** (see the commit convention)

```bash
git add .
git commit -m "feat(frontend): add login form"
```

**4. Push your branch**

```bash
git push origin feature/feature-name
```

**5. Open a Pull Request to develop**

Review it yourself before merging.

**6. After review: merge into develop and keep the branch**

Do **not** delete the feature branch. Keeping it preserves the history of the feature for review and traceability.

```bash
git checkout develop
git merge --no-ff feature/feature-name
# keep the branch: never run `git branch -d` or `git push origin --delete`
```

---

## 4. Commit convention

Format: `type(scope): description`

| Type | Use it for |
|---|---|
| `feat` | A new feature |
| `fix` | A bug fix |
| `docs` | Documentation only |
| `style` | Formatting, no logic change |
| `refactor` | Code restructuring, no behavior change |
| `test` | Adding or fixing tests |
| `perf` | Performance improvement |
| `ci` | CI/CD pipeline changes |
| `build` | Build system or dependencies |
| `chore` | Maintenance tasks, config, tooling |

**Scopes:** `frontend`, `backend`, `database`, `devops`, and any project-specific scope you agree on.

**Examples**

```
feat(frontend): add login form
fix(backend): handle null user in auth service
refactor(database): rename users table columns
ci(devops): add GitHub Actions build step
docs: update README setup steps
```

- Use the imperative mood: "add", not "added" or "adding".
- Keep the first line under about 70 characters.
- One commit = one logical change.

---

## 5. Do and Don't

| DO | DON'T |
|---|---|
| Pull `develop` before creating a branch | Push to `main` or `develop` directly |
| Keep merged feature branches for traceability | Delete a feature branch after merging |
| Make small, focused commits | Merge anything into `main` without a review |
| Resolve conflicts on your own branch | Write vague messages like "update" or "fix stuff" |
| Name branches clearly: `feature/feature-name` | Work on several features in one branch |
| Review your own PR before merging | Reuse a branch after it was merged |

---

## 6. Quick cheat sheet

```bash
# start a feature
git checkout develop && git pull origin develop
git checkout -b feature/feature-name

# save work
git add .
git commit -m "feat(frontend): add login form"
git push origin feature/feature-name

# stay up to date with develop
git fetch origin
git merge origin/develop

# finish
# Open PR -> develop, review, merge, keep the branch (never delete it)

# release (only after review, you approve)
# PR develop -> main on the remote, merge it, then:
git fetch origin
git tag -a vX.Y.Z origin/main -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

> **Release checklist:** review held, `develop` reviewed, approved, then merge the PR into `main` and tag the version.

