<?php
declare(strict_types=1);

namespace Portal\Config;

use PDO;
use RuntimeException;

final class Workspace
{
    private const SAMPLES = [1 => 'Trailmark Outdoors', 2 => 'Kanso Home'];

    public static function choices(PDO $db): array
    {
        if (Env::get('PORTAL_DEMO_WORKSPACES', '0') !== '1'
            || !isset(self::SAMPLES[Env::clientId()])
            || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
            return [];
        }
        $rows = $db->query('SELECT id, name FROM clients WHERE id IN (1,2) ORDER BY id')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        return $rows === self::SAMPLES ? $rows : [];
    }

    public static function enter(int $id, bool $offline = false): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Session rotation failed.');
        }
        $_SESSION = ['client_id' => $id, 'csrf_token' => bin2hex(random_bytes(32)), 'offline' => $offline];
    }
}
