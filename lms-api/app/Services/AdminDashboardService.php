<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Collection;

class AdminDashboardService
{
    /**
     * Build dashboard statistics and recent activity from persisted records only.
     * Demo administrators receive an aggregate view of shared demo records only.
     *
     * @return array<string, mixed>
     */
    public function summary(?User $viewer = null): array
    {
        $demoAdmin = $viewer?->isDemoAdmin() ?? false;
        $demoIds = $demoAdmin ? User::demoAccountIds() : [];
        $userScope = $demoAdmin
            ? fn ($query) => $query->whereIn('email', User::demoEmails())
            : null;
        $courseScope = $demoAdmin
            ? fn ($query) => $query->whereIn('instructor_id', $demoIds)
            : null;
        $demoUserScope = $demoAdmin
            ? fn ($query) => $query->whereIn('user_id', $demoIds)
            : null;

        $usersByRole = $this->groupCounts(User::class, 'role', UserRole::values(), $userScope);
        $usersTotal = array_sum($usersByRole);
        $inactiveUsers = User::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('email', User::demoEmails()))
            ->where('is_active', false)
            ->count();

        $coursesByStatus = $this->groupCounts(Course::class, 'status', CourseStatus::values(), $courseScope);
        $enrollmentsByStatus = $this->groupCounts(Enrollment::class, 'status', EnrollmentStatus::values(), $demoUserScope);
        $ordersByStatus = $this->groupCounts(Order::class, 'status', OrderStatus::values(), $demoUserScope);
        $paymentsByStatus = $this->groupCounts(Payment::class, 'status', PaymentStatus::values(), $demoUserScope);

        $configuredCurrency = strtoupper((string) config('commerce.currency', 'USD'));
        $revenueRows = Payment::query()
            ->where('status', PaymentStatus::Succeeded->value)
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->selectRaw('currency, COUNT(*) as payments_count, COALESCE(SUM(amount_cents), 0) as verified_cents')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $byCurrency = [];
        foreach ($revenueRows as $row) {
            $byCurrency[] = [
                'currency' => strtoupper((string) $row->currency),
                'verifiedCents' => (int) $row->verified_cents,
                'paymentsCount' => (int) $row->payments_count,
            ];
        }

        $defaultRevenue = collect($byCurrency)->firstWhere('currency', $configuredCurrency);

        return [
            'users' => [
                'total' => (int) $usersTotal,
                'active' => (int) ($usersTotal - $inactiveUsers),
                'inactive' => (int) $inactiveUsers,
                'byRole' => $usersByRole,
            ],
            'courses' => [
                'total' => array_sum($coursesByStatus),
                'byStatus' => $coursesByStatus,
            ],
            'enrollments' => [
                'total' => array_sum($enrollmentsByStatus),
                'byStatus' => $enrollmentsByStatus,
            ],
            'orders' => [
                'total' => array_sum($ordersByStatus),
                'byStatus' => $ordersByStatus,
            ],
            'payments' => [
                'total' => array_sum($paymentsByStatus),
                'byStatus' => $paymentsByStatus,
            ],
            'revenue' => [
                'currency' => $configuredCurrency,
                'verifiedCents' => $defaultRevenue ? $defaultRevenue['verifiedCents'] : 0,
                'verifiedPaymentsCount' => $defaultRevenue ? $defaultRevenue['paymentsCount'] : 0,
                'byCurrency' => $byCurrency,
            ],
            'recentActivity' => $this->recentActivity($demoAdmin, $demoIds),
        ];
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @param  list<string>  $values
     * @param  (callable(\Illuminate\Database\Eloquent\Builder): void)|null  $scope
     * @return array<string, int>
     */
    private function groupCounts(string $modelClass, string $column, array $values, ?callable $scope = null): array
    {
        $query = $modelClass::query();
        if ($scope !== null) {
            $scope($query);
        }

        $rows = $query
            ->selectRaw("{$column} as status_value, COUNT(*) as aggregate")
            ->groupBy($column)
            ->pluck('aggregate', 'status_value');

        $counts = [];
        foreach ($values as $value) {
            $counts[$value] = (int) ($rows[$value] ?? 0);
        }

        return $counts;
    }

    /**
     * @param  list<int>  $demoIds
     * @return list<array<string, mixed>>
     */
    private function recentActivity(bool $demoAdmin = false, array $demoIds = []): array
    {
        $activities = collect();

        User::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('email', User::demoEmails()))
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'name', 'role', 'created_at'])
            ->each(function (User $user) use ($activities): void {
                $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
                $activities->push([
                    'type' => 'user_registered',
                    'description' => "New {$role} account: {$user->name}",
                    'occurredAt' => $user->created_at?->toISOString(),
                ]);
            });

        Course::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('instructor_id', $demoIds))
            ->with('instructor:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (Course $course) use ($activities): void {
                $instructor = $course->instructor?->name ?? 'Instructor';
                $status = $course->status instanceof CourseStatus ? $course->status->value : (string) $course->status;
                $activities->push([
                    'type' => 'course_created',
                    'description' => "Course \"{$course->title}\" created by {$instructor} ({$status})",
                    'occurredAt' => $course->created_at?->toISOString(),
                ]);
            });

        Enrollment::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->with(['user:id,name', 'course:id,title'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (Enrollment $enrollment) use ($activities): void {
                $student = $enrollment->user?->name ?? 'Student';
                $course = $enrollment->course?->title ?? 'Course';
                $activities->push([
                    'type' => 'enrollment_created',
                    'description' => "{$student} enrolled in \"{$course}\"",
                    'occurredAt' => $enrollment->created_at?->toISOString(),
                ]);
            });

        Order::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (Order $order) use ($activities): void {
                $status = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;
                $activities->push([
                    'type' => 'order_created',
                    'description' => "Order {$order->order_reference} created ({$status})",
                    'occurredAt' => $order->created_at?->toISOString(),
                ]);
            });

        Payment::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (Payment $payment) use ($activities): void {
                $status = $payment->status instanceof PaymentStatus ? $payment->status->value : (string) $payment->status;
                $activities->push([
                    'type' => 'payment_recorded',
                    'description' => "Payment via {$payment->provider} is {$status}",
                    'occurredAt' => $payment->created_at?->toISOString(),
                ]);
            });

        Certificate::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->latest('issued_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (Certificate $certificate) use ($activities): void {
                $activities->push([
                    'type' => 'certificate_issued',
                    'description' => "Certificate issued to {$certificate->student_name} for \"{$certificate->course_title}\"",
                    'occurredAt' => $certificate->issued_at?->toISOString() ?? $certificate->created_at?->toISOString(),
                ]);
            });

        CourseReview::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->with(['user:id,name', 'course:id,title'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (CourseReview $review) use ($activities): void {
                $student = $review->user?->name ?? 'Student';
                $course = $review->course?->title ?? 'Course';
                $activities->push([
                    'type' => 'review_created',
                    'description' => "{$student} reviewed \"{$course}\" ({$review->rating}/5)",
                    'occurredAt' => $review->created_at?->toISOString(),
                ]);
            });

        CourseQuestion::query()
            ->when($demoAdmin, fn ($query) => $query->whereIn('user_id', $demoIds))
            ->with(['user:id,name', 'course:id,title'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->each(function (CourseQuestion $question) use ($activities): void {
                $student = $question->user?->name ?? 'Student';
                $course = $question->course?->title ?? 'Course';
                $activities->push([
                    'type' => 'question_created',
                    'description' => "{$student} asked a question on \"{$course}\"",
                    'occurredAt' => $question->created_at?->toISOString(),
                ]);
            });

        return $activities
            ->sortByDesc(fn (array $activity): string => (string) ($activity['occurredAt'] ?? ''))
            ->take(12)
            ->values()
            ->all();
    }
}
