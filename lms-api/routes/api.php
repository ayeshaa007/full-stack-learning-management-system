<?php

use App\Http\Controllers\Api\V1\AdminCategoryController;
use App\Http\Controllers\Api\V1\AdminCourseController;
use App\Http\Controllers\Api\V1\AdminDashboardController;
use App\Http\Controllers\Api\V1\AdminOrderController;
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
use App\Http\Controllers\Api\V1\InstructorCourseController;
use App\Http\Controllers\Api\V1\InstructorLessonController;
use App\Http\Controllers\Api\V1\InstructorModuleController;
use App\Http\Controllers\Api\V1\InstructorQuestionController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LessonNoteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SearchSuggestionController;
use App\Http\Controllers\Api\V1\StudentDashboardController;
use App\Http\Controllers\Api\V1\StudentRecommendationController;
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
    });

    // Instructor course, module, and lesson management (ownership enforced by policies).
    Route::middleware('role:instructor')->prefix('/instructor')->name('api.v1.instructor.')->group(function () {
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
        });
    });
});
