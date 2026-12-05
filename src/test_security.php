<?php
declare(strict_types=1);
require __DIR__ . '/security.php';

function check(bool $result, string $label): void
{
    if (!$result) {
        throw new RuntimeException($label);
    }
}

$session = [];
$token = csrfToken($session);
check(strlen($token) === 64, 'token size');
check(csrfToken($session) === $token, 'stable session token');
check(validCsrf($session, $token), 'valid token');
check(!validCsrf($session, 'invalid'), 'invalid token');
check(!validCsrf([], $token), 'missing session token');
check(!validCsrf($session, []), 'malformed token');
$hash = password_hash('example-not-a-real-password', PASSWORD_DEFAULT);
check(password_verify('example-not-a-real-password', $hash), 'password hash');
check(!password_verify('wrong', $hash), 'wrong password');
echo "PASS: 8 offline security checks\n";
