<?php
declare(strict_types=1);

// Replacement helpers for the legacy login and cart-deletion controllers.
function authenticate(PDO $db, string $email, string $password, bool $adminOnly = false): ?array
{
    $query = $db->prepare('SELECT id, name, email, password, type FROM users WHERE email = ? LIMIT 2');
    $query->execute([trim($email)]);
    $users = $query->fetchAll(PDO::FETCH_ASSOC);
    if (count($users) !== 1 || !password_verify($password, $users[0]['password'])) {
        return null;
    }
    $user = $users[0];
    if ($adminOnly && $user['type'] !== 'A') {
        return null;
    }
    unset($user['password']);
    return $user;
}

function csrfToken(array &$session): string
{
    if (!isset($session['csrf_token']) || !is_string($session['csrf_token'])) {
        $session['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $session['csrf_token'];
}

function validCsrf(array $session, mixed $submitted): bool
{
    return isset($session['csrf_token']) && is_string($session['csrf_token'])
        && $session['csrf_token'] !== '' && is_string($submitted)
        && hash_equals($session['csrf_token'], $submitted);
}

function removeCartItem(PDO $db, int $userId, int $cartId): bool
{
    if ($userId <= 0 || $cartId <= 0) {
        return false;
    }
    $query = $db->prepare('DELETE FROM cart WHERE id = ? AND user_id = ? AND status = 0');
    $query->execute([$cartId, $userId]);
    return $query->rowCount() === 1;
}
