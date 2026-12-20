# mimo-adapter OpenRouter egress — architecture & troubleshooting

## Problem (root cause)

The SIMA app calls `mimo-adapter:8000/chat/completions`. The adapter calls
`https://openrouter.ai/api/v1`. This server has **no direct internet** and
DNS (port 53) is blocked externally, so the adapter could never reach OpenRouter
directly. The original deployment baked `HTTP_PROXY=http://localhost:8889`
into the app image, but nothing listened on 8889 inside the container, causing
`cURL error 7: Failed to connect to localhost port 8889` followed by
`LLM request failed` in the app chat.

## Fix (verified end-to-end)

Egress path:

```
sima-app → mimo-adapter:8000 (Docker internal DNS, sima-net)
         → OpenRouter via HTTP(S)_PROXY=http://172.20.0.1:3128
         → host egress proxy (0.0.0.0:3128, docker/egress/proxy.py)
         → EGRESS_UPSTREAM=http://127.0.0.1:18888 (reverse SSH tunnel)
         → workstation:8888 (OpenRouter proxy, ssh -L ... hamid@ssh.adlr.ir:443)
         → https://openrouter.ai/api/v1
```

### Changes made

1. **Adapter code** (`services/modular-mimo-adapter`, submodule `9db9d8a`):
   - `key_manager` is now passed to every `OpenRouterService` instance
     (`server.py:231,298`), so `401/403/429` failures blacklist a key for 30
     minutes and the adapter immediately tries the next key instead of
     exhausting all keys ×3 attempts before failing.
   - README: added "Egress / network prerequisites" section documenting the
     `3128` gateway, `18888` tunnel, `EGRESS_ALLOW` allowlist, container proxy
     env, and a verification snippet.
   - `docker-compose.yml`: uncommented the host port publish
     (`${PORT:-42711}:8000`) so kilo/opencode can route through
     `http://localhost:42711`.

2. **Parent repo** (`rivassh/sima`, `develop`):
   - Bumped submodule pointer to `9db9d8a` (`0b74d926`).
   - `.env` (gitignored, deployment-specific): `ADAPTER_*_PROXY=http://172.20.0.1:3128`,
     `EGRESS_UPSTREAM=http://127.0.0.1:18888`,
     `EGRESS_ALLOW=openrouter.ai,api.openrouter.ai`,
     `INTERNAL_NO_PROXY` includes the Docker gateway IP (`172.20.0.1`) so
     service-to-service calls bypass the proxy.
   - `AGENTS.md` egress section updated with the working tunnel/proxy values.
   - `scripts/tunnel-watchdog.sh` (new): cron-friendly watchdog that verifies
     `18888` tunnel, `3128` egress proxy, and `3128 → OpenRouter` reachability.

3. **Adapter restart + blacklist clear** (runtime, not committed):
   - `docker compose up -d --force-recreate mimo-adapter` to pick up new proxy env.
   - Cleared `/app/state/key-usage.json` `blacklist`/`failureCount` (all keys
     were blacklisted from prior failures).

### Verified result

```bash
# From inside sima-app container:
curl -sS -X POST http://mimo-adapter:8000/chat/completions \
  -H 'Content-Type: application/json' \
  -d '{"model":"youse","messages":[{"role":"user","content":"hi"}]}'
# → {"id":"chatcmpl-...","model":"youse","choices":[{"message":{"role":"assistant","content":"Hello! How can I help you today?"},"finish_reason":"stop"}]}

# Streaming:
curl -sS -N -X POST ... -d '{"model":"youse","messages":[{"role":"user","content":"hi"}],"stream":true}'
# → data: {...delta.content "Hello..."...} (SSE chunks)
```

Response time ~1.7s.

## Why it can break again (and how to detect)

The SSH reverse-tunnel client runs on the **workstation** (`10.1.14.95`),
not this server:

```
workstation$ ssh -N -L 8888:127.0.0.1:25491 -p 443 hamid@ssh.adlr.ir
workstation$ ssh -N -R 18888:localhost:8888 -f aiadmin@10.1.170.43
```

If the workstation's SSH client drops, `127.0.0.1:18888` stops listening and
the adapter's OpenRouter calls time out after 30s → `LLM request failed` in
the app chat. Nothing on this server can restart the workstation-side client.

### Detection (cron every minute)

Add to root crontab on this server:

```bash
* * * * * /opt/sima/scripts/tunnel-watchdog.sh >> /var/log/tunnel-watchdog.log 2>&1
```

The watchdog checks:
- `127.0.0.1:18888` listening (tunnel alive)
- `0.0.0.0:3128` listening (egress proxy alive)
- `curl -x http://127.0.0.1:3128 https://openrouter.ai/api/v1/models` → `200`
  (full egress chain works)

On failure it logs to stderr so cron mails the operator, and exits non-zero.
**The watchdog can only detect and report; it cannot restart the workstation
tunnel.** When it reports FAIL, restart the tunnel on the workstation (commands
above), then re-run the watchdog to confirm.

## Direct test commands

```bash
# 1. Tunnel alive?
curl -sS -m 6 -o /dev/null -w 'HTTP %{http_code}\n' -x http://127.0.0.1:18888 https://example.com/

# 2. Egress proxy → OpenRouter?
curl -sS -m 8 -o /dev/null -w 'HTTP %{http_code}\n' -x http://172.20.0.1:3128 https://openrouter.ai/api/v1/models

# 3. Adapter health?
curl -sS -m 6 http://127.0.0.1:8000/health

# 4. Full e2e from app container?
docker exec sima-sima-app-1 curl -sS -m 30 -X POST http://mimo-adapter:8000/chat/completions \
  -H 'Content-Type: application/json' \
  -d '{"model":"youse","messages":[{"role":"user","content":"hi"}]}'

# 5. Clear adapter key blacklist (if keys get blacklisted again)?
docker exec sima-mimo-adapter-1 python3 -c "
import json
d = json.load(open('/app/state/key-usage.json'))
d['blacklist'] = {}; d['failureCount'] = {}
json.dump(d, open('/app/state/key-usage.json','w'), indent=2)
"
```

## Ports & network

| Port | Listener | Purpose |
|------|----------|---------|
| 18888 | this server `127.0.0.1` | reverse tunnel from workstation (OpenRouter proxy) |
| 3128 | this server `0.0.0.0` | egress HTTP proxy (chains to 18888) |
| 8000 | mimo-adapter container | OpenAI-compatible chat endpoint |
| 42711 | host (standalone compose) | published adapter port for kilo/opencode (`baseURL=http://localhost:42711`) |

`NO_PROXY` / `INTERNAL_NO_PROXY` includes `localhost,127.0.0.1,mimo-adapter,egress,172.20.0.1`
so service-to-service calls never traverse the egress proxy.

## Related

- `docker-compose.egress.yml` — egress gateway service (`sima-egress` profile)
- `docker/egress/proxy.py` — HTTP proxy that chains to `EGRESS_UPSTREAM`
- `services/modular-mimo-adapter/README.md` — adapter egress prerequisites section
- `AGENTS.md` — "Egress & Proxy Policy" section (updated with tunnel values)
