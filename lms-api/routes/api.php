<?php

use App\Http\Controllers\Api\V1\AcademicStructureController;
use App\Http\Controllers\Api\V1\AdminAcademicController;
use App\Http\Controllers\Api\V1\AdminActivityLogController;
use App\Http\Controllers\Api\V1\AdminAnalyticsController;
use App\Http\Controllers\Api\V1\AdminCalendarController;
use App\Http\Controllers\Api\V1\AdminCategoryController;
use App\Http\Controllers\Api\V1\AdminCourseController;
use App\Http\Controllers\Api\V1\AdminDashboardController;
use App\Http\Controllers\Api\V1\AdminEnrollmentController;
use App\Http\Controllers\Api\V1\AdminOrderController;
use App\Http\Controllers\Api\V1\AdminPermissionController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CertificateController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\CourseAnswerController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\CourseQuestionController;
use App\Http\Controllers\Api\V1\CourseReviewController;
use App\Http\Controllers\Api\V1\DiscussionController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InstructorAnalyticsController;
use App\Http\Controllers\Api\V1\InstructorAnnouncementController;
use App\Http\Controllers\Api\V1\InstructorAssessmentController;
use App\Http\Controllers\Api\V1\InstructorAssignmentController;
use App\Http\Controllers\Api\V1\InstructorAttendanceController;
use App\Http\Controllers\Api\V1\InstructorCourseController;
use App\Http\Controllers\Api\V1\InstructorGradebookController;
use App\Http\Controllers\Api\V1\InstructorLessonController;
use App\Http\Controllers\Api\V1\InstructorModuleController;
use App\Http\Controllers\Api\V1\InstructorPrerequisiteController;
use App\Http\Controllers\Api\V1\InstructorQuestionBankController;
use App\Http\Controllers\Api\V1\InstructorQuestionController;
use App\Http\Controllers\Api\V1\InstructorResourceController;
use App\Http\Controllers\Api\V1\InstructorScheduleController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LessonNoteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SearchSuggestionController;
use App\Http\Controllers\Api\V1\StudentAcademicController;
use App\Http\Controllers\Api\V1\StudentAssessmentController;
use App\Http\Controllers\Api\V1\StudentAssignmentController;
use App\Http\Controllers\Api\V1\StudentDashboardController;
use App\Http\Controllers\Api\V1\StudentRecommendationController;
use App\Http\Controllers\Api\V1\StudentResourceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (prefix: /api/v1)
|--------------------------------------------------------------------------
|
| Routes are loaded with the "api" middleware group and the /api/v1 prefix
| configured in bootstrap/app.php. Add versioned endpoints in this file.
|
*/

Route::get('/health', HealthController::class)->name('api.v1.health');

// Public authentication endpoints (rate limited per IP).
Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->name('api.v1.auth.register');
    Route::post('/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
});

// Public catalog (published courses only).
Route::middleware('throttle:public')->group(function () {
    Route::get('/academic/structure', [AcademicStructureController::class, 'index'])
        ->name('api.v1.academic.structure');
    Route::get('/categories', [CategoryController::class, 'index'])->name('api.v1.categories.index');
    Route::get('/courses', [CourseController::class, 'index'])->name('api.v1.courses.index');
    Route::get('/search/suggestions', [SearchSuggestionController::class, 'index'])
        ->name('api.v1.search.suggestions');
    Route::get('/courses/{course}/related', [CourseController::class, 'related'])
        ->name('api.v1.courses.related');
    Route::get('/courses/{course}', [CourseController::class, 'show'])->name('api.v1.courses.show');

    // Public course reviews and Q&A. Only published courses expose these records.
    Route::get('/courses/{course}/reviews', [CourseReviewController::class, 'index'])
        ->name('api.v1.courses.reviews.index');
    Route::get('/courses/{course}/questions', [CourseQuestionController::class, 'index'])
        ->name('api.v1.courses.questions.index');
});

// Public certificate verification. Only non-sensitive certificate fields are returned.
Route::get('/certificates/verify/{verificationCode}', [CertificateController::class, 'verify'])
    ->middleware('throttle:certificate')
    ->name('api.v1.certificates.verify');

// Payment provider server-to-server webhooks. Requests must carry a valid
// provider signature and timestamp; signatures are verified before any event
// is stored or state is changed.
Route::post('/payments/webhooks/{provider}', [PaymentWebhookController::class, 'handle'])
    ->middleware('throttle:webhooks')
    ->name('api.v1.payments.webhooks.handle');

Route::middleware(['auth:sanctum', 'account.active', 'throttle:authenticated'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
    Route::get('/user', [AuthController::class, 'me'])->name('api.v1.auth.user');

    // Authenticated in-app notifications for every active role. All queries and
    // policy checks are strictly scoped to the signed-in account.
    Route::prefix('/notifications')->name('api.v1.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('unread-count');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{notification}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::delete('/{notification}', [NotificationController::class, 'destroy'])->name('destroy');
    });

    // Admin-only platform management protected by role middleware and policies.
    Route::middleware('role:admin')->prefix('/admin')->name('api.v1.admin.')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'show'])->name('dashboard.show');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->name('users.status.update');

        Route::get('/courses', [AdminCourseController::class, 'index'])->name('courses.index');
        Route::get('/courses/{course}', [AdminCourseController::class, 'show'])->name('courses.show');
        Route::patch('/courses/{course}/status', [AdminCourseController::class, 'updateStatus'])->name('courses.status.update');
        Route::patch('/courses/{course}', [AdminCourseController::class, 'update'])->name('courses.update');

        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}', [AdminCategoryController::class, 'show'])->name('categories.show');
        Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');

        // Read-only financial records: only GET routes are exposed.
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');

        // Academic administration: structure, allocations, approvals,
        // calendar, role permissions, analytics reports and activity logs.
        // Read academic structure for administrative dashboards without
        // granting mutation, allocation, calendar or governance access.
        Route::middleware('permission:view_academics')->group(function () {
            Route::get('/academic/{resource}', [AdminAcademicController::class, 'index'])
                ->where('resource', 'faculties|departments|programs|sessions|semesters')
                ->name('academic.index');
            Route::get('/academic/{resource}/{unit}', [AdminAcademicController::class, 'show'])
                ->where('resource', 'faculties|departments|programs|sessions|semesters')
                ->name('academic.show');
        });

        Route::middleware('permission:manage_academics')->group(function () {
            Route::post('/academic/{resource}', [AdminAcademicController::class, 'store'])
                ->where('resource', 'faculties|departments|programs|sessions|semesters')
                ->name('academic.store');
            Route::match(['put', 'patch'], '/academic/{resource}/{unit}', [AdminAcademicController::class, 'update'])
                ->where('resource', 'faculties|departments|programs|sessions|semesters')
                ->name('academic.update');
            Route::delete('/academic/{resource}/{unit}', [AdminAcademicController::class, 'destroy'])
                ->where('resource', 'faculties|departments|programs|sessions|semesters')
                ->name('academic.destroy');
            Route::patch('/users/{user}/academic', [AdminAcademicController::class, 'assignUserAcademic'])
                ->name('users.academic.update');
        });

        Route::middleware('permission:allocate_courses')->group(function () {
            Route::match(['post', 'put', 'patch'], '/courses/{course}/allocate', [AdminAcademicController::class, 'allocate'])
                ->name('courses.allocate');
        });

        Route::middleware('permission:approve_enrollments')->group(function () {
            Route::get('/enrollments', [AdminEnrollmentController::class, 'index'])->name('enrollments.index');
            Route::get('/enrollments/{enrollment}', [AdminEnrollmentController::class, 'show'])->name('enrollments.show');
            Route::match(['post', 'put', 'patch'], '/enrollments/{enrollment}/decision', [AdminEnrollmentController::class, 'decide'])
                ->name('enrollments.decide');
        });

        Route::middleware('permission:manage_calendar')->group(function () {
            Route::get('/calendar-events', [AdminCalendarController::class, 'index'])->name('calendar.index');
            Route::post('/calendar-events', [AdminCalendarController::class, 'store'])->name('calendar.store');
            Route::match(['put', 'patch'], '/calendar-events/{event}', [AdminCalendarController::class, 'update'])
                ->name('calendar.update');
            Route::delete('/calendar-events/{event}', [AdminCalendarController::class, 'destroy'])
                ->name('calendar.destroy');
        });

        Route::middleware('permission:manage_roles')->group(function () {
            Route::get('/permissions', [AdminPermissionController::class, 'index'])->name('permissions.index');
            Route::put('/permissions', [AdminPermissionController::class, 'update'])->name('permissions.update');
        });

        Route::middleware('permission:view_reports')->group(function () {
            Route::get('/analytics/overview', [AdminAnalyticsController::class, 'overview'])
                ->name('analytics.overview');
            Route::get('/reports/{type}', [AdminAnalyticsController::class, 'report'])
                ->where('type', 'enrollments|grades|attendance|assessments')
                ->name('reports.show');
            Route::get('/reports/{type}/export', [AdminAnalyticsController::class, 'export'])
                ->where('type', 'enrollments|grades|attendance|assessments')
                ->name('reports.export');
        });

        Route::middleware('permission:view_activity')->group(function () {
            Route::get('/activity-logs', [AdminActivityLogController::class, 'index'])->name('activity.index');
        });
    });

    // Instructor course, module, and lesson management (ownership enforced by policies).
    Route::middleware('role:instructor')->prefix('/instructor')->name('api.v1.instructor.')->group(function () {
        Route::get('/analytics', [InstructorAnalyticsController::class, 'show'])->name('analytics.show');
        Route::get('/courses', [InstructorCourseController::class, 'index'])->name('courses.index');
        Route::post('/courses', [InstructorCourseController::class, 'store'])->name('courses.store');
        Route::get('/courses/{course}', [InstructorCourseController::class, 'show'])->name('courses.show');
        Route::put('/courses/{course}', [InstructorCourseController::class, 'update'])->name('courses.update');
        Route::delete('/courses/{course}', [InstructorCourseController::class, 'destroy'])->name('courses.destroy');

        Route::post('/courses/{course}/modules/reorder', [InstructorModuleController::class, 'reorder'])->name('modules.reorder');
        Route::post('/courses/{course}/modules', [InstructorModuleController::class, 'store'])->name('modules.store');
        Route::put('/courses/{course}/modules/{module}', [InstructorModuleController::class, 'update'])->name('modules.update');
        Route::delete('/courses/{course}/modules/{module}', [InstructorModuleController::class, 'destroy'])->name('modules.destroy');

        Route::post('/courses/{course}/modules/{module}/lessons/reorder', [InstructorLessonController::class, 'reorder'])->name('lessons.reorder');
        Route::post('/courses/{course}/modules/{module}/lessons', [InstructorLessonController::class, 'store'])->name('lessons.store');
        Route::put('/courses/{course}/modules/{module}/lessons/{lesson}', [InstructorLessonController::class, 'update'])->name('lessons.update');
        Route::delete('/courses/{course}/modules/{module}/lessons/{lesson}', [InstructorLessonController::class, 'destroy'])->name('lessons.destroy');

        // Course Q&A moderation: only answers to questions on owned courses.
        Route::get('/questions', [InstructorQuestionController::class, 'index'])->name('questions.index');
        Route::post('/questions/{question}/answers', [CourseAnswerController::class, 'store'])->name('questions.answers.store');
        Route::put('/answers/{answer}', [CourseAnswerController::class, 'update'])->name('answers.update');
        Route::delete('/answers/{answer}', [CourseAnswerController::class, 'destroy'])->name('answers.destroy');

        // Assignments, submissions and grading.
        Route::middleware('permission:manage_assignments')->group(function () {
            Route::get('/assignments', [InstructorAssignmentController::class, 'index'])->name('assignments.index');
            Route::post('/courses/{course}/assignments', [InstructorAssignmentController::class, 'store'])->name('assignments.store');
            Route::get('/assignments/{assignment}', [InstructorAssignmentController::class, 'show'])->name('assignments.show');
            Route::match(['put', 'patch'], '/assignments/{assignment}', [InstructorAssignmentController::class, 'update'])->name('assignments.update');
            Route::delete('/assignments/{assignment}', [InstructorAssignmentController::class, 'destroy'])->name('assignments.destroy');
            Route::get('/assignments/{assignment}/attachment', [InstructorAssignmentController::class, 'attachment'])->name('assignments.attachment');
            Route::get('/assignments/{assignment}/submissions', [InstructorAssignmentController::class, 'submissions'])->name('assignments.submissions');
            Route::get('/submissions/{submission}/file', [InstructorAssignmentController::class, 'submissionFile'])->name('submissions.file');
        });
        Route::middleware('permission:grade_assignments')->group(function () {
            Route::match(['post', 'put', 'patch'], '/submissions/{submission}/grade', [InstructorAssignmentController::class, 'grade'])->name('submissions.grade');
        });

        // Question banks and assessments.
        Route::middleware('permission:manage_assessments')->group(function () {
            Route::get('/question-banks', [InstructorQuestionBankController::class, 'index'])->name('question-banks.index');
            Route::post('/courses/{course}/question-banks', [InstructorQuestionBankController::class, 'store'])->name('question-banks.store');
            Route::get('/question-banks/{bank}', [InstructorQuestionBankController::class, 'show'])->name('question-banks.show');
            Route::match(['put', 'patch'], '/question-banks/{bank}', [InstructorQuestionBankController::class, 'update'])->name('question-banks.update');
            Route::delete('/question-banks/{bank}', [InstructorQuestionBankController::class, 'destroy'])->name('question-banks.destroy');
            Route::post('/question-banks/{bank}/questions', [InstructorQuestionBankController::class, 'storeQuestion'])->name('questions.store');
            Route::match(['put', 'patch'], '/questions/{question}', [InstructorQuestionBankController::class, 'updateQuestion'])->name('questions.update');
            Route::delete('/questions/{question}', [InstructorQuestionBankController::class, 'destroyQuestion'])->name('questions.destroy');

            Route::get('/assessments', [InstructorAssessmentController::class, 'index'])->name('assessments.index');
            Route::post('/courses/{course}/assessments', [InstructorAssessmentController::class, 'store'])->name('assessments.store');
            Route::get('/assessments/{assessment}', [InstructorAssessmentController::class, 'show'])->name('assessments.show');
            Route::match(['put', 'patch'], '/assessments/{assessment}', [InstructorAssessmentController::class, 'update'])->name('assessments.update');
            Route::delete('/assessments/{assessment}', [InstructorAssessmentController::class, 'destroy'])->name('assessments.destroy');
        });
        Route::middleware('permission:grade_assessments')->group(function () {
            Route::get('/assessments/{assessment}/attempts', [InstructorAssessmentController::class, 'attempts'])->name('assessments.attempts');
            Route::get('/attempts/{attempt}', [InstructorAssessmentController::class, 'showAttempt'])->name('attempts.show');
            Route::match(['post', 'put', 'patch'], '/attempts/{attempt}/answers/{answer}/grade', [InstructorAssessmentController::class, 'gradeAnswer'])->name('attempts.answers.grade');
        });

        // Attendance sessions and marking.
        Route::middleware('permission:manage_attendance')->group(function () {
            Route::get('/attendance-sessions', [InstructorAttendanceController::class, 'index'])->name('attendance.index');
            Route::get('/courses/{course}/attendance', [InstructorAttendanceController::class, 'course'])->name('attendance.course');
            Route::post('/courses/{course}/attendance-sessions', [InstructorAttendanceController::class, 'store'])->name('attendance.store');
            Route::get('/attendance-sessions/{session}', [InstructorAttendanceController::class, 'show'])->name('attendance.show');
            Route::match(['put', 'patch'], '/attendance-sessions/{session}', [InstructorAttendanceController::class, 'update'])->name('attendance.update');
            Route::delete('/attendance-sessions/{session}', [InstructorAttendanceController::class, 'destroy'])->name('attendance.destroy');
            Route::match(['post', 'put', 'patch'], '/attendance-sessions/{session}/mark', [InstructorAttendanceController::class, 'mark'])->name('attendance.mark');
        });

        // Gradebook and course grades.
        Route::middleware('permission:manage_gradebook')->group(function () {
            Route::get('/courses/{course}/gradebook', [InstructorGradebookController::class, 'show'])->name('gradebook.show');
            Route::match(['post', 'put', 'patch'], '/courses/{course}/gradebook/{enrollment}', [InstructorGradebookController::class, 'saveGrade'])->name('gradebook.store');
        });

        // Course resources and downloads.
        Route::middleware('permission:upload_resources')->group(function () {
            Route::get('/courses/{course}/resources', [InstructorResourceController::class, 'index'])->name('resources.index');
            Route::post('/courses/{course}/resources', [InstructorResourceController::class, 'store'])->name('resources.store');
            Route::delete('/resources/{resource}', [InstructorResourceController::class, 'destroy'])->name('resources.destroy');
            Route::get('/resources/{resource}/download', [InstructorResourceController::class, 'download'])->name('resources.download');
        });

        // Weekly class schedules.
        Route::middleware('permission:manage_schedules')->group(function () {
            Route::get('/courses/{course}/schedules', [InstructorScheduleController::class, 'index'])->name('schedules.index');
            Route::post('/courses/{course}/schedules', [InstructorScheduleController::class, 'store'])->name('schedules.store');
            Route::match(['put', 'patch'], '/schedules/{schedule}', [InstructorScheduleController::class, 'update'])->name('schedules.update');
            Route::delete('/schedules/{schedule}', [InstructorScheduleController::class, 'destroy'])->name('schedules.destroy');
        });

        // Course announcements.
        Route::middleware('permission:manage_announcements')->group(function () {
            Route::get('/announcements', [InstructorAnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/courses/{course}/announcements', [InstructorAnnouncementController::class, 'store'])->name('announcements.store');
            Route::match(['put', 'patch'], '/announcements/{announcement}', [InstructorAnnouncementController::class, 'update'])->name('announcements.update');
            Route::delete('/announcements/{announcement}', [InstructorAnnouncementController::class, 'destroy'])->name('announcements.destroy');
        });

        // Lesson prerequisites.
        Route::middleware('permission:manage_curriculum')->group(function () {
            Route::get('/lessons/{lesson}/prerequisites', [InstructorPrerequisiteController::class, 'index'])->name('prerequisites.index');
            Route::match(['put', 'post', 'patch'], '/lessons/{lesson}/prerequisites', [InstructorPrerequisiteController::class, 'sync'])->name('prerequisites.sync');
        });
    });

    // Student enrollment, learning, notes and discussions (ownership enforced by policies).
    Route::middleware('role:student')->group(function () {
        Route::post('/courses/{course}/enroll', [EnrollmentController::class, 'store'])->name('api.v1.courses.enroll');

        // Paid course commerce: checkout, coupons and order history.
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('api.v1.checkout.store');

        Route::prefix('/student')->name('api.v1.student.')->group(function () {
            Route::get('/enrollments', [EnrollmentController::class, 'index'])->name('enrollments.index');
            Route::get('/enrollments/{enrollment}', [EnrollmentController::class, 'show'])->name('enrollments.show');
            Route::get('/dashboard', [StudentDashboardController::class, 'show'])->name('dashboard.show');
            Route::get('/recommendations', [StudentRecommendationController::class, 'index'])
                ->name('recommendations.index');

            Route::post('/coupons/validate', [CheckoutController::class, 'validateCoupon'])->name('coupons.validate');
            Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
            Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

            Route::get('/courses/{course}/content', [LearningController::class, 'content'])->name('courses.content');
            Route::get('/courses/{course}/progress', [LearningController::class, 'progress'])->name('courses.progress');
            Route::post('/lessons/{lesson}/complete', [LearningController::class, 'complete'])->name('lessons.complete');
            Route::delete('/lessons/{lesson}/complete', [LearningController::class, 'uncomplete'])->name('lessons.uncomplete');

            Route::get('/lessons/{lesson}/notes', [LessonNoteController::class, 'index'])->name('lessons.notes.index');
            Route::post('/lessons/{lesson}/notes', [LessonNoteController::class, 'store'])->name('lessons.notes.store');
            Route::put('/notes/{note}', [LessonNoteController::class, 'update'])->name('notes.update');
            Route::delete('/notes/{note}', [LessonNoteController::class, 'destroy'])->name('notes.destroy');

            Route::get('/courses/{course}/discussions', [DiscussionController::class, 'index'])->name('courses.discussions.index');
            Route::post('/courses/{course}/discussions', [DiscussionController::class, 'store'])->name('courses.discussions.store');
            Route::put('/discussions/{discussion}', [DiscussionController::class, 'update'])->name('discussions.update');
            Route::delete('/discussions/{discussion}', [DiscussionController::class, 'destroy'])->name('discussions.destroy');

            // Enrolled-student course reviews.
            Route::post('/courses/{course}/reviews', [CourseReviewController::class, 'store'])->name('courses.reviews.store');
            Route::put('/reviews/{review}', [CourseReviewController::class, 'update'])->name('reviews.update');
            Route::delete('/reviews/{review}', [CourseReviewController::class, 'destroy'])->name('reviews.destroy');

            // Enrolled-student course questions.
            Route::post('/courses/{course}/questions', [CourseQuestionController::class, 'store'])->name('courses.questions.store');
            Route::put('/questions/{question}', [CourseQuestionController::class, 'update'])->name('questions.update');
            Route::delete('/questions/{question}', [CourseQuestionController::class, 'destroy'])->name('questions.destroy');

            // Student certificates, view and PDF download.
            Route::get('/certificates', [CertificateController::class, 'index'])->name('certificates.index');
            Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])->name('certificates.show');
            Route::get('/certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');

            // Academic workspace, timetable, calendar, performance, attendance and announcements.
            Route::middleware('permission:view_academics')->group(function () {
                Route::get('/academics/workspace', [StudentAcademicController::class, 'workspace'])->name('academics.workspace');
                Route::get('/academics/timetable', [StudentAcademicController::class, 'timetable'])->name('academics.timetable');
                Route::get('/academics/calendar', [StudentAcademicController::class, 'calendar'])->name('academics.calendar');
                Route::get('/academics/attendance', [StudentAcademicController::class, 'attendance'])->name('academics.attendance');
                Route::get('/academics/announcements', [StudentAcademicController::class, 'announcements'])->name('academics.announcements');

                Route::get('/assignments', [StudentAssignmentController::class, 'index'])->name('assignments.index');
                Route::get('/assignments/{assignment}', [StudentAssignmentController::class, 'show'])->name('assignments.show');
                Route::get('/assignments/{assignment}/attachment', [StudentAssignmentController::class, 'attachment'])->name('assignments.attachment');
                Route::get('/submissions/{submission}/file', [StudentAssignmentController::class, 'submissionFile'])->name('submissions.file');

                Route::get('/assessments', [StudentAssessmentController::class, 'index'])->name('assessments.index');
                Route::get('/assessments/{assessment}', [StudentAssessmentController::class, 'show'])->name('assessments.show');

                Route::get('/resources', [StudentResourceController::class, 'index'])->name('resources.index');
                Route::get('/resources/{resource}/download', [StudentResourceController::class, 'download'])->name('resources.download');
            });
            Route::middleware('permission:view_grades')->group(function () {
                Route::get('/academics/performance', [StudentAcademicController::class, 'performance'])->name('academics.performance');
            });
            Route::middleware('permission:submit_assignments')->group(function () {
                Route::post('/assignments/{assignment}/submit', [StudentAssignmentController::class, 'submit'])->name('assignments.submit');
            });
            Route::middleware('permission:take_assessments')->group(function () {
                Route::post('/assessments/{assessment}/attempts', [StudentAssessmentController::class, 'startAttempt'])->name('assessments.attempts.start');
                Route::get('/attempts/{attempt}', [StudentAssessmentController::class, 'showAttempt'])->name('attempts.show');
                Route::match(['post', 'put', 'patch'], '/attempts/{attempt}/answers', [StudentAssessmentController::class, 'saveAnswer'])->name('attempts.answers.save');
                Route::post('/attempts/{attempt}/submit', [StudentAssessmentController::class, 'submitAttempt'])->name('attempts.submit');
            });
        });
    });
});
