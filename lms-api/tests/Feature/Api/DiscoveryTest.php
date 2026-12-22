<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiscoveryTest extends TestCase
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

    private function publish(
        Category $category,
        User $instructor,
        array $attributes = [],
    ): Course {
        return Course::factory()->published()->for($category)->for($instructor, 'instructor')->create($attributes);
    }

    public function test_search_matches_title_description_instructor_and_category_on_published_courses_only(): void
    {
        $web = Category::factory()->create(['name' => 'Web Development', 'slug' => 'web-development']);
        $database = Category::factory()->create(['name' => 'Database', 'slug' => 'database']);
        $alice = User::factory()->instructor()->create(['name' => 'Alice Instructor']);
        $bob = User::factory()->instructor()->create(['name' => 'Bob Instructor']);

        $titleMatch = $this->publish($web, $bob, [
            'title' => 'Laravel Masterclass',
            'description' => 'Build modern applications.',
        ]);
        $descriptionMatch = $this->publish($web, $bob, [
            'title' => 'Backend Engineering',
            'description' => 'Deep dive into Laravel queues and jobs.',
        ]);
        $instructorMatch = $this->publish($web, $alice, [
            'title' => 'API Design',
            'description' => 'REST and HTTP fundamentals.',
        ]);
        $categoryMatch = $this->publish($database, $bob, [
            'title' => 'SQL Tuning',
            'description' => 'Indexes and query plans.',
        ]);
        $draft = Course::factory()->draft()->for($web)->for($alice, 'instructor')->create([
            'title' => 'Laravel Draft Secrets',
            'description' => 'Laravel content that must stay private.',
        ]);

        $laravel = $this->getJson('/api/v1/courses?search=Laravel');
        $laravel->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Courses retrieved successfully.')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $titleMatch->public_id)
            ->assertJsonPath('data.items.1.id', $descriptionMatch->public_id)
            ->assertJsonPath('data.pagination.total', 2);
        $this->assertStringNotContainsString($draft->public_id, $laravel->getContent());
        $this->assertStringNotContainsString('Laravel Draft Secrets', $laravel->getContent());

        // Instructor name search.
        $this->getJson('/api/v1/courses?search=Alice')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $instructorMatch->public_id);

        // Category name/slug search.
        $this->getJson('/api/v1/courses?search=Database')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $categoryMatch->public_id);

        // Description-only search.
        $this->getJson('/api/v1/courses?search=queues')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id);

        // Search term with surrounding whitespace is trimmed.
        $this->getJson('/api/v1/courses?search=%20%20queues%20%20')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id);
    }

    public function test_catalog_filters_cover_category_level_price_free_paid_rating_and_combinations(): void
    {
        $web = Category::factory()->create(['name' => 'Web Development', 'slug' => 'web-development']);
        $db = Category::factory()->create(['name' => 'Database', 'slug' => 'database']);
        $instructor = User::factory()->instructor()->create();

        $freeBeginner = $this->publish($web, $instructor, [
            'title' => 'Free Beginner Web',
            'level' => 'Beginner',
            'price_cents' => 0,
            'rating_average' => 4.8,
            'reviews_count' => 10,
        ]);
        $paidIntermediate = $this->publish($web, $instructor, [
            'title' => 'Paid Intermediate Web',
            'level' => 'Intermediate',
            'price_cents' => 2000,
            'rating_average' => 4.2,
            'reviews_count' => 5,
        ]);
        $paidAdvanced = $this->publish($db, $instructor, [
            'title' => 'Paid Advanced Database',
            'level' => 'Advanced',
            'price_cents' => 5000,
            'rating_average' => 3.0,
            'reviews_count' => 2,
        ]);
        $unreviewedFree = $this->publish($db, $instructor, [
            'title' => 'Unreviewed Free Database',
            'level' => 'Beginner',
            'price_cents' => 0,
            'rating_average' => 0,
            'reviews_count' => 0,
        ]);
        $draft = Course::factory()->draft()->for($web)->for($instructor, 'instructor')->create([
            'title' => 'Draft Paid Web',
            'level' => 'Beginner',
            'price_cents' => 2000,
            'rating_average' => 5.0,
            'reviews_count' => 50,
        ]);

        $this->getJson('/api/v1/courses?category=web-development')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->getJson('/api/v1/courses?categories[]=database')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->getJson('/api/v1/courses?level=Beginner')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->getJson('/api/v1/courses?levels[]=Intermediate&levels[]=Advanced')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->getJson('/api/v1/courses?min_price=2000&max_price=3000')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $paidIntermediate->public_id);

        $this->getJson('/api/v1/courses?price_type=free&sort=title_asc')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $freeBeginner->public_id)
            ->assertJsonPath('data.items.1.id', $unreviewedFree->public_id);

        $this->getJson('/api/v1/courses?price_type=paid&sort=price_asc')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $paidIntermediate->public_id)
            ->assertJsonPath('data.items.1.id', $paidAdvanced->public_id);

        $this->getJson('/api/v1/courses?min_rating=4&sort=rating')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $freeBeginner->public_id)
            ->assertJsonPath('data.items.1.id', $paidIntermediate->public_id);

        $this->getJson('/api/v1/courses?min_rating=4.5')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $freeBeginner->public_id);

        $this->getJson('/api/v1/courses?min_rating=5')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // Combined filters and excluded draft.
        $combined = $this->getJson(
            '/api/v1/courses?categories[]=web-development&level=Intermediate&price_type=paid&min_rating=4&max_price=2500'
        );
        $combined->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $paidIntermediate->public_id);
        $this->assertStringNotContainsString($draft->public_id, $combined->getContent());
    }

    public function test_catalog_sorts_by_relevance_newest_rating_popularity_price_and_defaults(): void
    {
        $category = Category::factory()->create(['name' => 'Programming', 'slug' => 'programming']);
        $instructor = User::factory()->instructor()->create();

        $descriptionMatch = $this->publish($category, $instructor, [
            'title' => 'Data Science Foundations',
            'description' => 'Use Python for analytics.',
            'price_cents' => 5000,
            'rating_average' => 5.0,
            'reviews_count' => 50,
            'published_at' => now()->subDays(1),
        ]);
        $titleContains = $this->publish($category, $instructor, [
            'title' => 'Advanced Python Patterns',
            'description' => 'Write maintainable code.',
            'price_cents' => 2000,
            'rating_average' => 4.5,
            'reviews_count' => 20,
            'published_at' => now()->subDays(2),
        ]);
        $titlePrefix = $this->publish($category, $instructor, [
            'title' => 'Python Basics',
            'description' => 'Start coding.',
            'price_cents' => 1000,
            'rating_average' => 3.0,
            'reviews_count' => 1,
            'published_at' => now()->subDays(3),
        ]);
        $other = $this->publish($category, $instructor, [
            'title' => 'JavaScript Essentials',
            'description' => 'Browser scripting.',
            'price_cents' => 3000,
            'rating_average' => 4.0,
            'reviews_count' => 30,
            'published_at' => now()->subDays(4),
        ]);
        $draft = Course::factory()->draft()->for($category)->for($instructor, 'instructor')->create([
            'title' => 'Python Draft',
            'description' => 'Python hidden.',
            'rating_average' => 5.0,
            'reviews_count' => 99,
            'published_at' => now(),
        ]);

        // Relevance: title prefix, then title contains, then description match.
        $this->getJson('/api/v1/courses?search=Python&sort=relevance')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.id', $titlePrefix->public_id)
            ->assertJsonPath('data.items.1.id', $titleContains->public_id)
            ->assertJsonPath('data.items.2.id', $descriptionMatch->public_id);

        // Relevance is the default when a search term is present.
        $this->getJson('/api/v1/courses?search=Python')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $titlePrefix->public_id);

        // Newest sort.
        $this->getJson('/api/v1/courses?sort=newest')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id)
            ->assertJsonPath('data.items.1.id', $titleContains->public_id)
            ->assertJsonPath('data.items.2.id', $titlePrefix->public_id)
            ->assertJsonPath('data.items.3.id', $other->public_id);

        // Default without search remains newest/latest.
        $this->getJson('/api/v1/courses')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id);

        // Rating sort.
        $this->getJson('/api/v1/courses?sort=rating')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id)
            ->assertJsonPath('data.items.1.id', $titleContains->public_id)
            ->assertJsonPath('data.items.2.id', $other->public_id)
            ->assertJsonPath('data.items.3.id', $titlePrefix->public_id);

        // Price sorts.
        $this->getJson('/api/v1/courses?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $titlePrefix->public_id)
            ->assertJsonPath('data.items.3.id', $descriptionMatch->public_id);

        $this->getJson('/api/v1/courses?sort=price_desc')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $descriptionMatch->public_id)
            ->assertJsonPath('data.items.3.id', $titlePrefix->public_id);

        // Popularity uses real persisted enrollment counts. The draft has
        // extra enrollments but must remain excluded from public discovery.
        $enroll = function (Course $course, int $count): void {
            for ($i = 0; $i < $count; $i++) {
                Enrollment::factory()->create([
                    'user_id' => User::factory()->student()->create()->id,
                    'course_id' => $course->id,
                ]);
            }
        };
        $enroll($titlePrefix, 3);
        $enroll($other, 2);
        $enroll($titleContains, 1);
        $enroll($descriptionMatch, 0);
        $enroll($draft, 10);

        $popular = $this->getJson('/api/v1/courses?sort=popularity');
        $popular->assertOk()
            ->assertJsonCount(4, 'data.items')
            ->assertJsonPath('data.items.0.id', $titlePrefix->public_id)
            ->assertJsonPath('data.items.1.id', $other->public_id)
            ->assertJsonPath('data.items.2.id', $titleContains->public_id)
            ->assertJsonPath('data.items.3.id', $descriptionMatch->public_id);
        $this->assertStringNotContainsString($draft->public_id, $popular->getContent());
    }

    public function test_search_suggestions_are_based_on_actual_published_courses_and_categories(): void
    {
        $laravelCategory = Category::factory()->create(['name' => 'Laravel Web', 'slug' => 'laravel-web']);
        $emptyCategory = Category::factory()->create(['name' => 'Laravel Empty', 'slug' => 'laravel-empty']);
        $draftOnlyCategory = Category::factory()->create(['name' => 'Laravel Drafts', 'slug' => 'laravel-drafts']);
        $instructor = User::factory()->instructor()->create();

        $bootcamp = $this->publish($laravelCategory, $instructor, ['title' => 'Laravel Bootcamp']);
        $api = $this->publish($laravelCategory, $instructor, ['title' => 'Laravel API Development']);
        $other = $this->publish(Category::factory()->create(['name' => 'Design', 'slug' => 'design']), $instructor, [
            'title' => 'UI Design Systems',
        ]);
        $draft = Course::factory()->draft()->for($draftOnlyCategory)->for($instructor, 'instructor')->create([
            'title' => 'Laravel Draft Course',
        ]);

        $response = $this->getJson('/api/v1/search/suggestions?q=Laravel&limit=5');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Search suggestions retrieved successfully.')
            ->assertJsonPath('data.query', 'Laravel');
        $this->assertLessThanOrEqual(5, count($response->json('data.suggestions')));

        $suggestions = collect($response->json('data.suggestions'));
        $courseItems = $suggestions->where('type', 'course');
        $categoryItems = $suggestions->where('type', 'category');

        $this->assertTrue($courseItems->contains(fn (array $item) => $item['label'] === 'Laravel Bootcamp' && $item['courseId'] === $bootcamp->public_id));
        $this->assertTrue($courseItems->contains(fn (array $item) => $item['label'] === 'Laravel API Development' && $item['courseId'] === $api->public_id));
        $this->assertFalse($courseItems->contains(fn (array $item) => $item['label'] === 'UI Design Systems'));
        $this->assertFalse($courseItems->contains(fn (array $item) => $item['label'] === 'Laravel Draft Course'));
        $this->assertTrue($categoryItems->contains(fn (array $item) => $item['label'] === 'Laravel Web' && $item['slug'] === 'laravel-web'));
        $this->assertFalse($categoryItems->contains(fn (array $item) => $item['label'] === 'Laravel Empty'));
        $this->assertFalse($categoryItems->contains(fn (array $item) => $item['label'] === 'Laravel Drafts'));
        $this->assertStringNotContainsString($draft->public_id, $response->getContent());
        $this->assertStringNotContainsString($emptyCategory->slug, $response->getContent());
        $this->assertStringNotContainsString($other->public_id, $response->getContent());

        foreach ($suggestions as $item) {
            if ($item['type'] === 'course') {
                $this->assertSame(['type', 'label', 'value', 'courseId'], array_keys($item));
            } else {
                $this->assertSame(['type', 'label', 'value', 'slug'], array_keys($item));
            }
        }

        // Limit is respected and blank queries return no suggestions.
        $this->getJson('/api/v1/search/suggestions?q=Laravel&limit=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.suggestions');

        $this->getJson('/api/v1/search/suggestions?q=')
            ->assertOk()
            ->assertJsonCount(0, 'data.suggestions');

        $this->getJson('/api/v1/search/suggestions')
            ->assertOk()
            ->assertJsonCount(0, 'data.suggestions');
    }

    public function test_related_courses_rank_by_shared_attributes_and_only_expose_published_courses(): void
    {
        $web = Category::factory()->create(['name' => 'Web', 'slug' => 'web']);
        $design = Category::factory()->create(['name' => 'Design', 'slug' => 'design']);
        $alice = User::factory()->instructor()->create(['name' => 'Alice Instructor', 'email' => 'alice@example.com']);
        $bob = User::factory()->instructor()->create(['name' => 'Bob Instructor', 'email' => 'bob@example.com']);

        $source = $this->publish($web, $alice, [
            'title' => 'Source Course',
            'level' => 'Beginner',
        ]);

        $best = $this->publish($web, $alice, ['title' => 'Same Category Level Instructor', 'level' => 'Beginner']);
        $sameCategoryLevel = $this->publish($web, $bob, ['title' => 'Same Category Level', 'level' => 'Beginner']);
        $sameCategory = $this->publish($web, $bob, ['title' => 'Same Category Only', 'level' => 'Advanced']);
        $sameLevelInstructor = $this->publish($design, $alice, ['title' => 'Same Level Instructor', 'level' => 'Beginner']);
        $unrelated = $this->publish($design, $bob, ['title' => 'Unrelated Advanced', 'level' => 'Advanced']);
        $draft = Course::factory()->draft()->for($web)->for($alice, 'instructor')->create([
            'title' => 'Draft Perfect Match',
            'level' => 'Beginner',
        ]);

        $response = $this->getJson('/api/v1/courses/'.$source->public_id.'/related?limit=6');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Related courses retrieved successfully.')
            ->assertJsonPath('data.courseId', $source->public_id)
            ->assertJsonPath('data.total', 5)
            ->assertJsonCount(5, 'data.items')
            ->assertJsonPath('data.items.0.id', $best->public_id)
            ->assertJsonPath('data.items.1.id', $sameCategoryLevel->public_id)
            ->assertJsonPath('data.items.2.id', $sameCategory->public_id)
            ->assertJsonPath('data.items.3.id', $sameLevelInstructor->public_id)
            ->assertJsonPath('data.items.4.id', $unrelated->public_id);

        $items = collect($response->json('data.items'));
        $byId = $items->keyBy('id');
        $this->assertSame(['sameCategory', 'sameLevel', 'sameInstructor'], $byId[$best->public_id]['matchReasons']);
        $this->assertSame(['sameCategory', 'sameLevel'], $byId[$sameCategoryLevel->public_id]['matchReasons']);
        $this->assertSame(['sameCategory'], $byId[$sameCategory->public_id]['matchReasons']);
        $this->assertSame(['sameLevel', 'sameInstructor'], $byId[$sameLevelInstructor->public_id]['matchReasons']);
        $this->assertArrayNotHasKey('matchReasons', $byId[$unrelated->public_id]);

        $this->assertNotContains($source->public_id, $items->pluck('id')->all());
        $this->assertStringNotContainsString($draft->public_id, $response->getContent());
        $this->assertStringNotContainsString('alice@example.com', $response->getContent());
        $this->assertStringNotContainsString('bob@example.com', $response->getContent());
        $this->assertArrayNotHasKey('instructor_id', $items[0]);

        // Limit controls the number of related items.
        $this->getJson('/api/v1/courses/'.$source->public_id.'/related?limit=2')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.items.0.id', $best->public_id)
            ->assertJsonPath('data.items.1.id', $sameCategoryLevel->public_id);

        // Draft courses do not have a public related endpoint.
        $this->getJson('/api/v1/courses/'.$draft->public_id.'/related')
            ->assertStatus(404)
            ->assertJson(['success' => false, 'message' => 'Resource not found.', 'data' => null]);
    }

    public function test_related_courses_returns_an_empty_list_when_no_other_published_course_exists(): void
    {
        $course = $this->publish(Category::factory()->create(), User::factory()->instructor()->create(), [
            'title' => 'Only Published Course',
        ]);
        $draft = Course::factory()->draft()->for($course->category)->for($course->instructor, 'instructor')->create([
            'title' => 'Only Draft Course',
        ]);

        $this->getJson('/api/v1/courses/'.$course->public_id.'/related')
            ->assertOk()
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.total', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_student_recommendations_require_an_authenticated_student(): void
    {
        $student = User::factory()->student()->create();
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();

        $this->withGuest()->getJson('/api/v1/student/recommendations')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        $this->withUser($instructor)->getJson('/api/v1/student/recommendations')
            ->assertStatus(403)
            ->assertJson(['success' => false, 'data' => null]);

        $this->withUser($admin)->getJson('/api/v1/student/recommendations')
            ->assertStatus(403)
            ->assertJson(['success' => false, 'data' => null]);

        $this->withUser($student)->getJson('/api/v1/student/recommendations')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course recommendations retrieved successfully.');
    }

    public function test_student_without_activity_receives_explicit_general_recommendations(): void
    {
        $student = User::factory()->student()->create(['name' => 'Unenrolled Student', 'email' => 'student@example.com']);
        $otherStudent = User::factory()->student()->create(['name' => 'Other Student', 'email' => 'other@example.com']);
        $category = Category::factory()->create();
        $instructor = User::factory()->instructor()->create();

        $mostPopular = $this->publish($category, $instructor, [
            'title' => 'Most Popular Course',
            'rating_average' => 2.0,
            'reviews_count' => 1,
        ]);
        $second = $this->publish($category, $instructor, [
            'title' => 'Second Course',
            'rating_average' => 5.0,
            'reviews_count' => 10,
        ]);
        $newest = $this->publish($category, $instructor, [
            'title' => 'Newest Course',
            'rating_average' => 5.0,
            'reviews_count' => 10,
        ]);
        $draft = Course::factory()->draft()->for($category)->for($instructor, 'instructor')->create([
            'title' => 'Draft With Fake Popularity',
        ]);

        $students = User::factory()->student()->count(3)->create();
        // Two real enrollments on the most popular course, one on the second.
        Enrollment::factory()->create(['user_id' => $students[0]->id, 'course_id' => $mostPopular->id]);
        Enrollment::factory()->create(['user_id' => $students[1]->id, 'course_id' => $mostPopular->id]);
        Enrollment::factory()->create(['user_id' => $students[2]->id, 'course_id' => $second->id]);
        // Enrollments on a draft are counted only for that draft and never exposed.
        for ($i = 0; $i < 5; $i++) {
            Enrollment::factory()->create([
                'user_id' => User::factory()->student()->create()->id,
                'course_id' => $draft->id,
            ]);
        }

        $response = $this->withUser($student)->getJson('/api/v1/student/recommendations?limit=2');
        $response->assertOk()
            ->assertJsonPath('data.personalized', false)
            ->assertJsonPath('data.strategy', 'popular')
            ->assertJsonPath('data.signals.enrolledCourses', 0)
            ->assertJsonPath('data.signals.completedLessons', 0)
            ->assertJsonCount(0, 'data.signals.preferredCategories')
            ->assertJsonCount(0, 'data.signals.preferredLevels')
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $mostPopular->public_id)
            ->assertJsonPath('data.items.1.id', $second->public_id);

        $this->assertSame(['popular'], $response->json('data.items.0.matchReasons'));
        $this->assertNotSame($newest->public_id, $response->json('data.items.0.id'));
        $this->assertStringNotContainsString($draft->public_id, $response->getContent());
        $this->assertStringNotContainsString($otherStudent->email, $response->getContent());
        $this->assertStringNotContainsString($otherStudent->name, $response->getContent());
        $this->assertStringNotContainsString($student->email, $response->getContent());
        $this->assertArrayNotHasKey('enrollmentsCount', $response->json('data.items.0'));
    }

    public function test_student_recommendations_use_only_own_enrollments_and_learning_activity(): void
    {
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $alice = User::factory()->instructor()->create(['name' => 'Alice Instructor']);
        $bob = User::factory()->instructor()->create(['name' => 'Bob Instructor']);
        $carol = User::factory()->instructor()->create(['name' => 'Carol Instructor']);

        $web = Category::factory()->create(['name' => 'Web', 'slug' => 'web']);
        $database = Category::factory()->create(['name' => 'Database', 'slug' => 'database']);
        $design = Category::factory()->create(['name' => 'Design', 'slug' => 'design']);

        $webEnrollmentCourse = $this->publish($web, $alice, ['title' => 'My Web Course', 'level' => 'Beginner']);
        $dbEnrollmentCourse = $this->publish($database, $bob, ['title' => 'My Database Course', 'level' => 'Advanced']);

        $webEnrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $webEnrollmentCourse->id,
        ]);
        $dbEnrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $dbEnrollmentCourse->id,
        ]);

        // Three completed lessons on the Web enrollment (weight 4) versus none
        // on the Database enrollment (weight 1), so Web ranks first.
        $module = CourseModule::factory()->for($webEnrollmentCourse)->create();
        foreach (range(1, 3) as $index) {
            $lesson = Lesson::factory()->for($module, 'module')->create(['position' => $index]);
            LessonCompletion::factory()->create([
                'enrollment_id' => $webEnrollment->id,
                'lesson_id' => $lesson->id,
            ]);
        }

        // Another student's heavy Design activity must not influence this student.
        $otherEnrollmentCourse = Course::factory()->draft()->for($design)->for($carol, 'instructor')->create([
            'title' => 'Other Student Draft Design',
            'level' => 'Intermediate',
        ]);
        $otherEnrollment = Enrollment::factory()->create([
            'user_id' => $otherStudent->id,
            'course_id' => $otherEnrollmentCourse->id,
        ]);
        $otherModule = CourseModule::factory()->for($otherEnrollmentCourse)->create();
        foreach (range(1, 5) as $index) {
            $lesson = Lesson::factory()->for($otherModule, 'module')->create(['position' => $index]);
            LessonCompletion::factory()->create([
                'enrollment_id' => $otherEnrollment->id,
                'lesson_id' => $lesson->id,
            ]);
        }

        $webBeginnerSameInstructor = $this->publish($web, $alice, [
            'title' => 'Recommended Web Beginner',
            'level' => 'Beginner',
            'rating_average' => 1.0,
            'reviews_count' => 1,
        ]);
        $webAdvanced = $this->publish($web, $carol, [
            'title' => 'Recommended Web Advanced',
            'level' => 'Advanced',
            'rating_average' => 5.0,
            'reviews_count' => 20,
        ]);
        $databaseBeginner = $this->publish($database, $bob, [
            'title' => 'Recommended Database Beginner',
            'level' => 'Beginner',
            'rating_average' => 2.0,
            'reviews_count' => 2,
        ]);
        $designHighRated = $this->publish($design, $carol, [
            'title' => 'High Rated Design',
            'level' => 'Beginner',
            'rating_average' => 5.0,
            'reviews_count' => 50,
        ]);
        $unrelated = $this->publish(Category::factory()->create(['name' => 'Other', 'slug' => 'other']), $carol, [
            'title' => 'Unrelated Course',
            'level' => 'Advanced',
        ]);
        $draft = Course::factory()->draft()->for($web)->for($alice, 'instructor')->create([
            'title' => 'Draft Web Match',
            'level' => 'Beginner',
            'rating_average' => 5.0,
            'reviews_count' => 99,
        ]);

        $response = $this->withUser($student)->getJson('/api/v1/student/recommendations?limit=10');
        $response->assertOk()
            ->assertJsonPath('data.personalized', true)
            ->assertJsonPath('data.strategy', 'activity_based')
            ->assertJsonPath('data.signals.enrolledCourses', 2)
            ->assertJsonPath('data.signals.completedLessons', 3)
            ->assertJsonPath('data.signals.preferredCategories', ['Web', 'Database'])
            ->assertJsonPath('data.signals.preferredLevels', ['Beginner', 'Advanced'])
            ->assertJsonPath('data.total', 5)
            ->assertJsonCount(5, 'data.items')
            ->assertJsonPath('data.items.0.id', $webBeginnerSameInstructor->public_id)
            ->assertJsonPath('data.items.1.id', $webAdvanced->public_id)
            ->assertJsonPath('data.items.2.id', $databaseBeginner->public_id)
            ->assertJsonPath('data.items.3.id', $designHighRated->public_id)
            ->assertJsonPath('data.items.4.id', $unrelated->public_id);

        $items = collect($response->json('data.items'));
        $ids = $items->pluck('id')->all();
        $this->assertNotContains($webEnrollmentCourse->public_id, $ids);
        $this->assertNotContains($dbEnrollmentCourse->public_id, $ids);
        $this->assertNotContains($draft->public_id, $ids);
        $this->assertStringNotContainsString($draft->public_id, $response->getContent());
        $this->assertStringNotContainsString($otherStudent->email, $response->getContent());

        $byId = $items->keyBy('id');
        $this->assertSame(
            ['preferredCategory', 'preferredLevel', 'preferredInstructor'],
            $byId[$webBeginnerSameInstructor->public_id]['matchReasons'],
        );
        $this->assertSame(['preferredCategory', 'preferredLevel'], $byId[$webAdvanced->public_id]['matchReasons']);
        $this->assertSame(['preferredCategory', 'preferredLevel', 'preferredInstructor'], $byId[$databaseBeginner->public_id]['matchReasons']);
        $this->assertSame(['preferredLevel'], $byId[$designHighRated->public_id]['matchReasons']);
        $this->assertSame(['preferredLevel'], $byId[$unrelated->public_id]['matchReasons']);

        // Limit returns the top ranked slice.
        $this->withUser($student)->getJson('/api/v1/student/recommendations?limit=2')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $webBeginnerSameInstructor->public_id)
            ->assertJsonPath('data.items.1.id', $webAdvanced->public_id);

        // A student enrolled in every published course gets an honest empty result.
        $everyone = User::factory()->student()->create();
        foreach (Course::query()->where('status', 'published')->get() as $published) {
            Enrollment::factory()->create(['user_id' => $everyone->id, 'course_id' => $published->id]);
        }
        $this->withUser($everyone)->getJson('/api/v1/student/recommendations')
            ->assertOk()
            ->assertJsonPath('data.personalized', false)
            ->assertJsonPath('data.strategy', 'no_unenrolled_courses')
            ->assertJsonPath('data.total', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_discovery_validation_rejects_invalid_parameters(): void
    {
        $invalidCatalogQueries = [
            'min_rating=6',
            'min_rating=-1',
            'min_rating=not-a-number',
            'price_type=monthly',
            'sort=insecure_column',
            'per_page=0',
            'per_page=51',
            'page=0',
            'min_price=500&max_price=100',
        ];

        foreach ($invalidCatalogQueries as $query) {
            $this->getJson('/api/v1/courses?'.$query)
                ->assertStatus(422)
                ->assertJson(['success' => false, 'data' => null]);
        }

        $this->getJson('/api/v1/search/suggestions?limit=0')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);
        $this->getJson('/api/v1/search/suggestions?limit=11')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);
        $this->getJson('/api/v1/search/suggestions?q='.str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $source = $this->publish(Category::factory()->create(), User::factory()->instructor()->create());
        foreach (['limit=0', 'limit=13', 'limit=abc'] as $query) {
            $this->getJson('/api/v1/courses/'.$source->public_id.'/related?'.$query)
                ->assertStatus(422)
                ->assertJson(['success' => false, 'data' => null]);
        }

        $student = User::factory()->student()->create();
        foreach (['limit=0', 'limit=13', 'limit=abc'] as $query) {
            $this->withUser($student)->getJson('/api/v1/student/recommendations?'.$query)
                ->assertStatus(422)
                ->assertJson(['success' => false, 'data' => null]);
        }
    }

    public function test_discovery_endpoints_avoid_n_plus_one_queries_as_result_size_grows(): void
    {
        $category = Category::factory()->create();
        $instructor = User::factory()->instructor()->create();

        $queryCount = function (callable $callback): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $callback();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Related courses: query count must not grow with candidate count.
        $source = $this->publish($category, $instructor, ['title' => 'Related Source']);
        $first = $this->publish($category, $instructor, ['title' => 'Related Candidate 1']);

        $smallRelatedCount = $queryCount(fn () => $this->getJson('/api/v1/courses/'.$source->public_id.'/related?limit=12')->assertOk());

        foreach (range(2, 6) as $index) {
            $this->publish($category, $instructor, ['title' => 'Related Candidate '.$index]);
        }

        $largeRelatedCount = $queryCount(fn () => $this->getJson('/api/v1/courses/'.$source->public_id.'/related?limit=12')
            ->assertOk()
            ->assertJsonCount(6, 'data.items'));

        $this->assertSame($smallRelatedCount, $largeRelatedCount);
        $this->assertLessThanOrEqual(6, $largeRelatedCount);

        // Student recommendations: query count must not grow with candidate count.
        $student = User::factory()->student()->create();
        $enrolled = $this->publish($category, $instructor, ['title' => 'Enrolled Course']);
        Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $enrolled->id]);
        $otherCategory = Category::factory()->create(['name' => 'Second Category', 'slug' => 'second-category']);
        $candidate = $this->publish($otherCategory, $instructor, ['title' => 'Recommendation Candidate 1']);

        $this->withUser($student);
        $smallRecommendationCount = $queryCount(fn () => $this->getJson('/api/v1/student/recommendations?limit=12')
            ->assertOk()
            ->assertJsonPath('data.total', 8));

        foreach (range(2, 6) as $index) {
            $this->publish($otherCategory, $instructor, ['title' => 'Recommendation Candidate '.$index]);
        }

        // Re-create the bearer token outside the counted callback.
        $this->withUser($student);
        $largeRecommendationCount = $queryCount(fn () => $this->getJson('/api/v1/student/recommendations?limit=12')
            ->assertOk()
            ->assertJsonPath('data.total', 12));

        $this->assertSame($smallRecommendationCount, $largeRecommendationCount);
        $this->assertLessThanOrEqual(12, $largeRecommendationCount);
        $this->assertNotNull($first->public_id);
        $this->assertNotNull($candidate->public_id);
    }

    public function test_search_and_filters_paginate_with_query_metadata(): void
    {
        $category = Category::factory()->create(['name' => 'Searchable Category', 'slug' => 'searchable-category']);
        $instructor = User::factory()->instructor()->create();

        foreach (range(1, 5) as $index) {
            $this->publish($category, $instructor, [
                'title' => 'Searchable Course '.$index,
                'price_cents' => 0,
                'rating_average' => 4.8,
                'reviews_count' => 3,
                'published_at' => now()->subDays(5 - $index),
            ]);
        }
        Course::factory()->draft()->for($category)->for($instructor, 'instructor')->create([
            'title' => 'Searchable Draft '.$index,
        ]);

        $page = $this->getJson(
            '/api/v1/courses?search=Searchable&price_type=free&min_rating=4&sort=relevance&per_page=2&page=2'
        );

        $page->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.lastPage', 3)
            ->assertJsonPath('data.pagination.perPage', 2)
            ->assertJsonPath('data.pagination.total', 5)
            ->assertJsonPath('data.pagination.from', 3)
            ->assertJsonPath('data.pagination.to', 4);

        $ids = collect($page->json('data.items'))->pluck('id')->all();
        $this->assertCount(2, array_unique($ids));
        $this->assertStringNotContainsString('Searchable Draft', $page->getContent());
    }
}
