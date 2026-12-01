#!/bin/sh
touch storage/logs/laravel.log
tail -F storage/logs/laravel.log &
exec "$@"
