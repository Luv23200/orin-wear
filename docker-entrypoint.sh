#!/bin/sh
mkdir -p /data/data /data/uploads
if [ ! -f /data/data/products.json ]; then
  cp -r /seed/data/. /data/data/
  cp -r /seed/uploads/. /data/uploads/
fi
chown -R www-data:www-data /data
sed -i "s/Listen 80/Listen ${PORT:-8080}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT:-8080}>/" /etc/apache2/sites-available/000-default.conf
${PORT:-8080} exec apache2-foreground
