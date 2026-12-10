<?php
declare(strict_types=1);

/**
 * Étape 8 : Google Identity Services + réinitialisation de mot de passe.
 * Les comptes restent dans la même table users et conservent leurs rôles.
 */

function optionalSetting(string $key, string $fallback = ''): string
{
    $value = getenv($key);
    if ($value !== false) {
        return (string) $value;
    }
    $local = dirname(__DIR__) . '/.env';
    if (is_file($local)) {
        $entries = parse_ini_file($local, false, INI_SCANNER_RAW);
        if (is_array($entries) && array_key_exists($key, $entries)) {
            return (string) $entries[$key];
        }
    }
    return $fallback;
}

function ensureExternalDependencies(): void
{
    $paths = [dirname(__DIR__) . '/vendor/autoload.php', '/opt/amjd-vendor/autoload.php'];
    foreach ($paths as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }
    throw new RuntimeException('Bibliothèques absentes : installer les dépendances Composer du backend.');
}

/** @return array<string, mixed> */
function googleAuthentication(PDO $pdo, array $data): array
{
    $credential = $data['credential'] ?? null;
    $linkRequested = $data['link'] ?? false;
    if (!is_bool($linkRequested)) reply(422, ['success' => false, 'error' => 'Paramètre de liaison invalide.']);
    if (!is_string($credential) || strlen($credential) < 100 || strlen($credential) > 4000) {
        reply(422, ['success' => false, 'error' => 'Identifiant Google invalide.']);
    }
    $clientId = optionalSetting('GOOGLE_CLIENT_ID');
    if ($clientId === '') {
        reply(503, ['success' => false, 'error' => 'Connexion Google non configurée.']);
    }

    ensureExternalDependencies();
    $client = new \Google\Client(['client_id' => $clientId]);
    // Signature, audience, issuer et expiration vérifiés par la bibliothèque Google.
    try {
        $claims = $client->verifyIdToken($credential);
    } catch (Throwable $e) {
        reply(401, ['success' => false, 'error' => 'Identifiant Google expiré ou invalide.']);
    }
    if (!is_array($claims) || !isset($claims['sub'], $claims['email'])
        || ($claims['email_verified'] ?? false) !== true) {
        reply(401, ['success' => false, 'error' => 'Authentification Google refusée.']);
    }
    $googleSub = (string) $claims['sub'];
    $email = strtolower(trim((string) $claims['email']));
    if (strlen($googleSub) < 1 || strlen($googleSub) > 255
        || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        reply(401, ['success' => false, 'error' => 'Compte Google invalide.']);
    }
    $name = trim((string) ($claims['name'] ?? 'Voyageur'));
    $name = mb_strlen_safe($name) >= 2 ? $name : 'Voyageur';
    $name = mb_cut_safe($name, 100);

    $currentAccount = $linkRequested ? requireUser($pdo) : null;
    if ($linkRequested && $currentAccount['email'] !== $email) {
        reply(409, ['success' => false, 'error' => 'Pour associer Google, utilisez la même adresse email que votre compte AMJD.']);
    }

    $pdo->beginTransaction();
    try {
        $bySub = $pdo->prepare('SELECT id, email FROM users WHERE google_sub = :sub FOR UPDATE');
        $bySub->execute([':sub' => $googleSub]);
        $linked = $bySub->fetch();
        if ($linked) {
            if ($linkRequested && (int) $linked['id'] !== (int) $currentAccount['id']) {
                $pdo->rollBack();
                reply(409, ['success' => false, 'error' => 'Ce compte Google est déjà associé à un autre compte.']);
            }
            // Identité externe immuable; on ne change jamais le rôle sur la base de Google.
            $userId = (int) $linked['id'];
        } else {
            $byEmail = $pdo->prepare('SELECT id, google_sub FROM users WHERE email = :email FOR UPDATE');
            $byEmail->execute([':email' => $email]);
            $sameEmail = $byEmail->fetch();
            if ($sameEmail) {
                // Pour éviter la prise de contrôle, le lien avec un compte existant
                // nécessite une session déjà authentifiée sur CE compte.
                $current = $linkRequested ? $currentAccount : null;
                if ($current === null || (int) $current['id'] !== (int) $sameEmail['id']
                    || !empty($sameEmail['google_sub'])) {
                    $pdo->rollBack();
                    reply(409, ['success' => false, 'error' => 'Ce compte existe déjà. Connectez-vous avec votre mot de passe, puis associez Google dans Mon compte.']);
                }
                $userId = (int) $current['id'];
                $update = $pdo->prepare('UPDATE users SET google_sub = :sub WHERE id = :id AND google_sub IS NULL');
                $update->execute([':sub' => $googleSub, ':id' => $userId]);
            } else {
                if ($linkRequested) {
                    $pdo->rollBack();
                    reply(409, ['success' => false, 'error' => 'Le compte Google doit utiliser le même email que votre compte existant.']);
                }
                // Un compte Google seul dispose d'un mot de passe aléatoire inconnu,
                // donc il ne peut pas être utilisé avec le formulaire email/mot de passe.
                $hash = password_hash(bin2hex(random_bytes(40)), PASSWORD_DEFAULT);
                $insert = $pdo->prepare(
                    "INSERT INTO users (name, email, password_hash, role, google_sub)
                     VALUES (:name, :email, :hash, 'client', :sub)"
                );
                $insert->execute([':name' => $name, ':email' => $email, ':hash' => $hash, ':sub' => $googleSub]);
                $userId = (int) $pdo->lastInsertId();
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    completeAuth($pdo, $userId);
    return requireUser($pdo);
}

function mb_strlen_safe(string $value): int
{
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    return $chars === false ? 0 : count($chars);
}

function mb_cut_safe(string $value, int $limit): string
{
    if (function_exists('mb_substr')) return mb_substr($value, 0, $limit, 'UTF-8');
    $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    return $chars === false ? 'Voyageur' : implode('', array_slice($chars, 0, $limit));
}

function resetRequestMessage(): array
{
    return ['message' => 'Si un compte utilisant cette adresse existe, un email de réinitialisation a été envoyé.'];
}

/** @return array<string,string> */
function requestPasswordReset(PDO $pdo, array $data): array
{
    $email = $data['email'] ?? null;
    if (!is_string($email)) {
        reply(422, ['success' => false, 'error' => 'Adresse email requise.']);
    }
    $email = strtolower(trim($email));
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        reply(422, ['success' => false, 'error' => 'Adresse email invalide.']);
    }

    // Rate limit côté SQL : limité par IP (sur un proxy fiable, adapter la source IP).
    $ipHash = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $pdo->beginTransaction();
    try {
        $count = $pdo->prepare('SELECT COUNT(*) FROM password_reset_rate_limits WHERE ip_hash = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR');
        $count->execute([$ipHash]);
        $overLimit = (int) $count->fetchColumn() >= 10;
        if (!$overLimit) {
            $insert = $pdo->prepare('INSERT INTO password_reset_rate_limits (ip_hash) VALUES (?)');
            $insert->execute([$ipHash]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    if ($overLimit) return resetRequestMessage();

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $userId = $stmt->fetchColumn();
    if ($userId === false) return resetRequestMessage();

    $count = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR');
    $count->execute([(int) $userId]);
    if ((int) $count->fetchColumn() >= 3) return resetRequestMessage();

    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $insert = $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 30 MINUTE)');
    $insert->execute([(int) $userId, $hash]);
    $id = (int) $pdo->lastInsertId();

    $site = rtrim(optionalSetting('FRONTEND_BASE_URL', 'http://localhost:5173'), '/');
    $url = $site . '/?reset_token=' . rawurlencode($token);
    try {
        sendResetEmail($email, $url);
    } catch (Throwable $e) {
        $pdo->prepare('DELETE FROM password_reset_tokens WHERE id = ?')->execute([$id]);
        error_log('[AMJD mail] Envoi impossible : ' . $e->getMessage());
        // Réponse générique pour ne jamais révéler la présence d'un email.
    }
    return resetRequestMessage();
}

function sendResetEmail(string $to, string $url): void
{
    ensureExternalDependencies();
    $host = optionalSetting('SMTP_HOST');
    if ($host === '') throw new RuntimeException('SMTP_HOST manquant.');
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = (int) optionalSetting('SMTP_PORT', '1025');
    $username = optionalSetting('SMTP_USER');
    $password = optionalSetting('SMTP_PASSWORD');
    $mail->SMTPAuth = $username !== '';
    if ($mail->SMTPAuth) {
        $mail->Username = $username;
        $mail->Password = $password;
    }
    $tls = strtolower(optionalSetting('SMTP_TLS', 'none'));
    // Désactive également le STARTTLS opportuniste sur le serveur Mailpit local.
    $mail->SMTPAutoTLS = $tls !== 'none';
    if ($tls === 'starttls') $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    elseif ($tls === 'smtps') $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(optionalSetting('MAIL_FROM', 'no-reply@amjd.local'), optionalSetting('MAIL_FROM_NAME', 'AMJD Tourisme'));
    $mail->addAddress($to);
    $mail->isHTML(false);
    $mail->Subject = 'AMJD Tourisme - Réinitialisation de votre mot de passe';
    $mail->Body = "Bonjour,\n\nUtilisez ce lien pour choisir un nouveau mot de passe (valide 30 minutes, usage unique) :\n$url\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez cet email.\n";
    $mail->send();
}

/** @return array<string,string> */
function resetPassword(PDO $pdo, array $data): array
{
    $token = $data['token'] ?? null;
    $password = $data['password'] ?? null;
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)
        || !is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
        reply(422, ['success' => false, 'error' => 'Lien invalide ou mot de passe non conforme (12 à 72 octets).']);
    }
    $tokenHash = hash('sha256', $token);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare('SELECT user_id FROM password_reset_tokens WHERE token_hash = :hash AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE');
        $query->execute([':hash' => $tokenHash]);
        $row = $query->fetch();
        if (!$row) {
            $pdo->rollBack();
            reply(400, ['success' => false, 'error' => 'Lien expiré ou déjà utilisé. Demandez un nouveau lien.']);
        }
        $userId = (int) $row['user_id'];
        $update = $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1 WHERE id = :id');
        $update->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $userId]);
        $used = $pdo->prepare('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :id AND used_at IS NULL');
        $used->execute([':id' => $userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    // Connexion volontairement non automatique après la réinitialisation.
    return ['message' => 'Mot de passe modifié. Reconnectez-vous avec le nouveau mot de passe.'];
}
