<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    private function withGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders();
    }

    private function course(User $instructor, array $attributes = []): Course
    {
        return Course::factory()->published()->free()->for($instructor, 'instructor')->create(array_merge([
            'title' => 'Review Course',
        ], $attributes));
    }

    private function enroll(User $student, Course $course): Enrollment
    {
        return Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();
    }

    private function postReview(User $student, Course $course, array $payload): TestResponse
    {
        return $this->withUser($student)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/reviews',
            $payload
        );
    }

    public function test_public_reviews_listing_returns_only_published_course_reviews_and_server_side_summary(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = $this->course($instructor);
        $draft = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();

        $alice = User::factory()->student()->create(['name' => 'Alice Student']);
        $bob = User::factory()->student()->create(['name' => 'Bob Student']);
        $this->enroll($alice, $course);
        $this->enroll($bob, $course);

        $first = $this->postReview($alice, $course, [
            'rating' => 5,
            'content' => '  Excellent course structure.  ',
        ]);
        $first->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Review created successfully.')
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.content', 'Excellent course structure.')
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.author.name', 'Alice Student')
            ->assertJsonPath('data.canEdit', true);

        $firstId = $first->json('data.id');
        $this->assertIsString($firstId);
        $this->assertSame(26, strlen($firstId));

        $this->postReview($bob, $course, [
            'rating' => 4,
            'content' => 'Good practical lessons.',
        ])->assertStatus(201);

        $listing = $this->withGuest()->getJson('/api/v1/courses/'.$course->public_id.'/reviews');
        $listing->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course reviews retrieved successfully.')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.summary.averageRating', 4.5)
            ->assertJsonPath('data.summary.reviewsCount', 2)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.canEdit', false)
            ->assertJsonMissingPath('data.items.0.author.email');

        $this->assertStringNotContainsString($alice->email, $listing->getContent());
        $this->assertStringNotContainsString($bob->email, $listing->getContent());

        // Signed-in owner sees edit flags on their own review only.
        $owned = $this->withUser($bob)->getJson('/api/v1/courses/'.$course->public_id.'/reviews');
        $owned->assertOk();
        $flags = collect($owned->json('data.items'))->pluck('canEdit', 'author.name')->all();
        $this->assertTrue($flags['Bob Student']);
        $this->assertFalse($flags['Alice Student']);

        // Stored course aggregates and public course payload are synchronized.
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'rating_average' => 4.5,
            'reviews_count' => 2,
        ]);
        $this->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.ratingAverage', 4.5)
            ->assertJsonPath('data.reviewsCount', 2);

        // Draft course reviews are not publicly exposed.
        $this->getJson('/api/v1/courses/'.$draft->public_id.'/reviews')->assertStatus(404);
    }

    public function test_review_creation_requires_an_enrolled_student_on_a_published_course(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $outsider = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();
        $course = $this->course($instructor);
        $this->enroll($student, $course);

        $draft = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $this->enroll($student, $draft);

        $payload = ['rating' => 5, 'content' => 'Great course.'];

        $this->withGuest()->postJson('/api/v1/student/courses/'.$course->public_id.'/reviews', $payload)
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->withUser($instructor)->postJson('/api/v1/student/courses/'.$course->public_id.'/reviews', $payload)
            ->assertStatus(403);
        $this->withUser($admin)->postJson('/api/v1/student/courses/'.$course->public_id.'/reviews', $payload)
            ->assertStatus(403);

        $this->postReview($outsider, $course, $payload)->assertStatus(403);
        $this->postReview($student, $draft, $payload)->assertStatus(404);

        $this->assertDatabaseCount('course_reviews', 0);
    }

    public function test_review_validation_and_uniqueness_are_enforced_server_side(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->course($instructor);
        $this->enroll($student, $course);

        foreach ([
            ['rating' => 0, 'content' => 'Too low.'],
            ['rating' => 6, 'content' => 'Too high.'],
            ['rating' => 'five', 'content' => 'Not numeric.'],
            ['rating' => 4.5, 'content' => 'Not an integer.'],
            ['rating' => 4, 'content' => '   '],
            ['rating' => 4],
            ['content' => 'Missing rating.'],
            ['rating' => 4, 'content' => str_repeat('a', 5001)],
        ] as $invalid) {
            $this->postReview($student, $course, $invalid)
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('data', null);
        }

        $this->assertDatabaseCount('course_reviews', 0);

        $created = $this->postReview($student, $course, [
            'rating' => 5,
            'content' => 'Loved it.',
            'user_id' => $student->id + 100,
            'course_id' => 999,
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.author.name', $student->name);

        $review = CourseReview::query()->firstOrFail();
        $this->assertSame($student->id, (int) $review->user_id);
        $this->assertSame($course->id, (int) $review->course_id);

        // One review per student per course through the API.
        $this->postReview($student, $course, ['rating' => 4, 'content' => 'Second attempt.'])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You have already reviewed this course.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('course_reviews', 1);

        // A different student can review the same course.
        $other = User::factory()->student()->create();
        $this->enroll($other, $course);
        $this->postReview($other, $course, ['rating' => 3, 'content' => 'It was okay.'])
            ->assertStatus(201);
        $this->assertDatabaseCount('course_reviews', 2);

        // The database unique index independently prevents duplicate rows.
        $duplicate = new CourseReview();
        $duplicate->course_id = $course->id;
        $duplicate->user_id = $student->id;
        $duplicate->rating = 5;
        $duplicate->content = 'Direct duplicate row.';

        try {
            $duplicate->save();
            $this->fail('Expected the database unique review constraint to reject a duplicate.');
        } catch (QueryException) {
            $this->assertDatabaseCount('course_reviews', 2);
        }
    }

    public function test_only_the_owner_can_update_or_delete_a_review_and_aggregates_recalculate(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = $this->course($instructor);
        $alice = User::factory()->student()->create(['name' => 'Alice']);
        $bob = User::factory()->student()->create(['name' => 'Bob']);
        $this->enroll($alice, $course);
        $this->enroll($bob, $course);

        $aliceReview = $this->postReview($alice, $course, ['rating' => 5, 'content' => 'First content'])
            ->assertStatus(201)
            ->json('data');
        $bobReview = $this->postReview($bob, $course, ['rating' => 3, 'content' => 'Second content'])
            ->assertStatus(201)
            ->json('data');

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'rating_average' => 4.0,
            'reviews_count' => 2,
        ]);

        // Unauthenticated updates are rejected.
        $this->withGuest()->putJson('/api/v1/student/reviews/'.$aliceReview['id'], ['rating' => 4])
            ->assertStatus(401);

        // Another student, the instructor and an admin cannot modify Alice's review.
        $this->withUser($bob)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], ['rating' => 1])
            ->assertStatus(403);
        $this->withUser($instructor)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], ['rating' => 1])
            ->assertStatus(403);
        $admin = User::factory()->admin()->create();
        $this->withUser($admin)->deleteJson('/api/v1/student/reviews/'.$aliceReview['id'])
            ->assertStatus(403);

        // Owner validation failures leave the record intact.
        $this->withUser($alice)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], ['rating' => 6])
            ->assertStatus(422);
        $this->withUser($alice)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], ['content' => ''])
            ->assertStatus(422);
        $this->assertDatabaseHas('course_reviews', [
            'id' => CourseReview::where('public_id', $aliceReview['id'])->value('id'),
            'rating' => 5,
            'content' => 'First content',
        ]);

        // Owner can update one or both fields; aggregate is recalculated.
        $updated = $this->withUser($alice)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], [
            'rating' => 4,
            'content' => '  Updated content  ',
        ]);
        $updated->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Review updated successfully.')
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.content', 'Updated content')
            ->assertJsonPath('data.canEdit', true);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'rating_average' => 3.5,
            'reviews_count' => 2,
        ]);

        $contentOnly = $this->withUser($alice)->putJson('/api/v1/student/reviews/'.$aliceReview['id'], [
            'content' => 'Content only edit',
        ]);
        $contentOnly->assertOk()
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.content', 'Content only edit');

        // Unknown review identifiers return the standard 404 envelope.
        $this->withUser($alice)->putJson('/api/v1/student/reviews/01ARZ3NDEKTSV4RRFFQ69G5FAV', ['rating' => 4])
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        // Another student cannot delete the review.
        $this->withUser($bob)->deleteJson('/api/v1/student/reviews/'.$aliceReview['id'])
            ->assertStatus(403);
        $this->assertDatabaseCount('course_reviews', 2);

        // Owner deletes; rating drops to the remaining review and count decrements.
        $this->withUser($alice)->deleteJson('/api/v1/student/reviews/'.$aliceReview['id'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Review deleted successfully.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('course_reviews', 1);
        $this->assertDatabaseHas('course_reviews', [
            'public_id' => $bobReview['id'],
        ]);
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'rating_average' => 3.0,
            'reviews_count' => 1,
        ]);

        // Removing the final review resets aggregates to zero.
        $this->withUser($bob)->deleteJson('/api/v1/student/reviews/'.$bobReview['id'])
            ->assertOk();
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'rating_average' => 0.0,
            'reviews_count' => 0,
        ]);

        $this->withGuest()->getJson('/api/v1/courses/'.$course->public_id.'/reviews')
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.summary.averageRating', 0)
            ->assertJsonPath('data.summary.reviewsCount', 0);
    }
}
