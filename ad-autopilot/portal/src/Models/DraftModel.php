<?php
declare(strict_types=1);

namespace Portal\Models;

use PDO;
use DomainException;

final readonly class DraftModel
{
    public function __construct(private PDO $db, private int $clientId) {}

    public function save(string $campaign, string $region, string $locale, array $copy): void
    {
        if (($copy['client_id'] ?? null) !== $this->clientId || ($copy['campaign_id'] ?? null) !== $campaign
            || ($copy['region_code'] ?? null) !== $region || ($copy['locale'] ?? null) !== $locale
            || ($copy['banned_word_passed'] ?? null) !== true
            || !is_string($copy['headline'] ?? null) || !is_string($copy['body_text'] ?? null)
            || trim($copy['headline']) === '' || trim($copy['body_text']) === ''
            || mb_strlen($copy['headline']) > 255 || mb_strlen($copy['body_text']) > 4000) {
            throw new DomainException('The worker returned an invalid draft. Nothing was saved.');
        }
        $query = $this->db->prepare("INSERT INTO copy_drafts
            (client_id, campaign_id, region_code, locale, headline, body_text, banned_word_passed, status)
            VALUES (?, ?, ?, ?, ?, ?, 1, 'pending_review')");
        $query->execute([$this->clientId, $campaign, $region, $locale, $copy['headline'], $copy['body_text']]);
    }

    public function pendingCount(): int
    {
        $query = $this->db->prepare("SELECT COUNT(*) FROM copy_drafts WHERE client_id=? AND status='pending_review'");
        $query->execute([$this->clientId]);
        return (int) $query->fetchColumn();
    }

    public function queue(): array
    {
        $query = $this->db->prepare("SELECT id, campaign_id, region_code, locale, headline, body_text,
            banned_word_passed, created_at FROM copy_drafts WHERE client_id=? AND status='pending_review'
            ORDER BY created_at, id");
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }

    public function library(): array
    {
        $query = $this->db->prepare("SELECT id, campaign_id, region_code, locale, headline, body_text,
            status, banned_word_passed, created_at, reviewed_at FROM copy_drafts
            WHERE client_id=? ORDER BY id DESC");
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }

    public function review(int $draftId, bool $approve): void
    {
        $query = $this->db->prepare("UPDATE copy_drafts SET status=?, reviewed_at=CURRENT_TIMESTAMP
            WHERE id=? AND client_id=? AND status='pending_review' AND (?=0 OR banned_word_passed=1)");
        $query->execute([$approve ? 'approved' : 'rejected', $draftId, $this->clientId, (int) $approve]);
        if ($query->rowCount() !== 1) {
            throw new DomainException('This draft is unavailable or has already been reviewed.');
        }
    }
}
