#!/bin/bash
mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions
chmod -R 777 storage bootstrap/cache
node /assets/scripts/prestart.mjs /assets/nginx.template.conf /nginx.conf
sed -i '47,51d' /nginx.conf
(php-fpm -y /assets/php-fpm.conf & nginx -c /nginx.conf)
chmod -R 777 storage
