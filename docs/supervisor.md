# Run Horizon with Supervisor

Horizon runs the queue workers of the app. It must run all the time, so a process monitor keeps it running. Supervisor starts Horizon when the server starts, and starts it again when it stops.

## Horizon Queues

`config/horizon.php` defines four supervisors. Each works one queue on its own connection from `config/queue.php`.

| Supervisor | Connection | Queue | Processes (production / other) | Timeout | Tries | Memory | Nice |
| --- | --- | --- | --- | --- | --- | --- | --- |
| supervisor-default | redis | default | 1 to 10 / 1 to 3 | 60 seconds | 3 | 128 MB | 0 |
| supervisor-media | redis-media | media | 2 / 1 | 600 seconds | 1 | 512 MB | 10 |
| supervisor-audit | redis-audit | audit | 1 / 1 | 300 seconds | 3 | 256 MB | 10 |
| supervisor-mail | redis-mail | mail | 1 / 1 | 120 seconds | 4 | 256 MB | 0 |

The default supervisor tries a job 3 times, 10 and 60 seconds apart. The audit supervisor waits 60 and 300 seconds. A higher nice value gives a lower CPU priority.

Each environment variable below sends one kind of job to a connection:

| Variable | Jobs |
| --- | --- |
| `MEDIA_QUEUE_CONNECTION` | Media library conversions |
| `AUDIT_QUEUE_CONNECTION` | `ApplyAuditLogRetention` |
| `API_LOG_QUEUE_CONNECTION` | `ApplyApiLogRetention` |
| `SIGN_IN_LOG_QUEUE_CONNECTION` | `ApplySignInLogRetention` |
| `MESSAGE_LOG_QUEUE_CONNECTION` | `ApplyMessageLogRetention` |
| `MAIL_QUEUE_CONNECTION` | Emails, and the resend of an email |

`.env.example` sends the media jobs to redis-media, the mail jobs to redis-mail, and the four retention jobs to redis-audit. Other jobs use `QUEUE_CONNECTION`.

These rules apply:

- A job that must not run twice sets `$tries` to 1.
- The audit supervisor runs 1 process, so two retention runs never overlap.
- Workers restart every hour. Default workers also restart after 1,000 jobs.
- An environment without its own entry in `config/horizon.php`, such as staging, uses the `*` entry.
- Keep the timeout of each supervisor below the `retry_after` of its connection, or a job can run twice. A test checks this.
- Horizon keeps 24 hours of metrics.

The dashboard is at `/system/horizon` and needs the `system.horizon.view` permission. See [Horizon](routing.md#horizon).

## How Supervisor Runs on a Server

A server runs one Supervisor service. Other apps on the server can use the same service.

Each app adds its own config file in /etc/supervisor/conf.d, for example /etc/supervisor/conf.d/billing-horizon.conf. The file has one program, for example billing-horizon. The app owns only this file and this program. The scripts do not change the files or the programs of other apps, and they do not stop the Supervisor service.

The program:

- Runs php artisan horizon in the app folder as the user that runs the app.
- Writes the output of Horizon to storage/logs/horizon.log. Supervisor keeps 5 old files of 10 MB.
- Waits up to 3600 seconds (stopwaitsecs) for Horizon to stop. Keep this value above the longest job timeout in `config/horizon.php`, which is 600 seconds for media conversions. Otherwise Supervisor kills a job before it ends.

The files are `deploy/supervisor/horizon.conf` (the config of one app), `deploy/supervisor/install.sh`, and `deploy/supervisor/uninstall.sh`.

## Before You Start

You need:

- A Debian or Ubuntu server with systemd, with the app deployed on it.
- Redis, set in the `.env` of the app. Horizon uses it for the queues.

## Install

Run the script as root from the app folder:

```bash
sudo deploy/supervisor/install.sh
```

You can also set these values:

| Value | Default |
| --- | --- |
| APP_PATH | The app folder that contains the script |
| APP_NAME | The name of the app folder. If the folder is a current release link, the name of the folder above it. |
| APP_USER | www-data. This is the user that runs the app. |

For example:

```bash
sudo APP_USER=forge deploy/supervisor/install.sh
```

The script changes APP_NAME to lowercase, and changes each character other than a letter, a digit, or an underscore to an underscore. For example, /home/forge/example.com/current gives example_com, and the program example_com-horizon. Each app on a server must have a different APP_NAME.

The script:

1. Makes sure that APP_PATH contains artisan and that APP_USER exists.
2. Installs Supervisor with apt-get, if it is not installed. It then enables and starts the Supervisor service.
3. Fills in the values in the config.
4. Writes the config to /etc/supervisor/conf.d/APP_NAME-horizon.conf. Root owns the file, and all users can read it.
5. Tells Supervisor to read the config again, and applies the change to the program of the app only. A new program starts. If the config of a running program changed, Supervisor stops the program and starts it again.
6. Starts the program, if its state is not RUNNING, STARTING, or BACKOFF.
7. Shows the status of the program. If the state is not RUNNING, it shows the path of storage/logs/horizon.log. It then exits with status 1, unless the state is STARTING or BACKOFF.

If the config did not change, the script says so. It then only makes sure that the program runs.

## Remove an Old Setup

An older setup has a file that you copied by hand, for example /etc/supervisor/conf.d/horizon.conf with the program horizon. The script does not delete it. If another program runs Horizon for the same APP_PATH, the script shows a warning with the file name. Then two Horizon masters run. Remove that program from the file, and run the command that the warning shows, for example:

```bash
sudo supervisorctl update horizon
```

## Deploy New Code

`deploy/update.sh` runs php artisan horizon:terminate after the update. Horizon finishes its current jobs and stops. Supervisor then starts a new Horizon with the new code. If you deploy another way, run the command yourself after each deploy.

## Change a Value

Run the install script again with the new values. If you change `deploy/supervisor/horizon.conf`, run the script again too. Do not edit the file in /etc/supervisor/conf.d on the server, because the next run of the script replaces it.

When the config changes, Supervisor stops Horizon and starts it again. Horizon first finishes its current jobs, so the script can wait for some minutes.

If you change APP_NAME, the script makes a new program. Remove the old program first with the uninstall script and the old APP_NAME. Otherwise two Horizon masters run.

## Remove an App

```bash
sudo deploy/supervisor/uninstall.sh
```

The script stops the program of the app, deletes its config file, and removes the program from Supervisor. The Supervisor service continues to run for the other apps.

## Troubleshoot

Show the status of the program and the latest output of Horizon:

```bash
sudo supervisorctl status APP_NAME-horizon
tail -n 100 /var/www/app/storage/logs/horizon.log
```

| Problem | Fix |
| --- | --- |
| The status is FATAL or BACKOFF | Horizon stops right after it starts. Read the log of the program for the error. |
| "no such file" for the Supervisor socket | The Supervisor service does not run. Start it with sudo systemctl start supervisor. |
| Jobs run two times, or the Horizon dashboard shows two masters | Another program runs Horizon for the same app. Remove it, see Remove an Old Setup. |
| Jobs run old code after a deploy | Run php artisan horizon:terminate. |
