<?php

use App\Models\UatResponse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function studentSurvey(): array
{
    return ['device' => 'Phone', 'consent' => true, 'tasks' => array_fill(0, 7, ['outcome' => 'Unaided', 'active' => 20, 'wait' => 0]), 'ratings' => ['5', 'NA', null, '1', '2', '3', '4', '5'], 'comments' => ['Original comment', null, null]];
}

test('participation requires login and consent and validates answers', function () {
    $this->get('/uat')->assertRedirect(route('login'));
    $this->post('/uat', studentSurvey())->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());
    $this->get('/uat')->assertInertia(fn (Assert $page) => $page->component('uat')->has('questions.tasks', 7)->has('questions.ratings', 8)->where('existing', null));
    $data = studentSurvey();
    $data['consent'] = false;
    $data['tasks'][1]['active'] = -1;
    $data['ratings'][3] = '6';
    $data['comments'][1] = str_repeat('x', 801);
    $this->post('/uat', $data)->assertSessionHasErrors(['consent', 'tasks.1.active', 'ratings.3', 'comments.1']);
    expect(session()->getOldInput('comments'))->toBeNull();
    $this->assertDatabaseCount('uat_responses', 0);
});

test('one encrypted response per writer supports edits and owner withdrawal', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $data = studentSurvey();
    $data['user_id'] = $other->id;
    $this->actingAs($user)->post('/uat', $data)->assertRedirect('/uat');
    expect(DB::table('uat_responses')->value('answers'))->not->toContain('Original comment');
    $data['comments'][0] = 'Changed';
    $this->post('/uat', $data)->assertRedirect('/uat');
    $this->assertDatabaseCount('uat_responses', 1);
    $this->actingAs($other)->get('/uat')->assertInertia(fn (Assert $page) => $page->where('existing', null));
    $this->delete('/uat')->assertRedirect();
    $this->actingAs($user)->get('/uat')->assertInertia(fn (Assert $page) => $page->where('existing.comments.0', 'Changed'));
    $this->delete('/uat')->assertRedirect();
    expect(UatResponse::count())->toBe(0);
});

test('only administrators see UAT results and skipped tasks and missing values are excluded', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get('/admin/uat')->assertInertia(fn (Assert $page) => $page->component('uat-results')->where('report.count', 0));
    $student = User::factory()->create();
    $this->actingAs($student)->get('/admin/uat')->assertForbidden();
    $this->get('/admin/uat/export')->assertForbidden();
    $this->post('/uat', studentSurvey())->assertSessionHasNoErrors();
    $second = studentSurvey();
    $second['tasks'][0]['outcome'] = 'Skipped';
    $second['tasks'][1] = ['active' => 40, 'wait' => null, 'outcome' => 'Assisted'];
    $second['ratings'][0] = '2';
    $this->actingAs(User::factory()->create())->post('/uat', $second)->assertSessionHasNoErrors();
    $this->actingAs($admin)->get('/admin/uat')->assertInertia(fn (Assert $page) => $page
        ->where('report.count', 2)->where('report.tasks.0.attempted', 1)->where('report.tasks.0.percent', 100)
        ->where('report.tasks.1.active', 30)->where('report.tasks.1.wait', 0)->where('report.tasks.1.percent', 50)
        ->where('report.ratings.0.median', 3.5)->where('report.ratings.1.no_opinion', 2)->where('report.ratings.2.blank', 2)
        ->where('report.ratings.2.median', null)->has('report.comments.0.answers', 2));
    $csv = $this->get('/admin/uat/export')->assertOk()->streamedContent();
    expect($csv)->toContain('unaided_percent', 'median_active_seconds', 'rating_5')->not->toContain('Original comment',$student->email,'user_id');
    $student->delete();
    $this->assertDatabaseCount('uat_responses',1);
});
