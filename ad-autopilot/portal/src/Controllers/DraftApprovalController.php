<?php
declare(strict_types=1);

namespace Portal\Controllers;

use DomainException;

final class DraftApprovalController extends Controller
{
    public function queue(): void
    {
        $this->render('drafts', 'Review queue', ['queue' => $this->drafts->queue()]);
    }

    public function form(): void
    {
        $retry = $_SESSION['copy_retry'] ?? [];
        unset($_SESSION['copy_retry']);
        $this->render('generate', 'Copy studio', ['campaigns' => $this->campaigns->campaigns(),
            'library' => $this->drafts->library(), 'retry' => $retry]);
    }

    public function generate(): void
    {
        $campaign = $this->input('campaign_id', 128);
        $region = $this->region();
        $locale = $this->input('locale', 35);
        $brief = $this->input('brief', 3000);
        if (!$this->campaigns->owns($campaign, $region)) {
            throw new DomainException('Choose a campaign and region in this workspace.');
        }
        if (!preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/D', $locale)) {
            throw new DomainException('Choose a locale such as en-US or de-DE.');
        }
        $banned = json_decode($this->client['banned_words_json'], true, 32, JSON_THROW_ON_ERROR);
        $choice = $_POST['angle'] ?? '';
        $angles = match ($choice) {
            'five' => ['action','value','question','discovery','invitation'],
            'both' => ['action','value'],
            'value','question','discovery','invitation' => [$choice],
            default => ['action'],
        };
        $variants = [];
        try {
            foreach ($angles as $angle) {
                $variants[] = $this->worker->draft($campaign, $region, $locale, $brief, $banned, $angle);
            }
        } catch (DomainException $error) {
            $_SESSION['copy_retry'] = compact('campaign','region','locale','brief')
                + ['angle' => count($angles) === 1 ? $angles[0] : $choice];
            throw $error;
        }
        $this->db->beginTransaction();
        try {
            foreach ($variants as $copy) {
                $this->drafts->save($campaign, $region, $locale, $copy);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        $chunks = (int)($variants[0]['chunks_used'] ?? 0);
        $message = match (count($angles)) {
            5=>'Five variants saved for review.', 2=>'Both variants saved for review.', default=>'Draft saved for review.',
        };
        $this->success('/drafts', $message . ($chunks
            ? " Retrieved $chunks brand " . ($chunks === 1 ? 'passage' : 'passages') . " for $region."
            : " No brand passages found for $region."));
    }

    public function revise(): void
    {
        $source = array_column($this->drafts->library(),null,'id')[$this->positive('draft_id')] ?? null;
        if (!$source) {
            throw new DomainException('Variant unavailable.');
        }
        $banned = json_decode($this->client['banned_words_json'],true,32,JSON_THROW_ON_ERROR);
        $copy = $this->worker->checkedEdit($this->input('headline',255),$this->input('body_text',4000),$banned);
        $this->drafts->save($source['campaign_id'],$source['region_code'],$source['locale'],$copy + $source);
        $this->success('/drafts','Revision saved for review. The original variant is unchanged.');
    }

    public function approve(): void
    {
        $this->review(true);
    }

    public function reject(): void
    {
        $this->review(false);
    }

    private function review(bool $approve): void
    {
        $id = filter_var($this->input('draft_id', 19), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            throw new DomainException('Invalid draft.');
        }
        $this->drafts->review($id, $approve);
        $this->success('/drafts', $approve ? 'Draft approved. Nothing was published.' : 'Draft rejected.');
    }
}
