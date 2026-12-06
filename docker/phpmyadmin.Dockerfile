FROM phpmyadmin:5.2.3-apache

COPY docker/phpmyadmin/themes/darkwolf /var/www/html/themes/darkwolf
COPY docker/phpmyadmin/config.user.inc.php /etc/phpmyadmin/config.user.inc.php
