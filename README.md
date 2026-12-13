# RentMyGhar — Rental & Roommate Marketplace

City-based marketplace for homes, flats, rooms, PGs, hostels, co-living and roommate matching.
Website (Next.js) + Android app (Flutter) + Admin dashboard, on one Laravel API and MySQL database.

Website: [rentmyghar.com](https://rentmyghar.com)

- [Environment report](docs/00-environment-report.md)
- [Architecture, DB schema & phases](docs/01-architecture.md)
- [Phase 3 report](docs/02-phase-3-report.md) · [Phase 4](docs/03-phase-4-report.md) · [Phase 5](docs/04-phase-5-report.md) · [Phase 6](docs/05-phase-6-report.md) · [Phase 7](docs/06-phase-7-report.md) · [Phase 8](docs/07-phase-8-report.md) · [Phase 9a](docs/08-phase-9a-report.md) · [Phase 9b/9c](docs/09-phase-9bc-report.md) · [Phase 9d](docs/10-phase-9d-report.md) · [Phase 10](docs/11-phase-10-report.md) · [Phase 11](docs/12-phase-11-report.md) · [Contact plans](docs/13-contact-plans-report.md) · [Firebase login](docs/14-firebase-login-report.md) ([setup](docs/firebase-phone-login-setup.md)) · [**Go live on a VPS**](docs/deploy-vps.md) · [API reference](docs/api/README.md)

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
mobile/    Flutter Android app (see mobile/README.md)
docs/      Documentation
```

## Run the website locally
```bash
cd web
cp .env.example .env.local      # API_BASE_URL=http://127.0.0.1:8000
npm install
npm run dev                     # http://localhost:3000
```
For sample listings in a local database: `cd backend && php artisan db:seed --class=DevDemoSeeder` (development only).
