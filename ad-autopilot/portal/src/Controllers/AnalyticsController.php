<?php
declare(strict_types=1);

namespace Portal\Controllers;

final class AnalyticsController extends Controller
{
    public function show(): void
    {
        $this->render('analytics','Ask AdPilot',['conversation'=>$_SESSION['conversation'] ?? []]);
    }

    public function ask(): void
    {
        if (isset($_POST['clear'])) {
            unset($_SESSION['conversation']);
            header('Location: /ask-analytics',true,303);
            return;
        }
        $question = $this->input('question', 2000);
        $response = ['question'=>$question,'id'=>bin2hex(random_bytes(10))];
        if (preg_match('/\b(audit|attention|anomalies|alerts?)\b/i',$question)) {
            $data = $this->campaigns->dashboard(7);
            $response['audit'] = array_slice($data['alerts'],0,10);
            $response['dates'] = $data['dates'];
        } elseif (preg_match('/\b(propose|raise|lower|adjust|change)\b.*\bbudget\b/i',$question)) {
            $response['action'] = 'budget';
        } elseif (preg_match('/\b(draft|create|plan|build)\b.*\bcampaign\b/i',$question)) {
            $response['action'] = 'plan';
        } elseif (preg_match('/\b(draft|write|generate|create|compose|craft)\b.*?\b(copy|hooks?|variants?|headlines?|ads?|advertisements?|adverts?)\b/is',$question, $match)) {
            $response['action'] = 'copy';
            $response['brief'] = preg_replace('/^.*?\b(copy|hooks?|variants?|headlines?)\s+(?:for|about)\s+/i','',$question);
            $single = preg_match('/^(ad|advertisement|advert)$/i', $match[2])
                && !preg_match('/\b(copy|hooks?|variants?|headlines?)\b/i', $question);
            $response['count'] = preg_match('/\b(5|five)\s+(ads?|advertisements?|adverts?|hooks?|variants?|headlines?)\b/i',$question)
                ? 5 : ($single ? 1 : 2);
            $markets = ['DE'=>'Germany|Deutschland', 'US'=>'USA|United States|(?-i:US)',
                        'UK'=>'UK|United Kingdom|Britain', 'JP'=>'Japan', 'IN'=>'India'];
            $matches = array_filter($markets, static fn($names) => preg_match("/\b($names)\b/i", $question));
            if (count($matches) === 1) {
                $response['market'] = array_key_first($matches);
            }
        } else {
            $response['result'] = $this->worker->ask($question);
        }
        $conversation = $_SESSION['conversation'] ?? [];
        $conversation[] = $response;
        $_SESSION['conversation'] = array_slice($conversation,-6);
        header('Location: /ask-analytics#latest',true,303);
    }
}
