<?php
// ============================================================
//  logout.php
//  Cierra la sesión y redirige al login.
// ============================================================

require_once __DIR__ . '/includes/auth.php';

cerrarSesion();
header('Location: /index.php?msg=logout');
exit;
