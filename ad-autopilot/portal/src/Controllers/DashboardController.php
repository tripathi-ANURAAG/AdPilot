<?php
declare(strict_types=1);

namespace Portal\Controllers;

use DateTimeImmutable;
use DomainException;
use Portal\Config\Env;
use Portal\Config\Workspace;
use Portal\Models\ReportModel;

final class DashboardController extends Controller
{
    public function switchWorkspace(): void
    {
        $key = $_POST['workspace'] ?? null;
        if (!is_string($key) || !isset($this->workspaces[$key])) {
            http_response_code(403);
            exit('Workspace unavailable.');
        }
        Workspace::enter((int)$key, ($_POST['offline'] ?? '') === '1');
        header('Location: /', true, 303);
    }

    private function data(array $request): array
    {
        $days = match ($request['days'] ?? '') {
            '1'=>1, '7'=>7, '90'=>90, default=>30,
        };
        if (isset($request['from'], $request['to'])) {
            $start = $request['from'];
            $end = $request['to'];
            foreach ([$start,$end] as $date) {
                if (!is_string($date) || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D',$date,$parts)
                    || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) {
                    throw new DomainException('Choose valid report dates.');
                }
            }
            if ($end < $start || (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > 365) {
                throw new DomainException('Select up to 366 consecutive days.');
            }
            return $this->campaigns->dashboard($days,$start,$end);
        }
        return $this->campaigns->dashboard($days);
    }

    public function show(): void
    {
        $this->render('dashboard','Overview',$this->data($_GET) + ['sample'=>is_readable(Env::sample())]);
    }

    public function ads(): void
    {
        $this->render('ads','Ads',$this->data($_GET));
    }

    public function experiments(): void
    {
        $this->render('experiments','Experiments',$this->data($_GET));
    }

    public function measurement(): void
    {
        $this->render('measurement','Measurement',$this->data($_GET));
    }

    public function launch(): void
    {
        $this->render('launch','Launch setup', ['readiness'=>$this->campaigns->readiness(),
            'store'=>$this->worker->health()]);
    }

    public function creative(): void
    {
        $this->render('creative','Creative',$this->data($_GET) + ['library'=>$this->drafts->library()]);
    }

    public function reports(): void
    {
        $model = new ReportModel($this->db,$this->clientId);
        $data = isset($_GET['id']) ? $model->fetch((int)filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT))
            : $this->data($_GET);
        $this->render('reports','Reports',$data + ['saved'=>$model->list()]);
    }

    public function saveReport(): void
    {
        $id = (new ReportModel($this->db,$this->clientId))->save($this->input('name',120),$this->data($_POST));
        $this->success('/reports?id='.$id, 'Report snapshot saved.');
    }

    public function alerts(): void
    {
        $this->render('alerts','Alerts',$this->data($_GET));
    }

    public function activity(): void
    {
        $this->render('activity','Activity',['events'=>$this->campaigns->activity()]);
    }

    public function diagnostics(): void
    {
        $this->render('diagnostics','Diagnostics & trust',$this->data($_GET) + ['store'=>$this->worker->health()]);
    }

    public function settings(): void
    {
        $this->render('settings','Settings');
    }
}
