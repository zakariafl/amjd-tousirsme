# AMJD Tourisme — Étape 8 : Connexion Google et mot de passe oublié

**À installer sur ton projet de l'étape 7.** Archive de mise à jour ; ne supprime pas les anciens dossiers, fichiers `.env`, utilisateurs, voyages ou réservations.

## 1. Copie les fichiers

Décompresser l'archive à la racine `C:\Users\faysal flk\Desktop\amjd-tourisme` (fusionner les dossiers). Remplacer uniquement les fichiers homonymes fournis. Vérifier que `backend/composer.json` est présent.

## 2. Ajouter la configuration Google

1. Ouvrir https://console.cloud.google.com/ et créer/sélectionner un projet.
2. Dans **Google Auth Platform / OAuth consent screen**, configurer le nom AMJD Tourisme, l'adresse de support et, si nécessaire, les utilisateurs de test.
3. Dans **Clients**, créer un **OAuth Client ID**, type **Web application**.
4. Ajouter **Origines JavaScript autorisées** : `http://localhost:5173` (éventuellement `http://127.0.0.1:5173` si tu l'utilises).
5. Copier le **Client ID**, qui ressemble à `...apps.googleusercontent.com`.
6. Ouvrir le fichier **`.env` à la racine du projet** (NE PAS l'écraser), et ajouter :

```dotenv
GOOGLE_CLIENT_ID=TON_CLIENT_ID.apps.googleusercontent.com
FRONTEND_BASE_URL=http://localhost:5173
MAIL_FROM=no-reply@amjd.local
MAIL_FROM_NAME=AMJD Tourisme
```

Pas besoin d'un secret client pour le bouton Google Identity Services utilisé ici. Ne publie pas tes fichiers `.env`.

Si ton app Google est en mode *test*, ajoute ton compte Google parmi les testeurs pour pouvoir la tester.

## 3. Installer la migration MySQL (important)

**Ta base Docker existe déjà.** Les scripts `docker-entrypoint-initdb.d` ne sont pas réexécutés sur un volume MySQL existant. Ne fais **pas** `docker compose down -v` : cela supprimerait la base Docker et ses comptes !

Dans CMD, depuis la racine du projet :

```cmd
cd /d "C:\Users\faysal flk\Desktop\amjd-tourisme"
docker compose up -d --build
```

Le build peut télécharger des dépendances Composer et la nouvelle image Mailpit.

Ouvre le client MySQL dans le conteneur :

```cmd
docker compose exec db mysql -u root -p amjd_tourisme
```

Il demandera **AMJD_DB_ROOT_PASSWORD**, le mot de passe du `.env` à la racine. Dans la console MySQL (invite `mysql>`), exécute :

```sql
SOURCE /docker-entrypoint-initdb.d/05-google-reset.sql;
SHOW COLUMNS FROM users LIKE 'google_sub';
SHOW TABLES LIKE 'password_reset_tokens';
exit
```

**N'exécute `SOURCE` qu'une seule fois.** Le SQL crée `google_sub`, `session_version` et deux tables de réinitialisation. Si tu as déjà exécuté la migration, ne la rejoue pas.

Si tu préfères installer la migration avant le build, passe par MySQL XAMPP/phpMyAdmin **en t'assurant de viser le bon serveur et la bonne base** (le port Docker est 3307 et le port XAMPP habituel est 3306).

## 4. Tester les fonctions

- Site React : http://localhost:5173
- Emails de développement : http://localhost:8025 (Mailpit)
- API : http://localhost:8000/api/health
- Crée d'abord un compte avec un email de test, clique sur **Connexion → Mot de passe oublié ?**, saisis cet email.
- Ouvre Mailpit : l'email de réinitialisation y apparaît. Clique le lien ; choisis un nouveau mot de passe (minimum 12 caractères).
- Reviens à la connexion et teste avec le nouveau mot de passe. Teste aussi que le lien ne fonctionne plus la deuxième fois.
- Ouvre la modale Connexion, clique sur le vrai bouton **Continuer avec Google** et utilise un compte Google de test. L'API vérifie le jeton Google avant de créer la session.
- Si ton email existe déjà via inscription classique, connecte-toi d'abord avec le mot de passe puis dans **Mon compte → Associer votre compte Google**. Tu pourras ensuite te connecter avec Google depuis la page Connexion.

## 5. Tests et diagnostic

```cmd
docker compose ps
docker compose exec api php tests/step8_unit.php
docker compose logs --tail=80 api mailpit
```

- **Google non configuré** : vérifier `GOOGLE_CLIENT_ID` dans le `.env` racine, puis `docker compose up -d --force-recreate api frontend`.
- **origin_mismatch** : vérifie que l'origine exacte `http://localhost:5173` est déclarée dans Google Cloud.
- **Route 500** après la connexion : vérifier que Composer a installé `/opt/amjd-vendor` pendant le build, et que la migration SQL a été exécutée.
- **Mail absent** : vérifier Mailpit et les logs PHP. Le message affiché dans le formulaire est volontairement identique, que le compte existe ou non.
- **Compte existant** : pas de liaison automatique par email ; se connecter normalement, puis associer Google dans « Mon compte ».

## Sécurité et limites

- Le jeton d'identité Google est vérifié côté PHP avec la bibliothèque Google officielle.
- Cookies de session HttpOnly et anti-CSRF préservés.
- Jetons de réinitialisation aléatoires de 32 octets, hash SHA-256 en MySQL, expiration de 30 minutes et usage unique.
- Les sessions existantes sont invalidées en incrémentant `session_version` lorsqu'un mot de passe est réinitialisé ; cela déconnecte aussi les sessions ouvertes avant la migration.
- Limitation basique par IP et par utilisateur dans MySQL : à renforcer avant une publication publique (proxy de confiance, protection par compte/IP, monitoring, CAPTCHA si abus).
- Mailpit est **un simulateur local**, il ne distribue pas de vrais emails. Pour une mise en production, configurer un fournisseur SMTP, activer TLS, utiliser HTTPS, une URL publique validée, des secrets protégés et de véritables vérifications end-to-end.
- N'ajoute **jamais** l'API Gmail pour ce besoin : « Continuer avec Google » utilise Google Identity Services, pas l'accès à la boîte mail.
- Après `composer install` côté Windows, commiter `backend/composer.lock` sur GitHub pour figer les dépendances ; le dossier `vendor` reste exclu.
