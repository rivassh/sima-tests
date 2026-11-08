<?php

declare(strict_types=1);

namespace App\Services\Talent\Crawlers\LinkedIn;

use App\Services\Talent\Crawlers\Interfaces\SearchClientInterface;
use Illuminate\Support\Facades\Http;

/**
 * LinkedInSDUIClient
 *
 * LinkedIn SDUI protocol client: POST server-request + SSE stream parsing.
 * Implements SearchClientInterface for fetching candidate profiles via SDUI.
 */
class LinkedInSDUIClient implements SearchClientInterface
{
    /**
     * Fetch pages of raw candidate profiles for a given search query.
     *
     * @param string $query Search query string
     * @param int $pageSize Number of items per page (max 20)
     *
     * @return array List of pages; each page is an array of raw LinkedIn profile items
     */
    public function fetchPages(string $query, int $pageSize = 20): array
    {
        // Step 1: POST initial search request
        $initialResponse = $this->postServerRequest($query, $pageSize);
        
        // Step 2: Open SSE stream and parse response batches
        return $this->parseSSEStream($initialResponse);
    }
    
    /**
     * POST to server-request endpoint with searchHomeRequestAction payload.
     */
    private function postServerRequest(string $query, int $pageSize): mixed
    {
        $payload = [
            'sduuid' => 'com.linkedin.sdui.search.requests.searchHomeRequestAction',
            'data' => [
                'query' => $query,
                'origin' => 'SWITCH_SEARCH_VERTICAL',
                'screen' => 'SearchResults',
                'count' => $pageSize,
            ],
        ];
        
        $config = config('services.linkedin');
        $liAt = $config['li_at'] ?? null;
        
        $response = Http::timeout(60)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'x-li-rsc-stream' => 'true',
                'csrf-token' => $config['csrf_token'] ?? null,
                'x-li-page-instance' => 'd_flagship3_search_srp_people',
                'Cookie' => 'li_at=' . $liAt,
            ])
            ->post($config['sdui_endpoint'] ?? '', $payload);
        
        if (!$response->successful()) {
            throw new \Exception("LinkedIn server-request failed: {$response->status()}");
        }
        
        return $response->json();
    }
    
    /**
     * Parse SSE stream from server-stream-request endpoint.
     */
    private function parseSSEStream(mixed $initialResponse): array
    {
        $allItems = [];
        $pageItems = [];
        
        // First, process initial response if present
        if (isset($initialResponse['states']) && is_array($initialResponse['states'])) {
            $pageItems = array_merge($pageItems, $this->extractItemsFromStates($initialResponse['states']));
        }
        
        // If we have more pages to fetch, start streaming
        if (isset($initialResponse['nextPageUrl'])) {
            $streamItems = $this->fetchStreamResponse($initialResponse['nextPageUrl']);
            $allItems = array_merge($allItems, $streamItems);
        }
        
        // Return as a single-page array
        return $pageItems ? [$pageItems] : [];
    }
    
    /**
     * Fetch the SSE stream and extract items.
     */
    private function fetchStreamResponse(string $nextPageUrl): array
    {
        $config = config('services.linkedin');
        $liAt = $config['li_at'] ?? null;
        $csrfToken = $config['csrf_token'] ?? null;
        
        $response = Http::timeout(300) // Long timeout for SSE
            ->withHeaders([
                'Accept' => 'text/event-stream',
                'x-li-rsc-stream' => 'true',
                'x-li-page-instance' => 'd_flagship3_search_srp_people',
                'Cookie' => 'li_at=' . $liAt,
            ])
            ->get($nextPageUrl . '&csrfToken=' . $csrfToken);
        
        if (!$response->successful()) {
            throw new \Exception("LinkedIn stream request failed: {$response->status()}");
        }
        
        return $this->parseEventStream($response->getContent());
    }
    
    /**
     * Parse event-stream content and extract items from data: frames.
     */
    private function parseEventStream(string $content): array
    {
        $items = [];
        $lines = explode('\n', $content);
        $currentEvent = [];
        
        foreach ($lines as $line) {
            if (empty($line)) {
                if (!empty($currentEvent)) {
                    $items = array_merge($items, $this->processEventData($currentEvent));
                    $currentEvent = [];
                }
                continue;
            }
            
            if (str_starts_with($line, 'data:')) {
                $json = substr($line, 5);
                $currentEvent['data'] = $json;
            }
        }
        
        if (!empty($currentEvent)) {
            $items = array_merge($items, $this->processEventData($currentEvent));
        }
        
        return $items;
    }
    
    /**
     * Process a single event data and extract profile items.
     */
    private function processEventData(array $event): array
    {
        if (!isset($event['data'])) {
            return [];
        }
        
        try {
            $data = json_decode($event['data'], true);
            if (JSON_ERROR_NONE !== json_last_error()) {
                return [];
            }
            
            // Extract items from ServerRequestResponse states
            if (isset($data['states']) && is_array($data['states'])) {
                return $this->extractItemsFromStates($data['states']);
            }
        } catch (\Exception $e) {
            // Silently ignore malformed events
        }
        
        return [];
    }
    
    /**
     * Extract profile items from ServerRequestResponse states array.
     */
    private function extractItemsFromStates(array $states): array
    {
        $items = [];
        
        foreach ($states as $state) {
            if (!isset($state['state'])) {
                continue;
            }
            
            $stateData = $state['state'];
            
            // Extract LinkedIn profile items from the state data
            if (isset($stateData['data']) && isset($stateData['data']['elements'])) {
                $elements = $stateData['data']['elements'];
                if (is_array($elements)) {
                    foreach ($elements as $element) {
                        if (isset($element['urn']) && isset($element['name'])) {
                            $items[] = [
                                'urn' => $element['urn'],
                                'name' => $element['name'],
                                'headline' => $element['headline'] ?? null,
                                'location' => $element['location'] ?? null,
                                'profile_url' => $element['profileUrl'] ?? null,
                                'image_url' => $element['imageUrl'] ?? null,
                                'public_id' => $element['publicId'] ?? null,
                            ];
                        }
                    }
                }
            }
        }
        
        return $items;
    }
}