<?php

namespace Tests\Feature\Api;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CertificatesTest extends TestCase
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

    /**
     * @return array{0: Course, 1: CourseModule, 2: list<Lesson>}
     */
    private function courseWithLessons(User $instructor, string $title = 'Certificate Course', int $lessonCount = 2): array
    {
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => $title,
        ]);
        $module = CourseModule::factory()->for($course, 'course')->create([
            'title' => 'Required Module',
            'position' => 0,
        ]);
        $lessons = [];
        for ($i = 0; $i < $lessonCount; $i++) {
            $lessons[] = Lesson::factory()->for($module, 'module')->create([
                'title' => 'Required Lesson '.($i + 1),
                'position' => $i,
            ]);
        }

        return [$course, $module, $lessons];
    }

    private function enroll(User $student, Course $course): Enrollment
    {
        return Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();
    }

    private function completeLesson(User $student, Lesson $lesson): TestResponse
    {
        return $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lesson->public_id.'/complete');
    }

    private function certificates(User $student): TestResponse
    {
        return $this->withUser($student)->getJson('/api/v1/student/certificates');
    }

    /**
     * Extract literal PDF text from uncompressed or FlateDecode content streams
     * emitted for the built-in Helvetica certificate font.
     */
    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

        $text = '';
        foreach ($matches[1] as $stream) {
            $decoded = @gzuncompress($stream);
            if ($decoded === false) {
                $decoded = @gzinflate($stream);
            }
            $text .= ($decoded === false ? $stream : $decoded)."\n";
        }

        return $text;
    }

    public function test_certificate_endpoints_require_a_student_role_and_authentication(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        [$course, , $lessons] = $this->courseWithLessons($instructor);
        $this->enroll($student, $course);
        foreach ($lessons as $lesson) {
            $this->completeLesson($student, $lesson)->assertOk();
        }

        $certificate = Certificate::query()->firstOrFail();

        $this->withGuest()->getJson('/api/v1/student/certificates')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');
        $this->withGuest()->getJson('/api/v1/student/certificates/'.$certificate->public_id)->assertStatus(401);
        $this->withGuest()->getJson('/api/v1/student/certificates/'.$certificate->public_id.'/download')->assertStatus(401);

        $this->withUser($instructor)->getJson('/api/v1/student/certificates')->assertStatus(403);
        $this->withUser($instructor)->getJson('/api/v1/student/certificates/'.$certificate->public_id)->assertStatus(403);
        $this->withUser($instructor)->getJson('/api/v1/student/certificates/'.$certificate->public_id.'/download')->assertStatus(403);
        $this->withUser($admin)->getJson('/api/v1/student/certificates')->assertStatus(403);
    }

    public function test_certificate_is_issued_only_after_all_required_lessons_are_completed_without_duplicates(): void
    {
        config(['app.url' => 'http://localhost']);

        $instructor = User::factory()->instructor()->create(['name' => 'Prof. Grace Hopper']);
        $student = User::factory()->student()->create(['name' => 'Ada Lovelace']);
        [$course, , $lessons] = $this->courseWithLessons($instructor, 'Analytical Engines 101', 2);
        $enrollment = $this->enroll($student, $course);

        // No completions: listing returns empty and issues nothing.
        $this->certificates($student)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Certificates retrieved successfully.')
            ->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('certificates', 0);

        // Partial completion still does not issue a certificate.
        $firstCompletion = $this->completeLesson($student, $lessons[0]);
        $firstCompletion->assertOk()->assertJsonPath('data.progress.completedLessons', 1);
        $this->certificates($student)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('certificates', 0);
        $this->app->make(CertificateService::class)->issueIfEligible($enrollment->fresh());
        $this->assertDatabaseCount('certificates', 0);

        // Completion of the final required lesson makes the student eligible.
        $lastCompletion = $this->completeLesson($student, $lessons[1]);
        $lastCompletion->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 2)
            ->assertJsonPath('data.progress.totalLessons', 2)
            ->assertJsonPath('data.progress.status', 'completed');

        $enrollment->refresh();
        $this->assertNotNull($enrollment->completed_at);

        $listed = $this->certificates($student);
        $listed->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Certificates retrieved successfully.')
            ->assertJsonCount(1, 'data');

        $data = $listed->json('data.0');
        $certificate = Certificate::query()->firstOrFail();

        $this->assertSame($certificate->public_id, $data['id']);
        $this->assertSame(26, strlen($data['id']));
        $this->assertSame($certificate->certificate_number, $data['certificateNumber']);
        $this->assertStringStartsWith('CERT-', $data['certificateNumber']);
        $this->assertSame($certificate->verification_code, $data['verificationCode']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $data['verificationCode']);
        $this->assertSame('Ada Lovelace', $data['studentName']);
        $this->assertSame($course->public_id, $data['courseId']);
        $this->assertSame('Analytical Engines 101', $data['courseTitle']);
        $this->assertSame('Prof. Grace Hopper', $data['instructorName']);
        $this->assertSame($enrollment->completed_at->toDateString(), $data['completionDate']);
        $this->assertSame($enrollment->completed_at->toISOString(), $data['completedAt']);
        $this->assertNotNull($data['issuedAt']);
        $this->assertStringContainsString(
            '/api/v1/student/certificates/'.$certificate->public_id.'/download',
            $data['downloadUrl']
        );
        $this->assertStringContainsString(
            '/api/v1/certificates/verify/'.$certificate->verification_code,
            $data['verificationUrl']
        );

        $this->assertDatabaseHas('certificates', [
            'id' => $certificate->id,
            'enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'student_name' => 'Ada Lovelace',
            'course_title' => 'Analytical Engines 101',
            'instructor_name' => 'Prof. Grace Hopper',
            'certificate_number' => $certificate->certificate_number,
            'verification_code' => $certificate->verification_code,
        ]);
        $this->assertSame($enrollment->completed_at->timestamp, $certificate->completed_at->timestamp);

        // Repeated listings and direct service calls never create a duplicate.
        $again = $this->certificates($student)->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame($certificate->public_id, $again->json('data.0.id'));
        $this->assertSame($certificate->certificate_number, $again->json('data.0.certificateNumber'));

        $existing = $this->app->make(CertificateService::class)->issueIfEligible($enrollment->fresh());
        $this->assertNotNull($existing);
        $this->assertSame($certificate->id, $existing->id);
        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_incomplete_foreign_or_missing_lesson_completions_do_not_issue_certificates(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();

        // Foreign completions on another student's enrollment for the same lessons do not count.
        [$course, , $lessons] = $this->courseWithLessons($instructor, 'Strict Completion Course', 2);
        $enrollment = $this->enroll($student, $course);
        $otherEnrollment = $this->enroll($otherStudent, $course);
        foreach ($lessons as $lesson) {
            LessonCompletion::factory()->create([
                'enrollment_id' => $otherEnrollment->id,
                'lesson_id' => $lesson->id,
            ]);
        }

        // Student only completed a lesson from another course; unrelated completions are ignored.
        $this->certificates($student)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseMissing('certificates', ['enrollment_id' => $enrollment->id]);
        $this->assertDatabaseCount('certificates', 0);

        // Adding one real completion for this enrollment is still insufficient.
        LessonCompletion::factory()->create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lessons[0]->id,
        ]);
        $this->certificates($student)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('certificates', 0);

        // Completing the remaining lesson via the API issues the student's certificate only.
        $this->completeLesson($student, $lessons[1])->assertOk();
        $this->certificates($student)->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('certificates', 1);
        $this->assertDatabaseHas('certificates', ['enrollment_id' => $enrollment->id]);

        // A course with zero required lessons never issues a fabricated certificate,
        // even when the enrollment is already marked completed.
        $emptyCourse = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => 'Empty Course',
        ]);
        $emptyEnrollment = Enrollment::factory()->completed()->for($student, 'user')->for($emptyCourse, 'course')->create();
        $service = $this->app->make(CertificateService::class);
        $this->assertNull($service->issueIfEligible($emptyEnrollment));
        $this->assertDatabaseMissing('certificates', ['enrollment_id' => $emptyEnrollment->id]);
    }

    public function test_student_can_view_and_download_only_their_own_certificate_pdf_with_verifiable_content(): void
    {
        $instructor = User::factory()->instructor()->create(['name' => 'Charles Babbage']);
        $student = User::factory()->student()->create(['name' => 'Ada Lovelace']);
        $otherStudent = User::factory()->student()->create(['name' => 'Grace Hopper']);

        [$course, , $lessons] = $this->courseWithLessons($instructor, 'Analytical Engines 101', 1);
        $enrollment = $this->enroll($student, $course);
        $this->completeLesson($student, $lessons[0])->assertOk();

        $certificateData = $this->certificates($student)->assertOk()->json('data.0');
        $certificate = Certificate::query()->firstOrFail();

        // Another student cannot even acquire a certificate without completing a course.
        $this->certificates($otherStudent)->assertOk()->assertJsonCount(0, 'data');

        // Owner can view the certificate resource.
        $show = $this->withUser($student)->getJson('/api/v1/student/certificates/'.$certificateData['id']);
        $show->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Certificate retrieved successfully.')
            ->assertJsonPath('data.id', $certificate->public_id)
            ->assertJsonPath('data.certificateNumber', $certificate->certificate_number)
            ->assertJsonPath('data.studentName', 'Ada Lovelace')
            ->assertJsonPath('data.courseTitle', 'Analytical Engines 101')
            ->assertJsonPath('data.instructorName', 'Charles Babbage');

        // Other students cannot view or download it.
        $this->withUser($otherStudent)->getJson('/api/v1/student/certificates/'.$certificateData['id'])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->withUser($otherStudent)->get('/api/v1/student/certificates/'.$certificateData['id'].'/download')
            ->assertStatus(403);

        // Unknown identifiers return the standard 404 envelope for JSON requests.
        $this->withUser($student)->getJson('/api/v1/student/certificates/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        // Owner downloads the generated PDF.
        $download = $this->withUser($student)
            ->get('/api/v1/student/certificates/'.$certificateData['id'].'/download');
        $download->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $download->headers->get('Content-Type'));
        $disposition = (string) $download->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString(
            'certificate-'.$certificate->certificate_number.'.pdf',
            $disposition
        );

        $pdf = $download->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));

        $text = $this->pdfText($pdf);
        $completionDate = $certificate->completed_at->format('F j, Y');
        foreach ([
            'CERTIFICATE OF COMPLETION',
            'Ada Lovelace',
            'Analytical Engines 101',
            'Charles Babbage',
            'COMPLETION DATE',
            $completionDate,
            'CERTIFICATE ID',
            $certificate->certificate_number,
            $certificateData['verificationCode'],
            '/api/v1/certificates/verify/'.$certificateData['verificationCode'],
        ] as $expected) {
            $this->assertStringContainsString(
                $expected,
                $text,
                "Expected generated certificate PDF to contain [{$expected}]."
            );
        }

        // The enrollment's derived completion date is what appears on the certificate.
        $this->assertSame($enrollment->fresh()->completed_at->toDateString(), $certificate->completed_at->toDateString());
    }

    public function test_public_certificate_verification_exposes_only_public_data_and_rejects_unknown_codes(): void
    {
        $instructor = User::factory()->instructor()->create(['name' => 'Prof. Katherine Johnson']);
        $student = User::factory()->student()->create(['name' => 'Dorothy Vaughan']);
        $secondStudent = User::factory()->student()->create(['name' => 'Mary Jackson']);

        [$course, , $lessons] = $this->courseWithLessons($instructor, 'Orbital Mechanics', 1);
        $this->enroll($student, $course);
        $this->completeLesson($student, $lessons[0])->assertOk();
        $first = $this->certificates($student)->assertOk()->json('data.0');

        $second = $this->certificates($secondStudent)->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame([], $second->json('data'));
        [$secondCourse, , $secondLessons] = $this->courseWithLessons($instructor, 'Flight Dynamics', 1);
        $this->enroll($secondStudent, $secondCourse);
        $this->completeLesson($secondStudent, $secondLessons[0])->assertOk();
        $secondCertificate = $this->certificates($secondStudent)->assertOk()->json('data.0');

        // Verification is public and returns the documented public fields only.
        $verify = $this->withGuest()->getJson('/api/v1/certificates/verify/'.$first['verificationCode']);
        $verify->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Certificate verified successfully.')
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.certificateNumber', $first['certificateNumber'])
            ->assertJsonPath('data.studentName', 'Dorothy Vaughan')
            ->assertJsonPath('data.courseTitle', 'Orbital Mechanics')
            ->assertJsonPath('data.instructorName', 'Prof. Katherine Johnson')
            ->assertJsonPath('data.completionDate', $first['completionDate'])
            ->assertJsonPath('data.completedAt', $first['completedAt'])
            ->assertJsonPath('data.issuedAt', $first['issuedAt']);

        $this->assertEqualsCanonicalizing([
            'verified',
            'certificateNumber',
            'studentName',
            'courseTitle',
            'instructorName',
            'completionDate',
            'completedAt',
            'issuedAt',
        ], array_keys($verify->json('data')));

        // Sensitive/internal fields are absent from the public payload.
        $body = $verify->getContent();
        $this->assertStringNotContainsString($first['verificationCode'], $body);
        $this->assertStringNotContainsString($first['id'], $body);
        $this->assertStringNotContainsString($student->email, $body);
        $this->assertStringNotContainsString($instructor->email, $body);
        $this->assertStringNotContainsString($course->public_id, $body);
        $this->assertStringNotContainsString('downloadUrl', $body);

        // Verification codes and certificate numbers are unique across certificates.
        $this->assertNotSame($first['verificationCode'], $secondCertificate['verificationCode']);
        $this->assertNotSame($first['certificateNumber'], $secondCertificate['certificateNumber']);
        $this->assertNotSame($first['id'], $secondCertificate['id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $secondCertificate['verificationCode']);

        $this->withGuest()->getJson('/api/v1/certificates/verify/'.$secondCertificate['verificationCode'])
            ->assertOk()
            ->assertJsonPath('data.studentName', 'Mary Jackson')
            ->assertJsonPath('data.courseTitle', 'Flight Dynamics');

        // Unknown verification codes return a 404 envelope and no certificate data.
        $this->withGuest()->getJson('/api/v1/certificates/verify/not-a-real-verification-code')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Certificate not found.')
            ->assertJsonPath('data', null);
    }

    public function test_database_enforces_one_certificate_per_enrollment_and_unique_identifiers(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        [$course, , $lessons] = $this->courseWithLessons($instructor, 'Uniqueness Course', 1);
        $enrollment = $this->enroll($student, $course);
        $this->completeLesson($student, $lessons[0])->assertOk();
        $this->certificates($student)->assertOk()->assertJsonCount(1, 'data');

        $existing = Certificate::query()->firstOrFail();

        $duplicateEnrollment = new Certificate();
        $duplicateEnrollment->certificate_number = 'CERT-UNIQUE-SECOND';
        $duplicateEnrollment->verification_code = bin2hex(random_bytes(24));
        $duplicateEnrollment->enrollment_id = $enrollment->id;
        $duplicateEnrollment->user_id = $student->id;
        $duplicateEnrollment->course_id = $course->id;
        $duplicateEnrollment->student_name = $student->name;
        $duplicateEnrollment->course_title = $course->title;
        $duplicateEnrollment->instructor_name = $instructor->name;
        $duplicateEnrollment->completed_at = now();
        $duplicateEnrollment->issued_at = now();

        try {
            $duplicateEnrollment->save();
            $this->fail('Expected one-certificate-per-enrollment unique constraint to reject duplicate.');
        } catch (QueryException) {
            $this->assertDatabaseCount('certificates', 1);
        }

        $duplicateCode = new Certificate();
        $duplicateCode->certificate_number = 'CERT-UNIQUE-THIRD';
        $duplicateCode->verification_code = $existing->verification_code;
        $duplicateCode->enrollment_id = $enrollment->id;
        $duplicateCode->user_id = $student->id;
        $duplicateCode->course_id = $course->id;
        $duplicateCode->student_name = $student->name;
        $duplicateCode->course_title = $course->title;
        $duplicateCode->instructor_name = $instructor->name;
        $duplicateCode->completed_at = now();
        $duplicateCode->issued_at = now();

        try {
            $duplicateCode->save();
            $this->fail('Expected unique verification code constraint to reject duplicate.');
        } catch (QueryException) {
            $this->assertDatabaseCount('certificates', 1);
        }
    }
}
