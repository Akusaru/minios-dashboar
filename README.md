
<img width="1914" height="906" alt="main" src="https://github.com/user-attachments/assets/b8e5fa1d-eb49-46ab-a3fa-7c0f86ec4f87" />
<img width="1917" height="905" alt="Docker" src="https://github.com/user-attachments/assets/d5fb6561-3dc1-4bd0-943d-54750ffc75b6" />
<img width="1898" height="906" alt="Compose" src="https://github.com/user-attachments/assets/f1f20126-6226-42b5-9c32-2ac000dc6181" />
<img width="1917" height="909" alt="link" src="https://github.com/user-attachments/assets/00658dd8-eecb-48ad-a919-f6c0fc93282d" />
<img width="1898" height="908" alt="info" src="https://github.com/user-attachments/assets/74248664-ad72-4126-817f-2d52c1cef5c5" />
<img width="1917" height="908" alt="config" src="https://github.com/user-attachments/assets/4e4379bf-a8e4-4abb-8386-93b15774f3b4" />
# MiniOS Dashboard

PHP + SQLite dashboard for Linux homelabs, with a public read-only overview and bookmarks, plus authenticated system monitoring, Docker container controls, Compose project deployment and metric history.

## Quick start (Orange Pi / CasaOS)

1. Copy this directory to the Orange Pi.
2. Edit `docker-compose.yml`: change port `8090` if needed. Set `ADMIN_USER` and replace `ADMIN_PASSWORD` in `docker-compose.yml` with a unique strong password (at least 16 random characters) before first launch. The sample placeholder must be changed.
3. Run:

```bash
docker compose up -d --build
```

4. Open `http://ORANGE_PI_IP:8090`.

Persistent SQLite data is stored in `./storage`; Compose files are stored in `./stacks`.

## Important security note

Mounting `/var/run/docker.sock` with write access gives this application effectively root-equivalent control over the Docker host. Anyone who obtains dashboard administrator access may be able to control containers and mount host filesystems. Do not expose this dashboard directly to the public internet. Use a trusted LAN or VPN, set a unique strong administrator password, and keep the host and image updated. Compose projects are executable infrastructure configuration and must be treated as trusted code.

## Public guest mode

The dashboard opens directly in guest mode without requiring login. Guests can view live CPU, RAM, root filesystem, network, temperature and uptime metrics, and open the administrator-curated bookmarks. Guests cannot access Docker, Compose, history, settings, or bookmark mutations. Only the `GET` metrics and bookmark-list API endpoints are public; all management APIs require an authenticated session and CSRF token.

Use the **Войти** button in the header to open the administrator login dialog.

## Current scope

- Live CPU, RAM, root filesystem usage, network throughput and thermal sensor readings.
- SQLite metric samples retained for 8 days; history views for 1 hour, 24 hours and 7 days.
- Docker container listing, start, stop, restart, force-remove, logs and one-shot CPU/RAM stats. Removing a container does not remove its image or named volumes.
- Compose YAML validation and deployment (`docker compose config` and `up -d`).
- User-managed HTTP(S) bookmarks.

## Notes / limitations

- CPU and network rates are calculated between polling requests. The first sample after login may show zero.
- Temperature depends on exposed Linux thermal zones; some boards expose no readable sensor.
- Disk currently reports the host root filesystem. Additional mount selection is a planned enhancement.
- History is sampled when the dashboard is polled (every 5 seconds while the overview is open); it is not a background collector if the dashboard is never visited.
- Chart.js is loaded from jsDelivr. For fully offline operation, vendor Chart.js locally and update `public/index.php`.
- Compose Manager supports saving, editing, validating, deploying and deleting projects.


## Branding and bookmark icons

- Administrators can set the dashboard title and upload a PNG/JPG/WebP logo (up to 500 KB). The branding is public so guests see the same identity.
- Bookmark icons accept either an emoji/text symbol or an HTTP(S) image URL.
- Clicking a Docker container name opens its first externally published host port when Docker reports a `0.0.0.0` or IPv6 wildcard binding.


## Deployment

Rebuild the dashboard after updating the project:

```bash
docker compose up -d --build
docker compose ps
docker compose logs --tail=100 minios-dashboard
```


## Docker Manager: образы, volumes и Compose

В Docker Manager доступны три подраздела: контейнеры, локальные образы и Docker volumes. Образы можно удалять по ID; очистка образов удаляет только dangling/неиспользуемые слои. Volumes показывают драйвер, дату создания, точку монтирования и наличие подключённых контейнеров. Используемые volumes нельзя удалить из интерфейса. Очистка volumes использует стандартный `docker volume prune` без `--all`, поэтому именованные тома не затрагиваются.

Compose-проекты поддерживают просмотр статуса сервисов, редактирование YAML с проверкой `docker compose config`, сохранение, сохранение и запуск, запуск/остановку/перезапуск и удаление проекта. Удаление выполняет `docker compose down` без `-v`: контейнеры и сеть проекта удаляются, но именованные volumes и образы сохраняются. Имя существующего проекта после создания неизменно, чтобы не потерять связь с уже созданными ресурсами. Compose-файлы доверенные: они имеют полномочия Docker daemon.
