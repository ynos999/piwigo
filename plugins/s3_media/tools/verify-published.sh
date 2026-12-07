#!/bin/bash
#
# Verify that the package piwigo.org is actually serving is the release you
# tagged — run this AFTER clicking "Add revision" on the extension page.
#
#   tools/verify-published.sh              # newest tag
#   tools/verify-published.sh v16.7.0      # a specific tag
#
# The other half of tools/verify-release.sh: that one gates what you publish,
# this one confirms what came out the far side.
#
# Why it is needed
# ----------------
# The marketplace does not upload your ZIP. It clones the repo and packages a
# revision itself, recording which one in pem_metadata.txt inside the archive.
# The "Add a revision" form has a Branch field defaulting to `master`, so it
# takes whatever the branch tip is AT THE MOMENT YOU CLICK — for 16.6.0 that
# was 4aa204d, the 16.5.0 release commit, because it read the repo before the
# push landed. The published Version: header still said 16.6.0, so the page
# looked correct and the plugin was a release behind.
#
# Put the TAG NAME in that Branch field (it is free text, and git resolves a
# tag there just as well as a branch) and the revision cannot drift. This
# script proves whether that worked.

set -euo pipefail

# Extension id on piwigo.org. Read from the Plugin URI in the main.inc.php
# header (".../extension_view.php?eid=NNNN") so it cannot drift from the
# plugin itself; override with EID=NNNN in the environment if ever needed.
EID=${EID:-$(grep -m1 -oE 'eid=[0-9]+' main.inc.php 2>/dev/null | cut -d= -f2)}
BASE=${BASE:-https://piwigo.org/ext}
fail=0

ok()   { printf '  \033[32mok\033[0m    %s\n' "$*"; }
bad()  { printf '  \033[31mFAIL\033[0m  %s\n' "$*"; fail=1; }
info() { printf '        %s\n' "$*"; }

if [ -z "$EID" ]; then
  echo "Could not read the extension id from main.inc.php." >&2
  echo "  Add the marketplace URL to the Plugin URI: header, e.g." >&2
  echo "  Plugin URI: https://piwigo.org/ext/extension_view.php?eid=NNNN" >&2
  echo "  or run: EID=NNNN tools/verify-published.sh" >&2
  exit 2
fi

TAG=${1:-$(git describe --tags --abbrev=0 2>/dev/null || true)}
[ -z "$TAG" ] && { echo "No tag found." >&2; exit 2; }

VERSION=${TAG#v}
WANT_SHA=$(git rev-parse "$TAG^{commit}")

echo "Verifying the PUBLISHED package for $TAG"
echo "  expecting revision $WANT_SHA"
echo

tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT

# --- find the revision id for this version ---------------------------------
# The extension page lists each revision with a download.php?rid=N link. Match
# the one whose label carries our version, so we check the right package and
# not merely the newest.
echo "Locating revision $VERSION on the extension page"
if ! curl -sSL --max-time 60 "$BASE/index.php?eid=$EID" -o "$tmp/page.html"; then
  bad "could not fetch the extension page"
  exit 1
fi

rid=$(python3 - "$tmp/page.html" "$VERSION" <<'PY'
import re, sys, html
page = open(sys.argv[1], encoding='utf-8', errors='replace').read()
want = sys.argv[2]
# Each download link is immediately followed by its own label, e.g.
#   download.php?rid=10664 ... "Download revision 16.7.0"
# so the version is read FORWARD from the link, never backward — looking back
# lands in the previous revision's block and silently returns the wrong rid.
found = ''
for m in re.finditer(r'download\.php\?rid=(\d+)', page):
    fwd = html.unescape(page[m.start():m.start() + 400])
    label = re.search(r'revision\s+([\d.]+)', fwd, re.I)
    if label and label.group(1) == want:
        found = m.group(1)
        break
print(found)
PY
)

if [ -z "$rid" ]; then
  bad "no published revision found for $VERSION — did the upload finish?"
  exit 1
fi
ok "revision id $rid"
echo

# --- download exactly what a user would get ---------------------------------
echo "Downloading the published package"
if ! curl -sSL --max-time 180 "$BASE/download.php?rid=$rid&origin=piwigo_download" -o "$tmp/pub.zip"; then
  bad "download failed"
  exit 1
fi
if ! unzip -tq "$tmp/pub.zip" >/dev/null 2>&1; then
  bad "the downloaded file is not a valid zip"
  exit 1
fi
ok "$(du -h "$tmp/pub.zip" | cut -f1) archive"

mkdir -p "$tmp/x" && unzip -q "$tmp/pub.zip" -d "$tmp/x"
root=$(find "$tmp/x" -mindepth 1 -maxdepth 1 -type d | head -1)
echo

# --- the check that matters: which revision did it package? -----------------
echo "Packaged revision"
meta="$root/pem_metadata.txt"
if [ ! -f "$meta" ]; then
  bad "no pem_metadata.txt — cannot tell what was packaged"
else
  got=$(grep -oE '[0-9a-f]{40}' "$meta" | head -1)
  if [ "$got" = "$WANT_SHA" ]; then
    ok "$got — matches $TAG"
  else
    bad "packaged $got"
    bad "expected $WANT_SHA ($TAG)"
    if git cat-file -e "$got^{commit}" 2>/dev/null; then
      info "that revision is: $(git log --oneline -1 "$got")"
      info "the marketplace built a DIFFERENT commit than you tagged."
      info "Re-add the revision with '$TAG' in the Branch field."
    else
      info "that revision is not in this repo at all."
    fi
  fi
fi
echo

# --- contents must match the tag -------------------------------------------
# pem_metadata.txt is added by the marketplace, so it is the one expected diff.
echo "Contents match the tagged tree"
mkdir -p "$tmp/tag" && git archive "$TAG" | tar -x -C "$tmp/tag"

# The marketplace CLONES the repo, so it ships every tracked file. `git archive`
# honours .gitattributes export-ignore, so it does not. Files excluded that way
# are therefore expected to appear only on the published side — flagging them
# would fail a package that is in fact correct. Build the ignore list from the
# tag's own .gitattributes, plus the files the marketplace itself adds to every
# package (pem_metadata.txt, and obsolete.list which Piwigo uses to delete
# files left over from earlier versions).
ignore='pem_metadata\.txt|obsolete\.list'
while read -r path attr; do
  case "$attr" in *export-ignore*) ;; *) continue ;; esac
  [ -z "$path" ] && continue
  case "$path" in '#'*) continue ;; esac
  ignore="$ignore|$(printf '%s' "$path" | sed 's/[.[\*^$]/\\&/g')"
done < <(git show "$TAG:.gitattributes" 2>/dev/null || true)

if diff_out=$(diff -r --brief "$tmp/tag" "$root" 2>&1 | grep -vE "($ignore)"); [ -z "$diff_out" ]; then
  ok "identical to $TAG"
else
  bad "published package differs from $TAG:"
  printf '%s\n' "$diff_out" | sed 's/^/          /'
fi
echo

# --- header sanity ----------------------------------------------------------
# Weakest signal, checked last: a wrong package had this right.
echo "Version header"
hdr=$(grep -m1 '^Version:' "$root/main.inc.php" 2>/dev/null | sed 's/^Version:[[:space:]]*//')
if [ "$hdr" = "$VERSION" ]; then
  ok "main.inc.php says $hdr"
else
  bad "main.inc.php says '$hdr', expected '$VERSION'"
fi
echo

if [ "$fail" -eq 0 ]; then
  echo "PASS — piwigo.org is serving exactly $TAG."
  exit 0
fi
echo "FAIL — the published package is NOT $TAG."
echo "Delete that revision on the extension page and re-add it with '$TAG'"
echo "in the Branch field, then run this again."
exit 1
