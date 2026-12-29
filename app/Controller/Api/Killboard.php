<?php

namespace Exodus4D\Pathfinder\Controller\Api;

use Exodus4D\Pathfinder\Lib\Config;
use Exodus4D\Pathfinder\Controller;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Proxy controller for the zKillboard R2Z2 killstream API.
 * Browser fetch() is blocked by CORS on r2z2.zkillboard.com, so we proxy through our own domain.
 * -> logged-in characters only (AccessController): each request can hold a PHP worker for the outbound call
 */
class Killboard extends Controller\AccessController {

    /**
     * cache key for a failed upstream request (shared by all endpoints)
     */
    const CACHE_KEY_FAILURE = 'r2z2_failure';

    /**
     * seconds a failure stays cached
     */
    const TTL_FAILURE = 30;

    /**
     * seconds a failure stays cached after HTTP 429 or a "temporarily_blocked" body
     * zKillboard blocks an IP for 60 minutes after too many bad requests
     */
    const TTL_FAILURE_BLOCKED = 300;

    /**
     * answer with 503 + Retry-After while a cached upstream failure is active
     * @param \Base $f3
     * @return bool true if the request was answered
     */
    protected function respondIfFailureCached(\Base $f3) : bool {
        if($f3->exists(self::CACHE_KEY_FAILURE, $failure) && is_array($failure)){
            $retryAfter = max(1, (int)$failure['until'] - time());
            $f3->status(503);
            header('Retry-After: ' . $retryAfter);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'R2Z2 temporarily unavailable', 'retryAfter' => $retryAfter]);
            return true;
        }
        return false;
    }

    /**
     * log a non-200 upstream response and cache the failure
     * @param \Base $f3
     * @param string $caller
     * @param int $statusCode
     * @param string $body
     */
    protected function cacheFailure(\Base $f3, string $caller, int $statusCode, string $body) : void {
        $blocked = $statusCode === 429 || stripos($body, 'temporarily_blocked') !== false;
        $ttl = $blocked ? self::TTL_FAILURE_BLOCKED : self::TTL_FAILURE;
        error_log(sprintf('Killboard::%s upstream status=%d body=%s', $caller, $statusCode, substr($body, 0, 200)));
        $f3->set(self::CACHE_KEY_FAILURE, ['status' => $statusCode, 'until' => time() + $ttl], $ttl);
    }

    /**
     * Proxy GET https://r2z2.zkillboard.com/ephemeral/sequence.json
     * Cached for 5s to absorb concurrent requests from multiple browser clients.
     * Route: GET /api/Killboard/sequence
     * @param \Base $f3
     */
    public function sequence(\Base $f3) : void {
        $ttl = 5;
        $cacheKey = 'r2z2_sequence';

        if(!$f3->exists($cacheKey, $body)){
            if($this->respondIfFailureCached($f3)){
                return;
            }

            $r2z2Base = Config::getPathfinderData('api.zkillboard_r2z2');
            $client = new Client(['timeout' => 10, 'connect_timeout' => 3]);

            try {
                $response = $client->get($r2z2Base . '/sequence.json', ['http_errors' => false]);
                if($response->getStatusCode() !== 200){
                    $this->cacheFailure($f3, 'sequence', $response->getStatusCode(), (string)$response->getBody());
                    $f3->status(502);
                    echo json_encode(['error' => 'R2Z2 sequence unavailable']);
                    return;
                }
                $body = (string)$response->getBody();
                $f3->set($cacheKey, $body, $ttl);
            } catch(\Throwable $e){
                error_log(sprintf('Killboard::sequence %s: %s', $e::class, $e->getMessage()));
                $f3->status(502);
                echo json_encode(['error' => 'R2Z2 request failed']);
                return;
            }
        }

        header('Content-Type: application/json');
        echo $body;
    }

    /**
     * Proxy GET https://r2z2.zkillboard.com/ephemeral/{sequenceId}.json
     * Returns the killmail JSON on 200, or 404 when the sequence is not yet available.
     * Route: GET /api/Killboard/r2z2/@arg1
     * @param \Base $f3
     * @param array<string, mixed> $params
     */
    public function r2z2(\Base $f3, array $params) : void {
        $sequenceId = (int)($params['arg1'] ?? 0);

        if(!$sequenceId){
            $f3->status(400);
            echo json_encode(['error' => 'Invalid sequence ID']);
            return;
        }

        if($this->respondIfFailureCached($f3)){
            return;
        }

        $r2z2Base = Config::getPathfinderData('api.zkillboard_r2z2');
        $client = new Client(['timeout' => 8, 'connect_timeout' => 3]);

        try {
            $response = $client->get($r2z2Base . '/' . $sequenceId . '.json', ['http_errors' => false]);
            $statusCode = $response->getStatusCode();

            if($statusCode === 404){
                $f3->status(204);
                return;
            }

            if($statusCode !== 200){
                $this->cacheFailure($f3, 'r2z2', $statusCode, (string)$response->getBody());
                $f3->status(502);
                echo json_encode(['error' => 'R2Z2 error ' . $statusCode]);
                return;
            }

            header('Content-Type: application/json');
            echo (string)$response->getBody();
        } catch(\Throwable $e){
            error_log(sprintf('Killboard::r2z2 seq=%d %s: %s', $sequenceId, $e::class, $e->getMessage()));
            $f3->status(204);
        }
    }
}
