# RentMatch — Rental & Roommate Marketplace

City-based marketplace for homes, flats, rooms, PGs, hostels, co-living and roommate matching.
Website (Next.js) + Android app (Flutter) + Admin dashboard, on one Laravel API and MySQL database.

> "RentMatch" is a working name — final brand TBD.

- [Environment report](docs/00-environment-report.md)
- [Architecture, DB schema & phases](docs/01-architecture.md)
- [Phase 3 report](docs/02-phase-3-report.md) · [Phase 4](docs/03-phase-4-report.md) · [Phase 5](docs/04-phase-5-report.md) · [Phase 6](docs/05-phase-6-report.md) · [Phase 7](docs/06-phase-7-report.md) · [Phase 8](docs/07-phase-8-report.md) · [API reference](docs/api/README.md)

## Run the backend locally
```bash
cd backend
composer install
cp .env.example .env && php artisan key:generate   # then set DB_* in .env
php artisan migrate --seed
php artisan storage:link
php artisan serve
php artisan queue:work                              # processes uploaded photos
php artisan test                                    # needs a MySQL database named rentmatch_test
```
With `SMS_DRIVER=log` (development only), OTPs are written to `storage/logs/laravel.log`.

## Monorepo layout
```
backend/   Laravel API
web/       Next.js website + dashboards + admin
mobile/    Flutter Android app
docs/      Documentation
```
