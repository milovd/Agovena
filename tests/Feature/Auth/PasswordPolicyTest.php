<?php

declare(strict_types=1);

use App\Agovena\Auth\PasswordPolicy;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * @return array{fails: bool, messages: list<string>}
 */
function passwordPolicyCheck(string $password): array
{
    $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]]);

    return ['fails' => $validator->fails(), 'messages' => array_values($validator->errors()->all())];
}

test('the password policy lists its five requirements in a fixed order', function () {
    App::setLocale('en');

    $requirements = PasswordPolicy::requirements();

    expect(array_column($requirements, 'key'))->toBe(['length', 'uppercase', 'lowercase', 'number', 'symbol'])
        ->and(PasswordPolicy::MIN_LENGTH)->toBe(10)
        ->and($requirements[0]['label'])->toBe('At least 10 characters')
        ->and($requirements[1]['label'])->toBe('An uppercase letter')
        ->and($requirements[2]['label'])->toBe('A lowercase letter')
        ->and($requirements[3]['label'])->toBe('A number')
        ->and($requirements[4]['label'])->toBe('A special character');
});

test('the password policy labels are translated to Dutch', function () {
    App::setLocale('nl');

    expect(array_column(PasswordPolicy::requirements(), 'label'))->toBe([
        'Minimaal 10 tekens',
        'Een hoofdletter',
        'Een kleine letter',
        'Een cijfer',
        'Een speciaal teken',
    ]);
});

test('the default password rule is the Agovena password policy', function (string $password) {
    expect(passwordPolicyCheck($password)['fails'])->toBeTrue();
})->with([
    'common weak password' => ['password123'],
    'too short' => ['Abcdef1!x'],
    'no uppercase' => ['abcdefgh1!'],
    'no lowercase' => ['ABCDEFGH1!'],
    'no number' => ['Abcdefghi!'],
    'no special character' => ['Abcdefgh12'],
]);

test('the default password rule accepts a password that meets every requirement', function (string $password) {
    expect(passwordPolicyCheck($password)['fails'])->toBeFalse();
})->with([
    'ascii' => ['Agovena-Pass-2026!'],
    'exactly ten characters' => ['Abcdefg1!x'],
    'space counts as special character' => ['Abcdefg 1x'],
    'multibyte letters' => ['Ééééééé1!x'],
]);

test('the default password rule counts characters, not bytes', function () {
    // Nine characters, but more than ten bytes.
    expect(passwordPolicyCheck('Ééééééé1!')['fails'])->toBeTrue();
});

test('the default password rule is exposed through PasswordPolicy::rule()', function () {
    expect(PasswordPolicy::rule())->toBeInstanceOf(Password::class)
        ->and(Password::defaults())->toEqual(PasswordPolicy::rule());
});

test('password rule messages exist in Dutch', function () {
    App::setLocale('nl');

    $messages = implode(' ', passwordPolicyCheck('abcdefghij')['messages']);

    expect($messages)->toContain('hoofdletter')
        ->toContain('cijfer')
        ->toContain('speciaal teken')
        ->not->toContain('validation.');
});
