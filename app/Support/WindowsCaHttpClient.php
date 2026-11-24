<?php

namespace App\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * A PSR-18 HTTP client on cURL that trusts the certificates Windows trusts (CURLSSLOPT_NATIVE_CA). PHP on the
 * server has no CA bundle of its own, so HTTPS calls from PHP otherwise fail "unable to get local issuer
 * certificate"; Guzzle won't pass this cURL option through. Used for the Claude API (Query section).
 */
class WindowsCaHttpClient implements ClientInterface
{
    public function __construct(private int $timeout = 300, private int $connectTimeout = 15) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[] = $name.': '.implode(', ', $values);
        }
        $responseHeaders = [];
        $curl = curl_init((string) $request->getUri());
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $request->getMethod(),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => in_array($request->getMethod(), ['GET', 'HEAD'], true) ? null : (string) $request->getBody(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$responseHeaders) {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[trim($name)][] = trim($value);
                }

                return strlen($line);
            },
        ] + (defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []));
        $body = curl_exec($curl);
        if ($body === false) {
            $error = curl_error($curl);
            throw new class($error, $request) extends RuntimeException implements NetworkExceptionInterface
            {
                public function __construct(string $message, private RequestInterface $request)
                {
                    parent::__construct($message);
                }

                public function getRequest(): RequestInterface
                {
                    return $this->request;
                }
            };
        }

        return new Response(curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }
}
