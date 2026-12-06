<?php
// Configuration commune aux connexions PDO et mysqli.
function requiredDatabaseSetting(string $name): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        throw new RuntimeException("Variable d'environnement requise : " . $name);
    }
    return $value;
}

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'srm');
define('DB_USER', requiredDatabaseSetting('DB_USER'));
define('DB_PASSWORD', requiredDatabaseSetting('DB_PASSWORD'));
