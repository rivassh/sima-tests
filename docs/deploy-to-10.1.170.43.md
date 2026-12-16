# Deploying SIMA to 10.1.170.43

## 1. Save the built image locally

```bash
docker save sima-app:latest | gzip > /tmp/sima-app.tar.gz
ls -lh /tmp/sima-app.tar.gz
```

## 2. Transfer to server

```bash
scp /tmp/sima-app.tar.gz aiadmin@10.1.170.43:/tmp/
```

## 3. Load image and start SIMA on server

```bash
ssh aiadmin@10.1.170.43 '
  docker load < /tmp/sima-app.tar.gz &&
  cd /opt/production/sima &&
  docker compose --profile=sima-core up -d
'
```

## 4. Start ProcessMaker (separate stack)

```bash
ssh aiadmin@10.1.170.43 '
  cd /opt/production/sima/processmaker/processmaker-several-version/v4php8-latest &&
  docker compose up -d
'
```

## Notes

- Ensure `/opt/production/sima` and the ProcessMaker dir exist on the server (clone or rsync the repo first).
- `.env` is gitignored; create it on the server from `.env.example` and fill secrets.
- The `sima-app` image uses `mirror.famaserver.com` for apt (deb.debian.org is blocked).
- Proxy at build time uses `host.docker.internal:8888`; on Linux add `--add-host=host.docker.internal:host-gateway` if needed.
- Network aliases `sima-db` / `sima-redis` must resolve inside the compose network.
