<?php
declare(strict_types=1);

namespace Portal\Config;

use PDO;
use RuntimeException;

final class Database
{
    public static function connect(): PDO
    {
        if (Env::get('MYSQL_RW_USER', 'app_rw') !== 'app_rw') {
            throw new RuntimeException('The portal requires app_rw');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Env::get('MYSQL_HOST', 'mysql'), (int) Env::get('MYSQL_PORT', '3306'),
            Env::get('MYSQL_DB', 'ad_autopilot'));
        return new PDO($dsn, 'app_rw', Env::get('MYSQL_RW_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 4,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
    }
}
