#!/bin/bash
#
# Verify that what the piwigo.org marketplace will fetch is really the release
# you think you tagged.
#
#   tools/verify-release.sh              # check the newest tag
#   tools/verify-release.sh v16.7.0      # check a specific tag
#
# Why this exists
# ---------------
# The marketplace does not build from your local checkout or from the tag you
# tested. It clones the GitLab repo and packages a revision, recording which
# one in pem_metadata.txt inside the shipped ZIP.
#
# On the 16.6.0 release it recorded:
#     Revision: 4aa204d... (Release v16.5.0)
# i.e. it packaged the PREVIOUS release's tree and labelled it 16.6.0 — because
# it read the repo in the window between the version bump and the push. The
# version header said 16.6.0 while none of the 16.6.0 code was present, so the
# only symptom was "I upgraded and nothing changed".
#
# The header is therefore worthless as a check: it is the one thing that was
# right in a completely wrong package. This script checks the things that
# cannot be faked — that the tag exists on the remote, that the remote branch
# actually contains it, and that the tagged tree is byte-identical to what you
# have locally.
#
# Run it AFTER pushing and BEFORE uploading anything to piwigo.org.

set -euo pipefail

REMOTE=${REMOTE:-origin}
fail=0

say()  { printf '%s\n' "$*"; }
ok()   { printf '  \033[32mok\033[0m    %s\n' "$*"; }
bad()  { printf '  \033[31mFAIL\033[0m  %s\n' "$*"; fail=1; }
warn() { printf '  \033[33mwarn\033[0m  %s\n' "$*"; }

TAG=${1:-$(git describe --tags --abbrev=0 2>/dev/null || true)}
if [ -z "$TAG" ]; then
  echo "No tag found. Tag a release first." >&2
  exit 2
fi

say "Verifying $TAG against $REMOTE"
say

# --- 1. the working tree must be clean -------------------------------------
# Uncommitted work means the tree you tested is not the tree you tagged. This
# is how the feature code got left behind while the bump went out.
say "Working tree"
if [ -n "$(git status --porcelain)" ]; then
  bad "uncommitted changes — commit or stash them, then re-tag if needed:"
  git status --short | sed 's/^/          /'
else
  ok "clean"
fi

# Untracked-but-needed files never reach the ZIP: git archive packages tracked
# files only. A stylesheet missing this way renders every page unstyled.
untracked=$(git ls-files --others --exclude-standard)
if [ -n "$untracked" ]; then
  bad "untracked files would NOT ship in the package:"
  printf '%s\n' "$untracked" | sed 's/^/          /'
fi
say

# --- 2. the tag must exist on the remote ------------------------------------
say "Tag on $REMOTE"
git fetch -q "$REMOTE" --tags 2>/dev/null || warn "could not fetch from $REMOTE"

local_tag=$(git rev-parse "$TAG^{commit}")
remote_tag=$(git ls-remote "$REMOTE" "refs/tags/$TAG" 2>/dev/null | awk '{print $1}' | head -1)

if [ -z "$remote_tag" ]; then
  bad "$TAG does not exist on $REMOTE — push it: git push $REMOTE $TAG"
else
  # annotated tags: ls-remote gives the tag object, so dereference it
  remote_commit=$(git rev-parse "${remote_tag}^{commit}" 2>/dev/null || echo "$remote_tag")
  if [ "$remote_commit" = "$local_tag" ]; then
    ok "$TAG -> ${local_tag:0:8} (same locally and on $REMOTE)"
  else
    bad "$TAG points at ${local_tag:0:8} locally but ${remote_commit:0:8} on $REMOTE"
  fi
fi
say

# --- 3. the remote BRANCH must contain the tag ------------------------------
# This is the check that would have caught the 16.6.0 failure. The marketplace
# packages from the branch; if the branch tip on the remote is behind the tag,
# it will happily build the older tree.
say "Remote branch contains the tag"
branch=$(git rev-parse --abbrev-ref HEAD)
remote_head=$(git ls-remote "$REMOTE" "refs/heads/$branch" 2>/dev/null | awk '{print $1}' | head -1)

if [ -z "$remote_head" ]; then
  bad "no branch $branch on $REMOTE"
elif [ "$remote_head" = "$local_tag" ]; then
  ok "$REMOTE/$branch is exactly $TAG (${local_tag:0:8})"
elif git merge-base --is-ancestor "$local_tag" "$remote_head" 2>/dev/null; then
  ahead=$(git rev-list --count "$local_tag..$remote_head" 2>/dev/null || echo '?')
  warn "$REMOTE/$branch is $ahead commit(s) AHEAD of $TAG"
  warn "the marketplace may package those newer commits, not $TAG"
else
  bad "$REMOTE/$branch (${remote_head:0:8}) does NOT contain $TAG"
  bad "the marketplace would package the wrong tree — push your commits first"
fi
say

# --- 4. the tagged tree must match the local tree ---------------------------
say "Tagged tree matches working tree"
if diff_out=$(git diff --stat "$TAG" -- 2>/dev/null) && [ -z "$diff_out" ]; then
  ok "identical"
else
  bad "working tree differs from $TAG:"
  printf '%s\n' "$diff_out" | sed 's/^/          /'
fi
say

# --- 5. the version header must match the tag -------------------------------
# Weakest check of the five — a wrong package had this right — but a mismatch
# here is still a real mistake worth catching.
say "Version header"
hdr=$(git show "$TAG:main.inc.php" 2>/dev/null | grep -m1 '^Version:' | sed 's/^Version:[[:space:]]*//')
want=${TAG#v}
if [ "$hdr" = "$want" ]; then
  ok "main.inc.php says $hdr"
else
  bad "main.inc.php says '$hdr' but the tag is '$TAG'"
fi

# changelog should mention it too. Accept both heading styles: a bare
# "## 16.3.1" and the Keep-a-Changelog "## [16.3.1] - 2026-08-12" used here.
if git show "$TAG:CHANGELOG.md" 2>/dev/null | grep -qE "^## \[?$want\]?([^0-9]|$)"; then
  ok "CHANGELOG.md has a $want entry"
else
  bad "CHANGELOG.md has no '## $want' entry"
fi
say

# --- verdict ----------------------------------------------------------------
if [ "$fail" -eq 0 ]; then
  say "PASS — $TAG is safe to publish."
  say
  say "The marketplace records what it packaged in pem_metadata.txt. After it"
  say "builds, confirm it took the right revision:"
  say "    Revision should be ${local_tag}"
  exit 0
fi

say "FAIL — do NOT upload to piwigo.org yet."
say "Fix the above, then re-run. Publishing now risks shipping a package whose"
say "version header is right and whose code is stale — the failure that is"
say "invisible until someone upgrades and nothing changes."
exit 1
