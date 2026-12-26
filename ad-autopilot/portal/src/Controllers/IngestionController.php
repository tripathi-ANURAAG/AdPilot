<?php
declare(strict_types=1);

namespace Portal\Controllers;

use Portal\Config\Env;
use Portal\Services\CsvIngestor;

final class IngestionController extends Controller
{
    public function show(): void
    {
        $this->render('imports', 'Data imports', [
            'runs' => (new CsvIngestor($this->db, $this->clientId))->recent(),
            'sample' => is_readable(Env::sample()),
        ]);
    }

    public function ingest(): void
    {
        [$path, $filename] = ($_POST['sample'] ?? '') === '1' && is_readable(Env::sample())
            ? [Env::sample(), 'sample_ads.csv'] : $this->uploadFile('csv');
        $stats = (new CsvIngestor($this->db, $this->clientId))->ingest($path, $filename);
        $message = sprintf('Read %d %s and added or updated %d.',
            $stats['processed'], $stats['processed'] === 1 ? 'record' : 'records', $stats['changed']);
        if ($stats['skipped']) {
            $message .= sprintf(' Skipped %d outside this workspace.', $stats['skipped']);
        }
        $this->success('/', $message);
    }
}
