<?php
// Másold config.php néven és töltsd ki, vagy add meg környezeti
// változókkal (Docker/on-premise): DB_HOST, DB_PORT, DB_NAME,
// DB_USER, DB_PASSWORD, APP_TIMEZONE.
// Ha nincs config.php, a rendszer ezt a fájlt olvassa, így a
// környezeti változók önmagukban is elegendők. A config.php nincs
// verziókezelésben; a tools/install.php is létre tudja hozni.
return [
    'timezone' => getenv('APP_TIMEZONE') ?: 'Europe/Budapest',
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('DB_PORT') ?: 3306),
        'name' => getenv('DB_NAME') ?: 'syntraiq_demo2',
        'user' => getenv('DB_USER') ?: 'syntraiq_demo2',
        'password' => getenv('DB_PASSWORD') ?: 'CHANGE_ME',
    ],
];
