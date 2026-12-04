# syntax=docker/dockerfile:1
# Isolated AI agent sandbox with Claude Code, Codex CLI, and Grok Build.
# Secrets are NOT baked in — only allowlist bind mounts + optional API keys at runtime.

FROM debian:bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive \
    PATH="/usr/local/bin:/usr/bin:/bin" \
    DISABLE_AUTOUPDATER=1 \
    DISABLE_UPDATES=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        bash \
        ca-certificates \
        curl \
        git \
        gnupg \
        jq \
        less \
        nano \
        passwd \
        procps \
        python3 \
        ripgrep \
        tree \
        unzip \
        xz-utils \
    && rm -rf /var/lib/apt/lists/*

# ---- Claude Code (official apt stable channel) ----
RUN install -d -m 0755 /etc/apt/keyrings \
    && curl -fsSL https://downloads.claude.ai/keys/claude-code.asc \
        -o /etc/apt/keyrings/claude-code.asc \
    && echo "deb [signed-by=/etc/apt/keyrings/claude-code.asc] https://downloads.claude.ai/claude-code/apt/stable stable main" \
        > /etc/apt/sources.list.d/claude-code.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends claude-code \
    && rm -rf /var/lib/apt/lists/* \
    && command -v claude \
    && claude --version

# ---- Codex CLI (official install script → /usr/local/bin) ----
RUN curl -fsSL https://chatgpt.com/codex/install.sh \
    | CODEX_NON_INTERACTIVE=true \
      CODEX_INSTALL_DIR=/usr/local/bin \
      CODEX_HOME=/opt/codex \
      bash \
    && command -v codex \
    && codex --version \
    && chmod -R a+rX /opt/codex /usr/local/bin/codex 2>/dev/null || true

# ---- Grok Build CLI (official install script → /usr/local/bin) ----
# Installer may leave a symlink into /root/.grok; resolve to a real world-readable binary.
RUN curl -fsSL https://x.ai/cli/install.sh \
    | GROK_BIN_DIR=/usr/local/bin \
      bash \
    && GROK_SRC="$(readlink -f /usr/local/bin/grok 2>/dev/null || true)" \
    && if [ -n "${GROK_SRC}" ] && [ "${GROK_SRC}" != /usr/local/bin/grok ]; then \
         cp -f "${GROK_SRC}" /usr/local/bin/grok.bin \
         && mv -f /usr/local/bin/grok.bin /usr/local/bin/grok; \
       fi \
    && chmod 755 /usr/local/bin/grok \
    && ( [ -f /usr/local/bin/agent ] && chmod 755 /usr/local/bin/agent || true ) \
    && command -v grok \
    && grok --version

# Fixed image identity; compose overrides with host UID:GID at runtime.
# groupadd/useradd live in /usr/sbin (not always on default PATH).
RUN /usr/sbin/groupadd --gid 1000 agent \
    && /usr/sbin/useradd --uid 1000 --gid agent --create-home --shell /bin/bash agent \
    && mkdir -p /workspace /home/agent \
    && chown agent:agent /workspace /home/agent

COPY docker/agent/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY docker/agent/verify-isolation.sh /usr/local/bin/verify-isolation.sh
RUN chmod 755 /usr/local/bin/entrypoint.sh /usr/local/bin/verify-isolation.sh

WORKDIR /workspace
USER agent

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["bash"]
