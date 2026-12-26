<?php
declare(strict_types=1);

namespace Portal\Controllers;

use DomainException;
use PDO;
use Portal\Models\{CampaignModel, DraftModel, PlanModel};
use Portal\Services\AiWorkerClient;

abstract class Controller
{
    protected readonly CampaignModel $campaigns;
    protected readonly DraftModel $drafts;
    protected readonly PlanModel $plans;
    protected readonly AiWorkerClient $worker;
    protected readonly array $client;

    public function __construct(protected readonly PDO $db, protected readonly int $clientId,
                                protected readonly array $workspaces = [])
    {
        $this->campaigns = new CampaignModel($db, $clientId);
        $this->client = $this->campaigns->client();
        $this->drafts = new DraftModel($db, $clientId);
        $this->plans = new PlanModel($db, $clientId);
        $this->worker = new AiWorkerClient($clientId, !empty($_SESSION['offline']));
    }

    protected function render(string $page, string $title, array $data = []): void
    {
        $request = filter_input(INPUT_GET,'request');
        $intent = array_column($_SESSION['conversation'] ?? [],null,'id')[$request] ?? [];
        $client = $this->client;
        $workspaces = $this->workspaces;
        $pending = $this->drafts->pendingCount();
        $waiting = $this->plans->pendingCount();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $csrf = '<input type="hidden" name="csrf_token" value="' . $_SESSION['csrf_token'] . '">';
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../Views/layout.php';
    }

    protected function success(string $path, string $message): never
    {
        $_SESSION['flash'] = ['success', $message];
        header("Location: $path", true, 303);
        exit;
    }

    protected function input(string $key, int $limit): string
    {
        $input = $_POST[$key] ?? null;
        if (!is_string($input) || trim($input) === '' || !mb_check_encoding($input, 'UTF-8')
            || mb_strlen($input) > $limit) {
            throw new DomainException('Check the required fields and try again.');
        }
        return trim($input);
    }

    protected function positive(string $key): int
    {
        return filter_var($this->input($key,19),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])
            ?: throw new DomainException('Invalid selection.');
    }

    protected function region(): string
    {
        $region = $this->input('region_code', 2);
        if (!preg_match('/^[A-Z]{2}$/D', $region)) {
            throw new DomainException('Use a two-letter uppercase region code.');
        }
        return $region;
    }

    protected function uploadFile(string $extension): array
    {
        $file = $_FILES['file'] ?? [];
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size'] < 1 || $file['size'] > 10485760) {
            throw new DomainException('Choose a nonempty file up to 10 MiB.');
        }
        $name = basename(str_replace('\\', '/', $file['name']));
        if (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 255 || preg_match('/[[:cntrl:]]/', $name)
            || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $extension) {
            throw new DomainException("Use a valid .$extension filename.");
        }
        return [$file['tmp_name'], $name];
    }
}
