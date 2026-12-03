#!/bin/sh
set -e

# start cron service
/etc/init.d/cron start
/etc/init.d/nginx start
php-fpm

exec "$@"
