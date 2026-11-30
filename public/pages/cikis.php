<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

require_post();
logout_session();
redirect(url('login'));
