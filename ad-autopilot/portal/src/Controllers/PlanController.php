<?php
declare(strict_types=1);

namespace Portal\Controllers;

use DomainException;

final class PlanController extends Controller
{
    public function index(): void
    {
        $this->render('plans', 'Campaign plans', [
            'plans' => $this->plans->plans(), 'decisions' => array_column($this->plans->decisions(), null, 'id'),
        ]);
    }

    public function form(): void
    {
        $id = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
        $plan = array_column($this->plans->plans(), null, 'id')[$id] ?? null;
        if (isset($_GET['id']) && (!$plan || $plan['status'] !== 'draft')) {
            throw new DomainException('Plan unavailable.');
        }
        $this->render('plan', $plan ? 'Edit campaign' : 'New campaign', [
            'plan' => $plan, 'copies' => array_filter($this->drafts->library(),
                static fn($row) => $row['status'] === 'approved' && $row['banned_word_passed']),
        ]);
    }

    private function budget(): string
    {
        $value = $this->input('daily_budget', 15);
        if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value) || !preg_match('/[1-9]/',$value)) {
            throw new DomainException('Enter a positive USD budget with at most two decimal places.');
        }
        return $value;
    }

    public function save(): void
    {
        $start = $this->input('start_date',10);
        $end = empty($_POST['end_date']) ? null : $this->input('end_date',10);
        foreach (array_filter([$start,$end]) as $date) {
            if (!preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D',$date,$parts)
                || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || ($end && $end < $start)) {
                throw new DomainException('Check your start and end dates.');
            }
        }
        $url = $this->input('destination',1000);
        if (!filter_var($url,FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url,PHP_URL_USER) !== null) {
            throw new DomainException('Enter an HTTPS landing page without embedded credentials.');
        }
        $submit = match ($this->input('intent',6)) {
            'submit'=>true, 'save'=>false, default=>throw new DomainException('Choose save or submit.'),
        };
        $objective = $this->input('objective',40);
        $platform = $this->input('platform',32);
        if (!in_array($objective,['Sales','Leads','Traffic','Awareness'],true)
            || !in_array($platform,['Google Ads','Meta','TikTok','LinkedIn'],true)) {
            throw new DomainException('Select a valid platform and objective.');
        }
        $this->plans->save(empty($_POST['id']) ? 0 : $this->positive('id'), $this->positive('revision'), [
            'name'=>$this->input('name',180), 'objective'=>$objective,
            'platform'=>$platform, 'region_code'=>$this->region(),
            'daily_budget'=>$this->budget(), 'start_date'=>$start, 'end_date'=>$end,
            'audience'=>$this->input('audience',255), 'destination'=>$url,
            'copy_id'=>empty($_POST['copy_id']) ? null : $this->positive('copy_id'),
        ], $submit);
        $this->success($submit ? '/decisions' : '/plans', $submit ? 'Plan submitted for review.' : 'Campaign draft saved.');
    }

    public function change(): void
    {
        $rollback = match ($this->input('intent',8)) {
            'rollback'=>true, 'budget'=>false, default=>throw new DomainException('Choose a change to propose.'),
        };
        $this->plans->change($this->positive('id'), $this->positive('revision'),
            $rollback ? null : $this->budget(), $rollback ? 'Reverse the latest approved change.' : $this->input('reason',500));
        $this->success('/decisions','Proposal saved for review. The plan is unchanged.');
    }

    public function decisions(): void
    {
        $this->render('decisions','Decisions',['decisions'=>$this->plans->decisions()]);
    }

    public function review(): void
    {
        $approve = match ($this->input('decision',8)) {
            'approve'=>true, 'reject'=>false, default=>throw new DomainException('Choose approve or reject.'),
        };
        $this->plans->review($this->positive('id'),$approve);
        $this->success('/decisions',$approve ? 'Approved locally. No ads were published.' : 'Proposal rejected.');
    }
}
