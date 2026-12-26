<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CalendarEventRequest;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Semester;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AdminCalendarController extends Controller
{
    public function __construct(private readonly ActivityLogService $activity) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\User::class);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'type' => ['nullable', 'string', 'in:event,holiday,exam,deadline,registration,lecture,other,all'],
            'audience' => ['nullable', 'string', 'in:all,students,instructors'],
            'course' => ['nullable', 'string', 'max:64'],
            'is_published' => ['nullable', 'in:true,false,1,0'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AcademicCalendarEvent::query()
            ->with([
                'course:id,public_id,title,course_code',
                'semester:id,public_id,name',
                'academicSession:id,public_id,name',
                'institution:id,public_id,name',
                'author:id,name,email',
            ]);

        if ((isset($filters['from']) && $filters['from'] !== null) || (isset($filters['to']) && $filters['to'] !== null)) {
            $fromDate = isset($filters['from']) && $filters['from'] !== null
                ? Carbon::parse($filters['from'])->startOfDay()
                : null;
            $toDate = isset($filters['to']) && $filters['to'] !== null
                ? Carbon::parse($filters['to'])->endOfDay()
                : null;

            if ($fromDate !== null) {
                $query->where(function ($range) use ($fromDate): void {
                    $range->where('ends_at', '>=', $fromDate)
                        ->orWhere(function ($inner) use ($fromDate): void {
                            $inner->whereNull('ends_at')->where('starts_at', '>=', $fromDate);
                        });
                });
            }
            if ($toDate !== null) {
                $query->where('starts_at', '<=', $toDate);
            }
        }
        if (isset($filters['type']) && $filters['type'] !== 'all' && $filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['audience']) && $filters['audience'] !== null) {
            $query->where('audience', $filters['audience']);
        }
        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (array_key_exists('is_published', $filters) && $filters['is_published'] !== null) {
            $query->where('is_published', filter_var($filters['is_published'], FILTER_VALIDATE_BOOLEAN));
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', $search)
                    ->orWhere('description', 'like', $search)
                    ->orWhere('location', 'like', $search);
            });
        }

        $paginator = $query
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (AcademicCalendarEvent $event): array => $this->serialize($event))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Calendar events retrieved successfully.');
    }

    public function store(CalendarEventRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\User::class);

        $data = $request->validated();
        $event = new AcademicCalendarEvent();
        $event->created_by = $request->user()->id;
        $event->institution_id = Institution::query()->orderBy('id')->value('id');
        $event->fill($this->attributes($data, true));
        $event->save();

        $this->activity->log($request->user(), 'calendar.event_created', $event, 'Academic calendar event created.', [
            'title' => $event->title,
            'type' => $event->type,
            'startsAt' => $event->starts_at?->toISOString(),
        ]);

        $event->load(['course:id,public_id,title,course_code', 'semester:id,public_id,name', 'academicSession:id,public_id,name', 'institution:id,public_id,name', 'author:id,name,email']);

        return ApiResponse::success($this->serialize($event), 'Calendar event created successfully.', 201);
    }

    public function update(CalendarEventRequest $request, AcademicCalendarEvent $event): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\User::class);

        $data = $request->validated();
        $event->fill($this->attributes($data, false));

        if (array_key_exists('starts_at', $data) || array_key_exists('ends_at', $data)) {
            $startsAt = $event->starts_at;
            $endsAt = $event->ends_at;
            if ($startsAt !== null && $endsAt !== null && $endsAt->lessThan($startsAt)) {
                throw ValidationException::withMessages([
                    'ends_at' => 'The end time must be after or equal to the start time.',
                ]);
            }
        }

        $event->save();
        $this->activity->log($request->user(), 'calendar.event_updated', $event, 'Academic calendar event updated.', [
            'title' => $event->title,
        ]);
        $event->load(['course:id,public_id,title,course_code', 'semester:id,public_id,name', 'academicSession:id,public_id,name', 'institution:id,public_id,name', 'author:id,name,email']);

        return ApiResponse::success($this->serialize($event), 'Calendar event updated successfully.');
    }

    public function destroy(Request $request, AcademicCalendarEvent $event): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\User::class);

        $event->delete();
        $this->activity->log($request->user(), 'calendar.event_deleted', null, 'Academic calendar event deleted.', [
            'eventId' => $event->public_id,
            'title' => $event->title,
        ]);

        return ApiResponse::success(null, 'Calendar event deleted successfully.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, bool $creating): array
    {
        $attributes = [];

        foreach (['title', 'description', 'type', 'all_day', 'location', 'audience', 'is_published'] as $field) {
            if (array_key_exists($field, $data) || ($creating && in_array($field, ['title', 'type', 'all_day', 'audience', 'is_published'], true))) {
                $value = $data[$field] ?? null;
                if (in_array($field, ['all_day', 'is_published'], true)) {
                    $value = filter_var($value ?? ($field === 'is_published' ? true : false), FILTER_VALIDATE_BOOLEAN);
                }
                if (in_array($field, ['description', 'location'], true) && is_string($value)) {
                    $value = trim($value) !== '' ? trim($value) : null;
                }
                if ($field === 'type' && $value === null) {
                    $value = 'event';
                }
                if ($field === 'audience' && $value === null) {
                    $value = 'all';
                }
                $attributes[$field] = $value;
            }
        }

        if (array_key_exists('starts_at', $data)) {
            $attributes['starts_at'] = Carbon::parse((string) $data['starts_at']);
        }
        if (array_key_exists('ends_at', $data)) {
            $attributes['ends_at'] = $data['ends_at'] !== null && $data['ends_at'] !== ''
                ? Carbon::parse((string) $data['ends_at'])
                : null;
        }

        if (array_key_exists('course_id', $data)) {
            $attributes['course_id'] = $this->resolveReference(Course::class, $data['course_id'], 'course_id');
        }
        if (array_key_exists('semester_id', $data)) {
            $attributes['semester_id'] = $this->resolveReference(Semester::class, $data['semester_id'], 'semester_id');
        }
        if (array_key_exists('academic_session_id', $data)) {
            $attributes['academic_session_id'] = $this->resolveReference(AcademicSession::class, $data['academic_session_id'], 'academic_session_id');
        }

        return $attributes;
    }

    private function resolveReference(string $modelClass, mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $query = $modelClass::query();
        if (is_numeric($value)) {
            $model = (clone $query)->find((int) $value);
        } else {
            $model = $query->where('public_id', (string) $value)->first();
        }

        if ($model === null) {
            throw ValidationException::withMessages([$field => 'The selected reference does not exist.']);
        }

        return (int) $model->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AcademicCalendarEvent $event): array
    {
        return [
            'id' => $event->public_id,
            'title' => $event->title,
            'description' => $event->description,
            'type' => $event->type,
            'startsAt' => $event->starts_at?->toISOString(),
            'endsAt' => $event->ends_at?->toISOString(),
            'allDay' => (bool) $event->all_day,
            'location' => $event->location,
            'audience' => $event->audience,
            'isPublished' => (bool) $event->is_published,
            'course' => $event->course !== null ? [
                'id' => $event->course->public_id,
                'title' => $event->course->title,
                'courseCode' => $event->course->course_code,
            ] : null,
            'courseId' => $event->course?->public_id,
            'semester' => $event->semester !== null ? [
                'id' => $event->semester->public_id,
                'name' => $event->semester->name,
            ] : null,
            'semesterId' => $event->semester?->public_id,
            'academicSession' => $event->academicSession !== null ? [
                'id' => $event->academicSession->public_id,
                'name' => $event->academicSession->name,
            ] : null,
            'academicSessionId' => $event->academicSession?->public_id,
            'institution' => $event->institution !== null ? [
                'id' => $event->institution->public_id,
                'name' => $event->institution->name,
            ] : null,
            'createdBy' => $event->author !== null ? [
                'id' => $event->author->public_id,
                'name' => $event->author->name,
                'email' => $event->author->email,
            ] : null,
            'createdAt' => $event->created_at?->toISOString(),
            'updatedAt' => $event->updated_at?->toISOString(),
        ];
    }
}
