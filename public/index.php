<?php

declare(strict_types=1);

use PaymentVerifier\Claims\PdoClaimStore;
use PaymentVerifier\Http\Api;
use PaymentVerifier\PaymentService;
use PaymentVerifier\Rpc\CurlTransport;
use PaymentVerifier\Rpc\JsonRpcClient;
use PaymentVerifier\Verification\Erc20PaymentVerifier;

require __DIR__ . '/../vendor/autoload.php';

$endpoints = array_values(array_filter(array_map('trim', explode(',', (string) getenv('RPC_URLS')))));
if ($endpoints === []) {
    http_response_code(500);
    echo json_encode(['error' => 'RPC_URLS is not configured']);
    exit;
}

$claims = new PdoClaimStore(new PDO(getenv('DB_DSN') ?: 'sqlite:' . __DIR__ . '/../var/claims.sqlite'));
$claims->migrate();

$api = new Api(new PaymentService(
    new Erc20PaymentVerifier(
        new JsonRpcClient(new CurlTransport(), $endpoints),
        (int) (getenv('MIN_CONFIRMATIONS') ?: 12),
    ),
    $claims,
    (string) (getenv('CHAIN_ID') ?: '56'),
));

$response = $api->handle(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/',
    (string) file_get_contents('php://input'),
);

http_response_code($response->status);
header('Content-Type: application/json');
echo json_encode($response->body, JSON_UNESCAPED_SLASHES);
