<?php
require __DIR__ . '/../inc/bootstrap.php';
unset($_SESSION['admin_id']);
redirecionar('login.php');
