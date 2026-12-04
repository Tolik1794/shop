#!/usr/bin/env bash
set -euo pipefail

# Agent sandbox entrypoint. No project secrets are injected here.
export HOME="${HOME:-/home/agent}"
export PATH="/usr/local/bin:/usr/bin:/bin:${PATH:-}"
export DISABLE_AUTOUPDATER="${DISABLE_AUTOUPDATER:-1}"
export DISABLE_UPDATES="${DISABLE_UPDATES:-1}"
export CODEX_HOME="${CODEX_HOME:-${HOME}/.codex}"
export AGENT_WORKSPACE="${AGENT_WORKSPACE:-/workspace}"
export AGENT_META_DIR="${AGENT_META_DIR:-/opt/shop-meta}"

mkdir -p \
  "${HOME}" \
  "${HOME}/.codex" \
  "${HOME}/.claude" \
  "${HOME}/.grok" \
  "${AGENT_WORKSPACE}/.claude" \
  "${AGENT_WORKSPACE}/.codex" \
  "${AGENT_WORKSPACE}/.tmp" \
  2>/dev/null || true

# Seed staged meta into tmpfs /workspace.
# Live code dirs (src/, …) are bind-mounted and must not be overwritten.
seed_meta() {
  local meta="${AGENT_META_DIR}"
  local dest="${AGENT_WORKSPACE}"
  [[ -d "${meta}" ]] || return 0

  local item base target
  for item in "${meta}"/* "${meta}"/.[!.]*; do
    [[ -e "${item}" ]] || continue
    base="$(basename "${item}")"
    target="${dest}/${base}"

    # Never replace live bind mounts for application code / agent state.
    case "${base}" in
      src|templates|tests|assets|migrations|translations|docs|.claude|.codex|.tmp)
        continue
        ;;
      public)
        # public/images is bind-mounted; only ensure parent exists.
        mkdir -p "${target}"
        continue
        ;;
    esac

    if [[ -d "${target}" && ! -d "${item}" ]]; then
      echo "error: ${target} is a directory, expected a file (broken Docker file-mount residue)" >&2
      exit 1
    fi

    if [[ -d "${item}" ]]; then
      rm -rf "${target}"
      cp -a "${item}" "${target}"
    elif [[ -f "${item}" ]]; then
      if [[ -d "${target}" ]]; then
        echo "error: ${target} is a directory, expected a file (broken Docker file-mount residue)" >&2
        exit 1
      fi
      cp -p "${item}" "${target}"
    fi
  done
}

seed_meta

cd "${AGENT_WORKSPACE}" 2>/dev/null || true

if [[ "${1:-}" == "verify" ]]; then
  exec /usr/local/bin/verify-isolation.sh
fi

if [[ "${1:-}" == "help" || "${1:-}" == "--help" || "${1:-}" == "-h" ]]; then
  cat <<'EOF'
Shop AI agent sandbox

Commands:
  ./docker/agent/agent-shell.sh                 Interactive bash
  ./docker/agent/agent-shell.sh verify          Isolation self-check
  ./docker/agent/agent-shell.sh claude [args]   Claude Code
  ./docker/agent/agent-shell.sh codex  [args]   OpenAI Codex CLI
  ./docker/agent/agent-shell.sh grok   [args]   Grok Build CLI
  ./docker/agent/agent-shell.sh help            This help

Auth (pick one per tool — do NOT mount project .env):
  Claude:  ANTHROPIC_API_KEY=...   or host login under docker/agent/.agent-sandbox/home
  Codex:   OPENAI_API_KEY=...      or CODEX_API_KEY=...
  Grok:    XAI_API_KEY=...         or GROK_DEPLOYMENT_KEY=...

Note:
  Meta files (AGENTS.md, composer.json, config/…) are copied into /workspace
  at start from docker/agent/.agent-sandbox/meta — not bind-mounted as files
  (avoids Docker Desktop turning files into empty directories).
  All agent tooling lives under docker/agent/.
EOF
  exit 0
fi

exec "$@"
