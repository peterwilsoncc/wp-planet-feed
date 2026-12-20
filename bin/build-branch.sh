#!/usr/bin/env bash
#
# Build the current commit on to the build branch.
#
# The build branch is an orphan branch holding the plugin as it is installed:
# the files `git archive` ships, which is everything the source branch tracks
# less the paths marked `export-ignore` in .gitattributes, plus `build/`, the
# editor assets the source branch does not track.
#
# The branch carries a composer.json of its own, written from the source
# commit's without the keys that configure the development repository.
#
# One commit is made for each commit of the source branch that reaches it, and
# each names the commit it was built from. The build is not run here: the
# caller builds, and only after the tests have passed, which is the point of
# the branch. See .github/workflows/build-branch.yaml.
#
# Nothing is pushed: the caller pushes the build branch.
#
# Usage: bin/build-branch.sh
#
# Environment:
#   BUILD_BRANCH  Branch to build on to. Default `build`.

set -euo pipefail

BUILD_BRANCH="${BUILD_BRANCH:-build}"

# Base of the URL a build commit names its source commit by.
COMMIT_URL_BASE="https://github.com/peterwilsoncc/wp-planet-feed/commit"

# Files `npm run build` must have written, so a failed build is not committed.
BUILD_ARTIFACTS=(
	"build/editor.js"
	"build/editor.css"
	"build/editor.asset.php"
)

# Keys of the source composer.json left out of the build branch's.
#
# They configure the development repository, which the build branch is not: it
# holds the plugin as it is installed.
COMPOSER_DEV_KEYS='del(.["require-dev"], .config)'

REPO_DIR="$( git rev-parse --show-toplevel )"
WORK_DIR="$( mktemp -d )"
SHIP_TREE="$WORK_DIR/ship"
BUILD_TREE="$WORK_DIR/build"

cleanup() {
	cd "$REPO_DIR"
	git worktree remove --force "$BUILD_TREE" > /dev/null 2>&1 || true
	rm -rf "$WORK_DIR"
}
trap cleanup EXIT

# Write a message to stderr and exit.
fail() {
	echo "Error: $1" >&2
	exit 1
}

# Empty a directory of everything but its .git file or directory.
empty_tree() {
	find "$1" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
}

cd "$REPO_DIR"

SOURCE_COMMIT="$( git rev-parse HEAD )"
SOURCE_SHORT="$( git rev-parse --short HEAD )"
SOURCE_SUBJECT="$( git log -1 --pretty=%s )"

for artifact in "${BUILD_ARTIFACTS[@]}"; do
	[ -f "$artifact" ] || fail "$artifact is missing: has \`npm run build\` been run?"
done

# The files the plugin ships.
mkdir -p "$SHIP_TREE"
git archive "$SOURCE_COMMIT" | tar -x -C "$SHIP_TREE"

# The built assets, which the source branch does not track.
rm -rf "${SHIP_TREE:?}/build"
cp -R build "$SHIP_TREE/build"

# The manifest of the plugin as it is installed.
jq "$COMPOSER_DEV_KEYS" composer.json > "$SHIP_TREE/composer.json"

# Check out the build branch, creating it where it is not there yet.
if git show-ref --verify --quiet "refs/remotes/origin/$BUILD_BRANCH"; then
	git worktree add --quiet "$BUILD_TREE" -B "$BUILD_BRANCH" "origin/$BUILD_BRANCH"
else
	git worktree add --quiet --detach "$BUILD_TREE" "$SOURCE_COMMIT"
	git -C "$BUILD_TREE" checkout --quiet --orphan "$BUILD_BRANCH"
	git -C "$BUILD_TREE" rm --quiet -rf --cached .
fi

# The shipped files are the branch, rather than being added to what is there:
# a file the plugin no longer ships is taken away by the next build.
empty_tree "$BUILD_TREE"
cp -R "$SHIP_TREE/." "$BUILD_TREE/"

git -C "$BUILD_TREE" add --all

# A commit of the source branch that changes nothing the plugin ships, eg a
# test or a workflow, is committed empty rather than skipped, so every source
# commit has a build commit to match it.
git -C "$BUILD_TREE" commit \
	--quiet \
	--allow-empty \
	--message "$SOURCE_SUBJECT" \
	--message "Built from $COMMIT_URL_BASE/$SOURCE_COMMIT ($SOURCE_SHORT)."

echo "Built $SOURCE_SHORT on to $BUILD_BRANCH:"
git -C "$BUILD_TREE" log --format='%h %ad %s' --date=short -3
