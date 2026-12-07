# Smart Home

A local smart home platform that finds, pairs and controls ESP32-based devices over your home Wi-Fi. **No cloud.**
Devices keep working on their own; the app is a remote control, not a dependency. Device types are pluggable: each
device announces its `type` and `capabilities`, and the UI is built from them. The first supported device is a
bedroom clock station (time, temperature, humidity, wake-up alarms). Supporting a new device type starts with a new
case in `App\Enums\DeviceType` (no migration).

```
Browser (React) ──HTTP/WS──▶ Laptop backend (Laravel) ──HTTP + WS over LAN──▶ ESP32 devices
```

- **Backend** (`backend/`): Laravel 13 JSON API: accounts, mDNS discovery and pairing, device proxy, offline-first
  device settings, sensor history, realtime updates via Reverb.
- **Frontend** (`frontend/`): React + Vite SPA (in progress).
- **Firmware** (`firmware/`): ESP32 device firmware, starting with the clock (not started).
- **Fake clock** (`tools/fake-clock/`): a Node simulator of the clock device, so you can develop without hardware.

## Run locally

Requirements: Docker with Compose (on macOS, e.g. [Colima](https://github.com/abiosoft/colima): `colima start`).
No PHP or Node on the host is needed.

```bash
cp backend/.env.example backend/.env      # set REVERB_APP_SECRET (and other secrets) in backend/.env
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

| Service | URL |
| --- | --- |
| App + API | http://localhost:8080 |
| Reverb (WebSocket) | ws://localhost:8081 |
| Vite dev server (opt-in: `docker compose --profile frontend up`) | http://localhost:5173 |

All ports bind to `127.0.0.1` only.

**Linux, for real mDNS discovery** (gives the worker host networking):

```bash
docker compose -f docker-compose.yml -f docker-compose.linux.yml up -d
```

> Don't rotate `APP_KEY` after pairing devices: device tokens are encrypted with it, and every device would need
> re-pairing.

### Try it with the fake clock

```bash
docker run -d --name fake-clock --network smarthome_default -v "$PWD/tools/fake-clock:/app:ro" \
  node:22-alpine node /app/fake-clock.mjs --port 80 --id clock-f4k3
docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' fake-clock   # its IP
docker logs -f fake-clock                                                                # pairing code
```

The fake clock has no mDNS: add it by IP in the app (or set `DISCOVERY_PROBE_SUBNET`). Its state is in memory, so a
restarted fake clock is unpaired.

The same script simulates a light switch board: `make fake-switch` (or add `--type switch --channels 3` to the
command above). `make fake-switch-toggle ch=1` simulates someone pressing the wall switch.

### Useful commands

```bash
docker compose exec app php artisan test     # test suite
docker compose exec app vendor/bin/pint      # code style
docker compose logs -f worker                # listener / queue / scheduler logs
docker compose restart worker                # after changing listener, job or command code
```

See [`CLAUDE.md`](CLAUDE.md) for the architecture, API reference and device contract.
