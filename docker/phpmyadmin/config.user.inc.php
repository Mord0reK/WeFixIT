<?php
declare(strict_types=1);

// Motyw domyślny i wyłączenie funkcji niepotrzebnych na produkcji.
$cfg['ThemeDefault'] = 'darkwolf';
$cfg['ShowPhpInfo'] = false;
$cfg['AllowUserDropDatabase'] = false;
$cfg['LoginCookieValidity'] = 3600;
$cfg['Servers'][1]['auth_type'] = 'cookie';
