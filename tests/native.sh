#!/usr/bin/env bash
set -euo pipefail
app="${GIT_GUI_BINARY:-$PWD/zig-out/bin/git-gui}"
repo=$(mktemp -d)
trap 'rm -rf "$repo"' EXIT
cd "$repo"
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
git init -q -b main
git config user.name Test
git config user.email test@example.test
echo first > demo.txt
git add demo.txt
git commit -qm first
echo second >> demo.txt
git commit -qam second
git init -q -b main "repo khác"
git init -q --bare -b main remote.git
git remote add origin "$repo/remote.git"
printf '/repo khác/\n/remote.git/\n/bản sao/\n/mock-gh/\n' >> .git/info/exclude
mkdir mock-gh
cat > mock-gh/gh <<'EOF'
#!/usr/bin/env bash
set -eu
case "$*" in
    'api --hostname github.com user --jq .login') echo git-gui-smoke ;;
    'api --hostname github.com graphql -f query=query RepositoryPage'*' -f after=mock-cursor')
        echo '{"data":{"viewer":{"repositories":{"nodes":[{"nameWithOwner":"git-gui-smoke/second"}],"pageInfo":{"hasNextPage":false}}}}}'
        ;;
    'api --hostname github.com graphql -f query=query RepositoryPage'*)
        echo '{"data":{"viewer":{"repositories":{"nodes":[{"nameWithOwner":"git-gui-smoke/demo"}],"pageInfo":{"hasNextPage":true,"endCursor":"mock-cursor"}}}}}'
        ;;
    'api --hostname github.com graphql -f query='*)
        test ! -f "$GIT_GUI_TEST_GH.logged-out"
        cat <<'JSON'
{"data":{"viewer":{
  "login":"git-gui-smoke","name":"Git GUI Smoke","bio":"Tài khoản kiểm thử",
  "url":"https://github.com/git-gui-smoke",
  "pinnedItems":{"nodes":[{"nameWithOwner":"git-gui-smoke/demo","url":"https://github.com/git-gui-smoke/demo","description":"Repo kiểm thử","isPrivate":false,"stargazerCount":1,"primaryLanguage":{"name":"Zig"}}]},
  "contributionsCollection":{
    "contributionCalendar":{"totalContributions":3,"weeks":[{"contributionDays":[{"date":"2026-11-30","contributionCount":2},{"date":"2026-12-01","contributionCount":1}]}]},
    "totalIssueContributions":1,"totalPullRequestContributions":0,"totalRepositoryContributions":1,
    "commitContributionsByRepository":[{"repository":{"nameWithOwner":"git-gui-smoke/demo","url":"https://github.com/git-gui-smoke/demo"},"contributions":{"totalCount":2}}],
    "repositoryContributions":{"nodes":[{"occurredAt":"2026-11-30T08:00:00Z","repository":{"nameWithOwner":"git-gui-smoke/demo","url":"https://github.com/git-gui-smoke/demo"}}]}
  }
}}}
JSON
        ;;
    'auth logout --hostname github.com --user git-gui-smoke') touch "$GIT_GUI_TEST_GH.logged-out" ;;
    *) exit 1 ;;
esac
EOF
chmod +x mock-gh/gh
export PATH="$repo/mock-gh:$PATH" GIT_GUI_TEST_GH="$repo/mock-gh/gh"
unset GH_TOKEN GITHUB_TOKEN
export GIT_GUI_TEST_FOLDER="$repo/repo khác"
export GIT_GUI_TEST_REMOTE="$repo/remote.git" GIT_GUI_TEST_CLONE="$repo/bản sao"
GSETTINGS_BACKEND=memory GIT_GUI_SMOKE=1 timeout -k 1 12 "$app"
test -z "$(git status --porcelain)"
test "$(git rev-parse HEAD)" = "$(git -C "$GIT_GUI_TEST_CLONE" rev-parse HEAD)"
test -f "$GIT_GUI_TEST_GH.logged-out"
