<?php

require __DIR__ . '/../includes/bootstrap.php';

require_admin();

if (!$pdo) {
    set_flash('error', 'The database is not connected yet. Import database/schema.sql into MySQL first.');
    redirect(public_url('admin/login.php'));
}

$search = trim($_GET['q'] ?? '');

$sql = 'SELECT id, id_number, first_name, surname, birth_date, gender, occupation, province_name, commune_name, district_name, created_at
        FROM citizens';
$params = [];

if ($search !== '') {
    $sql .= ' WHERE id_number LIKE :search OR first_name LIKE :search OR surname LIKE :search OR province_name LIKE :search OR commune_name LIKE :search';
    $params['search'] = '%' . $search . '%';
}

$sql .= ' ORDER BY id DESC LIMIT 200';

$statement = $pdo->prepare($sql);
$statement->execute($params);
$citizens = $statement->fetchAll();

$countStatement = $pdo->query('SELECT COUNT(*) FROM citizens');
$totalCitizens = (int) $countStatement->fetchColumn();

page_start('Admin Dashboard');
?>
<section class="main-grid">
    <div class="table-panel">
        <div class="table-toolbar">
            <div>
                <span class="eyebrow">Admin dashboard</span>
                <h1 class="section-title">Citizen Inscriptions</h1>
                <p class="section-subtitle">Read-only consultation area for submitted identity card records.</p>
            </div>
            <form method="GET" class="toolbar">
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search by ID number, name, province, commune">
                <button class="btn btn-secondary" type="submit">Search</button>
                <a class="btn btn-primary" href="<?= e(public_url('admin/dashboard.php')) ?>">Reset</a>
            </form>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID Number</th>
                        <th>Citizen</th>
                        <th>Birth / Gender</th>
                        <th>Function</th>
                        <th>Location</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$citizens): ?>
                        <tr>
                            <td colspan="6">No inscriptions found yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($citizens as $citizen): ?>
                        <tr>
                            <td><span class="badge"><?= e($citizen['id_number']) ?></span></td>
                            <td><?= e($citizen['first_name'] . ' ' . $citizen['surname']) ?></td>
                            <td><?= e($citizen['birth_date']) ?><br><?= e(ucfirst($citizen['gender'])) ?></td>
                            <td><?= e($citizen['occupation']) ?></td>
                            <td><?= e($citizen['province_name']) ?><br><?= e($citizen['commune_name']) ?><br><?= e($citizen['district_name']) ?></td>
                            <td><?= e($citizen['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <aside class="sidebar">
        <section class="stats-card">
            <span class="eyebrow">Overview</span>
            <strong><?= $totalCitizens ?></strong>
            <p class="hint">Total inscriptions currently stored in the citizen database.</p>
        </section>

        <section class="stats-card">
            <span class="eyebrow">Admin account</span>
            <strong><?= e((string) ($_SESSION['admin_name'] ?? 'Administrator')) ?></strong>
            <p class="hint">This area is intentionally read-only to match the project brief.</p>
            <div class="actions" style="margin-top: 14px;">
                <a class="btn btn-secondary" href="<?= e(public_url('index.php')) ?>">New Registration</a>
                <a class="btn btn-accent" href="<?= e(public_url('admin/logout.php')) ?>">Logout</a>
            </div>
        </section>
    </aside>
</section>
<?php page_end(); ?>

