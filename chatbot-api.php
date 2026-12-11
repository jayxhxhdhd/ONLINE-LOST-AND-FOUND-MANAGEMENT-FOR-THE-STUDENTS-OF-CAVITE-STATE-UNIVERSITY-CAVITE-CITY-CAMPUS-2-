<?php
declare(strict_types=1);

/**
 * Campus Finds' first-party chatbot endpoint.
 *
 * The shared API handler already owns session, CSRF, JSON, and error
 * handling. This route gives the frontend and future clients a clear,
 * provider-independent endpoint without exposing any third-party AI API.
 */
$_GET['action'] = 'chatbot';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'api.php';
