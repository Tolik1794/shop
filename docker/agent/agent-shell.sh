#!/usr/bin/env bash
# Isolated agent sandbox with Claude Code, Codex, and Grok Build.
# Everything agent-related lives under docker/agent/ (including .agent-sandbox/).
#
# Usage (from repo root or anywhere):
#   ./docker/agent/agent-shell.sh                 # interactive bash
#   ./docker/agent/agent-shell.sh help
#   ./docker/agent/agent-shell.sh verify
#   ./docker/agent/agent-shell.sh claude [args]
#   ./docker/agent/agent-shell.sh codex  [args]
#   ./docker/agent/agent-shell.sh grok   [args]
#
# Auth via host env (not project .env mounts):
#   ANTHROPIC_API_KEY / OPENAI_API_KEY / XAI_API_KEY / GROK_DEPLOYMENT_KEY
set -euo pipefail

AGENT_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "${AGENT_DIR}/../.." && pwd)"
cd "${ROOT}"

export AGENT_UID="${AGENT_UID:-$(id -u)}"
export AGENT_GID="${AGENT_GID:-$(id -g)}"

SANDBOX_DIR="${AGENT_DIR}/.agent-sandbox"

# Writable agent state (gitignored), kept next to the agent tooling.
mkdir -p \
  "${SANDBOX_DIR}/home" \
  "${SANDBOX_DIR}/claude" \
  "${SANDBOX_DIR}/codex" \
  "${SANDBOX_DIR}/workspace-tmp" \
  "${SANDBOX_DIR}/meta"

# Stage meta/config into a directory tree. Never use Docker *file* bind mounts:
# if a file mount source is missing/broken, Docker creates an empty DIRECTORY
# with that name (classic AGENTS.md → folder bug).
prepare_meta() {
  local meta="${SANDBOX_DIR}/meta"
  find "${meta}" -mindepth 1 -maxdepth 1 -exec rm -rf {} +

  local f
  for f in \
    AGENTS.md \
    CLAUDE.md \
    README.md \
    PROJECT_OVERVIEW.md \
    composer.json \
    composer.lock \
    package.json \
    yarn.lock \
    webpack.config.js \
    phpunit.xml.dist \
    symfony.lock \
    .aiignore
  do
    if [[ -f "${ROOT}/${f}" ]]; then
      cp -p "${ROOT}/${f}" "${meta}/${f}"
    elif [[ -d "${ROOT}/${f}" ]]; then
      echo "error: ${f} is a directory on the host (expected a file)." >&2
      echo "Remove/rename it and restore the real file from git, then retry." >&2
      exit 1
    else
      echo "warning: missing meta file, skip: ${f}" >&2
    fi
  done

  mkdir -p "${meta}/bin" "${meta}/config" "${meta}/public"

  if [[ -f "${ROOT}/bin/console" ]]; then
    if [[ -d "${ROOT}/bin/console" ]]; then
      echo "error: bin/console is a directory on the host (expected a file)." >&2
      exit 1
    fi
    cp -p "${ROOT}/bin/console" "${meta}/bin/console"
  fi

  # Config snapshot without secrets (no config/secrets).
  for f in bundles.php services.yaml preload.php routes.yaml reference.php; do
    if [[ -f "${ROOT}/config/${f}" ]]; then
      cp -p "${ROOT}/config/${f}" "${meta}/config/${f}"
    fi
  done
  if [[ -d "${ROOT}/config/packages" ]]; then
    cp -a "${ROOT}/config/packages" "${meta}/config/packages"
  fi
  if [[ -d "${ROOT}/config/routes" ]]; then
    cp -a "${ROOT}/config/routes" "${meta}/config/routes"
  fi
}

prepare_meta

# --project-directory=ROOT so ./src and ./docker/agent/... volumes resolve correctly.
COMPOSE=(
  docker compose
  --project-directory "${ROOT}"
  -f "${AGENT_DIR}/docker-compose.yml"
)

RUN_ARGS=(run --rm)
if ! docker image inspect shop-agent:local >/dev/null 2>&1 || [[ "${AGENT_FORCE_BUILD:-0}" == "1" ]]; then
  RUN_ARGS+=(--build)
fi

run_agent() {
  exec "${COMPOSE[@]}" "${RUN_ARGS[@]}" agent "$@"
}

case "${1:-}" in
  verify)
    shift
    run_agent /usr/local/bin/verify-isolation.sh "$@"
    ;;
  help|--help|-h)
    run_agent help
    ;;
  claude|codex|grok)
    run_agent "$@"
    ;;
  "")
    run_agent bash
    ;;
  *)
    run_agent "$@"
    ;;
esac
