<?php
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');

require_login();
require_sesskey();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || isguestuser()) {
    http_response_code(403);
    exit;
}

$id = required_param('id', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$value = required_param('value', PARAM_BOOL);
$courses = enrol_get_my_courses(null, null, 0, [$id]);
if (!isset($courses[$id]) || !in_array($action, ['hidden', 'star'], true)) {
    http_response_code(403);
    exit;
}

if ($action === 'hidden') {
    set_user_preference('block_myoverview_hidden_course_' . $id, (int)$value);
} else {
    $context = context_course::instance($id);
    $service = \core_favourites\service_factory::get_service_for_user_context(context_user::instance($USER->id));
    $current = $service->favourite_exists('core_course', 'courses', $id, $context);
    if ($value && !$current) {
        $service->create_favourite('core_course', 'courses', $id, $context);
    } else if (!$value && $current) {
        $service->delete_favourite('core_course', 'courses', $id, $context);
    }
}

header('Content-Type: application/json');
echo json_encode(['saved' => true]);
