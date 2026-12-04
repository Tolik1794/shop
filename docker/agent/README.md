# AI agent sandbox

Усе, що стосується ізольованого agent-середовища, лежить **тільки** в `docker/agent/`:

| Шлях | Призначення |
|---|---|
| `Dockerfile` | Образ + Claude Code / Codex / Grok Build |
| `docker-compose.yml` | Allowlist mounts, env keys, network |
| `agent-shell.sh` | Запуск sandbox |
| `entrypoint.sh` | Entrypoint + seed meta + help |
| `verify-isolation.sh` | Deny/allow + CLI check |
| `.agent-sandbox/` | Локальний стан (gitignored): home, meta, claude, codex, tmp |
| `README.md` | Ця документація |

Секрети та env-файли проєкту **фізично відсутні** в контейнері (allowlist mounts).
М’який шар (`.aiignore`) — для хостових CLI; sandbox — **жорсткий** шар.

## Швидкий старт

З кореня репозиторію:

```bash
./docker/agent/agent-shell.sh verify
./docker/agent/agent-shell.sh
./docker/agent/agent-shell.sh help
```

### Запуск агентів

```bash
ANTHROPIC_API_KEY=sk-ant-... ./docker/agent/agent-shell.sh claude
OPENAI_API_KEY=sk-...        ./docker/agent/agent-shell.sh codex
XAI_API_KEY=xai-...          ./docker/agent/agent-shell.sh grok
GROK_DEPLOYMENT_KEY=...      ./docker/agent/agent-shell.sh grok "find N+1 queries"
```

Стан логіну: `docker/agent/.agent-sandbox/home/` (gitignored).

### Перебудова образу

```bash
AGENT_FORCE_BUILD=1 ./docker/agent/agent-shell.sh verify
```

Compose завжди викликається з `--project-directory` = корінь репо, тож `./src` і
`./docker/agent/.agent-sandbox/...` резолвляться коректно.

## Автентифікація

| CLI | Env vars |
|---|---|
| Claude Code | `ANTHROPIC_API_KEY` |
| Codex | `OPENAI_API_KEY` або `CODEX_API_KEY` |
| Grok Build | `XAI_API_KEY` або `GROK_DEPLOYMENT_KEY` |

Ключі — лише з env хоста через `docker/agent/docker-compose.yml`. Проєктні `.env*` не монтуються.

| Host (`docker/agent/.agent-sandbox/…`) | Container |
|---|---|
| `home/` | `/home/agent` |
| `claude/` | `/workspace/.claude` |
| `codex/` | `/workspace/.codex` |
| `workspace-tmp/` | `/workspace/.tmp` |
| `meta/` | `/opt/shop-meta` (seed → `/workspace`) |

## Модель доступу

### Allowlist

| Шлях | Режим | Як |
|---|---|---|
| `src/`, `templates/`, `tests/`, `assets/` | rw | bind |
| `migrations/`, `translations/`, `docs/` | rw | bind |
| `public/images/` | rw | bind |
| meta + config snapshot | ro copy | `meta/` → seed |
| `.agent-sandbox/*` state | rw | bind |

### Deny

`.env*`, `config/secrets/`, `.git/`, `vendor/`, `node_modules/`, `var/`,
`docker/` (крім невидимого state), compose files, uploads, media, dumps, keys, docker.sock.

## Мережа

Лише `shop_agent_network` — без Postgres/Redis/`shop_php`. Outbound HTTPS для LLM API.
Offline: `internal: true` у `docker/agent/docker-compose.yml`.

## Editable file з іншого місця

Додай **directory** `:rw` mount у `docker/agent/docker-compose.yml` (не single-file bind).
Або поклади файл у вже змонтовану rw-директорію проєкту.

## Обмеження

- Немає `vendor` / повного Symfony runtime — phpunit/console ганяти на host: `docker compose exec php …`
- Немає `.git` у sandbox
- Хостові агенти поза цим контейнером sandbox не обмежує
