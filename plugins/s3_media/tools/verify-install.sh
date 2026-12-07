#!/bin/bash
#
# Verify a DEPLOYED plugin directory is a complete, self-consistent copy —
# not a half-applied upgrade.
#
#   tools/verify-install.sh /var/www/html/piwigo/plugins/s3_media
#   tools/verify-install.sh /path/to/plugin v16.3.2   # also diff against a tag
#
# Why this exists
# ---------------
# verify-release.sh gates what you tag; verify-published.sh gates what the
# marketplace built. Both passed for 16.3.2 — and the install still died with
#
#   Call to undefined function s3media_s3_ids() in admin/review.php:256
#
# because the upgrade landed a NEW admin/review.php beside an OLD
# include/functions.inc.php. Extracting over a live directory can silently skip
# files (permissions, ownership, a half-written unzip), and PHP only notices
# when execution reaches the missing symbol.
#
# `php -l` cannot catch this. It is a per-file syntax check: a call to a
# function that does not exist anywhere is still syntactically valid, so a lint
# sweep over a skewed tree returns "No syntax errors" for every file. This
# script checks the thing lint cannot — that every s3media_* function CALLED is
# also DEFINED somewhere in the same tree.
#
# Run it on the server after every upgrade, before trusting the plugin.

set -uo pipefail

DIR=${1:-.}
TAG=${2:-}
fail=0

ok()   { printf '  \033[32mok\033[0m    %s\n' "$*"; }
bad()  { printf '  \033[31mFAIL\033[0m  %s\n' "$*"; fail=1; }
info() { printf '        %s\n' "$*"; }

[ -d "$DIR" ] || { echo "Not a directory: $DIR" >&2; exit 2; }
[ -f "$DIR/main.inc.php" ] || { echo "No main.inc.php in $DIR — is that the plugin root?" >&2; exit 2; }

echo "Verifying the INSTALLED plugin at $DIR"
echo

# --- 1. version header ------------------------------------------------------
echo "Version header"
ver=$(grep -m1 '^Version:' "$DIR/main.inc.php" | sed 's/^Version:[[:space:]]*//' | tr -d '\r')
if [ -n "$ver" ]; then
  ok "main.inc.php says $ver"
else
  bad "no Version: header found"
fi
echo

# --- 2. syntax (necessary, not sufficient) ----------------------------------
echo "PHP syntax"
syn=0
while IFS= read -r f; do
  if ! out=$(php -l "$f" 2>&1); then
    bad "$(echo "$out" | head -1)"
    syn=1
  fi
done < <(find "$DIR" -name '*.php' -type f)
[ "$syn" -eq 0 ] && ok "all files parse"
echo

# --- 3. THE ONE THAT MATTERS: every called function is defined --------------
# A half-applied upgrade leaves callers and definitions out of step. This is
# the check that would have caught the 16.3.2 install failure.
echo "Cross-file symbol resolution"
files=$(find "$DIR" -name '*.php' -type f)
if [ -z "$files" ]; then
  bad "no PHP files found"
else
  # Strip comments before scanning. A docblock that merely NAMES a function
  # ("* see s3media_foo() in main.inc.php") is not a call site, and counting it
  # as one reports a missing symbol for code that is perfectly fine.
  code=$(mktemp); trap 'rm -f "$code"' RETURN 2>/dev/null || true
  for f in $files; do
    php -r 'foreach (token_get_all(file_get_contents($argv[1])) as $t) {
              echo is_array($t)
                ? (in_array($t[0], array(T_COMMENT, T_DOC_COMMENT)) ? " " : $t[1])
                : $t;
            }' "$f" 2>/dev/null || cat "$f"
    echo
  done > "$code"

  defined=$(grep -hoE '(^|[^a-z0-9_])function[[:space:]]+(s3media_[a-z0-9_]+)' "$code" \
            | sed -E 's/.*function[[:space:]]+//' | sort -u)
  called=$(grep -hoE '\bs3media_[a-z0-9_]+[[:space:]]*\(' "$code" \
           | sed -E 's/[[:space:]]*\($//' | sort -u)
  missing=$(comm -13 <(echo "$defined") <(echo "$called"))
  if [ -z "$missing" ]; then
    n=$(echo "$defined" | grep -c .)
    ok "$n s3media_* functions, every call resolves"
  else
    bad "called but NOT defined anywhere in this tree:"
    while IFS= read -r m; do
      [ -z "$m" ] && continue
      loc=$(grep -rn "\b$m[[:space:]]*(" $files | grep -v "function[[:space:]]*$m" \
            | grep -vE ':[[:space:]]*(\*|//|#)' | head -1 | sed "s|$DIR/||")
      info "$m   <- $loc"
    done <<< "$missing"
    info ""
    info "This is a HALF-APPLIED UPGRADE: some files are new, some are stale."
    info "Re-extract the package into a clean directory (see README)."
  fi
fi
echo

# --- 4. optional: byte-compare against a tag --------------------------------
if [ -n "$TAG" ]; then
  echo "Contents match $TAG"
  if ! git rev-parse "$TAG^{commit}" >/dev/null 2>&1; then
    bad "unknown tag $TAG (run this from a checkout of the repo)"
  else
    tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
    git archive "$TAG" | tar -x -C "$tmp"
    # compare only tracked, shipped files; ignore local extras like config caches
    diffs=$(cd "$tmp" && find . -type f | while read -r rel; do
              if [ ! -f "$DIR/${rel#./}" ]; then
                echo "missing on server: ${rel#./}"
              elif ! cmp -s "$rel" "$DIR/${rel#./}"; then
                echo "differs: ${rel#./}"
              fi
            done)
    if [ -z "$diffs" ]; then
      ok "identical to $TAG"
    else
      bad "installed tree differs from $TAG:"
      echo "$diffs" | head -20 | while IFS= read -r l; do info "$l"; done
      [ "$(echo "$diffs" | wc -l)" -gt 20 ] && info "... $(( $(echo "$diffs" | wc -l) - 20 )) more"
    fi
  fi
  echo
fi

# --- verdict ----------------------------------------------------------------
if [ "$fail" -eq 0 ]; then
  echo "PASS — the installed copy is complete and self-consistent."
  exit 0
fi
echo "FAIL — do NOT trust this install."
echo "A half-applied upgrade breaks only when execution reaches the stale file,"
echo "so the admin UI can look fine until someone opens the one broken page."
exit 1
