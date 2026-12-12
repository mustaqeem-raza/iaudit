<?php

use App\Models\User;
use App\Models\UserRoleIaudit;
use Tests\TestCase;

uses(TestCase::class);

function userWithStoredRole(string $email, string $role): User
{
    $user = new User();
    $user->forceFill(['email' => $email, 'deleted_at' => null]);
    $user->setRelation('sharedRoles', collect());
    $user->setRelation('iauditRole', new UserRoleIaudit(['role' => $role]));

    return $user;
}

function setTestAppEnvironment(string $environment, string $url): void
{
    app()->instance('env', $environment);
    config(['app.env' => $environment, 'app.url' => $url]);
}

test('the bootstrap Administrator works on local and the named staging host only', function () {
    $user = userWithStoredRole('iaudit.administrator@example.com', 'administrator');

    setTestAppEnvironment('local', 'http://localhost');
    expect($user->databaseRole())->toBe('administrator');

    setTestAppEnvironment('production', 'https://audit.mustaqeemraza.com');
    expect($user->databaseRole())->toBe('administrator');

    setTestAppEnvironment('production', 'https://production.example.com');
    expect($user->databaseRole())->toBeNull();
});

test('the two test staff accounts can hold their iAudit roles on local and staging only', function () {
    setTestAppEnvironment('local', 'http://localhost');

    $director = userWithStoredRole('iaudit.director@example.com', 'director');
    $consultant = userWithStoredRole('iaudit.consultant@example.com', 'consultant');

    expect($director->isStaff())->toBeTrue()
        ->and($director->databaseRole())->toBe('director')
        ->and($consultant->isStaff())->toBeTrue()
        ->and($consultant->databaseRole())->toBe('consultant');

    setTestAppEnvironment('production', 'https://production.example.com');

    expect($director->isStaff())->toBeFalse()
        ->and($director->databaseRole())->toBeNull()
        ->and($consultant->isStaff())->toBeFalse()
        ->and($consultant->databaseRole())->toBeNull();
});

test('a direct iAudit role does not bypass the staff requirement for other users', function () {
    setTestAppEnvironment('local', 'http://localhost');

    $user = userWithStoredRole('ordinary@example.com', 'administrator');

    expect($user->isStaff())->toBeFalse()
        ->and($user->databaseRole())->toBeNull();
});
