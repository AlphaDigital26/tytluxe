# TYT Luxe

The website behind [tytluxe.in](https://tytluxe.in): hotels, flights and cabs
booked live through **TripJack**, our own holiday packages and cruises, paid
with **Razorpay**, and an admin panel for the team.

Built with Laravel 12, Blade pages, Filament (admin at `/admin`), MySQL and Vite.

## Documentation

| Read this | For |
|---|---|
| [docs/architecture.md](docs/architecture.md) | Where things live and the rules the code follows |
| [docs/booking-flows.md](docs/booking-flows.md) | How a hotel, flight, cab and package booking goes from search to confirmation |
| [docs/pricing-and-refunds.md](docs/pricing-and-refunds.md) | How the customer's price and refunds are worked out |
| [docs/operations.md](docs/operations.md) | Running locally, deploying, scheduled jobs, TripJack UAT logs |

## Quick start (local)

```bash
composer install
npm install
cp .env.example .env      # then fill in DB, TripJack and Razorpay test keys
php artisan key:generate
php artisan migrate
npm run dev               # in one terminal
php artisan serve         # in another
php artisan test          # the test suite
```

## Ground rules

- **Secrets only in `.env`**, never in code, commits or chat. Live keys only on the server.
- **TripJack UAT log folders contain guest names and PANs**: never commit them.
- Our phone, email, GSTIN and address are in [config/company.php](config/company.php): change them there, not in pages.
- Branch from `master`, open a pull request, run `php artisan test` before merging.
