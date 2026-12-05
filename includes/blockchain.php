<?php

/**
 * CareStash Ledger
 * PHP to Ethereum Blockchain API Connector
 */

function blockchainRequest(
    string $endpoint,
    string $method = 'GET',
    array $payload = []
): array {

    $port = (int)(getenv('CARESTASH_BLOCKCHAIN_PORT') ?: 3001);
    $baseUrl = 'http://127.0.0.1:' . $port;

    // Private API token location.
    $tokenPath = getenv('CARESTASH_BLOCKCHAIN_TOKEN_FILE') ?: 'C:/xampp/carestash-private/blockchain-token.txt';

    if (!is_readable($tokenPath)) {
        throw new RuntimeException(
            'Blockchain API configuration is missing.'
        );
    }

    $token = trim((string)file_get_contents($tokenPath));

    if (strlen($token) < 32) {
        throw new RuntimeException(
            'Invalid blockchain API configuration.'
        );
    }

    // Allowed API endpoints.
    $allowedEndpoints = [
        '/health',
        '/register',
        '/verify',
        '/revoke'
    ];

    if (!in_array($endpoint, $allowedEndpoints, true)) {
        throw new InvalidArgumentException(
            'Invalid blockchain endpoint.'
        );
    }

    $url = $baseUrl . $endpoint;

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $token
    ];

    if (!function_exists('curl_init')) {
        throw new RuntimeException(
            'PHP cURL extension is not enabled.'
        );
    }

    $ch = curl_init($url);

    if ($ch === false) {
        throw new RuntimeException(
            'Unable to initialize blockchain connection.'
        );
    }

    curl_setopt_array($ch, [

        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_PROXY => ''

    ]);

    if ($method === 'POST') {

        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR
            )
        );

    }

    $response = curl_exec($ch);

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false) {

        error_log(
            'Blockchain connection error: ' . $curlError
        );

        throw new RuntimeException(
            'Unable to connect to blockchain API.'
        );

    }

    $result = json_decode($response, true);

    if (!is_array($result)) {
        throw new RuntimeException(
            'Invalid blockchain API response.'
        );
    }

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        empty($result['success'])
    ) {

        throw new RuntimeException(
            $result['message']
            ?? 'Blockchain operation failed.'
        );

    }

    return $result;

}


// ========================================
// CHECK BLOCKCHAIN CONNECTION
// ========================================

function blockchainHealth(): array {

    return blockchainRequest(
        '/health',
        'GET'
    );

}


// ========================================
// VALIDATE SHA-256 HASH
// ========================================

function normalizeBlockchainHash(
    string $hash
): string {

    $hash = trim($hash);

    $hash = preg_replace('/^0x/i', '', $hash);

    if (!preg_match('/^[a-fA-F0-9]{64}$/', $hash)) {

        throw new InvalidArgumentException(
            'Invalid SHA-256 document hash.'
        );

    }

    if (preg_match('/^0{64}$/', $hash)) {

        throw new InvalidArgumentException(
            'Document hash cannot be zero.'
        );

    }

    return strtolower($hash);

}


// ========================================
// REGISTER DOCUMENT
// ========================================

function blockchainRegisterDocument(
    string $hash,
    int $expiresAt = 0
): array {

    return blockchainRequest(
        '/register',
        'POST',
        [
            'documentHash' =>
                normalizeBlockchainHash($hash),

            'expiresAt' => $expiresAt
        ]
    );

}


// ========================================
// VERIFY DOCUMENT
// ========================================

function blockchainVerifyDocument(
    string $hash, bool $includeRegistration = false
): array {

    return blockchainRequest(
        '/verify',
        'POST',
        [
            'documentHash' =>
                normalizeBlockchainHash($hash),
            'includeRegistration' => $includeRegistration
        ]
    );

}


// ========================================
// REVOKE DOCUMENT
// ========================================

function blockchainRevokeDocument(
    string $hash
): array {

    return blockchainRequest(
        '/revoke',
        'POST',
        [
            'documentHash' =>
                normalizeBlockchainHash($hash)
        ]
    );

}
