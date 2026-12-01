<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the privacy notice is open to everyone and names the controller', function (bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->get('/privacy')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('PrivacyNotice')
            ->where('controller', config('app.privacy.controller'))
            ->where('email', config('app.privacy.email'))
            ->where('updated', config('app.privacy.updated')));
})->with(['a guest' => false, 'a signed-in user' => true]);

test('the privacy notice names a real controller and contact address', function () {
    expect(config('app.privacy.controller'))->toBeString()->not->toBeEmpty()
        ->and(filter_var(config('app.privacy.email'), FILTER_VALIDATE_EMAIL))->not->toBeFalse()
        ->and(config('app.privacy.updated'))->toMatch('/^\d{4}-\d{2}-\d{2}$/');
});
