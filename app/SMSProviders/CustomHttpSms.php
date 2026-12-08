<?php 

namespace App\SMSProviders;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class CustomHttpSms
{
    public function send($data)
    {
        $details = is_string($data['details'] ?? null)
            ? json_decode($data['details'], true)
            : (array) ($data['details'] ?? []);
        
        $method = strtoupper($details['method'] ?? 'POST');
        $apiUrl = $details['api_url'] ?? '';
        
        $headersStr = $details['headers'] ?? '{}';
        $headers = is_array($headersStr) ? $headersStr : (json_decode($headersStr, true) ?? []);
        
        $bodyTemplateStr = $details['body_template'] ?? '';
        
        $responses = [];
        $numbers = !empty($data['numbers']) ? (array) $data['numbers'] : [$data['recipent'] ?? ''];
        
        foreach ($numbers as $number) {
            $number = trim((string) $number);
            if (empty($number)) {
                continue;
            }
            
            $message = (string) ($data['message'] ?? '');
            $replacedUrl = $this->replacePlaceholders($apiUrl, $number, $message);
            $this->assertPublicHttpsUrl($replacedUrl);
            $replacedBodyStr = $this->replacePlaceholders($bodyTemplateStr, $number, $message);
            
            $replacedHeaders = [];
            foreach ($headers as $key => $val) {
                $replacedHeaders[$key] = $this->replacePlaceholders($val, $number, $message);
            }
            
            $request = Http::withHeaders($replacedHeaders)
                ->withOptions(['allow_redirects' => false])
                ->timeout(15);
            
            if ($method === 'GET') {
                $response = $request->get($replacedUrl);
            } else {
                $bodyData = json_decode($replacedBodyStr, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($bodyData)) {
                    $response = $request->post($replacedUrl, $bodyData);
                } else {
                    $response = $request->withBody($replacedBodyStr, 'text/plain')->post($replacedUrl);
                }
            }
            
            if ($response->redirect()) {
                throw new InvalidArgumentException('SMS endpoint redirects are not allowed.');
            }

            if (!$response->successful()) {
                $responses[] = ['status' => 'error', 'error' => 'SMS gateway returned HTTP '.$response->status()];
                continue;
            }
            $body = $response->json();
            $responses[] = is_array($body) ? [
                'status' => $body['status'] ?? 'success',
                'message_id' => $body['message_id'] ?? $body['id'] ?? data_get($body, 'data.id'),
                'error' => $body['error'] ?? null,
            ] : ['status' => 'success'];
        }
        
        return $responses;
    }
    
    private function replacePlaceholders($string, $phone, $message)
    {
        if (empty($string) || !is_string($string)) {
            return '';
        }
        
        return str_replace(['{phone}', '{message}'], [$phone, $message], $string);
    }

    private function assertPublicHttpsUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new InvalidArgumentException('The custom SMS endpoint must use HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            throw new InvalidArgumentException('The custom SMS endpoint contains unsupported URL components.');
        }

        $host = trim((string) $parts['host'], '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_values(array_unique(array_merge(
            gethostbynamel($host) ?: [],
            array_map(static fn ($record) => $record['ipv6'] ?? '', dns_get_record($host, DNS_AAAA) ?: [])
        )));

        if ($addresses === []) {
            throw new InvalidArgumentException('The custom SMS endpoint could not be resolved.');
        }

        foreach (array_filter($addresses) as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InvalidArgumentException('Private or reserved SMS endpoints are not allowed.');
            }
        }
    }
}
