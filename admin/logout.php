<?php

require __DIR__ . '/../includes/bootstrap.php';

unset($_SESSION['admin_id'], $_SESSION['admin_name']);
session_regenerate_id(true);
set_flash('success', 'Administrator session closed.');
redirect(public_url('admin/login.php'));
