<?php

namespace App\Actions\Fortify;

use App\Enums\AdminAlert;
use App\Models\User;
use App\Services\AdminAlerts;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique(User::class),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],
            'password' => $this->passwordRules(),
            // That this is a test version: offline at times, data may be lost.
            'accepts_test_terms' => ['accepted'],
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'username' => $input['username'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
            'accepted_test_terms_at' => now(),
        ]);

        AdminAlerts::send(AdminAlert::NewUser, $user, [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
        ], route('admin.users.index'));

        return $user;
    }
}
