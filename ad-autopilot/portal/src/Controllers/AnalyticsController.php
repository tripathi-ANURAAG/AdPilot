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
        } elseif (preg_match('/\b(draft|write|generate)\b.*\b(copy|hooks?|variants?|headlines?)\b/i',$question)) {
            $response['action'] = 'copy';
            $response['brief'] = preg_replace('/^.*?\b(copy|hooks?|variants?|headlines?)\s+(?:for|about)\s+/i','',$question);
            $response['count'] = preg_match('/\b(5|five)\b/i',$question) ? 5 : 2;
        } else {
            $response['result'] = $this->worker->ask($question);
        }
        $conversation = $_SESSION['conversation'] ?? [];
        $conversation[] = $response;
        $_SESSION['conversation'] = array_slice($conversation,-6);
        header('Location: /ask-analytics#latest',true,303);
    }
}
