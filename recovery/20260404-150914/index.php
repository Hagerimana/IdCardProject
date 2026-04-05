<?php

require __DIR__ . '/includes/bootstrap.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_valid_csrf($_POST['csrf_token'] ?? null);
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }

    if (!$pdo) {
        $errors[] = 'The database is not connected yet. Import database/schema.sql into MySQL first.';
    }

    $firstName = trim($_POST['first_name'] ?? '');
    $surname = trim($_POST['surname'] ?? '');
    $birthDate = trim($_POST['birth_date'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $province = trim($_POST['province_name'] ?? '');
    $commune = trim($_POST['commune_name'] ?? '');
    $district = trim($_POST['district_name'] ?? '');
    $fatherCardNumber = trim($_POST['father_card_number'] ?? '');
    $fatherNameInput = trim($_POST['father_name'] ?? '');
    $motherCardNumber = trim($_POST['mother_card_number'] ?? '');
    $motherNameInput = trim($_POST['mother_name'] ?? '');
    $croppedPhotoData = trim($_POST['photo_cropped_data'] ?? '');

    foreach ([
        'First name' => $firstName,
        'Surname' => $surname,
        'Birth date' => $birthDate,
        'Gender' => $gender,
        'Function' => $occupation,
        'Province' => $province,
        'Commune' => $commune,
        'District / Quarter' => $district,
    ] as $label => $value) {
        if ($value === '') {
            $errors[] = $label . ' is required.';
        }
    }

    if ($province !== '' && (!isset($locations[$province]) || !in_array($commune, $locations[$province], true))) {
        $errors[] = 'The selected commune does not belong to the selected province.';
    }

    $districtOptions = district_options($districtDataset, $province, $commune);
    if ($district !== '' && $districtOptions !== [] && !in_array($district, $districtOptions, true)) {
        $errors[] = 'Select a district / quarter from the list for the chosen commune.';
    }

    if ($birthDate !== '') {
        $birthDateObject = DateTimeImmutable::createFromFormat('Y-m-d', $birthDate);
        $birthDateParse = DateTimeImmutable::getLastErrors();

        if (!$birthDateObject || ($birthDateParse['warning_count'] ?? 0) > 0 || ($birthDateParse['error_count'] ?? 0) > 0) {
            $errors[] = 'The birth date is invalid.';
        } else {
            $registrationDate = new DateTimeImmutable('today');

            if ($birthDateObject > $registrationDate) {
                $errors[] = 'The birth date cannot be in the future.';
            } else {
                $age = $birthDateObject->diff($registrationDate)->y;
                if ($age < 16) {
                    $errors[] = 'This person is not allowed to receive an ID card. Minimum age is 16 years at registration date.';
                }
            }
        }
    }

    if ($gender !== '' && !in_array($gender, ['male', 'female'], true)) {
        $errors[] = 'The selected gender is invalid.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'The email address is invalid.';
    }

    if ($fatherCardNumber !== '' && !is_valid_card_number($fatherCardNumber)) {
        $errors[] = 'Father card number must use the format 001-001-00000001.';
    }

    if ($motherCardNumber !== '' && !is_valid_card_number($motherCardNumber)) {
        $errors[] = 'Mother card number must use the format 001-001-00000001.';
    }

    $fatherName = $fatherNameInput;
    $motherName = $motherNameInput;
    $fatherSource = $fatherNameInput !== '' ? 'manual' : 'lookup';
    $motherSource = $motherNameInput !== '' ? 'manual' : 'lookup';

    if ($pdo) {
        if ($fatherCardNumber !== '' && is_valid_card_number($fatherCardNumber)) {
            $fatherRecord = find_parent_record($pdo, $fatherCardNumber);
            if ($fatherRecord && $fatherRecord['gender'] === 'male') {
                $fatherName = full_name($fatherRecord);
                $fatherSource = 'lookup';
            } elseif ($fatherRecord && $fatherRecord['gender'] !== 'male') {
                $errors[] = 'The father card number belongs to a female citizen. Please use a male parent card number or enter the father name manually.';
            } elseif ($fatherNameInput === '') {
                $errors[] = 'Father card number was not found. Please enter the father name manually.';
            }
        }

        if ($motherCardNumber !== '' && is_valid_card_number($motherCardNumber)) {
            $motherRecord = find_parent_record($pdo, $motherCardNumber);
            if ($motherRecord && $motherRecord['gender'] === 'female') {
                $motherName = full_name($motherRecord);
                $motherSource = 'lookup';
            } elseif ($motherRecord && $motherRecord['gender'] !== 'female') {
                $errors[] = 'The mother card number belongs to a male citizen. Please use a female parent card number or enter the mother name manually.';
            } elseif ($motherNameInput === '') {
                $errors[] = 'Mother card number was not found. Please enter the mother name manually.';
            }
        }
    }

    if ($fatherName === '') {
        $errors[] = 'Father name is required, either from lookup or manual entry.';
    }

    if ($motherName === '') {
        $errors[] = 'Mother name is required, either from lookup or manual entry.';
    }

    if (empty($_FILES['photo']['name'] ?? '') && $croppedPhotoData === '') {
        $errors[] = 'A citizen photo is required.';
    }

    if (!$errors && $pdo) {
        try {
            $photo = $croppedPhotoData !== ''
                ? save_cropped_photo_data($croppedPhotoData)
                : save_uploaded_photo($_FILES['photo']);
            $provinceCode = $locationIndex['province_codes'][$province];
            $communeCode = $locationIndex['commune_codes'][$commune];

            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'INSERT INTO citizens (
                    id_number, first_name, surname, birth_date, gender, occupation, email,
                    photo_path, province_name, province_code, commune_name, commune_code,
                    district_name, father_card_number, father_name, father_name_source,
                    mother_card_number, mother_name, mother_name_source
                ) VALUES (
                    NULL, :first_name, :surname, :birth_date, :gender, :occupation, :email,
                    :photo_path, :province_name, :province_code, :commune_name, :commune_code,
                    :district_name, :father_card_number, :father_name, :father_name_source,
                    :mother_card_number, :mother_name, :mother_name_source
                )'
            );

            $statement->execute([
                'first_name' => $firstName,
                'surname' => $surname,
                'birth_date' => $birthDate,
                'gender' => $gender,
                'occupation' => $occupation,
                'email' => $email ?: null,
                'photo_path' => $photo['relative_path'],
                'province_name' => $province,
                'province_code' => $provinceCode,
                'commune_name' => $commune,
                'commune_code' => $communeCode,
                'district_name' => $district,
                'father_card_number' => $fatherCardNumber ?: null,
                'father_name' => $fatherName,
                'father_name_source' => $fatherSource,
                'mother_card_number' => $motherCardNumber ?: null,
                'mother_name' => $motherName,
                'mother_name_source' => $motherSource,
            ]);

            $citizenId = (int) $pdo->lastInsertId();
            $idNumber = sprintf('%s-%s-%08d', $provinceCode, $communeCode, $citizenId);

            $update = $pdo->prepare('UPDATE citizens SET id_number = :id_number WHERE id = :id');
            $update->execute([
                'id_number' => $idNumber,
                'id' => $citizenId,
            ]);

            $pdo->commit();

            $citizenQuery = $pdo->prepare('SELECT * FROM citizens WHERE id = :id LIMIT 1');
            $citizenQuery->execute(['id' => $citizenId]);
            $citizen = $citizenQuery->fetch();

            generate_card_svg($citizen, project_root() . '/' . card_relative_path($citizenId));
            grant_card_access($citizenId);

            set_flash('success', 'Citizen registered successfully. The identity number was generated and the card is ready.');
            redirect(public_url('card.php?id=' . $citizenId));
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Registration failed: ' . $exception->getMessage();
        }
    }
}

page_start('Registration', 'registration-page');
?>
<section class="hero">
    <div class="hero-copy">
        <span class="eyebrow">Digital inscription</span>
        <h1>Build identity cards with province-aware numbering and parent verification.</h1>
        <p>This registration flow follows your brief: collect citizen information, validate parent card numbers, generate a unique national ID number, and return a printable card immediately after submission.</p>
        <div class="hero-points">
            <div><strong>Automatic numbering</strong><br>Province codes follow province alphabetical order, while commune codes are generated from the overall commune alphabetical order.</div>
            <div><strong>Parent card verification</strong><br>Father and mother card numbers are checked against existing citizen records before manual fallback is allowed.</div>
            <div><strong>Admin visibility</strong><br>All inscriptions are stored in MySQL and exposed through a read-only administrator dashboard.</div>
        </div>
    </div>
    <aside class="hero-card">
        <div>
            <span class="eyebrow">Generated format</span>
            <div class="card-sample">
                <strong>001-001-00000001</strong>
                <p>Province code + commune code + citizen sequence</p>
            </div>
        </div>
        <div>
            <p>The district / quarter field is stored directly now, and the province + commune options are already seeded from Burundi's 2023 reform dataset.</p>
        </div>
    </aside>
</section>

<section class="main-grid">
    <div class="content-panel">
        <h2 class="section-title">Citizen Registration Form</h2>
        <p class="section-subtitle">Fill every required field, check the parent card numbers, and submit the registration to create the ID card.</p>

        <?php if ($pdoError): ?>
            <div class="setup-box">
                <strong>Database setup still needed.</strong>
                <p class="hint">Current connection error: <?= e($pdoError) ?></p>
                <p class="hint">Import <code>database/schema.sql</code> into MySQL, then refresh this page.</p>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="flash flash-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="grid-one">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="photo_cropped_data" value="" data-photo-cropped-data>
            <div class="grid-two">
                <div class="field">
                    <label for="first_name">Name</label>
                    <input id="first_name" name="first_name" value="<?= old('first_name') ?>" required>
                </div>
                <div class="field">
                    <label for="surname">Surname</label>
                    <input id="surname" name="surname" value="<?= old('surname') ?>" required>
                </div>
            </div>

            <div class="grid-two">
                <div class="field">
                    <label for="birth_date">Birthday Date</label>
                    <input id="birth_date" type="date" name="birth_date" value="<?= old('birth_date') ?>" required>
                </div>
                <div class="field">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender" required>
                        <option value="">Choose gender</option>
                        <option value="male" <?= old('gender') === 'male' ? 'selected' : '' ?>>Male</option>
                        <option value="female" <?= old('gender') === 'female' ? 'selected' : '' ?>>Female</option>
                    </select>
                    <small>Added so parent lookup can correctly detect father and mother records for future citizens.</small>
                </div>
            </div>

            <div class="grid-two">
                <div class="field">
                    <label for="occupation">Function</label>
                    <input id="occupation" name="occupation" value="<?= old('occupation') ?>" required>
                </div>
                <div class="field">
                    <label for="email">Email Address</label>
                    <input id="email" type="email" name="email" value="<?= old('email') ?>" placeholder="Optional for card email delivery">
                </div>
            </div>

            <div class="grid-two">
                <div class="field">
                    <label for="province_name">Province</label>
                    <select id="province_name" name="province_name" data-province-select required>
                        <option value="">Choose a province</option>
                        <?php foreach ($locations as $provinceName => $communes): ?>
                            <option value="<?= e($provinceName) ?>" <?= old('province_name') === $provinceName ? 'selected' : '' ?>><?= e($provinceName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="commune_name">Commune</label>
                    <select id="commune_name" name="commune_name" data-commune-select data-selected="<?= old('commune_name') ?>" <?= old('province_name') === '' ? 'disabled' : '' ?> required>
                        <option value="">Choose a commune</option>
                    </select>
                </div>
            </div>

            <div class="field">
                <label for="district_name">District / Quarter</label>
                <select id="district_name" name="district_name" data-district-select data-selected="<?= old('district_name') ?>" <?= old('commune_name') === '' ? 'disabled' : '' ?> required>
                    <option value="">Choose a district / quarter</option>
                </select>
                <small>District / quarter options are now generated from the selected commune.</small>
            </div>

            <div class="grid-two">
                <section class="parent-group" data-parent-wrapper="father">
                    <h3>Father Information</h3>
                    <div class="field">
                        <label for="father_card_number">Father Card Number</label>
                        <div class="inline-action">
                            <input id="father_card_number" name="father_card_number" value="<?= old('father_card_number') ?>" data-parent-card placeholder="001-001-00000001">
                            <button class="btn btn-secondary" type="button" data-parent-lookup="father" data-expected-gender="male" data-lookup-url="<?= e(public_url('lookup_parent.php')) ?>">Verify</button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="father_name">Father Name</label>
                        <input id="father_name" name="father_name" value="<?= old('father_name') ?>" data-parent-name placeholder="Filled automatically or typed manually if not found">
                    </div>
                    <div class="status-note" data-parent-note></div>
                </section>

                <section class="parent-group" data-parent-wrapper="mother">
                    <h3>Mother Information</h3>
                    <div class="field">
                        <label for="mother_card_number">Mother Card Number</label>
                        <div class="inline-action">
                            <input id="mother_card_number" name="mother_card_number" value="<?= old('mother_card_number') ?>" data-parent-card placeholder="001-001-00000001">
                            <button class="btn btn-secondary" type="button" data-parent-lookup="mother" data-expected-gender="female" data-lookup-url="<?= e(public_url('lookup_parent.php')) ?>">Verify</button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="mother_name">Mother Name</label>
                        <input id="mother_name" name="mother_name" value="<?= old('mother_name') ?>" data-parent-name placeholder="Filled automatically or typed manually if not found">
                    </div>
                    <div class="status-note" data-parent-note></div>
                </section>
            </div>

            <div class="grid-two">
                <div class="field">
                    <label for="photo">Citizen Photo</label>
                    <input id="photo" name="photo" type="file" accept="image/*" data-photo-input required>
                    <div class="photo-tools">
                        <button class="btn btn-secondary" type="button" data-photo-edit>Edit Photo</button>
                        <button class="btn btn-secondary" type="button" data-photo-reset>Remove Photo</button>
                    </div>
                    <small data-photo-status>Use a clear portrait photo in JPG, PNG, GIF, or WEBP format.</small>
                </div>
                <div class="photo-preview" data-photo-preview>
                    <span>Your selected passport-style photo will appear here.</span>
                </div>
            </div>

            <div class="actions">
                <button class="btn btn-primary" type="submit">Submit Registration</button>
                <a class="action-link" href="<?= e(public_url('admin/login.php')) ?>">Open Admin Area</a>
            </div>
        </form>

        <div class="photo-editor-modal" data-photo-editor-modal hidden>
            <div class="photo-editor-dialog" role="dialog" aria-modal="true" aria-label="Edit citizen photo">
                <div class="photo-editor-header">
                    <h3>Adjust Citizen Photo</h3>
                    <button class="btn btn-secondary" type="button" data-photo-editor-close>Close</button>
                </div>
                <p class="photo-editor-hint">Move image and rotate if needed, then drag the crop box and corner handles to select exactly the part of the photo to keep.</p>
                <div class="photo-editor-stage" data-photo-editor-stage>
                    <canvas data-photo-editor-canvas width="360" height="450"></canvas>
                    <div class="photo-editor-frame" aria-hidden="true"></div>
                    <div class="photo-crop-box is-passport" data-photo-crop-box aria-label="Crop selection box">
                        <button type="button" class="photo-crop-handle is-nw" data-photo-crop-handle="nw" aria-label="Resize crop top left"></button>
                        <button type="button" class="photo-crop-handle is-ne" data-photo-crop-handle="ne" aria-label="Resize crop top right"></button>
                        <button type="button" class="photo-crop-handle is-sw" data-photo-crop-handle="sw" aria-label="Resize crop bottom left"></button>
                        <button type="button" class="photo-crop-handle is-se" data-photo-crop-handle="se" aria-label="Resize crop bottom right"></button>
                        <div class="photo-passport-guide" aria-hidden="true"></div>
                        <div class="photo-passport-guide" aria-hidden="true"></div>
                    </div>
                </div>
                <div class="photo-editor-grid">
                    <div class="photo-editor-controls">
                        <label for="photo_crop_shape">Crop Shape</label>
                        <select id="photo_crop_shape" data-photo-crop-shape>
                            <option value="passport" selected>Passport Rectangle</option>
                            <option value="square">Square</option>
                        </select>
                        <span>Drag corners to resize</span>
                    </div>
                </div>
                <div class="actions">
                    <button class="btn btn-secondary" type="button" data-photo-rotate-left>Rotate Left</button>
                    <button class="btn btn-secondary" type="button" data-photo-rotate-right>Rotate Right</button>
                    <button class="btn btn-secondary" type="button" data-photo-editor-reset>Reset</button>
                    <button class="btn btn-primary" type="button" data-photo-editor-apply>Apply Crop</button>
                </div>
            </div>
        </div>
    </div>

    <aside class="sidebar">
        <section class="stats-card">
            <span class="eyebrow">Form rules</span>
            <strong>42 communes</strong>
            <p class="hint">Grouped under the 5 provinces from the 2023 reform and coded alphabetically behind the scenes.</p>
        </section>

        <section class="stats-card">
            <span class="eyebrow">Validation</span>
            <ul class="helper-list">
                <li>Card numbers must use the format <code>001-001-00000001</code>.</li>
                <li>Father lookup accepts only male records.</li>
                <li>Mother lookup accepts only female records.</li>
                <li>Each generated citizen sequence is unique and never reused.</li>
                <li>Citizen must be at least 16 years old on registration date.</li>
            </ul>
        </section>
    </aside>
</section>

<script>
    window.locationDataset = <?= json_encode($locations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.districtDataset = <?= json_encode($districtDataset, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.appSecurity = <?= json_encode(['csrfToken' => csrf_token()], JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php page_end([public_url('assets/js/app.js')]); ?>

















