<?php

namespace App\Concerns;

/**
 * VersionedResponse — helper trait for version-aware API responses.
 *
 * Controllers can use this trait to:
 * - Read the negotiated API version from the request
 * - Serialize responses according to the version schema
 *
 * @mixin \Illuminate\Routing\Controller
 */
trait VersionedResponse
{
    /**
     * Get the API version from the current request.
     *
     * @param \Illuminate\Http\Request $request
     * @return string
     */
    public function apiVersion($request): string
    {
        return $request->attributes->get('api_version', '1');
    }

    /**
     * Wrap a response payload with version metadata.
     *
     * @param array $data
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function versionedPayload(array $data, $request): array
    {
        $version = $this->apiVersion($request);

        return [
            'api_version' => $version,
            'data' => $data,
            'meta' => [
                'version' => $version,
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }
}