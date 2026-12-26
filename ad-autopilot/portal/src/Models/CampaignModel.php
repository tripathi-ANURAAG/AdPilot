<?php
declare(strict_types=1);

namespace Portal\Models;

use PDO;
use DomainException;

final readonly class CampaignModel
{
    // Ratios of totals preserve weighting across campaigns, dates and markets.
    private const METRICS = '
        SUM(impressions) AS impressions, SUM(clicks) AS clicks, SUM(conversions) AS conversions,
        SUM(cost_micros_usd) / 1000000.00 AS spend,
        SUM(revenue_micros_usd) / 1000000.00 AS revenue,
        100.0000 * SUM(clicks) / NULLIF(SUM(impressions), 0) AS ctr,
        SUM(cost_micros_usd) / 1000000.00 / NULLIF(SUM(clicks), 0) AS cpc_usd,
        SUM(cost_micros_usd) / 1000000.00 / NULLIF(SUM(conversions), 0) AS cpa_usd,
        1.0000 * SUM(revenue_micros_usd) / NULLIF(SUM(cost_micros_usd), 0) AS roas';

    public function __construct(private PDO $db, private int $clientId) {}

    public function client(): array
    {
        $query = $this->db->prepare('SELECT id, name, default_locale, banned_words_json FROM clients WHERE id = ?');
        $query->execute([$this->clientId]);
        return $query->fetch() ?: throw new DomainException('This workspace is unavailable.');
    }

    public function dashboard(int $days, ?string $start = null, ?string $end = null): array
    {
        $bounds = $this->db->prepare('SELECT COALESCE(?,MAX(report_date)) AS last_day,
            COALESCE(?,GREATEST(MIN(report_date), DATE_SUB(MAX(report_date), INTERVAL ? DAY))) AS first_day
            FROM vw_daily_campaign_fx WHERE client_id = ?');
        $bounds->execute([$end, $start, $days - 1, $this->clientId]);
        $dates = $bounds->fetch();
        $data = ['dates' => $dates, 'days' => $start ? 0 : $days];
        $from = ' FROM vw_daily_campaign_fx WHERE client_id = ? AND report_date BETWEEN ? AND ? ';
        $groups = ['totals' => '', 'markets' => 'region_code', 'trend' => 'report_date',
            'platforms' => 'platform', 'campaigns' => 'campaign_id, platform, region_code', 'currencies' => 'currency_code'];
        foreach ($groups as $key => $dimension) {
            $select = $dimension ? "$dimension, 100.00 * SUM(cost_micros_usd) /
                NULLIF(SUM(SUM(cost_micros_usd)) OVER (), 0) AS share, " : '';
            if ($key === 'campaigns') {
                $select .= 'MAX(campaign_name) AS campaign_name, ';
            }
            $group = $dimension ? "GROUP BY $dimension ORDER BY $dimension" : '';
            $query = $this->db->prepare('SELECT ' . $select . self::METRICS . $from . $group);
            $query->execute([$this->clientId, $dates['first_day'], $dates['last_day']]);
            $data[$key] = $dimension ? $query->fetchAll() : $query->fetch();
        }
        $query = $this->db->prepare('SELECT COUNT(DISTINCT report_date) AS coverage, ' . self::METRICS . '
            FROM vw_daily_campaign_fx WHERE client_id=? AND
            report_date BETWEEN DATE_SUB(?, INTERVAL (DATEDIFF(?,?) + 1) DAY) AND DATE_SUB(?, INTERVAL 1 DAY)');
        $query->execute([$this->clientId, $dates['first_day'], $dates['last_day'], $dates['first_day'], $dates['first_day']]);
        $data['prior'] = $query->fetch();
        $query = $this->db->prepare('SELECT campaign_id, region_code, report_date, metric_name, baseline_value,
            current_value, delta_pct FROM anomaly_alerts WHERE client_id=? AND report_date BETWEEN ? AND ?
            ORDER BY report_date DESC, ABS(delta_pct) DESC');
        $query->execute([$this->clientId, $dates['first_day'], $dates['last_day']]);
        $data['alerts'] = $query->fetchAll();
        return $data;
    }

    public function activity(): array
    {
        $query = $this->db->prepare("SELECT created_at AS event_time, 'Copy drafted' AS event_type,
                headline AS detail, 'drafts' AS section FROM copy_drafts WHERE client_id=?
            UNION ALL SELECT reviewed_at, CONCAT('Copy ',status), headline, 'creative' FROM copy_drafts
                WHERE client_id=? AND reviewed_at IS NOT NULL
            UNION ALL SELECT uploaded_at, 'PDF indexed', filename, 'upload-brand-doc'
                FROM brand_documents WHERE client_id=?
            UNION ALL SELECT created_at, 'Alert', CONCAT(campaign_id,' · ',region_code,' · ',metric_name), 'alerts'
                FROM anomaly_alerts WHERE client_id=?
            UNION ALL SELECT created_at, 'Report saved', name, 'reports' FROM saved_reports WHERE client_id=?
            UNION ALL SELECT created_at, CONCAT('Proposed ',kind), reason, 'decisions' FROM plan_decisions WHERE client_id=?
            UNION ALL SELECT reviewed_at, CONCAT('Decision ',status), reason, 'decisions'
                FROM plan_decisions WHERE client_id=? AND reviewed_at IS NOT NULL
            UNION ALL SELECT started_at, CONCAT('Import · ',status), SUBSTRING_INDEX(source_name, ':', -1), 'ingest'
                FROM ingestion_runs WHERE source_name LIKE ?
            ORDER BY event_time DESC LIMIT 100");
        $query->execute([...array_fill(0, 7, $this->clientId), "client-{$this->clientId}:%"]);
        return $query->fetchAll();
    }

    public function readiness(): array
    {
        $query = $this->db->prepare("SELECT f.region_code, MAX(f.report_date) AS latest,
            COUNT(DISTINCT f.campaign_id) AS campaign_count,
            (SELECT COUNT(*) FROM brand_documents b WHERE b.client_id=f.client_id AND b.region_code=f.region_code
                AND b.chunk_count>0) AS documents,
            (SELECT COUNT(*) FROM copy_drafts c WHERE c.client_id=f.client_id AND c.region_code=f.region_code
                AND c.banned_word_passed=1 AND c.status='approved') AS approved
            FROM vw_daily_campaign_fx f WHERE f.client_id=? GROUP BY f.client_id, f.region_code ORDER BY f.region_code");
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }

    public function campaigns(): array
    {
        $query = $this->db->prepare('SELECT campaign_id, region_code, MAX(campaign_name) AS campaign_name
            FROM vw_daily_campaign_fx WHERE client_id = ?
            GROUP BY campaign_id, region_code ORDER BY campaign_name, region_code');
        $query->execute([$this->clientId]);
        return $query->fetchAll();
    }

    public function owns(string $campaign, string $region): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM vw_daily_campaign_fx
            WHERE client_id = ? AND campaign_id = ? AND region_code = ? LIMIT 1');
        $query->execute([$this->clientId, $campaign, $region]);
        return (bool) $query->fetchColumn();
    }
}
