<?php

use App\Models\UatResponse;
use App\Models\UsabilityResponse;
use App\Services\SystemUsabilityScale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function studentSurvey(): array
{
    return ['device' => 'Phone', 'consent' => true, 'tasks' => array_fill(0, 7, ['outcome' => 'Unaided', 'active' => 20, 'wait' => 0]), 'sus' => array_fill(0, 10, '3'), 'ratings' => ['5', 'NA', null, '1', '2', '3', '4', '5', '5', '4'], 'comments' => ['Original comment', null, null]];
}

test('participation requires login and consent and validates answers', function () {
    $this->get('/uat')->assertRedirect(route('login'));
    $this->post('/uat', studentSurvey())->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());
    $this->get('/uat')->assertInertia(fn (Assert $page) => $page->component('uat')->has('questions.tasks', 7)->has('questions.ratings', 10)->has('questions.sus', 10)->where('existing', null));
    $data = studentSurvey();
    $data['consent'] = false;
    $data['tasks'][1]['active'] = -1;
    $data['ratings'][3] = '6';
    $data['comments'][1] = str_repeat('x', 801);
    $this->post('/uat', $data)->assertSessionHasErrors(['consent', 'tasks.1.active', 'ratings.3', 'comments.1']);
    expect(session()->getOldInput('comments'))->toBeNull();
    $this->assertDatabaseCount('usability_responses', 0);
});

test('one encrypted response per writer supports edits and owner withdrawal', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $data = studentSurvey();
    $data['user_id'] = $other->id;
    $this->actingAs($user)->post('/uat', $data)->assertRedirect('/uat');
    expect(DB::table('usability_responses')->value('answers'))->not->toContain('Original comment');
    $data['comments'][0] = 'Changed';
    $this->post('/uat', $data)->assertRedirect('/uat');
    $this->assertDatabaseCount('usability_responses', 1);
    $this->actingAs($other)->get('/uat')->assertInertia(fn (Assert $page) => $page->where('existing', null));
    $this->delete('/uat')->assertRedirect();
    $this->actingAs($user)->get('/uat')->assertInertia(fn (Assert $page) => $page->where('existing.comments.0', 'Changed'));
    $this->delete('/uat')->assertRedirect();
    expect(UsabilityResponse::count())->toBe(0);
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
    $this->assertDatabaseCount('usability_responses',1);
});

test('SUS reverses even items and produces exact composite scores', function (array $items, float $score) {
    expect(SystemUsabilityScale::score($items))->toBe($score);
})->with([
    [[5, 1, 5, 1, 5, 1, 5, 1, 5, 1], 100.0],
    [[1, 5, 1, 5, 1, 5, 1, 5, 1, 5], 0.0],
    [array_fill(0, 10, 3), 50.0],
    [[4, 2, 4, 2, 4, 2, 4, 2, 4, 3], 72.5],
]);

test('invalid or missing usability answers cannot be scored or flashed', function () {
    $this->actingAs(User::factory()->create());
    foreach ([[], [1,2,3], array_fill(0,11,'3'), array_fill(0,10,'NA'), array_fill(0,10,'0'),
        array_fill(0,10,'6'), array_fill(0,10,null), array_fill(0,10,'1.5')] as $invalid) {
        $this->post('/uat', array_replace(studentSurvey(), ['sus' => $invalid]))->assertSessionHasErrors();
        expect(session()->getOldInput('sus'))->toBeNull();
    }
    $this->assertDatabaseCount('usability_responses', 0);
});

test('earlier encrypted responses are preserved and independently withdrawable', function () {
    $user = User::factory()->create();
    $old = studentSurvey();
    unset($old['sus'], $old['consent']);
    $old['ratings'] = array_slice($old['ratings'], 0, 8);
    $old['comments'][0] = 'Legacy sample';
    $record = UatResponse::create(['user_id' => $user->id, 'answers' => $old, 'consented_at' => now()]);
    $this->actingAs($user)->get('/uat')->assertInertia(fn (Assert $page) => $page->where('earlier', true)->where('existing', null));
    $this->post('/uat', studentSurvey())->assertSessionHasNoErrors();
    expect($record->fresh()->getRawOriginal('answers'))->toBe($record->getRawOriginal('answers'));
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/uat')
        ->assertInertia(fn (Assert $page) => $page->where('report.count', 1)->where('report.sus.mean', 50))->assertDontSee('Legacy sample');
    $this->get('/admin/uat?earlier=1')->assertInertia(fn (Assert $page) => $page
        ->where('report.sus', null)->where('report.count', 1)->has('report.ratings', 8)->where('report.comments.0.answers.0', 'Legacy sample'));
    expect($this->get('/admin/uat/export?earlier=1')->streamedContent())->not->toContain('SUS', 'Legacy sample');
    $this->delete('/uat/earlier')->assertRedirect();
    expect(UatResponse::count())->toBe(1);
    $this->actingAs($user)->delete('/uat/earlier')->assertRedirect();
    expect(UatResponse::count())->toBe(0)->and(UsabilityResponse::count())->toBe(1);
});

test('admin scores and exports count each current writer once and ignore custom ratings', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/uat', studentSurvey())->assertSessionHasNoErrors();
    $this->post('/uat', array_replace(studentSurvey(), ['sus' => [5,1,5,1,5,1,5,1,5,1], 'score' => 1]))->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create())->post('/uat', array_replace(studentSurvey(), ['sus' => [1,5,1,5,1,5,1,5,1,5]]))->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/uat')
        ->assertInertia(fn (Assert $page) => $page->where('report.sus.count', 2)->where('report.sus.mean', 50)
            ->where('report.sus.median', 50)->where('report.sus.scores', [0,100])->where('report.sus.distribution.80 to 100', 1));
    $csv = $this->get('/admin/uat/export')->streamedContent();
    expect($csv)->toContain('SUS,', ',mean,50', ',score,100', ',score,0', ',frequency,1')
        ->not->toContain($user->email, 'Original comment', 'user_id');
    $this->actingAs($user)->delete('/uat')->assertRedirect();
    expect(app(App\Services\UatReport::class)->build()['sus']['mean'])->toBe(0.0);
});
