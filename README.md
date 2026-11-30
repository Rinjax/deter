# Deter Tech Task

A weather app for a network of around 10,000 IoT weather stations. The stations publish their readings over MQTT. Platform receives the messages, stores them, checks them for problems and shows the results on a dashboard, a map and a page for each device.
The whole UI very basic due to time, and design not been a strong point. So coming up with themes and layouts from scratch take me a little longer, so ive concentrated more on the backend here.

Built with Laravel 13, Livewire 4 and Flux, MySQL, Redis and the Mosquitto MQTT broker. Everything runs in Docker.

## What a station sends

Each station publishes to its own topics:

```
weather/v1/devices/{device_id}/{type}
```

| Type | How often | Payload |
|---|---|---|
| `readings` | every 60s | `ts`, `temp_c`, `hum_pct`, `wind_ms`, `gust_ms`, `wind_deg` |
| `health` | every 15 minutes | `ts`, `batt_pct`, `rssi_dbm`, `fw`, `up_s` |
| `status` | on connect, plus a last will | `ts`, `state` (`online` / `offline`), `sid` |
| `errors` | when something goes wrong | `ts`, `sev`, `code`, `sensor`, `msg` |

`ts` is the device's own time, in Unix seconds. The device ID comes from the topic, never from the payload. A last will (`offline`) is fixed when the device connects, so it has no `ts`, and the time it was received is used instead.

## How a message flows through the app

```
station ──MQTT──▶ Mosquitto ──▶ mqtt:listen ──▶ Redis queue ──▶ IngestMessages job
                                 (parse, buffer)                  (steps from config/ingest.php)
```

1. **Receive (`mqtt:listen`).** The listener has to keep up with 10k devices, so it does as little as possible:
   - It joins the shared subscription `$share/ingest/...` at QoS 1, so you can run more listeners (`--worker=2`, ...) and the broker spreads the messages across them.
   - Each message is stamped with the time it was received, then validated by `IncomingMessageParser`. It is rejected if the topic is wrong, the device is unknown, the JSON or a field is invalid, or the message is too old or too far in the future. Rejections are logged and dropped.
   - Accepted messages are buffered per type (`MessageBuffer`). A batch goes to the queue as one job when it reaches 500 messages, or when its oldest message has waited 1 second.
2. **Process (`IngestMessages` job).** The job runs the steps listed for its message type in `config/ingest.php`, in order. For example, for readings:
   - `StoreReadings`: one insert for the whole batch.
   - `RecordLastSeen`
   - `ApplyMessageChecks`: runs the checks and opens or resolves alerts.

   Every step is safe to repeat, because the broker can deliver a message twice and a failed job is retried. To do something new with a message (broadcast it, forward it, notify someone), write an `IngestStepInterface` class and add it to the list.
3. **Check (`config/checks.php`).** Each check says which message types it runs on, and can compare a message with the device's earlier readings or health reports:

   | Check | Fails when |
   |---|---|
   | Delivery latency | the message arrived more than 120s after its `ts` |
   | Low battery | battery below 20% |
   | Weak signal | signal below -100 dBm |
   | Old firmware | firmware older than 1.4.0 |
   | Temperature jump | temperature changed by more than 10°C since the previous reading |

   - A failing check opens an alert. The alert resolves after a set number of passes in a row.
   - Thresholds, severities and pass counts are set in `config/checks.php`, and can be overridden from `.env`.
   - Opening or resolving an alert fires `AlertOpenedEvent` / `AlertResolvedEvent`. These are broadcast, and `LogAlertChanges` writes them to the `alerts` log. Both happen only after the database transaction commits.
   - To add a check, write a `MessageCheckInterface` class and list it in `enabled`. Its earlier rows come from one query per batch (`BatchHistory`), not one per message.

## Pages

| Page | URL | Shows |
|---|---|---|
| Dashboard | `/dashboard` | Count tiles for open alerts, errors in the last 24 hours, low battery, stale devices and old firmware. A tile turns red when its count is above 0. Below them, donut charts of device status and firmware versions, and the current weather warnings. |
| Old firmware | `/devices/old-firmware` | A table of the devices on firmware older than `checks.old_firmware.minimum_version`. Opened from the Old firmware tile. |
| Map | `/map` | Every device on a map, grouped into clusters. Filter by status with `?status=online` or `?status=offline`. |
| Device | `/devices/{device_id}` | One device: current weather, details, battery and signal charts for the last 48 hours, and hourly averages for the last 12 hours. |

- **Dashboard:** clicking a slice of the status chart, or its legend, opens the map filtered to that status.
- **Old firmware:** clicking a row opens that device's page.

## Data kept

| Table | Kept for |
|---|---|
| `readings` | 7 days |
| `hourly_readings` | indefinitely (older readings live on only as hourly figures) |
| `device_health_reports` | 30 days |
| `device_errors` | 30 days |
| `alerts`, `devices` | indefinitely |

Old rows are removed by `model:prune`, which the scheduler runs daily.

## Running it

You only need Docker. PHP and Node both run in containers.

```bash
cp .env.example .env
docker compose up -d --wait
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Then open http://localhost:8000. The seeders create 100 devices with a history of readings, health reports and errors.

### Weather Warning card
The dashboard's weather warnings card only looks at the last few minutes, so it starts out empty. To give a few online devices bad weather right now, run `docker compose exec app php artisan db:seed --class=WeatherWarningSeeder`. The warnings clear by themselves after a few minutes, so run it again for a new set.

| Service | What it does |
|---|---|
| `app` | the web UI (FrankenPHP), on port 8000 |
| `listener` | `php artisan mqtt:listen --worker=1` |
| `scheduler` | `php artisan schedule:work` |
| `node` | the Vite dev server (Node 24), on port 5173 |
| `mysql`, `redis`, `mosquitto` | the database, the queue and the MQTT broker (port 1883) |

### Front-end assets

The `node` service runs Node 24.22.3, pinned in `compose.yaml` so everyone builds with the same version.

- When the stack comes up, it runs `npm install` and then starts the Vite dev server. The first start takes a minute or so while packages install.
- Pages and styles reload in the browser as you edit them. Vite polls for changes.
- Run other npm commands inside the container, for example `docker compose exec node npm run build`.
- After changing `package.json`, run `docker compose restart node` to install the new packages.
- The container keeps its own `node_modules` in a Docker volume, apart from any `node_modules` on the host. Running npm on the host isn't needed.


## Not done yet

- **No queue worker runs in Docker.** The listener queues jobs to Redis, but nothing processes them. Needs Horizon setup.
- **Nothing fills `hourly_readings` yet.** It only has seeded data. This would be something like a scheduled job.
- **No Users context** no work has been done around user accounts yet.
- **No websockets for UI.** the frontend is not reactive to any broadcast messages. Eg alerts being shown when they happen. Echo and Reverb server needs to be setup
- **No API** no API public access has been built yet - using Sanctum to easily scaffold auth one can be added.
- **Testing Tools** MQTT message generator tool to simulate the received messages, to test work flows
