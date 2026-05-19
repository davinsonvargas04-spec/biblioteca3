<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('admin');

$db      = getDB();
$usuario = getUsuarioActual();
$mensaje = '';
$tipoMsg = '';

$vista    = $_GET['vista'] ?? 'lista';
$detId    = (int)($_GET['id'] ?? 0);
$editarId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $nombre   = trim($_POST['nombre']   ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $email    = trim($_POST['email']    ?? '');
        $rol      = $_POST['rol']           ?? 'lector';
        $pass     = $_POST['password']      ?? '';
        if (!$nombre || !$apellido || !$email || !$pass) {
            $mensaje = 'Todos los campos son obligatorios.'; $tipoMsg = 'error'; $vista = 'crear';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mensaje = 'El email no es válido.'; $tipoMsg = 'error'; $vista = 'crear';
        } elseif (strlen($pass) < 6) {
            $mensaje = 'La contraseña debe tener al menos 6 caracteres.'; $tipoMsg = 'error'; $vista = 'crear';
        } else {
            $chk = $db->prepare('SELECT id FROM usuarios WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $mensaje = 'Ese email ya está registrado.'; $tipoMsg = 'error'; $vista = 'crear';
            } else {
                $db->prepare('INSERT INTO usuarios (nombre,apellido,email,password,rol) VALUES (?,?,?,?,?)')
                   ->execute([$nombre, $apellido, $email, password_hash($pass, PASSWORD_DEFAULT), $rol]);
                $mensaje = "Usuario {$nombre} {$apellido} creado."; $tipoMsg = 'exito'; $vista = 'lista';
            }
        }
    }

    if ($accion === 'editar') {
        $id       = (int)($_POST['id'] ?? 0);
        $nombre   = trim($_POST['nombre']   ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $email    = trim($_POST['email']    ?? '');
        $rol      = $_POST['rol']           ?? 'lector';
        if (!$nombre || !$apellido || !$email || !$id) {
            $mensaje = 'Datos incompletos.'; $tipoMsg = 'error'; $vista = 'editar'; $editarId = $id;
        } else {
            $chk = $db->prepare('SELECT id FROM usuarios WHERE email = ? AND id != ?');
            $chk->execute([$email, $id]);
            if ($chk->fetch()) {
                $mensaje = 'Ese email ya está en uso.'; $tipoMsg = 'error'; $vista = 'editar'; $editarId = $id;
            } elseif ($id === $usuario['id'] && $rol !== 'admin') {
                $mensaje = 'No puedes cambiar tu propio rol.'; $tipoMsg = 'error'; $vista = 'editar'; $editarId = $id;
            } else {
                $db->prepare('UPDATE usuarios SET nombre=?,apellido=?,email=?,rol=? WHERE id=?')
                   ->execute([$nombre, $apellido, $email, $rol, $id]);
                $mensaje = 'Usuario actualizado.'; $tipoMsg = 'exito'; $vista = 'lista';
            }
        }
    }

    if ($accion === 'resetear_password') {
        $id        = (int)($_POST['id'] ?? 0);
        $nuevaPass = trim($_POST['nueva_password'] ?? '');
        if (!$id || strlen($nuevaPass) < 6) {
            $mensaje = 'La contraseña debe tener al menos 6 caracteres.'; $tipoMsg = 'error';
        } else {
            $db->prepare('UPDATE usuarios SET password=? WHERE id=?')
               ->execute([password_hash($nuevaPass, PASSWORD_DEFAULT), $id]);
            $mensaje = 'Contraseña actualizada.'; $tipoMsg = 'exito';
        }
        $vista = 'lista';
    }

    if ($accion === 'toggle_activo') {
        $id       = (int)($_POST['id']     ?? 0);
        $nuevoVal = (int)($_POST['activo'] ?? 0);
        if ($id === $usuario['id']) {
            $mensaje = 'No puedes desactivar tu propia cuenta.'; $tipoMsg = 'error';
        } else {
            $db->prepare('UPDATE usuarios SET activo=? WHERE id=?')->execute([$nuevoVal, $id]);
            $mensaje = $nuevoVal ? 'Cuenta activada.' : 'Cuenta desactivada.'; $tipoMsg = 'exito';
        }
        $vista = 'lista';
    }
}

$usuarios = [];
if ($vista === 'lista') {
    $busqNombre = trim($_GET['nombre'] ?? '');
    $busqEmail  = trim($_GET['email']  ?? '');
    $busqRol    = $_GET['rol']         ?? '';
    $where = ['1=1']; $params = [];
    if ($busqNombre) { $where[] = "(u.nombre LIKE ? OR u.apellido LIKE ?)"; $params[] = "%{$busqNombre}%"; $params[] = "%{$busqNombre}%"; }
    if ($busqEmail)  { $where[] = 'u.email LIKE ?'; $params[] = "%{$busqEmail}%"; }
    if (in_array($busqRol, ['admin','lector'])) { $where[] = 'u.rol = ?'; $params[] = $busqRol; }
    $stmt = $db->prepare('
        SELECT u.*,
               COUNT(DISTINCT p.id) AS total_prestamos,
               SUM(CASE WHEN p.estado="aprobado" THEN 1 ELSE 0 END) AS prestamos_activos,
               SUM(CASE WHEN m.pagada=0 THEN 1 ELSE 0 END) AS multas_pendientes
        FROM usuarios u
        LEFT JOIN prestamos p ON p.usuario_id=u.id
        LEFT JOIN multas m ON m.usuario_id=u.id
        WHERE ' . implode(' AND ', $where) . '
        GROUP BY u.id ORDER BY u.rol ASC, u.nombre ASC
    ');
    $stmt->execute($params);
    $usuarios = $stmt->fetchAll();
}

$usuarioEditar = null;
if ($vista === 'editar' && $editarId) {
    $stmt = $db->prepare('SELECT * FROM usuarios WHERE id=?');
    $stmt->execute([$editarId]);
    $usuarioEditar = $stmt->fetch();
    if (!$usuarioEditar) { $mensaje = 'Usuario no encontrado.'; $tipoMsg = 'error'; $vista = 'lista'; }
}

$detUsuario = null; $detPrestamos = []; $detMultas = [];
if ($vista === 'detalle' && $detId) {
    $stmt = $db->prepare('SELECT * FROM usuarios WHERE id=?');
    $stmt->execute([$detId]);
    $detUsuario = $stmt->fetch();
    if ($detUsuario) {
        $sp = $db->prepare('SELECT p.*, l.titulo AS libro_titulo FROM prestamos p JOIN libros l ON l.id=p.libro_id WHERE p.usuario_id=? ORDER BY p.fecha_solicitud DESC');
        $sp->execute([$detId]); $detPrestamos = $sp->fetchAll();
        $sm = $db->prepare('SELECT m.*, l.titulo AS libro_titulo FROM multas m JOIN prestamos p ON p.id=m.prestamo_id JOIN libros l ON l.id=p.libro_id WHERE m.usuario_id=? ORDER BY m.fecha_multa DESC');
        $sm->execute([$detId]); $detMultas = $sm->fetchAll();
    } else { $mensaje = 'Usuario no encontrado.'; $tipoMsg = 'error'; $vista = 'lista'; }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Usuarios — Admin BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    .modal-overlay { display:none !important; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:9999; align-items:center; justify-content:center; }
    .modal-overlay.abierto { display:flex !important; }
    .modal { background:#fff; border-radius:16px; padding:1.8rem; width:100%; max-width:400px; box-shadow:0 20px 60px rgba(0,0,0,.2); }
    .modal h3 { font-size:17px; font-weight:600; margin-bottom:.5rem; color:#1f2e28; }
    .modal-acciones { display:flex; gap:.7rem; justify-content:flex-end; margin-top:1.2rem; }
    .avatar { width:38px; height:38px; border-radius:50%; background:#1f2e28; color:#fff; display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:13px; flex-shrink:0; }
    .usuario-cell { display:flex; align-items:center; gap:10px; }
    .detalle-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:14px; margin-bottom:1.5rem; }
    .detalle-stat { background:#fff; border:1px solid var(--border); border-radius:14px; padding:16px; text-align:center; }
    .detalle-stat .num { font-size:28px; font-weight:600; color:#1f2e28; }
    .detalle-stat .lbl { font-size:11px; color:var(--muted); margin-top:4px; text-transform:uppercase; letter-spacing:.06em; }
    .card-body { padding:1.4rem 1.5rem; }
  </style>
</head>
<body>
<div class="layout">

  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="sidebar-brand-icon"><svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" stroke="#c4a484" stroke-width="1.8" stroke-linecap="round"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" stroke="white" stroke-width="1.8" stroke-linecap="round"/></svg></div>
      <div>
        <div class="sidebar-brand-name">Lecturia<span>.</span></div>
        <div class="sidebar-sub">Panel admin</div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <span class="seccion-titulo">Principal</span>
      <a href="/admin/dashboard.php">Dashboard</a>
      <span class="seccion-titulo">Gestión</span>
      <a href="/admin/libros.php">Libros</a>
      <a href="/admin/usuarios.php" class="activo">Usuarios</a>
      <a href="/admin/prestamos.php">Préstamos</a>
      <span class="seccion-titulo">Cuenta</span>
      <a href="/logout.php">Cerrar sesión</a>
    </nav>
    <div class="sidebar-footer">
      <p class="strong"><?= esc($usuario['nombre'] . ' ' . $usuario['apellido']) ?></p>
      <p class="muted small"><?= esc($usuario['email']) ?></p>
      <span class="badge badge-admin" style="margin-top:6px">Administrador</span>
    </div>
  </aside>

  <main class="main-contenido">

    <div class="main-header animate-rise">
      <h1>
        <?= match($vista) {
          'crear'   => 'Nuevo usuario',
          'editar'  => 'Editar usuario',
          'detalle' => 'Perfil de usuario',
          default   => 'Usuarios',
        } ?>
      </h1>
      <?php if ($vista === 'lista'): ?>
        <a href="?vista=crear" class="btn btn-primario">+ Agregar usuario</a>
      <?php else: ?>
        <a href="?vista=lista" class="btn btn-ghost">← Volver</a>
      <?php endif; ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alerta alerta-<?= esc($tipoMsg) ?> animate-fade"><?= esc($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($vista === 'lista'): ?>

    <!-- Filtros -->
    <form method="GET" style="margin-bottom:20px">
      <input type="hidden" name="vista" value="lista">
      <div class="filters">
        <input type="text"  name="nombre" placeholder="Buscar por nombre..." value="<?= esc($_GET['nombre'] ?? '') ?>">
        <input type="email" name="email"  placeholder="Email..."             value="<?= esc($_GET['email']  ?? '') ?>">
        <select name="rol">
          <option value="">Todos los roles</option>
          <option value="admin"  <?= ($_GET['rol'] ?? '') === 'admin'  ? 'selected':'' ?>>Admin</option>
          <option value="lector" <?= ($_GET['rol'] ?? '') === 'lector' ? 'selected':'' ?>>Lector</option>
        </select>
        <button type="submit" class="btn btn-primario">Buscar</button>
        <a href="?vista=lista" class="btn btn-ghost">Limpiar</a>
      </div>
    </form>

    <div class="table-wrap animate-rise delay-1">
      <table>
        <thead>
          <tr>
            <th>Usuario</th><th>Email</th><th>Rol</th>
            <th style="text-align:center">Préstamos</th>
            <th style="text-align:center">Activos</th>
            <th style="text-align:center">Multas</th>
            <th>Estado</th>
            <th style="text-align:right">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($usuarios): foreach ($usuarios as $u):
          $ini = mb_strtoupper(mb_substr($u['nombre'],0,1) . mb_substr($u['apellido'],0,1)); ?>
          <tr style="<?= !$u['activo'] ? 'opacity:.5' : '' ?>">
            <td>
              <div class="usuario-cell">
                <div class="avatar"><?= $ini ?></div>
                <div>
                  <div class="strong"><?= esc($u['nombre'] . ' ' . $u['apellido']) ?></div>
                  <div class="muted small">Desde <?= date('d/m/Y', strtotime($u['created_at'])) ?></div>
                </div>
              </div>
            </td>
            <td class="muted"><?= esc($u['email']) ?></td>
            <td><span class="badge badge-<?= $u['rol'] ?>"><?= ucfirst($u['rol']) ?></span></td>
            <td style="text-align:center"><?= (int)$u['total_prestamos'] ?></td>
            <td style="text-align:center">
              <span style="color:<?= $u['prestamos_activos'] > 0 ? 'var(--exito)' : 'var(--muted)' ?>; font-weight:500">
                <?= (int)$u['prestamos_activos'] ?>
              </span>
            </td>
            <td style="text-align:center">
              <span style="color:<?= $u['multas_pendientes'] > 0 ? 'var(--error)' : 'var(--muted)' ?>; font-weight:500">
                <?= (int)$u['multas_pendientes'] ?>
              </span>
            </td>
            <td>
              <span class="badge <?= $u['activo'] ? 'badge-aprobado' : 'badge-vencido' ?>">
                <?= $u['activo'] ? 'Activo' : 'Inactivo' ?>
              </span>
            </td>
            <td>
              <div class="actions-cell">
                <!-- Ver historial -->
                <a href="?vista=detalle&id=<?= $u['id'] ?>" class="btn btn-ghost btn-sm" title="Ver historial">Ver</a>
                <!-- Editar -->
                <a href="?vista=editar&id=<?= $u['id'] ?>" class="btn btn-ghost btn-sm" title="Editar">Editar</a>
                <!-- Resetear contraseña — el botón llave sirve para esto -->
                <button class="btn btn-ghost btn-sm btn-reset"
                        title="Resetear contraseña del usuario"
                        data-id="<?= $u['id'] ?>"
                        data-nombre="<?= esc($u['nombre'] . ' ' . $u['apellido']) ?>">
                  Clave
                </button>
                <!-- Activar / Desactivar -->
                <?php if ($u['id'] !== $usuario['id']): ?>
                <form method="POST" style="margin:0"
                      onsubmit="return confirm('<?= $u['activo'] ? 'Desactivar' : 'Activar' ?> esta cuenta?')">
                  <input type="hidden" name="accion"  value="toggle_activo">
                  <input type="hidden" name="id"      value="<?= $u['id'] ?>">
                  <input type="hidden" name="activo"  value="<?= $u['activo'] ? 0 : 1 ?>">
                  <button type="submit" class="btn btn-sm <?= $u['activo'] ? 'btn-peligro' : 'btn-exito' ?>">
                    <?= $u['activo'] ? 'Desactivar' : 'Activar' ?>
                  </button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="8" style="text-align:center;padding:3rem;color:var(--muted)">No se encontraron usuarios.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php endif; ?>

    <?php if ($vista === 'crear' || $vista === 'editar'): ?>
    <div class="table-wrap animate-rise" style="max-width:600px">
      <div class="card-body">
        <form method="POST" action="/admin/usuarios.php">
          <input type="hidden" name="accion" value="<?= $vista ?>">
          <?php if ($vista === 'editar'): ?>
            <input type="hidden" name="id" value="<?= $usuarioEditar['id'] ?>">
          <?php endif; ?>
          <div class="campo-grupo">
            <div class="campo">
              <label>Nombre</label>
              <input type="text" name="nombre" required value="<?= esc($usuarioEditar['nombre'] ?? $_POST['nombre'] ?? '') ?>">
            </div>
            <div class="campo">
              <label>Apellido</label>
              <input type="text" name="apellido" required value="<?= esc($usuarioEditar['apellido'] ?? $_POST['apellido'] ?? '') ?>">
            </div>
          </div>
          <div class="campo">
            <label>Correo electrónico</label>
            <input type="email" name="email" required value="<?= esc($usuarioEditar['email'] ?? $_POST['email'] ?? '') ?>">
          </div>
          <div class="campo">
            <label>Rol</label>
            <select name="rol" <?= ($vista === 'editar' && $usuarioEditar['id'] === $usuario['id']) ? 'disabled' : '' ?>>
              <option value="lector" <?= ($usuarioEditar['rol'] ?? 'lector') === 'lector' ? 'selected' : '' ?>>Lector</option>
              <option value="admin"  <?= ($usuarioEditar['rol'] ?? '') === 'admin'  ? 'selected' : '' ?>>Administrador</option>
            </select>
            <?php if ($vista === 'editar' && $usuarioEditar['id'] === $usuario['id']): ?>
              <input type="hidden" name="rol" value="admin">
            <?php endif; ?>
          </div>
          <?php if ($vista === 'crear'): ?>
          <div class="campo">
            <label>Contraseña (mín. 6 caracteres)</label>
            <input type="password" name="password" required minlength="6">
          </div>
          <?php else: ?>
            <div class="alerta alerta-info">Para cambiar la contraseña usa el botón "Clave" en la lista de usuarios.</div>
          <?php endif; ?>
          <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:8px">
            <a href="?vista=lista" class="btn btn-ghost">Cancelar</a>
            <button type="submit" class="btn btn-primario">
              <?= $vista === 'editar' ? 'Guardar cambios' : 'Crear usuario' ?>
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($vista === 'detalle' && $detUsuario): ?>
    <div class="detalle-stats animate-rise">
      <?php
        $totalPrest   = count($detPrestamos);
        $prestActivos = count(array_filter($detPrestamos, fn($p) => $p['estado'] === 'aprobado'));
        $multasPend   = count(array_filter($detMultas, fn($m) => !$m['pagada']));
        $montoTotal   = array_sum(array_column(array_filter($detMultas, fn($m) => !$m['pagada']), 'monto'));
      ?>
      <div class="detalle-stat"><div class="num"><?= $totalPrest ?></div><div class="lbl">Total préstamos</div></div>
      <div class="detalle-stat"><div class="num" style="color:var(--exito)"><?= $prestActivos ?></div><div class="lbl">Activos</div></div>
      <div class="detalle-stat"><div class="num" style="color:<?= $montoTotal > 0 ? 'var(--error)' : 'inherit' ?>">$<?= number_format($montoTotal,0,',','.') ?></div><div class="lbl">Deuda COP</div></div>
    </div>

    <div class="table-wrap animate-rise delay-1" style="margin-bottom:20px">
      <div class="card-header"><h2>Historial de préstamos</h2></div>
      <table>
        <thead><tr><th>#</th><th>Libro</th><th>Solicitado</th><th>Devolución</th><th>Devuelto</th><th>Estado</th></tr></thead>
        <tbody>
        <?php if ($detPrestamos): foreach ($detPrestamos as $p): ?>
          <tr>
            <td class="muted">#<?= $p['id'] ?></td>
            <td><?= esc($p['libro_titulo']) ?></td>
            <td><?= formatearFecha($p['fecha_solicitud']) ?></td>
            <td><?= formatearFecha($p['fecha_devolucion']) ?></td>
            <td><?= formatearFecha($p['fecha_devuelto']) ?></td>
            <td><span class="badge badge-<?= $p['estado'] ?>"><?= ucfirst($p['estado']) ?></span></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--muted)">Sin préstamos.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="table-wrap animate-rise delay-2">
      <div class="card-header"><h2>Historial de multas</h2></div>
      <table>
        <thead><tr><th>Libro</th><th>Días retraso</th><th>Monto (COP)</th><th>Fecha</th><th>Estado</th></tr></thead>
        <tbody>
        <?php if ($detMultas): foreach ($detMultas as $m): ?>
          <tr style="<?= $m['pagada'] ? 'opacity:.6' : '' ?>">
            <td><?= esc($m['libro_titulo']) ?></td>
            <td style="text-align:center"><?= $m['dias_retraso'] ?></td>
            <td><strong>$<?= number_format($m['monto'],0,',','.') ?></strong></td>
            <td><?= formatearFecha($m['fecha_multa']) ?></td>
            <td><span class="badge <?= $m['pagada'] ? 'badge-aprobado' : 'badge-vencido' ?>"><?= $m['pagada'] ? 'Pagada' : 'Pendiente' ?></span></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="5" style="text-align:center;padding:2rem;color:var(--muted)">Sin multas.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

  </main>
</div>

<!-- MODAL RESETEAR CONTRASEÑA -->
<div id="modal-reset" class="modal-overlay">
  <div class="modal">
    <h3>Resetear contraseña</h3>
    <p id="modal-reset-info" class="muted small" style="margin-bottom:1rem"></p>
    <form method="POST" action="/admin/usuarios.php">
      <input type="hidden" name="accion" value="resetear_password">
      <input type="hidden" name="id"     id="reset-usuario-id">
      <div class="campo">
        <label>Nueva contraseña (mín. 6 caracteres)</label>
        <input type="password" name="nueva_password" id="reset-nueva-pass" minlength="6" required placeholder="Nueva contraseña temporal">
      </div>
      <div class="modal-acciones">
        <button type="button" class="btn btn-ghost" onclick="cerrarModal('modal-reset')">Cancelar</button>
        <button type="submit" class="btn btn-primario">Guardar</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  document.querySelectorAll('.btn-reset').forEach(function(btn) {
    btn.addEventListener('click', function() {
      document.getElementById('reset-usuario-id').value = this.dataset.id;
      document.getElementById('modal-reset-info').textContent = 'Usuario: ' + this.dataset.nombre;
      document.getElementById('reset-nueva-pass').value = '';
      document.getElementById('modal-reset').classList.add('abierto');
    });
  });
  document.querySelectorAll('.modal-overlay').forEach(function(o) {
    o.addEventListener('click', function(e) { if (e.target === this) this.classList.remove('abierto'); });
  });
});
function cerrarModal(id) { document.getElementById(id).classList.remove('abierto'); }
</script>
</body>
</html>
