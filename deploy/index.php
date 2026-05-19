<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/funciones.php';

if (estaAutenticado()) {
    header('Location: ' . (getRolActual() === 'admin' ? '/admin/dashboard.php' : '/lector/catalogo.php'));
    exit;
}

$mensaje     = '';
$tipoMensaje = '';
$accion      = $_GET['accion'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_login'])) {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    if (!$email || !$password) {
        $mensaje = 'Por favor completa todos los campos.'; $tipoMensaje = 'error';
    } else {
        $r = iniciarSesion($email, $password);
        if ($r['exito']) {
            header('Location: ' . ($r['rol'] === 'admin' ? '/admin/dashboard.php' : '/lector/catalogo.php'));
            exit;
        }
        $mensaje = $r['mensaje']; $tipoMensaje = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_registro'])) {
    $accion   = 'registro';
    $nombre   = trim($_POST['nombre']    ?? '');
    $apellido = trim($_POST['apellido']  ?? '');
    $email    = trim($_POST['email_reg'] ?? '');
    $pass1    = $_POST['password_reg']  ?? '';
    $pass2    = $_POST['password_reg2'] ?? '';
    if (!$nombre || !$apellido || !$email || !$pass1) {
        $mensaje = 'Todos los campos son obligatorios.'; $tipoMensaje = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mensaje = 'El email no tiene un formato válido.'; $tipoMensaje = 'error';
    } elseif ($pass1 !== $pass2) {
        $mensaje = 'Las contraseñas no coinciden.'; $tipoMensaje = 'error';
    } elseif (strlen($pass1) < 6) {
        $mensaje = 'La contraseña debe tener al menos 6 caracteres.'; $tipoMensaje = 'error';
    } else {
        $r = registrarUsuario($nombre, $apellido, $email, $pass1);
        $mensaje = $r['mensaje']; $tipoMensaje = $r['exito'] ? 'exito' : 'error';
        if ($r['exito']) $accion = 'login';
    }
}

if (!$mensaje && isset($_GET['error'])) {
    $errores = ['sesion' => 'Debes iniciar sesión para acceder.', 'acceso' => 'No tienes permiso para ver esa página.'];
    $mensaje = $errores[$_GET['error']] ?? 'Ocurrió un error.'; $tipoMensaje = 'error';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; }

    body {
      font-family: 'Outfit', sans-serif;
      background: #f9f8f6;
      color: #111;
      min-height: 100vh;
    }

    .grid {
      display: grid;
      min-height: 100vh;
      grid-template-columns: 1fr;
    }
    @media (min-width: 1024px) {
      .grid { grid-template-columns: 480px 1fr; }
    }

    /* ── Panel izquierdo ── */
    .panel-left {
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 60px 52px;
      background: #fff;
      position: relative;
    }
    @media (max-width: 768px) {
      .panel-left { padding: 48px 28px; }
    }

    .form-wrap { width: 100%; max-width: 360px; }

    /* Título */
    .form-titulo {
      font-size: 32px;
      font-weight: 600;
      letter-spacing: -.5px;
      line-height: 1.1;
      color: #111;
      margin-bottom: 6px;
    }
    .form-sub {
      font-size: 14px;
      font-weight: 300;
      color: #888;
      margin-bottom: 32px;
      line-height: 1.5;
    }

    /* Tabs */
    .tabs {
      display: flex;
      background: #f2f1ef;
      border-radius: 10px;
      padding: 4px;
      margin-bottom: 28px;
      gap: 4px;
    }
    .tab-btn {
      flex: 1;
      padding: 9px;
      border: none;
      border-radius: 8px;
      font-family: 'Outfit', sans-serif;
      font-size: 13px;
      font-weight: 500;
      cursor: pointer;
      background: transparent;
      color: #999;
      transition: all .18s;
    }
    .tab-btn.activo {
      background: #fff;
      color: #111;
      box-shadow: 0 1px 4px rgba(0,0,0,.1);
    }

    .tab-panel { display: none; }
    .tab-panel.visible { display: block; }

    /* Campos */
    .campo { margin-bottom: 16px; }
    .campo label {
      display: block;
      font-size: 12px;
      font-weight: 500;
      color: #555;
      margin-bottom: 6px;
      letter-spacing: .02em;
    }
    .campo input {
      width: 100%;
      padding: 11px 14px;
      border: 1.5px solid #e8e6e3;
      border-radius: 10px;
      font-family: 'Outfit', sans-serif;
      font-size: 14px;
      font-weight: 400;
      color: #111;
      background: #fafaf9;
      outline: none;
      transition: border-color .18s, background .18s;
    }
    .campo input:focus {
      border-color: #2d4a3e;
      background: #fff;
    }
    .campo input::placeholder { color: #ccc; font-weight: 300; }
    .campo-fila { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 480px) { .campo-fila { grid-template-columns: 1fr; } }

    /* Botón */
    .btn-submit {
      width: 100%;
      padding: 13px;
      border-radius: 10px;
      background: #1f2e28;
      color: #f9f8f6;
      border: none;
      font-family: 'Outfit', sans-serif;
      font-size: 14px;
      font-weight: 500;
      cursor: pointer;
      letter-spacing: .01em;
      transition: background .18s, transform .12s;
      margin-top: 4px;
    }
    .btn-submit:hover {
      background: #162219;
      transform: translateY(-1px);
    }

    /* Alerta */
    .alerta {
      padding: 10px 14px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 400;
      margin-bottom: 18px;
      border: 1px solid;
    }
    .alerta-error { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
    .alerta-exito { background: #f0fdf4; color: #166534; border-color: #bbf7d0; }

    /* Demo */
    .demo {
      margin-top: 16px;
      padding: 10px 14px;
      background: #f9f8f6;
      border-radius: 8px;
      font-size: 12px;
      font-weight: 300;
      color: #999;
      border: 1px dashed #e0ddd8;
    }
    .demo strong { font-weight: 500; color: #666; }

    /* Footer */
    .panel-footer {
      position: absolute;
      bottom: 28px;
      left: 52px;
      font-size: 11px;
      font-weight: 300;
      color: #ccc;
      letter-spacing: .02em;
    }
    @media (max-width: 768px) { .panel-footer { left: 28px; } }

    /* ── Panel derecho ── */
    .panel-right {
      display: none;
      position: relative;
      overflow: hidden;
      background: #1f2e28;
    }
    @media (min-width: 1024px) { .panel-right { display: block; } }

    .panel-right img {
      position: absolute;
      inset: 0;
      width: 100%; height: 100%;
      object-fit: cover;
      opacity: .4;
      mix-blend-mode: luminosity;
    }
    .panel-right::after {
      content: '';
      position: absolute;
      inset: 0;
      background:
        linear-gradient(160deg, #1f2e28 0%, rgba(31,46,40,.3) 60%, #111c17 100%);
    }

    .panel-right-content {
      position: absolute;
      bottom: 0; left: 0; right: 0;
      padding: 56px 52px;
      z-index: 1;
    }

    .cita-tag {
      display: inline-block;
      font-size: 10px;
      font-weight: 500;
      letter-spacing: .2em;
      text-transform: uppercase;
      color: rgba(249,248,246,.35);
      margin-bottom: 20px;
    }
    .cita-linea {
      width: 32px; height: 1px;
      background: rgba(196,164,132,.6);
      margin-bottom: 20px;
    }
    .cita {
      font-size: clamp(22px, 2.2vw, 32px);
      font-weight: 300;
      line-height: 1.4;
      color: #f9f8f6;
      letter-spacing: -.01em;
      max-width: 440px;
      margin-bottom: 16px;
    }
    .cita-autor {
      font-size: 12px;
      font-weight: 300;
      color: rgba(249,248,246,.35);
      letter-spacing: .1em;
    }

    /* Stats */
    .stats {
      display: flex;
      gap: 36px;
      margin-top: 48px;
      padding-top: 32px;
      border-top: 1px solid rgba(255,255,255,.08);
    }
    .stat-n {
      font-size: 26px;
      font-weight: 600;
      color: #c4a484;
      line-height: 1;
    }
    .stat-l {
      font-size: 11px;
      font-weight: 300;
      color: rgba(249,248,246,.35);
      margin-top: 4px;
      letter-spacing: .06em;
      text-transform: uppercase;
    }
  </style>
</head>
<body>

<div class="grid">

  <!-- Panel izquierdo -->
  <section class="panel-left">
    <div class="form-wrap">

      <h1 class="form-titulo" id="form-titulo">
        <?= $accion === 'login' ? 'Bienvenido' : 'Crear cuenta' ?>
      </h1>
      <p class="form-sub" id="form-sub">
        <?= $accion === 'login'
          ? 'Ingresa tus datos para continuar.'
          : 'Regístrate y empieza a explorar.' ?>
      </p>

      <!-- Tabs -->
      <div class="tabs">
        <button class="tab-btn <?= $accion === 'login'    ? 'activo' : '' ?>"
                onclick="cambiarTab('login', this)">Iniciar sesión</button>
        <button class="tab-btn <?= $accion === 'registro' ? 'activo' : '' ?>"
                onclick="cambiarTab('registro', this)">Registrarse</button>
      </div>

      <?php if ($mensaje): ?>
        <div class="alerta alerta-<?= esc($tipoMensaje) ?>"><?= esc($mensaje) ?></div>
      <?php endif; ?>

      <!-- LOGIN -->
      <div id="tab-login" class="tab-panel <?= $accion === 'login' ? 'visible' : '' ?>">
        <form method="POST" action="/index.php" novalidate>
          <input type="hidden" name="accion_login" value="1">
          <div class="campo">
            <label>Correo electrónico</label>
            <input type="email" name="email" placeholder="tucorreo@ejemplo.com"
                   value="<?= esc($_POST['email'] ?? '') ?>" required>
          </div>
          <div class="campo">
            <label>Contraseña</label>
            <input type="password" name="password" placeholder="••••••••" required>
          </div>
          <button type="submit" class="btn-submit">Entrar</button>
        </form>
      </div>

      <!-- REGISTRO -->
      <div id="tab-registro" class="tab-panel <?= $accion === 'registro' ? 'visible' : '' ?>">
        <form method="POST" action="/index.php?accion=registro" novalidate>
          <input type="hidden" name="accion_registro" value="1">
          <div class="campo-fila">
            <div class="campo">
              <label>Nombre</label>
              <input type="text" name="nombre" placeholder="Juan"
                     value="<?= esc($_POST['nombre'] ?? '') ?>" required>
            </div>
            <div class="campo">
              <label>Apellido</label>
              <input type="text" name="apellido" placeholder="Pérez"
                     value="<?= esc($_POST['apellido'] ?? '') ?>" required>
            </div>
          </div>
          <div class="campo">
            <label>Correo electrónico</label>
            <input type="email" name="email_reg" placeholder="tucorreo@ejemplo.com"
                   value="<?= esc($_POST['email_reg'] ?? '') ?>" required>
          </div>
          <div class="campo">
            <label>Contraseña</label>
            <input type="password" name="password_reg" placeholder="Mínimo 6 caracteres" required>
          </div>
          <div class="campo">
            <label>Confirmar contraseña</label>
            <input type="password" name="password_reg2" placeholder="Repite la contraseña" required>
          </div>
          <button type="submit" class="btn-submit">Crear cuenta</button>
        </form>
      </div>

    </div>

    <span class="panel-footer">&copy; <?= date('Y') ?> BiblioSys</span>
  </section>

  <!-- Panel derecho -->
  <section class="panel-right">
    <img src="https://images.unsplash.com/photo-1507842217343-583bb7270b66?auto=format&fit=crop&w=1600&q=80"
         alt="Biblioteca">

    <div class="panel-right-content">
      <div class="cita-linea"></div>
      <blockquote class="cita">
        "Una habitación sin libros es como un cuerpo sin alma."
      </blockquote>
    </div>
  </section>

</div>

<script>
function cambiarTab(tab, btn) {
  document.querySelectorAll('.tab-panel').forEach(el => el.classList.remove('visible'));
  document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('activo'));
  document.getElementById('tab-' + tab).classList.add('visible');
  btn.classList.add('activo');
  var titulo = document.getElementById('form-titulo');
  var sub    = document.getElementById('form-sub');
  if (tab === 'login') {
    titulo.textContent = 'Bienvenido';
    sub.textContent    = 'Ingresa tus datos para continuar.';
  } else {
    titulo.textContent = 'Crear cuenta';
    sub.textContent    = 'Regístrate y empieza a explorar.';
  }
}
</script>
</body>
</html>
