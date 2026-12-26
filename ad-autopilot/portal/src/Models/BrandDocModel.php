<?php
declare(strict_types=1);

namespace Portal\Models;

use PDO;

final readonly class BrandDocModel
{
    public function __construct(private PDO $db, private int $clientId) {}

    public function save(string $region, string $name, string $path, int $chunks): void
    {
        $query = $this->db->prepare('INSERT INTO brand_documents
            (client_id, region_code, filename, storage_path, chunk_count) VALUES (?,?,?,?,?)');
        $query->execute([$this->clientId, $region, $name, $path, $chunks]);
    }

    public function recent(): array
    {
        $query = $this->db->prepare('SELECT region_code, filename, chunk_count, uploaded_at
            FROM brand_documents WHERE client_id=? ORDER BY uploaded_at DESC, id DESC LIMIT 50');
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }
}
