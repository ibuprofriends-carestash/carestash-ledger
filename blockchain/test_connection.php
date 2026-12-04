
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../includes/blockchain.php';

try {

    $result = blockchainHealth();

    echo PHP_EOL;
    echo "======================================" . PHP_EOL;
    echo " CARESTASH BLOCKCHAIN CONNECTION" . PHP_EOL;
    echo "======================================" . PHP_EOL;

    echo "Status: Connected" . PHP_EOL;
    echo "Network: " . $result['network'] . PHP_EOL;
    echo "Chain ID: " . $result['chainId'] . PHP_EOL;
    echo "Contract: " . $result['contractAddress'] . PHP_EOL;
    echo "Block number: " . $result['blockNumber'] . PHP_EOL;
    echo "Registered documents: " . $result['totalDocuments'] . PHP_EOL;

    echo "======================================" . PHP_EOL;
    echo "PHP CONNECTION SUCCESSFUL!" . PHP_EOL;

} catch (Throwable $e) {

    echo "Connection failed: "
        . $e->getMessage()
        . PHP_EOL;

    exit(1);

}
