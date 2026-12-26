<?php
declare(strict_types=1);

namespace Portal\Models;

use DomainException;
use PDO;
use Throwable;

final readonly class PlanModel
{
    public function __construct(private PDO $db, private int $clientId) {}

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function plans(): array
    {
        return $this->query("SELECT p.*, c.headline, c.body_text,
            (SELECT MAX(id) FROM plan_decisions WHERE client_id=p.client_id AND plan_id=p.id
                AND status='pending_review') AS waiting,
            (SELECT MAX(id) FROM plan_decisions WHERE client_id=p.client_id AND plan_id=p.id
                AND status='approved') AS latest
            FROM campaign_plans p LEFT JOIN copy_drafts c ON c.id=p.copy_id AND c.client_id=p.client_id
            WHERE p.client_id=? ORDER BY p.updated_at DESC,p.id DESC", [$this->clientId])->fetchAll();
    }

    public function decisions(): array
    {
        return $this->query("SELECT d.*, p.name, p.audience, p.region_code, p.platform, p.destination,
            p.start_date, p.end_date, p.objective, c.headline, c.body_text,
            100.00 * (d.proposed_budget-d.previous_budget)/NULLIF(d.previous_budget,0) AS delta
            FROM plan_decisions d JOIN campaign_plans p ON p.id=d.plan_id AND p.client_id=d.client_id
            LEFT JOIN copy_drafts c ON c.id=p.copy_id AND c.client_id=p.client_id
            WHERE d.client_id=? ORDER BY d.status='pending_review' DESC,d.id DESC", [$this->clientId])->fetchAll();
    }

    public function pendingCount(): int
    {
        return (int) $this->query("SELECT COUNT(*) FROM plan_decisions WHERE client_id=?
            AND status='pending_review'", [$this->clientId])->fetchColumn();
    }

    private function transaction(callable $action): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $action();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function lock(int $id, int $revision): array
    {
        $row = $this->query("SELECT * FROM campaign_plans WHERE client_id=? AND id=? FOR UPDATE",
            [$this->clientId, $id])->fetch();
        if (!$row || (int) $row['revision'] !== $revision) {
            throw new DomainException('Plan unavailable or changed. Reload the latest version.');
        }
        return $row;
    }

    private function propose(int $id, string $kind, ?string $before, ?string $after, string $reason): void
    {
        $this->query('INSERT INTO plan_decisions
            (client_id,plan_id,kind,previous_budget,proposed_budget,reason) VALUES (?,?,?,?,?,?)',
            [$this->clientId,$id,$kind,$before,$after,$reason]);
    }

    public function save(int $id, int $revision, array $fields, bool $submit): int
    {
        return $this->transaction(function () use ($id,$revision,$fields,$submit) {
            if ($id && $this->lock($id, $revision)['status'] !== 'draft') {
                throw new DomainException('Only draft plans can be edited.');
            }
            if ($fields['copy_id'] && !$this->query("SELECT 1 FROM copy_drafts
                WHERE id=? AND client_id=? AND region_code=? AND status='approved' AND banned_word_passed=1",
                [$fields['copy_id'],$this->clientId,$fields['region_code']])->fetchColumn()) {
                throw new DomainException('Choose approved copy from the same market.');
            }
            if ($submit && !$fields['copy_id']) {
                throw new DomainException('Attach approved copy before submitting a plan.');
            }
            $values = [$fields['name'], $fields['objective'], $fields['platform'], $fields['region_code'],
                $fields['daily_budget'], $fields['start_date'], $fields['end_date'], $fields['audience'],
                $fields['destination'], $fields['copy_id'], $submit ? 'pending_review' : 'draft', $this->clientId];
            $set = 'name=?,objective=?,platform=?,region_code=?,daily_budget=?,start_date=?,end_date=?,
                audience=?,destination=?,copy_id=?,status=?';
            if ($id) {
                $this->query("UPDATE campaign_plans SET $set, revision=revision+1 WHERE client_id=? AND id=?",
                    [...$values,$id]);
            } else {
                $this->query("INSERT INTO campaign_plans SET $set,client_id=?", $values);
                $id = (int) $this->db->lastInsertId();
            }
            if ($submit) {
                $this->propose($id,'create',null,$fields['daily_budget'],'Create a paused local plan with approved copy.');
            }
            return $id;
        });
    }

    public function change(int $id, int $revision, ?string $budget, string $reason): void
    {
        $this->transaction(function () use ($id,$revision,$budget,$reason) {
            $plan = $this->lock($id, $revision);
            $last = $this->query("SELECT * FROM plan_decisions WHERE client_id=? AND plan_id=?
                AND status!='rejected' ORDER BY id DESC LIMIT 1", [$this->clientId,$id])->fetch();
            if ($plan['status'] !== 'paused' || !$last || $last['status'] !== 'approved') {
                throw new DomainException('This plan is unavailable or has a pending decision.');
            }
            if ($budget === null) {
                if ($last['kind'] === 'rollback') {
                    throw new DomainException('This change has already been reversed.');
                }
                $this->propose($id,'rollback',$plan['daily_budget'],$last['previous_budget'],$reason);
            } else {
                if ($plan['daily_budget'] == $budget) {
                    throw new DomainException('Enter a different daily budget.');
                }
                $this->propose($id,'budget',$plan['daily_budget'],$budget,$reason);
            }
            $this->query('UPDATE campaign_plans SET revision=revision+1 WHERE id=? AND client_id=?', [$id,$this->clientId]);
        });
    }

    public function review(int $id, bool $approve): void
    {
        $this->transaction(function () use ($id,$approve) {
            $row = $this->query("SELECT * FROM plan_decisions WHERE client_id=? AND id=?
                AND status='pending_review' FOR UPDATE", [$this->clientId,$id])->fetch();
            if (!$row) {
                throw new DomainException('Decision unavailable or already reviewed.');
            }
            if ($approve || $row['kind'] === 'create') {
                $status = !$approve ? 'rejected' : ($row['proposed_budget'] === null ? 'archived' : 'paused');
                $this->query('UPDATE campaign_plans SET status=?, daily_budget=COALESCE(?,daily_budget),
                    revision=revision+1 WHERE client_id=? AND id=?',
                    [$status,$row['proposed_budget'],$this->clientId,$row['plan_id']]);
            }
            $this->query("UPDATE plan_decisions SET status=?, reviewed_at=CURRENT_TIMESTAMP WHERE id=? AND client_id=?",
                [$approve ? 'approved' : 'rejected',$id,$this->clientId]);
        });
    }
}
