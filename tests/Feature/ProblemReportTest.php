<?php

use App\Enums\UserRole;
use App\Mail\AdminAlertMail;
use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

test('a signed-in tester can report a problem, with the page and a device label', function () {
    Mail::fake();
    $tester = User::factory()->create(['name' => 'Tess Tester']);

    $this->actingAs($tester)
        ->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0')
        ->post('/problem-reports', [
            'body' => 'The map never loads.',
            'page_url' => 'https://www.manteion.no/events/12?tab=map',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report = ProblemReport::query()->sole();

    expect($report->user_id)->toBe($tester->id)
        ->and($report->body)->toBe('The map never loads.')
        ->and($report->page_url)->toBe('/events/12?tab=map')
        ->and($report->device)->toBe('Firefox on Linux')
        ->and($report->resolved_at)->toBeNull();
});

test('administrators are emailed about a problem report unless they turned it off', function () {
    Mail::fake();
    User::factory()->create(['role' => UserRole::Administrator, 'email' => 'admin@example.com']);
    User::factory()->create(['role' => UserRole::Administrator, 'email' => 'quiet@example.com',
        'notification_settings' => ['admin_email' => ['problem_reported' => false]]]);

    $this->actingAs(User::factory()->create(['name' => 'Tess Tester']))
        ->post('/problem-reports', ['body' => 'The map never loads.', 'page_url' => '/events'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(AdminAlertMail::class, fn (AdminAlertMail $mail) => $mail->hasTo('admin@example.com')
        && str_contains($mail->subjectLine, 'Tess Tester reported a problem')
        && in_array('The map never loads.', $mail->lines, true));
    Mail::assertNotQueued(AdminAlertMail::class, fn (AdminAlertMail $mail) => $mail->hasTo('quiet@example.com'));
});

test('a problem report needs words, and an account', function () {
    $this->actingAs(User::factory()->create())
        ->post('/problem-reports', ['body' => '  '])
        ->assertInvalid(['body']);

    auth()->logout();

    $this->post('/problem-reports', ['body' => 'Hello'])->assertRedirect('/login');

    expect(ProblemReport::query()->count())->toBe(0);
});

test('staff see open problem reports and can mark them as dealt with; members cannot', function () {
    $moderator = User::factory()->create(['role' => UserRole::Moderator]);
    $open = ProblemReport::factory()->create(['body' => 'Buttons overlap on my phone.']);
    ProblemReport::factory()->resolved()->create();

    $this->actingAs($moderator)
        ->get('/moderation/reports')
        ->assertInertia(fn (Assert $page) => $page
            ->component('moderation/Index')
            ->has('problemReports', 1)
            ->where('problemReports.0.body', 'Buttons overlap on my phone.')
            ->where('problemReports.0.reporter.id', $open->user_id));

    $this->actingAs(User::factory()->create())
        ->patch("/moderation/problem-reports/{$open->id}")
        ->assertForbidden();
    expect($open->fresh()->resolved_at)->toBeNull();

    $this->actingAs($moderator)
        ->patch("/moderation/problem-reports/{$open->id}")
        ->assertRedirect();
    expect($open->fresh()->resolved_at)->not->toBeNull()
        ->and($open->fresh()->resolved_by)->toBe($moderator->id);
});

test('a deleted account takes its problem reports with it', function () {
    $tester = User::factory()->create();
    ProblemReport::factory()->for($tester)->create();

    $this->actingAs($tester)->delete('/profile', ['password' => 'password'])->assertRedirect();

    expect(ProblemReport::query()->count())->toBe(0);
});
