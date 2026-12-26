<?php
declare(strict_types=1);

namespace Portal\Services;

use CURLFile;
use DomainException;
use Portal\Config\Env;

final readonly class AiWorkerClient
{
    public function __construct(private int $clientId, private bool $offline = false) {}

    private function post(string $route, array $input, bool $multipart = false): array
    {
        $input['client_id'] = $this->clientId;
        if ($this->offline && in_array($route, ['/ask-analytics','/draft-localized-copy'], true)) {
            $input['offline'] = true;
        }
        $headers = ['Accept: application/json', 'X-Internal-Token: ' . Env::get('INTERNAL_API_TOKEN')];
        if (!$multipart) {
            $headers[] = 'Content-Type: application/json';
        }
        $curl = curl_init(rtrim(Env::get('AI_WORKER_URL', 'http://fastapi-ai:8000'), '/') . $route);
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $multipart ? $input : json_encode($input, JSON_THROW_ON_ERROR),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 95,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOPROXY => '*',
        ]);
        $raw = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $data = is_string($raw) ? json_decode($raw, true, 64, JSON_BIGINT_AS_STRING) : null;
        if ($raw === false) {
            throw new DomainException(curl_errno($curl) === CURLE_OPERATION_TIMEDOUT
                ? 'The AI worker took too long to respond. Please retry.'
                : 'Cannot reach the AI worker. Check that the service is running.');
        }
        if (in_array($status, [502, 504], true) && isset($data['code'])) {
            throw new DomainException(match ($data['code']) {
                'timeout' => 'The AI provider took too long to respond. Please retry.',
                'access' => 'The AI provider denied access. Check the API key and permissions.',
                'quota' => 'The AI provider reached a usage limit. Wait or check your quota.',
                'model' => 'The selected AI model is unavailable. Check the model setting.',
                'busy' => 'The AI provider is temporarily unavailable. Try again in a minute.',
                'request' => 'The provider rejected the request. Check the model settings and brief.',
                'connection' => 'The AI worker could not reach the provider. Check the internet connection.',
                'format' => 'The AI response was incomplete or invalid. Please retry.',
                default => 'The AI provider could not process the request. Check its availability and settings.',
            });
        }
        if ($status === 422) {
            throw new DomainException(($data['banned_word_passed'] ?? null) === false
                ? 'The copy contains banned wording. Revise the brief and try again.'
                : match ($route) {
                    '/index-brand-doc' => 'Upload an unencrypted PDF with selectable text and at most 200 pages.',
                    '/ask-analytics' => 'The query could not be validated. Try a simpler question.',
                    default => 'Check the draft details and try again.',
                });
        }
        if ($status !== 200 || !is_array($data)) {
            throw new DomainException('The AI worker could not complete the request. Try again shortly.');
        }
        return $data;
    }

    public function ask(string $question): array
    {
        $result = $this->post('/ask-analytics', ['question' => $question]);
        if (!is_array($result['rows'] ?? null) || count($result['rows']) > 100) {
            throw new DomainException('Invalid analytics result.');
        }
        foreach ($result['rows'] as $row) {
            if (!is_array($row) || (isset($row['client_id']) && (int) $row['client_id'] !== $this->clientId)) {
                throw new DomainException('Invalid analytics result.');
            }
        }
        return $result;
    }

    public function index(string $region, string $path, string $filename): int
    {
        $data = $this->post('/index-brand-doc', [
            'region_code' => $region, 'file' => new CURLFile($path, 'application/pdf', $filename),
        ], true);
        if (($data['client_id'] ?? null) !== $this->clientId || ($data['region_code'] ?? null) !== $region
            || !is_int($data['chunk_count'] ?? null) || $data['chunk_count'] < 1) {
            throw new DomainException('The document could not be verified.');
        }
        return $data['chunk_count'];
    }

    public function health(): ?string
    {
        $curl = curl_init(rtrim(Env::get('AI_WORKER_URL', 'http://fastapi-ai:8000'), '/') . '/health');
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_NOPROXY => '*']);
        $result = json_decode((string) curl_exec($curl), true);
        return ($result['status'] ?? '') === 'ok' ? ($result['qdrant'] ?? 'unknown') : null;
    }

    public function checkedEdit(string $headline, string $body, array $banned): array
    {
        $copy = ['headline'=>$headline, 'body_text'=>$body];
        $result = $this->post('/check-copy', ['copy_text'=>$copy,'banned_words_json'=>$banned]);
        if (($result['client_id'] ?? null) !== $this->clientId || ($result['banned_word_passed'] ?? null) !== true) {
            throw new DomainException('Word check failed. Review the banned terms and try again.');
        }
        return $copy + $result;
    }

    public function draft(string $campaign, string $region, string $locale, string $brief, array $banned, ?string $focus = null): array
    {
        return $this->post('/draft-localized-copy', [
            'campaign_id' => $campaign, 'region_code' => $region, 'locale' => $locale,
            'brief' => $brief, 'banned_words_json' => $banned, 'focus' => $focus,
        ]);
    }
}
