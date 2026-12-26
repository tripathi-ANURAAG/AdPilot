<?php
declare(strict_types=1);

final class DatabaseHealth
{
    public function check(): void
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            getenv('MYSQL_HOST'), (int) getenv('MYSQL_PORT'), getenv('MYSQL_DB')
        );
        $db = new PDO($dsn, getenv('MYSQL_RW_USER'), getenv('MYSQL_RW_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]);
        $db->query('SELECT id FROM clients LIMIT 0');
    }
}

final class JsonView
{
    public function render(int $code, string $status): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['service' => 'php-web', 'status' => $status], JSON_THROW_ON_ERROR);
    }
}

final class HealthController
{
    public function __construct(private DatabaseHealth $database, private JsonView $view) {}

    public function handle(string $path): void
    {
        if (!in_array($path, ['/', '/health'], true)) {
            $this->view->render(404, 'not_found');
            return;
        }

        try {
            $this->database->check();
            $this->view->render(200, 'ok');
        } catch (PDOException) {
            $this->view->render(503, 'database_unavailable');
        }
    }
}

$controller = new HealthController(new DatabaseHealth(), new JsonView());
$controller->handle((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
