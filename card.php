<?php

require __DIR__ . '/includes/bootstrap.php';

if (!$pdo) {
    set_flash('error', 'The database is not connected yet. Import database/schema.sql into MySQL first.');
    redirect(public_url('index.php'));
}

$citizenId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($citizenId < 1) {
    set_flash('error', 'Citizen record not found.');
    redirect(public_url('index.php'));
}

if (!has_card_access($citizenId)) {
    set_flash('error', 'You do not have permission to view that card preview.');
    redirect(public_url('index.php'));
}

$statement = $pdo->prepare('SELECT * FROM citizens WHERE id = :id LIMIT 1');
$statement->execute(['id' => $citizenId]);
$citizen = $statement->fetch();

if (!$citizen) {
    set_flash('error', 'Citizen record not found.');
    redirect(public_url('index.php'));
}

$cardRelativePath = card_relative_path((int) $citizen['id']);
$cardAbsolutePath = project_root() . '/' . $cardRelativePath;

generate_card_svg($citizen, $cardAbsolutePath);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'email') {
    try {
        require_valid_csrf($_POST['csrf_token'] ?? null);
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect(public_url('card.php?id=' . $citizenId));
    }

    $recipient = trim($_POST['recipient_email'] ?? '');

    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please provide a valid email address.');
    } elseif (send_card_email($recipient, $citizen)) {
        set_flash('success', 'The card was sent to the email address you provided.');
    } else {
        set_flash('error', 'Email sending failed. Please confirm your PHP mail configuration in XAMPP.');
    }

    redirect(public_url('card.php?id=' . $citizenId));
}

page_start('Card Preview');
?>
<section class="card-layout">
    <div class="card-panel">
        <span class="eyebrow">Generated card</span>
        <h2 class="section-title">Citizen Card Preview</h2>
        <p class="section-subtitle">The registration is stored in MySQL and the card is ready for printing, SVG download, or browser-side PNG / JPG export.</p>
        <object class="card-frame" data="<?= e(public_url($cardRelativePath)) ?>" type="image/svg+xml">
            <img src="<?= e(public_url($cardRelativePath)) ?>" alt="Generated identity card">
        </object>
        <div class="card-actions" style="margin-top: 22px;">
            <button class="btn btn-primary" type="button" onclick="window.print()">Print Card</button>
            <a class="btn btn-secondary" href="<?= e(public_url($cardRelativePath)) ?>" download="national-id-card-<?= e($citizen['id_number']) ?>.svg">Download SVG</a>
            <button class="btn btn-secondary" type="button" data-export-format="png" data-svg-url="<?= e(public_url($cardRelativePath)) ?>" data-filename-base="national-id-card-<?= e($citizen['id_number']) ?>">Download PNG</button>
            <button class="btn btn-secondary" type="button" data-export-format="jpg" data-svg-url="<?= e(public_url($cardRelativePath)) ?>" data-filename-base="national-id-card-<?= e($citizen['id_number']) ?>">Download JPG</button>
        </div>
    </div>

    <aside class="card-meta">
        <section class="stats-card">
            <span class="eyebrow">Generated number</span>
            <strong><?= e($citizen['id_number']) ?></strong>
            <p class="hint">Province code <?= e($citizen['province_code']) ?>, commune code <?= e($citizen['commune_code']) ?>.</p>
        </section>

        <section class="stats-card">
            <h2 class="section-title">Citizen Summary</h2>
            <div class="detail-list">
                <div><strong>Name</strong><?= e(full_name($citizen)) ?></div>
                <div><strong>Birth Date</strong><?= e($citizen['birth_date']) ?></div>
                <div><strong>Gender</strong><?= e(ucfirst($citizen['gender'])) ?></div>
                <div><strong>Function</strong><?= e($citizen['occupation']) ?></div>
                <div><strong>Location</strong><?= e($citizen['province_name'] . ' / ' . $citizen['commune_name'] . ' / ' . $citizen['district_name']) ?></div>
                <div><strong>Father</strong><?= e($citizen['father_name']) ?></div>
                <div><strong>Mother</strong><?= e($citizen['mother_name']) ?></div>
            </div>
        </section>

        <section class="stats-card">
            <h2 class="section-title">Email Card</h2>
            <p class="hint">Send the SVG version of the card by email. This depends on your PHP mail configuration in XAMPP.</p>
            <form method="POST" class="grid-one">
                <input type="hidden" name="id" value="<?= (int) $citizen['id'] ?>">
                <input type="hidden" name="action" value="email">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="field">
                    <label for="recipient_email">Recipient Email</label>
                    <input id="recipient_email" type="email" name="recipient_email" value="<?= e($citizen['email'] ?? '') ?>" placeholder="citizen@example.com">
                </div>
                <button class="btn btn-accent" type="submit">Send By Email</button>
            </form>
        </section>
    </aside>
</section>
<?php page_end([public_url('assets/js/app.js')]); ?>



