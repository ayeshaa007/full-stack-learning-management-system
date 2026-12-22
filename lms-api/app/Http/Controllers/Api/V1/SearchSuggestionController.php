<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discovery\SearchSuggestionsRequest;
use App\Services\CourseDiscoveryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SearchSuggestionController extends Controller
{
    public function index(SearchSuggestionsRequest $request, CourseDiscoveryService $discovery): JsonResponse
    {
        $validated = $request->validated();
        $q = trim((string) ($validated['q'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 6);
        $suggestions = $discovery->suggestions($q, $limit);

        return ApiResponse::success([
            'query' => $q,
            'suggestions' => $suggestions,
        ], 'Search suggestions retrieved successfully.');
    }
}
