<?php
/*
 * Ikony - HTTP entry point: /plugins/ikony/include/api.php
 * Authentication is enforced by the Unraid webGUI (nginx auth_request) and
 * POST requests are CSRF-checked by Unraid's local_prepend.php and again by Api::checkCsrf().
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';

@set_time_limit(90);
\Ikony\Api::handle();
