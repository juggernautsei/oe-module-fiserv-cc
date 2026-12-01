<?php

/*
 * @package openemr
 * @link https://www.open-emr.org
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright (c) 2023
 * @license All Rights Reserved
 */

namespace OpenEMR\Modules\Fiserv\Controller;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
class FiservSiteReachable
{
    public int $amount;
    private string $endpoint;
    private FiservCredentialManager $credentialManager;
    private Client $newGuzzleClient;
    /**
     * @var array|string[]
     */
    private array $headers;
    private string $body;
    private string $url;

    public string $sessionKey;
    private string $merchantId;
    private string $hsn;
    private string $authorization;
    public string $orderId;

    public function __construct(string $endpoint)
    {
        $this->credentialManager = new FiservCredentialManager();
        $this->endpoint = $endpoint;
        $this->newGuzzleClient = new Client();
        $credentials = $this->credentialManager->getAppCredentials();
        $this->url = $credentials['url'] ?? '';
        $this->merchantId = $credentials['merchant_id'] ?? '';
        $this->hsn = $credentials['hsn'] ?? '';
        $this->headers = [
            'Content-Type' => 'application/json',
            'authorization' => "$credentials[authorization]",
        ];
        $this->body = '{
                  "merchantId": "' . $credentials['merchant_id'] . '",
                  "hsn": "' . $credentials['hsn'] . '",
                  "force": "true"
                }';
    }

    private function getHeaders(): array
    {
        $headers = [];
        $headers['Content-Type'] = 'application/json';
        $headers['url'] = $this->url;
        $headers['authorization'] = $this->headers['authorization'];

        // Only add session key if it's set
        if (isset($this->sessionKey)) {
            $headers['x-cardconnect-sessionkey'] = $this->sessionKey;
        }

        $headers['merchantId'] = $this->merchantId;
        $headers['hsn'] = $this->hsn;
        return $headers;
    }

    public function isTerminalReachable(): bool
    {
        try {
                $client = $this->newGuzzleClient;
                $url = $this->url . $this->endpoint;
                $request = new Request('POST', $url, $this->headers, $this->body);
                $res = $client->sendAsync($request)->wait();
                if ($res->getStatusCode() == 200) {
                    return true;
                }
        } catch (\Exception $e) {
            error_log($e->getMessage());
            return false;
        }

        return false;
    }

    public function connectToTerminal()
    {
        try {
            $client = $this->newGuzzleClient;
            $url = $this->url . $this->endpoint;
            $request = new Request('POST', $url, $this->headers, $this->body);
            $res = $client->sendAsync($request)->wait();
        } catch (\Exception $e) {
            error_log($e->getMessage());
            return $e->getCode();
        }
        return $res->getHeader('X-CardConnect-SessionKey');
    }

    public function authCard(): bool|string
    {
        $headers = self::getHeaders();

        $body = '{
                  "merchantId": "' . $this->merchantId . '",
                  "hsn": "' . $this->hsn . '",
                  "amount": "' . $this->amount . '",
                  "includeSignature": "false",
                  "beep": "true",
                  "capture": "true"
                }';

        try {
            $client = $this->newGuzzleClient;
            $url = $this->url . $this->endpoint;
            $request = new Request('POST', $url, $headers, $body);
            $res = $client->sendAsync($request)->wait();
        } catch (\Exception $e) {
            error_log($e->getMessage());
            return $e->getMessage();
        }
        return $res->getBody();
    }

    public function printReceipt(): bool|string
    {
        try {
            // Ensure required properties are set
            if (!isset($this->orderId) || empty($this->orderId)) {
                return "Error: orderId is not set";
            }

            $headers = self::getHeaders();
            $body = '{
                  "merchantId": "' . $this->merchantId . '",
                  "hsn": "' . $this->hsn . '",
                  "orderId": "' . $this->orderId . '",
                  "printExtraReceipt": "true",
                  "printDelay": "2000"
                }';

            $client = $this->newGuzzleClient;
            $url = $this->url . $this->endpoint;
            $request = new Request('POST', $url, $headers, $body);
            $res = $client->sendAsync($request)->wait();

            return $res->getBody();
        } catch (\Exception $e) {
            error_log("printReceipt Exception: " . $e->getMessage());
            return "Error: " . $e->getMessage();
        }
    }

    public function disconnectFromTerminal(): bool|string
    {
        try {
            $headers = [];
            $headers['Content-Type'] = 'application/json';
            $headers['authorization'] = $this->headers['authorization'];
            $headers['x-cardconnect-sessionkey'] = $this->sessionKey;

            $client = $this->newGuzzleClient;
            $url = $this->url . $this->endpoint;

            $request = new Request('POST', $url, $headers, $this->body);
            $res = $client->sendAsync($request)->wait();
        } catch (\Exception $e) {
            error_log($e->getMessage());
            return $e->getMessage();
        }
        return $res->getBody();
    }
}
