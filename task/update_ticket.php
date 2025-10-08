<?php

require_once("../../../../config.php");
require_once($CFG->dirroot . '/mod/exam/practic/task/lib.php');
use exampractic_task\local\controller\exam_controller;

// Получаем данные из POST-запроса
$action = isset($_POST['action']) ? $_POST['action'] : '';
$sesskey = isset($_POST['sesskey']) ? $_POST['sesskey'] : '';
$qid = isset($_POST['qid']) ? $_POST['qid'] : array();

$controller = new exam_controller();
$controller->api($_POST, $action);