<?php

namespace Database\Seeders;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LessonContentType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseModule;
use App\Models\CourseQuestion;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoCourseSeeder extends Seeder
{
    /**
     * Seed a realistic, free and fully publishable demonstration catalog for
     * the public portfolio accounts. Every record is additive and keyed by a
     * stable identifier; existing records are never updated or removed.
     */
    public function run(): void
    {
        $teacher = User::query()->where('email', User::DEMO_TEACHER_EMAIL)->first();
        if (! $teacher instanceof User || ! $teacher->hasRole(UserRole::Instructor)) {
            throw new RuntimeException('The demo instructor account is missing or does not have the instructor role. Run DemoAccountSeeder first.');
        }

        $student = User::query()->where('email', User::DEMO_STUDENT_EMAIL)->first();
        if (! $student instanceof User || ! $student->hasRole(UserRole::Student)) {
            throw new RuntimeException('The demo student account is missing or does not have the student role. Run DemoAccountSeeder first.');
        }

        $semester = Semester::query()
            ->where('is_current', true)
            ->orderBy('sequence')
            ->first()
            ?? Semester::query()->orderBy('sequence')->first();

        if (! $semester instanceof Semester) {
            throw new RuntimeException('Academic semesters are missing. Run AcademicStructureSeeder first.');
        }

        $categories = Category::query()->pluck('id', 'slug');
        $programs = Program::query()->with('department.faculty')->get()->keyBy('slug');

        $courses = [];
        foreach ($this->courseDefinitions() as $definition) {
            $categoryId = $categories[$definition['category']] ?? null;
            $program = $programs[$definition['program']] ?? null;

            if ($categoryId === null) {
                throw new RuntimeException("Category [{$definition['category']}] is missing. Run CategorySeeder first.");
            }

            if (! $program instanceof Program || $program->department === null || $program->department->faculty === null) {
                throw new RuntimeException("Academic program [{$definition['program']}] is missing. Run AcademicStructureSeeder first.");
            }

            $course = $this->seedCourse(
                $definition,
                $teacher,
                (int) $categoryId,
                $program,
                $semester,
            );
            $courses[$definition['code']] = $course;
        }

        $this->seedStudentActivity($student, $teacher, $courses);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function seedCourse(
        array $definition,
        User $teacher,
        int $categoryId,
        Program $program,
        Semester $semester,
    ): Course {
        $existing = Course::query()
            ->where('instructor_id', $teacher->id)
            ->where('course_code', $definition['code'])
            ->first();

        if ($existing !== null) {
            return $existing->load(['modules.lessons']);
        }

        return DB::transaction(function () use ($definition, $teacher, $categoryId, $program, $semester): Course {
            $course = new Course();
            $course->instructor_id = $teacher->id;
            $course->category_id = $categoryId;
            $course->faculty_id = $program->department->faculty_id;
            $course->department_id = $program->department_id;
            $course->program_id = $program->id;
            $course->semester_id = $semester->id;
            $course->title = $definition['title'];
            $course->description = $definition['description'];
            $course->thumbnail = '/images/courses/'.$definition['image'];
            $course->level = $definition['level'];
            $course->start_date = $definition['start_date'];
            $course->price_cents = 0;
            $course->status = CourseStatus::Published;
            $course->published_at = now();
            $course->course_code = $definition['code'];
            $course->credit_units = $definition['credit_units'];
            $course->requires_enrollment_approval = false;
            $course->save();

            foreach (array_values($definition['modules']) as $modulePosition => $moduleDefinition) {
                $module = new CourseModule();
                $module->course_id = $course->id;
                $module->title = $moduleDefinition['title'];
                $module->description = $moduleDefinition['description'];
                $module->duration = $moduleDefinition['duration'];
                $module->position = $modulePosition;
                $module->save();

                foreach (array_values($moduleDefinition['lessons']) as $lessonPosition => $lessonDefinition) {
                    $lesson = new Lesson();
                    $lesson->course_module_id = $module->id;
                    $lesson->title = $lessonDefinition['title'];
                    $lesson->description = $lessonDefinition['description'];
                    $lesson->content_type = $lessonDefinition['content_type'] === 'video'
                        ? LessonContentType::Video
                        : LessonContentType::Article;
                    $lesson->content_url = $lessonDefinition['content_type'] === 'video'
                        ? $lessonDefinition['content_url']
                        : null;
                    $lesson->content_body = $lessonDefinition['content_type'] === 'article'
                        ? $lessonDefinition['content_body']
                        : null;
                    $lesson->duration = $lessonDefinition['duration'];
                    $lesson->position = $lessonPosition;
                    $lesson->save();
                }
            }

            return $course->fresh(['modules.lessons']);
        });
    }

    /**
     * Seed sample learning progress, reviews and Q&A for the demo student.
     *
     * @param  array<string, Course>  $courses
     */
    private function seedStudentActivity(User $student, User $teacher, array $courses): void
    {
        $progress = [
            'DEMO-WEB-101' => 3,
            'DEMO-DB-101' => 2,
            'DEMO-MKT-101' => 1,
        ];

        foreach ($progress as $courseCode => $completedLessons) {
            $course = $courses[$courseCode] ?? null;
            if (! $course instanceof Course) {
                continue;
            }

            $existingEnrollment = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $course->id)
                ->first();

            if ($existingEnrollment !== null) {
                continue;
            }

            DB::transaction(function () use ($student, $course, $completedLessons): void {
                $enrollment = new Enrollment();
                $enrollment->user_id = $student->id;
                $enrollment->course_id = $course->id;
                $enrollment->status = EnrollmentStatus::Active;
                $enrollment->enrolled_at = now()->subDays(21);
                $enrollment->completed_at = null;
                $enrollment->last_accessed_at = now()->subDay();
                $enrollment->approval_status = 'approved';
                $enrollment->approved_by = null;
                $enrollment->approved_at = now()->subDays(21);
                $enrollment->decision_note = null;
                $enrollment->save();

                $lessons = $course->modules
                    ->flatMap(fn (CourseModule $module) => $module->lessons)
                    ->take($completedLessons);

                foreach ($lessons as $index => $lesson) {
                    $completion = new LessonCompletion();
                    $completion->enrollment_id = $enrollment->id;
                    $completion->lesson_id = $lesson->id;
                    $completion->completed_at = now()->subDays(max(1, 14 - $index * 3));
                    $completion->save();
                }
            });
        }

        $reviews = [
            [
                'course_code' => 'DEMO-WEB-101',
                'rating' => 5,
                'content' => 'Clear explanations and practical examples. The module structure made it easy to build a small page from scratch.',
            ],
            [
                'course_code' => 'DEMO-DB-101',
                'rating' => 4,
                'content' => 'A well-paced introduction to SQL. The practice prompts helped me understand joins and filtering.',
            ],
        ];

        foreach ($reviews as $reviewDefinition) {
            $course = $courses[$reviewDefinition['course_code']] ?? null;
            if (! $course instanceof Course) {
                continue;
            }

            $exists = CourseReview::query()
                ->where('user_id', $student->id)
                ->where('course_id', $course->id)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::transaction(function () use ($student, $course, $reviewDefinition): void {
                $review = new CourseReview();
                $review->course_id = $course->id;
                $review->user_id = $student->id;
                $review->rating = $reviewDefinition['rating'];
                $review->content = $reviewDefinition['content'];
                $review->save();

                $course->rating_average = round((float) CourseReview::query()->where('course_id', $course->id)->avg('rating'), 2);
                $course->reviews_count = (int) CourseReview::query()->where('course_id', $course->id)->count();
                $course->save();
            });
        }

        $questions = [
            [
                'course_code' => 'DEMO-WEB-101',
                'title' => 'How should I organise CSS for a small project?',
                'content' => 'Should I keep styles in one file while learning, or split them into separate files from the start?',
                'answer' => 'Start with one stylesheet grouped by layout, components and utilities. Once a section grows hard to scan, split it into focused files and import them from a main entry stylesheet.',
            ],
            [
                'course_code' => 'DEMO-DB-101',
                'title' => 'When should I add an index to a column?',
                'content' => 'How do I decide whether a column needs an index in a small but growing database?',
                'answer' => 'Add an index when a column is frequently used for filtering, joining or sorting and the table is large enough that full scans are noticeable. Measure a representative query before and after, and keep indexes limited because they add write overhead.',
            ],
        ];

        foreach ($questions as $questionDefinition) {
            $course = $courses[$questionDefinition['course_code']] ?? null;
            if (! $course instanceof Course) {
                continue;
            }

            $exists = CourseQuestion::query()
                ->where('course_id', $course->id)
                ->where('user_id', $student->id)
                ->where('title', $questionDefinition['title'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::transaction(function () use ($student, $teacher, $course, $questionDefinition): void {
                $question = new CourseQuestion();
                $question->course_id = $course->id;
                $question->user_id = $student->id;
                $question->title = $questionDefinition['title'];
                $question->content = $questionDefinition['content'];
                $question->save();

                $answer = new CourseAnswer();
                $answer->question_id = $question->id;
                $answer->user_id = $teacher->id;
                $answer->content = $questionDefinition['answer'];
                $answer->save();
            });
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function courseDefinitions(): array
    {
        return [
            [
                'code' => 'DEMO-WEB-101',
                'title' => 'Modern Web Development Foundations',
                'category' => 'web-development',
                'program' => 'bsc-software-engineering',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'modern-web-development-foundations.jpg',
                'description' => 'Build a strong foundation in modern web development. Learn how semantic HTML, responsive CSS and practical JavaScript work together to create accessible, maintainable web pages.',
                'modules' => [
                    [
                        'title' => 'HTML and Page Structure',
                        'description' => 'Understand semantic markup, document structure and accessible content.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'HTML Crash Course for Absolute Beginners',
                                'description' => 'A guided tour of the core building blocks of every web page.',
                                'content_type' => 'video',
                                'content_url' => 'https://www.youtube.com/watch?v=UB1O30fR-EE',
                                'duration' => '15 min',
                            ],
                            [
                                'title' => 'Writing Semantic and Accessible Markup',
                                'description' => 'Choose elements that describe meaning and support assistive technology.',
                                'content_type' => 'article',
                                'content_body' => "Semantic HTML describes the purpose of content instead of only its appearance. Use headings in order, wrap navigation in <nav>, and mark the main content with <main> so browsers and assistive technologies can move through the page predictably.\n\nStart every page with a descriptive title and language attribute. Use buttons for actions and links for navigation, and label every form control. These small choices make a page easier to style, test and maintain as it grows.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'CSS Layout and Responsive Design',
                        'description' => 'Style pages with modern layout tools and screens of every size in mind.',
                        'duration' => '45 min',
                        'lessons' => [
                            [
                                'title' => 'Flexbox, Grid and Spacing Systems',
                                'description' => 'Pick the right layout tool and create a consistent visual rhythm.',
                                'content_type' => 'article',
                                'content_body' => "Flexbox is a strong fit for one-dimensional layouts such as navigation bars, button groups and card rows. CSS Grid shines when both rows and columns matter, including page shells and dashboard panels.\n\nSpacing is easiest to manage with a small scale of reusable values. Define tokens for gaps and padding, then apply them consistently so sections feel related rather than crowded. Test layouts at narrow and wide widths and allow content to wrap instead of hiding overflow.",
                                'duration' => '12 min',
                            ],
                            [
                                'title' => 'JavaScript Interactivity Basics',
                                'description' => 'Respond to user input and update the page without reloading.',
                                'content_type' => 'article',
                                'content_body' => "JavaScript adds behaviour to a structured page. Select elements deliberately, listen for events such as clicks and form submissions, and keep state changes small and predictable.\n\nPrefer adding and removing CSS classes over writing inline styles. Validate form input on the client for quick feedback, but remember that server-side validation is still required. Keep functions focused on one task so interactive features remain easy to debug.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-WEB-201',
                'title' => 'React and API Integration',
                'category' => 'web-development',
                'program' => 'bsc-software-engineering',
                'level' => 'Intermediate',
                'credit_units' => 4,
                'start_date' => '2026-09-07',
                'image' => 'react-api-integration.jpg',
                'description' => 'Move from static interfaces to data-driven React applications. Practise component design, state management, API clients and graceful loading and error states.',
                'modules' => [
                    [
                        'title' => 'Thinking in Components',
                        'description' => 'Break interfaces into reusable pieces and manage state clearly.',
                        'duration' => '60 min',
                        'lessons' => [
                            [
                                'title' => 'React Course for Beginners',
                                'description' => 'Review components, props, state and event handling in React.',
                                'content_type' => 'video',
                                'content_url' => 'https://www.youtube.com/watch?v=bMknfKXIFA8',
                                'duration' => '20 min',
                            ],
                            [
                                'title' => 'Designing Reusable Component APIs',
                                'description' => 'Keep components focused, composable and easy to test.',
                                'content_type' => 'article',
                                'content_body' => "A reusable component has a clear responsibility and a small, intentional set of props. Prefer composition over a long list of boolean flags, and keep data fetching outside presentational components when possible.\n\nName callbacks for the event or intent they represent, such as onSave or onFilterChange. Document required props and sensible defaults. When a component starts handling unrelated concerns, split it into smaller pieces that can be tested independently.",
                                'duration' => '12 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Working with Remote Data',
                        'description' => 'Fetch, display and protect data from a backend API.',
                        'duration' => '65 min',
                        'lessons' => [
                            [
                                'title' => 'Building a Predictable API Client',
                                'description' => 'Centralise request logic, authentication headers and error handling.',
                                'content_type' => 'article',
                                'content_body' => "A small API client keeps network details out of components. Give it one base URL, consistent headers and a request method that turns non-success responses into structured errors.\n\nAvoid duplicating authentication or JSON parsing in every screen. Make timeouts and cancellation explicit where the interface can move on before a request finishes. A predictable client boundary also makes tests faster because components can be exercised without a live server.",
                                'duration' => '12 min',
                            ],
                            [
                                'title' => 'Loading, Empty and Error States',
                                'description' => 'Communicate what is happening and help users recover from failure.',
                                'content_type' => 'article',
                                'content_body' => "Every remote view has more than a success state. Show a clear loading indicator during the initial request, explain when a result set is genuinely empty, and offer a retry action when a request fails.\n\nKeep the last useful content visible during background refreshes when possible. Disable duplicate submissions while a mutation is running and surface validation messages next to the controls that caused them. Thoughtful states make an application feel reliable.",
                                'duration' => '12 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-APP-101',
                'title' => 'Mobile App Development with Flutter',
                'category' => 'app-development',
                'program' => 'bsc-computer-science',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'mobile-app-development.jpg',
                'description' => 'Explore cross-platform mobile development with Flutter. Learn widget composition, responsive layouts and how to plan a small app from wireframe to interactive prototype.',
                'modules' => [
                    [
                        'title' => 'Flutter Foundations',
                        'description' => 'Understand widgets, layout and the development workflow.',
                        'duration' => '55 min',
                        'lessons' => [
                            [
                                'title' => 'Flutter Course for Beginners',
                                'description' => 'An overview of Flutter tooling and cross-platform app structure.',
                                'content_type' => 'video',
                                'content_url' => 'https://www.youtube.com/watch?v=VPvVD8t02U8',
                                'duration' => '20 min',
                            ],
                            [
                                'title' => 'Composing Interfaces with Widgets',
                                'description' => 'Build screens from small, predictable building blocks.',
                                'content_type' => 'article',
                                'content_body' => "In Flutter, everything on screen is a widget. Small widgets are composed into larger ones, which makes layouts easier to reason about and reuse across screens.\n\nKeep build methods focused on presentation. Extract repeated cards, buttons and spacing into dedicated widgets or clear helper methods. Use const constructors where values are known at compile time, and keep state in the smallest widget that truly needs it.",
                                'duration' => '11 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'From Prototype to App',
                        'description' => 'Plan navigation, state and a polished user experience.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'Planning Navigation and Screen Flow',
                                'description' => 'Map the main journeys before writing navigation code.',
                                'content_type' => 'article',
                                'content_body' => "Sketch the primary journeys a user will take before choosing navigation patterns. Identify the top-level destinations, detail screens and moments where the user needs confirmation or feedback.\n\nKeep navigation routes named and centralised so screens do not depend on each other's internal layout. Pass stable identifiers rather than entire objects where possible, then load fresh data on the destination screen for predictable behaviour after updates.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Testing and Polishing a Mobile Prototype',
                                'description' => 'Check usability, accessibility and performance on target devices.',
                                'content_type' => 'article',
                                'content_body' => "Test a prototype on a real or emulated device early. Check tap target sizes, contrast, text scaling and behaviour when the keyboard opens. Verify that long lists scroll smoothly and images are loaded at an appropriate size.\n\nCollect short, specific notes from each test session and fix the highest-friction issues first. A small prototype with clear feedback and reliable controls is more valuable than a large one with unfinished edges.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-DES-101',
                'title' => 'Visual Design and Brand Identity',
                'category' => 'graphic-designing',
                'program' => 'ba-graphic-design',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'visual-design-brand-identity.jpg',
                'description' => 'Develop a practical understanding of visual identity. Explore typography, colour, layout and consistency while creating a small brand style guide for a digital product.',
                'modules' => [
                    [
                        'title' => 'Foundations of Visual Identity',
                        'description' => 'Learn the core elements that make a brand recognisable.',
                        'duration' => '45 min',
                        'lessons' => [
                            [
                                'title' => 'Typography, Colour and Visual Hierarchy',
                                'description' => 'Use type and colour to guide attention and improve readability.',
                                'content_type' => 'article',
                                'content_body' => "Typography and colour do more than decorate a screen. A clear hierarchy helps readers find titles, supporting text and actions without guessing. Limit a project to a small set of type sizes and weights, then use spacing and contrast to separate levels.\n\nChoose colours with purpose: a primary accent for key actions, neutral tones for surfaces and text, and semantic colours for status feedback. Check contrast against actual backgrounds, including hover and disabled states, so the palette remains accessible.",
                                'duration' => '11 min',
                            ],
                            [
                                'title' => 'Building a Simple Logo System',
                                'description' => 'Create a flexible mark that works at different sizes.',
                                'content_type' => 'article',
                                'content_body' => "A useful logo system includes a primary mark, a compact symbol and clear rules for spacing and minimum size. Start with simple shapes and test the mark in one colour before adding detail.\n\nShow how the identity behaves on light and dark backgrounds and alongside real headlines. Document clear-space requirements and a few incorrect uses so future designs stay consistent. The goal is recognition, not complexity.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Applying the Identity',
                        'description' => 'Turn design decisions into reusable guidelines and assets.',
                        'duration' => '45 min',
                        'lessons' => [
                            [
                                'title' => 'Creating a Compact Style Guide',
                                'description' => 'Document the decisions a team needs to stay consistent.',
                                'content_type' => 'article',
                                'content_body' => "A compact style guide records the decisions that are easy to forget: colour tokens, type styles, spacing, button states and image treatment. Show real examples rather than isolated swatches wherever possible.\n\nKeep the guide short enough to be read and updated. Pair each rule with a reason, such as a contrast requirement or a layout constraint. When a new component is designed, add it to the guide so the system grows deliberately.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Consistency Across Web and Social Media',
                                'description' => 'Adapt brand assets without losing recognition.',
                                'content_type' => 'article',
                                'content_body' => "Different channels need different formats, but the underlying identity should remain recognisable. Establish which elements are fixed, such as the colour palette and logo spacing, and which can flex, such as crop and supporting imagery.\n\nPrepare a small set of templates for common layouts and review them together for consistency. Good adaptation keeps the message readable at each size instead of forcing one composition onto every format.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-DES-201',
                'title' => 'UX and UI Design Principles',
                'category' => 'graphic-designing',
                'program' => 'ba-graphic-design',
                'level' => 'Intermediate',
                'credit_units' => 4,
                'start_date' => '2026-09-07',
                'image' => 'ux-ui-design-principles.jpg',
                'description' => 'Design digital experiences around real user goals. Practise research synthesis, wireframing, interaction design and lightweight usability testing for a responsive product flow.',
                'modules' => [
                    [
                        'title' => 'Understanding Users and Problems',
                        'description' => 'Frame the problem before jumping to interface solutions.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'From User Research to Clear Problem Statements',
                                'description' => 'Turn observations into focused design opportunities.',
                                'content_type' => 'article',
                                'content_body' => "Research is useful when it changes a design decision. Capture what users are trying to achieve, where they get stuck and what they do today. Look for patterns across several conversations instead of building around a single dramatic quote.\n\nWrite a concise problem statement that names the user, the goal and the main obstacle. A good statement leaves room for multiple solutions while keeping the team aligned on what success means.",
                                'duration' => '11 min',
                            ],
                            [
                                'title' => 'Information Architecture and User Flows',
                                'description' => 'Organise content and map the steps needed to complete a task.',
                                'content_type' => 'article',
                                'content_body' => "Information architecture decides what belongs together and how people move between sections. Group content by user goals rather than internal team structure, and use labels that make sense to the audience.\n\nA user flow maps each step from entry point to outcome, including empty states and recovery paths. Keep flows small enough to review with others and mark places where the user must make an important decision.",
                                'duration' => '11 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Prototyping and Testing',
                        'description' => 'Make ideas tangible and improve them with feedback.',
                        'duration' => '55 min',
                        'lessons' => [
                            [
                                'title' => 'Wireframes to Interactive Prototypes',
                                'description' => 'Increase fidelity only where it helps answer a question.',
                                'content_type' => 'article',
                                'content_body' => "Low-fidelity wireframes are fast to change and keep attention on structure and flow. Move to higher fidelity when visual hierarchy, content density or interaction feedback becomes the key question.\n\nA prototype should test one clear task. Link only the screens and states needed for that path, and include realistic content so feedback focuses on the experience rather than placeholder confusion.",
                                'duration' => '11 min',
                            ],
                            [
                                'title' => 'Running a Lightweight Usability Test',
                                'description' => 'Learn from a few focused sessions without leading participants.',
                                'content_type' => 'article',
                                'content_body' => "Ask participants to complete realistic tasks while thinking aloud. Give context and a goal, then avoid explaining the interface or rescuing them too quickly. Observe where they hesitate, what they expect to happen and how they recover from mistakes.\n\nCapture short notes tied to each task and group them by theme. Fix recurring blockers first, then retest the changed flow with a fresh participant. Small, regular tests keep decisions grounded in evidence.",
                                'duration' => '12 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-DB-101',
                'title' => 'Relational Databases and SQL',
                'category' => 'database',
                'program' => 'bsc-computer-science',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'relational-databases-sql.jpg',
                'description' => 'Learn how relational databases store and query information. Work through tables, keys, joins, filtering and practical query design using standard SQL concepts.',
                'modules' => [
                    [
                        'title' => 'Tables, Rows and Relationships',
                        'description' => 'Model information with clear structure and constraints.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'SQL Tutorial for Beginners',
                                'description' => 'A practical walkthrough of core relational database concepts.',
                                'content_type' => 'video',
                                'content_url' => 'https://www.youtube.com/watch?v=HXV3zeQKqGY',
                                'duration' => '20 min',
                            ],
                            [
                                'title' => 'Primary Keys, Foreign Keys and Normalisation',
                                'description' => 'Protect data integrity and reduce duplication in a schema.',
                                'content_type' => 'article',
                                'content_body' => "A primary key uniquely identifies each row, while a foreign key links related tables and protects referential integrity. Choose stable keys and name relationships clearly so queries read naturally.\n\nNormalisation reduces duplicated facts by separating entities that change independently. In practice, aim for a schema where each fact lives in one place, then denormalise deliberately only when a measured read pattern benefits from it.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Querying Data with SQL',
                        'description' => 'Filter, aggregate and combine data to answer real questions.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'Filtering, Sorting and Aggregating Rows',
                                'description' => 'Write precise queries with WHERE, ORDER BY and GROUP BY.',
                                'content_type' => 'article',
                                'content_body' => "Use WHERE to keep only rows that meet a condition and ORDER BY to make results predictable. Aggregates such as COUNT, SUM and AVG summarise groups created with GROUP BY.\n\nRemember that filtering before grouping is different from filtering aggregate results afterward. Keep queries readable with consistent formatting and aliases, and test edge cases such as empty groups and null values.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Joins and Practical Indexing',
                                'description' => 'Combine tables accurately and understand how indexes help.',
                                'content_type' => 'article',
                                'content_body' => "Joins connect rows across tables using related keys. Inner joins return matching pairs, while left joins keep rows from the left side even when no match exists. Always check join conditions carefully to avoid multiplying rows unexpectedly.\n\nIndexes speed up lookups on columns used for joins, filters and sorting, but they require storage and slow down writes slightly. Start with keys and common lookup columns, inspect query plans when performance matters and avoid adding indexes without evidence.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-DB-201',
                'title' => 'Data Modeling and Analytics Dashboards',
                'category' => 'database',
                'program' => 'msc-data-science',
                'level' => 'Intermediate',
                'credit_units' => 4,
                'start_date' => '2026-09-07',
                'image' => 'data-modeling-analytics.jpg',
                'description' => 'Turn raw operational data into clear analytical models and dashboards. Explore dimensional thinking, metric definitions, chart choice and communicating insights responsibly.',
                'modules' => [
                    [
                        'title' => 'Analytical Data Models',
                        'description' => 'Shape data around the questions people actually ask.',
                        'duration' => '55 min',
                        'lessons' => [
                            [
                                'title' => 'Facts, Dimensions and Grain',
                                'description' => 'Define the level of detail in an analytical model.',
                                'content_type' => 'article',
                                'content_body' => "An analytical model separates measurable events, called facts, from descriptive context, called dimensions. A fact might be an order line or a lesson completion; dimensions describe the who, what and when around it.\n\nGrain is the level of detail represented by one row. Decide it explicitly before building joins or metrics so values are counted once. Consistency at the grain prevents double counting and makes dashboards trustworthy.",
                                'duration' => '12 min',
                            ],
                            [
                                'title' => 'Defining Metrics Everyone Can Trust',
                                'description' => 'Write shared metric definitions and check edge cases.',
                                'content_type' => 'article',
                                'content_body' => "A metric needs a clear name, business meaning, formula, filters and time window. Write those details down and keep them near the dashboard so different teams do not invent conflicting versions.\n\nCheck how the metric handles missing data, late records and status changes. Compare dashboard totals with source queries on a regular basis. Trust grows when definitions are transparent and numbers can be reproduced.",
                                'duration' => '12 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Designing Useful Dashboards',
                        'description' => 'Present trends and comparisons without overwhelming the audience.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'Choosing Charts for the Question',
                                'description' => 'Match visual encodings to comparisons, trends and parts of a whole.',
                                'content_type' => 'article',
                                'content_body' => "Line charts work well for change over time, bar charts for comparing categories and tables for precise values. Avoid decorative charts that make simple comparisons harder to read. Start with the question the viewer needs to answer.\n\nUse clear titles, sensible axes and consistent colour meaning. Highlight only what matters instead of colouring every series differently. A small number of well-labelled visuals is usually more effective than a crowded canvas.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Reviewing Insights with Stakeholders',
                                'description' => 'Connect dashboard findings to decisions and next steps.',
                                'content_type' => 'article',
                                'content_body' => "A dashboard is not the end of analysis. Walk stakeholders through the main finding, the evidence in the data and any uncertainty. Separate observations from recommendations so readers can judge the reasoning.\n\nCapture questions that cannot be answered with the current model, then prioritise improvements based on decisions they would unlock. A useful dashboard evolves through review rather than accumulating every possible metric.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-LANG-101',
                'title' => 'Business English Communication',
                'category' => 'speaking-languages',
                'program' => 'bba-business-administration',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'business-english-communication.jpg',
                'description' => 'Communicate clearly and confidently in professional settings. Build practical skills for meetings, email, presentations and constructive workplace conversations.',
                'modules' => [
                    [
                        'title' => 'Clear Professional Writing',
                        'description' => 'Write concise messages that are easy to act on.',
                        'duration' => '45 min',
                        'lessons' => [
                            [
                                'title' => 'Writing Purposeful Emails',
                                'description' => 'Structure messages with context, a clear request and a next step.',
                                'content_type' => 'article',
                                'content_body' => "Busy readers need to understand why a message matters quickly. Open with the purpose or context, state the specific request or update, and finish with a clear next step or deadline.\n\nUse a descriptive subject line and short paragraphs. Prefer plain language over overly formal phrases, and read the message once from the reader's perspective before sending. Clear writing reduces back-and-forth and builds trust.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Tone, Clarity and Follow-Up',
                                'description' => 'Adjust tone for the audience and keep threads on track.',
                                'content_type' => 'article',
                                'content_body' => "Tone comes from word choice, sentence length and how directly you state expectations. Use positive, specific phrasing when making requests and acknowledge useful contributions before adding feedback.\n\nWhen a thread becomes long, summarise the current decision and remaining action items near the top. Follow up politely with a proposed next step rather than repeating the original question. Keep factual records in writing so expectations stay aligned.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Speaking in Meetings and Presentations',
                        'description' => 'Organise spoken messages and respond confidently in real time.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'Structuring a Short Business Update',
                                'description' => 'Lead with the headline, then support it with key details.',
                                'content_type' => 'article',
                                'content_body' => "A short update is easier to follow when it starts with the main point. Say what changed or what you need, then add two or three supporting details and finish with the decision or action required.\n\nUse signposting phrases such as first, however and to summarise to help listeners follow the structure. Practise out loud and time the update so the group has room for questions.",
                                'duration' => '11 min',
                            ],
                            [
                                'title' => 'Asking Questions and Handling Disagreement',
                                'description' => 'Clarify ideas and keep discussions productive under pressure.',
                                'content_type' => 'article',
                                'content_body' => "Ask open questions to understand another person's reasoning before responding. Confirm what you heard by paraphrasing key points, especially when a discussion becomes complex or tense.\n\nWhen you disagree, address the idea rather than the person. A useful pattern is to acknowledge the concern, explain your evidence and propose a way to test the options. Calm, specific language keeps the conversation focused on the problem.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'DEMO-MKT-101',
                'title' => 'Digital Marketing Strategy',
                'category' => 'digital-marketing',
                'program' => 'bba-business-administration',
                'level' => 'Beginner',
                'credit_units' => 3,
                'start_date' => '2026-09-07',
                'image' => 'digital-marketing-strategy.jpg',
                'description' => 'Plan and evaluate digital marketing activities around audience needs and measurable goals. Explore positioning, channel selection, campaign planning and responsible use of analytics.',
                'modules' => [
                    [
                        'title' => 'Audience and Positioning',
                        'description' => 'Define who you are reaching and the problem you help solve.',
                        'duration' => '45 min',
                        'lessons' => [
                            [
                                'title' => 'Building a Practical Audience Profile',
                                'description' => 'Turn research into assumptions you can test.',
                                'content_type' => 'article',
                                'content_body' => "An audience profile summarises the goals, concerns and decision triggers of a group you want to reach. Use interviews, existing conversations and search behaviour rather than stereotypes.\n\nWrite profiles as working hypotheses and note what evidence supports each statement. Update them as campaign results reveal which messages resonate. Useful profiles sharpen copy and channel choices without pretending you know everything about a person.",
                                'duration' => '10 min',
                            ],
                            [
                                'title' => 'Value Propositions and Messaging',
                                'description' => 'Connect product benefits to real audience needs.',
                                'content_type' => 'article',
                                'content_body' => "A value proposition explains what you offer, who it helps and why it is a better fit for the problem. Lead with a concrete outcome rather than a list of internal features.\n\nTranslate features into evidence: a faster workflow, less manual work or clearer reporting. Test two distinct messages with a small audience before scaling spend, and keep claims accurate and verifiable.",
                                'duration' => '10 min',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Campaign Planning and Measurement',
                        'description' => 'Choose channels and learn from campaign results.',
                        'duration' => '50 min',
                        'lessons' => [
                            [
                                'title' => 'Selecting Channels with a Content Plan',
                                'description' => 'Match content formats to where your audience spends attention.',
                                'content_type' => 'article',
                                'content_body' => "Choose channels based on audience behaviour and the type of relationship you are building. A search presence helps people already looking for a solution, while social and email can support awareness and repeat engagement.\n\nPlan a small content mix that you can sustain: useful educational pieces, proof of value and clear next steps. Reuse core ideas across formats instead of creating unrelated campaigns. A consistent schedule usually outperforms a short burst of noise.",
                                'duration' => '11 min',
                            ],
                            [
                                'title' => 'Measuring Campaign Performance Responsibly',
                                'description' => 'Set meaningful goals and interpret results with context.',
                                'content_type' => 'article',
                                'content_body' => "Choose a small number of metrics tied directly to your goal, such as qualified sign-ups, completed actions or repeat visits. Vanity counts like impressions provide context but rarely prove value on their own.\n\nDefine measurement windows before launch and respect privacy by collecting only what you need. Compare results with a baseline and check for seasonality or tracking gaps. After each campaign, document what worked, what did not and the next experiment.",
                                'duration' => '11 min',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
