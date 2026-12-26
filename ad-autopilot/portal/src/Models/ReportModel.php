<?php
declare(strict_types=1);

namespace Portal\Models;

use DomainException;
use PDO;

final readonly class ReportModel
{
    public function __construct(private PDO $db, private int $clientId) {}

    public function list(): array
    {
        $query = $this->db->prepare('SELECT id,name,created_at FROM saved_reports WHERE client_id=? ORDER BY id DESC');
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }

    public function fetch(int $id): array
    {
        $query = $this->db->prepare('SELECT name,snapshot,created_at FROM saved_reports WHERE id=? AND client_id=?');
        $query->execute([$id,$this->clientId]);
        $row = $query->fetch() ?: throw new DomainException('Report unavailable.');
        return ['reportName'=>$row['name'],'savedAt'=>$row['created_at']]
            + json_decode($row['snapshot'], true, 64, JSON_THROW_ON_ERROR);
    }

    public function save(string $name, array $data): int
    {
        if (!$data['trend']) {
            throw new DomainException('Choose a period with imported data.');
        }
        $query = $this->db->prepare('INSERT INTO saved_reports (client_id,name,snapshot) VALUES (?,?,?)');
        $query->execute([$this->clientId,$name,json_encode($data,JSON_THROW_ON_ERROR)]);
        return (int) $this->db->lastInsertId();
    }
}
