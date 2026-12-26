<?php
declare(strict_types=1);

namespace Portal\Services;

use PDO;
use Throwable;
use DomainException;

final readonly class CsvIngestor
{
    private const UPSERT = 'INSERT INTO daily_campaign_facts
        (client_id, platform, campaign_id, campaign_name, region_code, currency_code, report_date,
         impressions, clicks, conversions, cost_micros_local, cost_micros_usd, revenue_micros_local, revenue_micros_usd)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS incoming
        ON DUPLICATE KEY UPDATE campaign_name=incoming.campaign_name, currency_code=incoming.currency_code,
         impressions=incoming.impressions, clicks=incoming.clicks, conversions=incoming.conversions,
         cost_micros_local=incoming.cost_micros_local, cost_micros_usd=incoming.cost_micros_usd,
         revenue_micros_local=incoming.revenue_micros_local, revenue_micros_usd=incoming.revenue_micros_usd';

    public function __construct(private PDO $db, private int $clientId) {}

    private static function integer(string $digits): int
    {
        $value = ltrim($digits, '0') ?: '0';
        if (!ctype_digit($digits) || strlen($value) > 19 || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) {
            throw new DomainException('Expected a nonnegative integer within BIGINT range.');
        }
        return (int) $value;
    }

    public static function micros(string $decimal): int
    {
        if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,6}))?$/D', $decimal, $matches)) {
            throw new DomainException('Use nonnegative amounts with up to six decimal places.');
        }
        return self::integer($matches[1] . str_pad($matches[2] ?? '', 6, '0'));
    }

    private static function amount(array $row, string $kind, string $currency): int
    {
        $micros = $kind . '_micros_' . $currency;
        $units = $kind . '_' . $currency;
        if (isset($row[$micros], $row[$units])) {
            throw new DomainException("Use only one of $micros or $units.");
        }
        if (isset($row[$micros])) {
            return self::integer($row[$micros]);
        }
        if (isset($row[$units])) {
            return self::micros($row[$units]);
        }
        if ($currency === 'usd' && $row['currency_code'] === 'USD') {
            return self::amount($row, $kind, 'local');
        }
        throw new DomainException("Missing $micros or $units.");
    }

    private function values(array $row): array
    {
        foreach (['platform' => 32, 'campaign_id' => 128, 'campaign_name' => 255] as $name => $length) {
            if ($row[$name] === '' || mb_strlen($row[$name]) > $length || !mb_check_encoding($row[$name], 'UTF-8')) {
                throw new DomainException("Invalid $name.");
            }
        }
        $date = $row['report_date'];
        if (!preg_match('/^([1-9]\d{3})-(\d\d)-(\d\d)$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || !preg_match('/^[A-Z]{2}$/D', $row['region_code'])
            || !preg_match('/^[A-Z]{3}$/D', $row['currency_code'])) {
            throw new DomainException('Use YYYY-MM-DD and uppercase region and currency codes.');
        }
        return [$this->clientId, $row['platform'], $row['campaign_id'], $row['campaign_name'],
            $row['region_code'], $row['currency_code'], $date, self::integer($row['impressions']),
            self::integer($row['clicks']), self::integer($row['conversions']),
            self::amount($row, 'cost', 'local'), self::amount($row, 'cost', 'usd'),
            self::amount($row, 'revenue', 'local'), self::amount($row, 'revenue', 'usd')];
    }

    public function ingest(string $path, string $filename): array
    {
        // ingestion_runs has no client_id column. Keep its source namespace tenant-specific.
        $start = $this->db->prepare('INSERT INTO ingestion_runs (source_name) VALUES (?)');
        $start->execute([mb_substr("client-{$this->clientId}:$filename", 0, 255)]);
        $id = $this->db->lastInsertId();
        $finish = $this->db->prepare('UPDATE ingestion_runs SET rows_processed=?, rows_upserted=?, status=?,
            error_message=?, finished_at=CURRENT_TIMESTAMP WHERE id=?');
        $processed = $changed = $skipped = 0;
        $file = null;
        try {
            $file = fopen($path, 'rb');
            if (!$file || !($header = fgetcsv($file, 0, ',', '"', ''))) {
                throw new DomainException('The CSV is empty.');
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map('trim', $header);
            $required = ['platform','campaign_id','campaign_name','region_code','currency_code',
                'report_date','impressions','clicks','conversions'];
            if (array_diff($required, $header) || count(array_unique($header)) !== count($header)) {
                throw new DomainException('Check for missing or duplicate CSV headers.');
            }
            $this->db->beginTransaction();
            $write = $this->db->prepare(self::UPSERT);
            while (($fields = fgetcsv($file, 0, ',', '"', '')) !== false) {
                if ($fields === [null]) {
                    continue;
                }
                ++$processed;
                if (count($fields) !== count($header)) {
                    throw new DomainException('Column count does not match the header.');
                }
                $row = array_combine($header, array_map('trim', $fields));
                if (isset($row['client_id']) && self::integer($row['client_id']) !== $this->clientId) {
                    ++$skipped;
                    continue;
                }
                $write->execute($this->values($row));
                if ($write->rowCount() > 0) {
                    ++$changed;
                }
            }
            if (!feof($file) || $processed === $skipped) {
                throw new DomainException('No readable records for this workspace.');
            }
            $finish->execute([$processed, $changed, 'success', null, $id]);
            $this->db->commit();
            return compact('processed', 'changed', 'skipped');
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $reason = $error instanceof DomainException ? $error->getMessage() : 'Unable to store CSV records.';
            $message = ($processed ? "Record $processed. " : '') . $reason;
            $finish->execute([$processed, 0, 'failed', $message, $id]);
            throw new DomainException($message, 0, $error);
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }

    public function recent(): array
    {
        $query = $this->db->prepare("SELECT SUBSTRING_INDEX(source_name, ':', -1) AS filename,
            rows_processed, rows_upserted, status, error_message, started_at FROM ingestion_runs
            WHERE source_name LIKE ? ORDER BY id DESC LIMIT 25");
        $query->execute(["client-{$this->clientId}:%"]);
        return $query->fetchAll();
    }
}
