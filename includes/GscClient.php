<?php
/**
 * Google Search Console API Client
 * Service Account ile OAuth2 JWT token üretir, GSC verilerini çeker.
 */
class GscClient {

    private string $serviceAccountFile;
    private string $accessToken = '';
    private int    $tokenExpiry  = 0;

    public function __construct(string $serviceAccountFile) {
        $this->serviceAccountFile = $serviceAccountFile;
    }

    // ----------------------------------------------------------------
    // Token üretimi
    // ----------------------------------------------------------------

    private function getAccessToken(): string {
        if ($this->accessToken && time() < $this->tokenExpiry - 60) {
            return $this->accessToken;
        }

        $sa = json_decode(file_get_contents($this->serviceAccountFile), true);

        $now = time();
        $header  = base64url_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = base64url_encode(json_encode([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $sigInput = "$header.$payload";
        openssl_sign($sigInput, $signature, $sa['private_key'], 'SHA256');
        $jwt = "$sigInput." . base64url_encode($signature);

        $response = $this->httpPost('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]);

        if (empty($response['access_token'])) {
            throw new \RuntimeException('GSC token alınamadı: ' . json_encode($response));
        }

        $this->accessToken = $response['access_token'];
        $this->tokenExpiry = $now + ($response['expires_in'] ?? 3600);

        return $this->accessToken;
    }

    // ----------------------------------------------------------------
    // Ana sorgu metodu
    // ----------------------------------------------------------------

    /**
     * GSC Search Analytics API'yi sorgular.
     *
     * @param string $siteUrl    Örn: https://example.com/
     * @param string $startDate  YYYY-MM-DD
     * @param string $endDate    YYYY-MM-DD
     * @param array  $dimensions ['date'], ['page'], ['query'], vb.
     * @param int    $rowLimit   Maks satır (varsayılan 1000)
     */
    public function query(
        string $siteUrl,
        string $startDate,
        string $endDate,
        array  $dimensions = ['date'],
        int    $rowLimit   = 1000
    ): array {
        $token = $this->getAccessToken();
        $url   = 'https://www.googleapis.com/webmasters/v3/sites/'
               . urlencode($siteUrl)
               . '/searchAnalytics/query';

        $body = [
            'startDate'  => $startDate,
            'endDate'    => $endDate,
            'dimensions' => $dimensions,
            'rowLimit'   => $rowLimit,
        ];

        $response = $this->httpPost($url, $body, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ]);

        return $response['rows'] ?? [];
    }

    // ----------------------------------------------------------------
    // Yardımcı metodlar
    // ----------------------------------------------------------------

    private function httpPost(string $url, array $data, array $headers = []): array {
        $isForm = empty($headers); // token isteği form-encoded, diğerleri JSON

        if ($isForm) {
            $headers   = ['Content-Type: application/x-www-form-urlencoded'];
            $postData  = http_build_query($data);
        } else {
            $postData = json_encode($data);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) throw new \RuntimeException('cURL hatası: ' . $err);

        $decoded = json_decode($body, true) ?? [];

        // API hatası varsa fırlat — boş rows yerine hata görelim
        if (isset($decoded['error'])) {
            throw new \RuntimeException('GSC API hatası: ' . json_encode($decoded['error']));
        }

        return $decoded;
    }
}

// JWT base64url encode helper
function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
