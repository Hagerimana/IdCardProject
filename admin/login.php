<?php

require __DIR__ . '/../includes/bootstrap.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf($_POST['csrf_token'] ?? null);
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }

    if (!$errors && !$pdo) {
        $errors[] = 'The database is not connected yet. Import database/schema.sql into MySQL first.';
    } elseif (!$errors) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $errors[] = 'Username and password are required.';
        } else {
            $statement = $pdo->prepare('SELECT * FROM admins WHERE username = :username LIMIT 1');
            $statement->execute(['username' => $username]);
            $admin = $statement->fetch();

            if (!$admin || !password_verify($password, $admin['password_hash'])) {
                $errors[] = 'Invalid administrator credentials.';
            } else {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_name'] = $admin['full_name'];

                set_flash('success', 'Welcome back, administrator.');
                redirect(public_url('admin/dashboard.php'));
            }
        }
    }
}

page_start('Admin Login', 'admin-page');
?>
<section class="login-shell">
    <div class="login-panel">
        <span class="eyebrow">Read-only access</span>
        <h1 class="section-title">Administrator Login</h1>
        <p class="section-subtitle">Admins can consult inscriptions and verify records, but they cannot edit or delete them.</p>

        <?php if ($errors): ?>
            <div class="flash flash-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="grid-one">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" value="<?= old('username') ?>" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>
            </div>
            <div class="actions">
                <button class="btn btn-primary" type="submit">Login</button>
                <a class="action-link" href="<?= e(public_url('index.php')) ?>">Back To Registration</a>
            </div>
            <p class="hint">Use an administrator account created in the database for this installation.</p>
        </form>
    </div>
</section>
<?php page_end(); ?>

