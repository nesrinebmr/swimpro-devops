<?php
require_once __DIR__ . '/config.php';

if (logged_in()) redirect('index.php');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $first = trim($_POST['first_name'] ?? '');
    $last = trim($_POST['last_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $license = trim($_POST['license_no'] ?? '');
    $birth = trim($_POST['birth_date'] ?? '');
    $sex = $_POST['sex'] ?? '';
    $club = ($_POST['club_id'] ?? '') !== ''
        ? (int)$_POST['club_id']
        : null;

    // 1. Vérification des champs obligatoires
    if (!$first || !$last || !$license || !$birth || !$email) {
        $error = 'Veuillez remplir tous les champs obligatoires.';
    }

    // 2. Vérification du format de l'e-mail
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Veuillez saisir une adresse e-mail valide.';
    }

    // 3. Vérification du mot de passe
    elseif (strlen($password) < 10) {
        $error = 'Le mot de passe doit contenir au moins 10 caractères.';
    }

    // 4. Vérification de la date de naissance
    elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) {
        $error = 'Format de date de naissance invalide.';
    }

    elseif (!checkdate(
        (int)substr($birth, 5, 2),
        (int)substr($birth, 8, 2),
        (int)substr($birth, 0, 4)
    )) {
        $error = 'La date de naissance saisie n\'existe pas.';
    }

    else {
        $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        $today = new DateTimeImmutable('today');

        if (!$birthDate || $birthDate->format('Y-m-d') !== $birth) {
            $error = 'Date de naissance invalide.';
        }

        elseif ($birthDate > $today) {
            $error = 'La date de naissance ne peut pas être dans le futur.';
        }

        elseif ($birthDate > $today->modify('-8 years')) {
            $error = 'Le nageur doit avoir au moins 8 ans pour créer un compte.';
        }

        // 5. Vérification du sexe
        elseif (!in_array($sex, ['F', 'M'], true)) {
            $error = 'Veuillez sélectionner un sexe valide.';
        }

        else {
            try {
                $pdo = db();

                // Vérification des doublons
                $q = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $q->execute([$email]);

                if ($q->fetch()) {
                    $error = 'Cette adresse e-mail est déjà utilisée.';
                } else {
                    $q = $pdo->prepare(
                        'SELECT id FROM swimmers WHERE license_no = ?'
                    );
                    $q->execute([$license]);

                    if ($q->fetch()) {
                        $error = 'Ce numéro de licence est déjà utilisé.';
                    }
                }

                if (!$error) {
                    $pdo->beginTransaction();

                    $q = $pdo->prepare(
                        'INSERT INTO swimmers
                        (license_no, first_name, last_name, birth_date, sex, club_id)
                        VALUES (?, ?, ?, ?, ?, ?)'
                    );

                    $q->execute([
                        $license, $first, $last, $birth, $sex, $club
                    ]);

                    $sid = (int)$pdo->lastInsertId();

                    if ($club) {
                        $pdo->prepare(
                            'INSERT INTO swimmer_club_history
                            (swimmer_id, club_id, joined_on)
                            VALUES (?, ?, CURDATE())'
                        )->execute([$sid, $club]);
                    }

                    $q = $pdo->prepare(
                        'INSERT INTO users
                        (name, email, password, role, club_id, swimmer_id)
                        VALUES (?, ?, ?, \'nageur\', ?, ?)'
                    );

                    $q->execute([
                        $first . ' ' . $last,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                        $club,
                        $sid
                    ]);

                    $uid = (int)$pdo->lastInsertId();

                    $pdo->commit();

                    session_regenerate_id(true);

                    $_SESSION['user'] = [
                        'id' => $uid,
                        'name' => $first . ' ' . $last,
                        'email' => $email,
                        'role' => 'nageur',
                        'club_id' => $club,
                        'swimmer_id' => $sid
                    ];

                    redirect('index.php');
                }

            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = 'Inscription impossible : vérifiez les informations saisies.';
            }
        }
    }
}

$clubs = [];

try {
    $clubs = db()->query(
        'SELECT id, name, city FROM clubs ORDER BY name'
    )->fetchAll();
} catch (Throwable $e) {}
?>

<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Créer un compte nageur — SwimPro</title>
<link rel="stylesheet" href="assets/style.css">
</head>

<body class="auth-page">

<a class="auth-back" href="index.php">← Retour à l'accueil</a>

<main class="auth-card register-card">

<div class="brand-mark">SP</div>
<span class="eyebrow">REJOIGNEZ SWIMPRO</span>

<h1>Créer un compte nageur</h1>

<p class="muted">
L'inscription publique est réservée aux nageurs.
Les autres comptes sont créés par l'administrateur.
</p>

<?php if ($error): ?>
<div class="alert error"><?= e($error) ?></div>
<?php endif; ?>

<form method="post">

<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

<div class="form-grid">

<div>
<label>Prénom</label>
<input name="first_name" required
value="<?= e($_POST['first_name'] ?? '') ?>">
</div>

<div>
<label>Nom</label>
<input name="last_name" required
value="<?= e($_POST['last_name'] ?? '') ?>">
</div>

<div>
<label>Adresse e-mail</label>
<input type="email" name="email" required
value="<?= e($_POST['email'] ?? '') ?>">
</div>

<div>
<label>Numéro de licence</label>
<input name="license_no" required
value="<?= e($_POST['license_no'] ?? '') ?>">
</div>

<div>
<label>Date de naissance</label>
<input type="date" name="birth_date" required
max="<?= date('Y-m-d', strtotime('-8 years')) ?>"
value="<?= e($_POST['birth_date'] ?? '') ?>">
<small>Âge minimum requis : 8 ans.</small>
</div>

<div>
<label>Sexe</label>
<select name="sex" required>
<option value="">Choisir</option>
<option value="F" <?= ($_POST['sex'] ?? '') === 'F' ? 'selected' : '' ?>>Féminin</option>
<option value="M" <?= ($_POST['sex'] ?? '') === 'M' ? 'selected' : '' ?>>Masculin</option>
</select>
</div>

<div class="span2">
<label>Club actuel (facultatif)</label>
<select name="club_id">
<option value="">Je n'appartiens pas encore à un club</option>
<?php foreach ($clubs as $c): ?>
<option value="<?= $c['id'] ?>"
<?= (string)($_POST['club_id'] ?? '') === (string)$c['id'] ? 'selected' : '' ?>>
<?= e($c['name'] . ($c['city'] ? ' — ' . $c['city'] : '')) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="span2">
<label>Mot de passe (10 caractères minimum)</label>
<input type="password" name="password"
minlength="10" required autocomplete="new-password">
</div>

</div>

<button class="btn primary full">Créer mon compte nageur</button>

</form>

<p class="auth-switch">
Vous avez déjà un compte ?
<a href="login.php">Se connecter</a>
</p>

</main>
</body>
</html>
