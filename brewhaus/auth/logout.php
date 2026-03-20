<?php
session_start();
require_once '../config/db.php';
session_destroy();
redirect(APP_URL . '/index.php');
