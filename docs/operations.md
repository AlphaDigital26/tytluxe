# Operations

## Environments

| | Local | Live server |
|---|---|---|
| `.env` | your own copy of `.env.example` | on the server only |
| TripJack | test (UAT) keys, `TRIPJACK_ENV=test` | live keys, `TRIPJACK_ENV=production` |
| Razorpay | test keys | live keys |

Never commit `.env`. To add a setting: read it in a `config/*.php` file with
`env('NAME', default)`, use `config('file.key')` in code, and add the name
(without a real value) to `.env.example`.

## Deploying

On the server, in `/var/www/tytluxe.in`:

```bash
bash deploy.sh
```

It puts the site in maintenance mode, pulls `master`, installs packages, builds
CSS/JS, backs up the database, runs migrations, rebuilds caches and brings the
site back. If it stops, it prints how to recover. Artisan commands on the
server run as the web user: `sudo -u www-data php artisan …`.

## Nginx: caching

The site runs on Nginx, which does not read `public/.htaccess`. Browser caching
and compression for CSS, JS, fonts and images are set by
[nginx-static-cache.conf](nginx-static-cache.conf), installed once:

```bash
sudo cp /var/www/tytluxe.in/docs/nginx-static-cache.conf /etc/nginx/snippets/tytluxe-static-cache.conf
# in the site's server { } block, above `location / { }`:
#     include snippets/tytluxe-static-cache.conf;
sudo nginx -t && sudo systemctl reload nginx
```

Check: `curl -sI https://tytluxe.in/assets/css/style.css | grep -i cache-control`
should show `max-age=31536000`. If the snippet changes, copy it again and reload.

## Scheduled jobs

The server's cron runs `php artisan schedule:run` every minute. The schedule is
in `routes/console.php`:

| Every | Job |
|---|---|
| minute | the queue worker (flight ticketing, amendments, add-on polling) |
| 5 min | refresh hotel bookings still waiting for TripJack |
| 15 min | TripJack health check, rate-limit monitor, stale room types re-sync |
| hour | package balance reminders |
| night | TripJack hotel mapping sync (02:00–03:00), cancellation refresh (06:00), city cache (Sundays) |

## Logs

`storage/logs/`: `laravel.log` for the app, plus the `tripjack` channel for
every TripJack call. `LOG_LEVEL=warning` on the server; `error` hides TripJack
failure warnings.

## TripJack UAT (certification) logs

Only on a non-production setup (`TRIPJACK_ENV` not `production`):

```bash
php artisan uat:start hotel 4          # or: flight oneway DEL-BOM-1A-DIRECT
# …do the test case on the website…
php artisan uat:status
php artisan uat:stop
php artisan uat:zip                    # zips storage/uat for TripJack
```

The logs contain guest names and PANs: never commit them or put them in `public/`.
