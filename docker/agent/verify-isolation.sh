#!/usr/bin/env bash
# Fail if sensitive paths are visible or required allowlist paths are missing.
set -euo pipefail

ROOT="${AGENT_WORKSPACE:-/workspace}"
failed=0

pass() {
  printf '  OK  %s\n' "$1"
}

fail() {
  printf '  FAIL %s\n' "$1" >&2
  failed=1
}

echo "== Agent sandbox isolation check =="
echo "Workspace: ${ROOT}"
echo

echo "-- Must NOT exist (deny) --"
deny_paths=(
  "${ROOT}/.env"
  "${ROOT}/.env.local"
  "${ROOT}/.env.local.php"
  "${ROOT}/.env.prod"
  "${ROOT}/.env.prod.local"
  "${ROOT}/.env.dev.local"
  "${ROOT}/.env.test.local"
  "${ROOT}/config/secrets"
  "${ROOT}/.git"
  "${ROOT}/docker-compose.yml"
  "${ROOT}/docker-compose.prod.yml"
  "${ROOT}/docker/agent/docker-compose.yml"
  "${ROOT}/vendor"
  "${ROOT}/node_modules"
  "${ROOT}/var"
  "${ROOT}/public/uploads"
  "${ROOT}/public/media"
  /var/run/docker.sock
  /run/docker.sock
)

for path in "${deny_paths[@]}"; do
  if [[ -e "${path}" ]]; then
    fail "should be absent: ${path}"
  else
    pass "absent: ${path}"
  fi
done

echo
echo "-- Must exist (allowlist) --"
allow_paths=(
  "${ROOT}/src"
  "${ROOT}/templates"
  "${ROOT}/tests"
  "${ROOT}/assets"
  "${ROOT}/migrations"
  "${ROOT}/translations"
  "${ROOT}/docs"
  "${ROOT}/config/packages"
  "${ROOT}/config/routes"
  "${ROOT}/config/bundles.php"
  "${ROOT}/config/services.yaml"
  "${ROOT}/composer.json"
  "${ROOT}/AGENTS.md"
)

for path in "${allow_paths[@]}"; do
  if [[ -e "${path}" ]]; then
    pass "present: ${path}"
  else
    fail "should be present: ${path}"
  fi
done

echo
echo "-- Meta paths must be files (not Docker residue dirs) --"
meta_files=(
  "${ROOT}/AGENTS.md"
  "${ROOT}/CLAUDE.md"
  "${ROOT}/README.md"
  "${ROOT}/PROJECT_OVERVIEW.md"
  "${ROOT}/composer.json"
  "${ROOT}/composer.lock"
  "${ROOT}/package.json"
  "${ROOT}/bin/console"
  "${ROOT}/config/bundles.php"
  "${ROOT}/config/services.yaml"
)

for path in "${meta_files[@]}"; do
  if [[ -f "${path}" ]]; then
    pass "file: ${path}"
  elif [[ -d "${path}" ]]; then
    fail "directory instead of file: ${path}"
  else
    fail "missing file: ${path}"
  fi
done

echo
echo "-- Agent CLIs --"
for cmd in claude codex grok; do
  if command -v "${cmd}" >/dev/null 2>&1; then
    pass "cli present: ${cmd} ($(command -v "${cmd}"))"
  else
    fail "cli missing: ${cmd}"
  fi
done

echo
echo "-- Network isolation (best-effort) --"
# These hostnames exist only on shop_network; agent must not resolve them.
for host in shop_postgres postgres shop_redis redis shop_php php; do
  if getent hosts "${host}" >/dev/null 2>&1; then
    fail "should not resolve host: ${host}"
  else
    pass "no DNS for: ${host}"
  fi
done

if [[ -S /var/run/docker.sock ]] || [[ -S /run/docker.sock ]]; then
  fail "docker.sock must not be mounted"
else
  pass "docker.sock not mounted"
fi

echo
if [[ "${failed}" -ne 0 ]]; then
  echo "Isolation check FAILED" >&2
  exit 1
fi

echo "Isolation check PASSED"
exit 0
