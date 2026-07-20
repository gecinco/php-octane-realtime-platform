.PHONY: up down install migrate start bench bench-http bench-ws test analyse

up:
	docker compose up -d

down:
	docker compose down

install:
	docker compose exec app composer install

migrate:
	docker compose exec app php artisan migrate --force

start:
	docker compose exec app php artisan octane:start --server=swoole --host=0.0.0.0 --port=8000 --workers=auto

bench: bench-http bench-ws

bench-http:
	docker run --rm --network=host williamyeh/wrk -t8 -c256 -d30s http://localhost:8000/api/ping

bench-ws:
	docker compose exec app php benchmarks/ws_stress.php 10000

test:
	docker compose exec app vendor/bin/pest

analyse:
	docker compose exec app vendor/bin/phpstan analyse
