<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/ExternalAuth.php';
function equals($actual, $expected, $message): void {
    if ($actual !== $expected) { throw new RuntimeException("$message : attendu " . var_export($expected, true) . ' obtenu ' . var_export($actual, true)); }
    echo "PASS $message\n";
}
equals(strlen(hash('sha256', bin2hex(random_bytes(32)))), 64, 'hash de jeton');
equals(mb_cut_safe('bonjour', 4), 'bonj', 'limitation du nom');
equals(mb_cut_safe('Éléonore', 4), 'Éléo', 'limitation UTF-8');
equals(isset(resetRequestMessage()['message']), true, 'réponse générique');
echo "Étape 8 : tests unitaires OK.\n";
