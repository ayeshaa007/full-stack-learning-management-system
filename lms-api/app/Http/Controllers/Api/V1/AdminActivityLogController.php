<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'string', 'max:64'],
            'subject_type' => ['nullable', 'string', 'max:120'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ActivityLog::query()
            ->with('user:id,name,email,role');

        if (isset($filters['action']) && trim((string) $filters['action']) !== '') {
            $query->where('action', 'like', '%'.trim((string) $filters['action']).'%');
        }
        if (isset($filters['user']) && $filters['user'] !== null) {
            $userFilter = (string) $filters['user'];
            $query->whereHas('user', function ($userQuery) use ($userFilter): void {
                // User public identifiers are the string form of the numeric primary key.
                $userQuery->where('id', is_numeric($userFilter) ? (int) $userFilter : 0);
            });
        }
        if (isset($filters['subject_type']) && trim((string) $filters['subject_type']) !== '') {
            $query->where('subject_type', trim((string) $filters['subject_type']));
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('description', 'like', $search)
                    ->orWhere('action', 'like', $search)
                    ->orWhere('subject_public_id', 'like', $search);
            });
        }
        if (isset($filters['from']) && $filters['from'] !== null) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to']) && $filters['to'] !== null) {
            $query->where('created_at', '<=', $filters['to'].' 23:59:59');
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        $items = collect($paginator->items())->map(function (ActivityLog $log): array {
            return [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'subjectType' => $log->subject_type,
                'subjectPublicId' => $log->subject_public_id,
                'metadata' => $log->metadata,
                'ipAddress' => $log->ip_address,
                'user' => $log->user !== null ? [
                    'id' => $log->user->public_id,
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                    'role' => $log->user->role instanceof \App\Enums\UserRole ? $log->user->role->value : (string) $log->user->role,
                ] : null,
                'createdAt' => $log->created_at?->toISOString(),
            ];
        })->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Activity logs retrieved successfully.');
    }
}
