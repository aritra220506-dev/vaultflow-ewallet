<?php
require_once __DIR__ . '/includes/auth.php';

logoutUser();
session_start();
setFlash('info', 'You have been signed out safely.');
redirect('login.php');
