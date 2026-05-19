<?php
// ============================================================
//  admin/dashboard.php  —  Panel administrador (diseño Hojas)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('admin');

$db      = getDB();
$usuario = getUsuarioActual();

// ── Estadísticas
$totalLibros         = $db->query('SELECT COUNT(*) FROM libros')->fetchColumn();
$totalLectores       = $db->query("SELECT COUNT(*) FROM usuarios WHERE rol='lector' AND activo=1")->fetchColumn();
$prestamosActivos    = $db->query("SELECT COUNT(*) FROM prestamos WHERE estado='aprobado'")->fetchColumn();
$prestamosPendientes = $db->query("SELECT COUNT(*) FROM prestamos WHERE estado='pendiente'")->fetchColumn();
$multasPendientes    = $db->query("SELECT COALESCE(SUM(monto),0) FROM multas WHERE pagada=0")->fetchColumn();

// ── Libros más prestados
$librosMasPrestados = $db->query('
    SELECT l.titulo, l.autor, COUNT(p.id) AS total
    FROM prestamos p JOIN libros l ON l.id = p.libro_id
    GROUP BY l.id ORDER BY total DESC LIMIT 5
')->fetchAll();

// ── Últimos préstamos
$ultimosPrestamos = $db->query('
    SELECT p.id, p.estado, p.fecha_solicitud, p.fecha_devolucion,
           l.titulo AS libro, CONCAT(u.nombre," ",u.apellido) AS lector
    FROM prestamos p
    JOIN libros l ON l.id=p.libro_id
    JOIN usuarios u ON u.id=p.usuario_id
    ORDER BY p.fecha_solicitud DESC LIMIT 8
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Dashboard — BiblioSys Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<div class="layout">

  <!-- ── Sidebar ──────────────────────────────────────────── -->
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
      <a href="/admin/dashboard.php" class="activo">Dashboard</a>
      <span class="seccion-titulo">Gestión</span>
      <a href="/admin/libros.php">Libros</a>
      <a href="/admin/usuarios.php">Usuarios</a>
      <a href="/admin/prestamos.php">Préstamos</a>
      <span class="seccion-titulo">Cuenta</span>
      <a href="/logout.php">Cerrar sesión</a>
    </nav>

    <div class="sidebar-footer">
      <p class="strong"><?= esc($usuario['nombre'] . ' ' . $usuario['apellido']) ?></p>
      <p class="muted small"><?= esc($usuario['email']) ?></p>
      <span class="badge badge-admin mt-4">Administrador</span>
    </div>
  </aside>

  <!-- ── Contenido ─────────────────────────────────────────── -->
  <main class="main-contenido">

    <div class="main-header animate-rise">
      <h1>Dashboard</h1>
      <span class="muted small"><?= date('d/m/Y H:i') ?></span>
    </div>

    <!-- KPIs -->
    <div class="stats-grid animate-rise delay-1">
      <div class="stat-card">
        <div style="font-size:22px">📖</div>
        <div class="stat-numero"><?= $totalLibros ?></div>
        <div class="stat-etiqueta">Libros en catálogo</div>
      </div>
      <div class="stat-card">
        <div style="font-size:22px">👥</div>
        <div class="stat-numero"><?= $totalLectores ?></div>
        <div class="stat-etiqueta">Lectores activos</div>
      </div>
      <div class="stat-card">
        <div style="font-size:22px">🔁</div>
        <div class="stat-numero"><?= $prestamosActivos ?></div>
        <div class="stat-etiqueta">Préstamos activos</div>
      </div>
      <div class="stat-card">
        <div style="font-size:22px">⏳</div>
        <div class="stat-numero"><?= $prestamosPendientes ?></div>
        <div class="stat-etiqueta">Por aprobar</div>
      </div>
      <div class="stat-card <?= $multasPendientes > 0 ? 'alerta' : '' ?>">
        <div style="font-size:22px">⚠️</div>
        <div class="stat-numero">$<?= number_format($multasPendientes, 0, ',', '.') ?></div>
        <div class="stat-etiqueta">Multas pendientes COP</div>
      </div>
    </div>

    <!-- Dos columnas -->
    <div class="dos-cols animate-rise delay-2">

      <!-- Últimas solicitudes -->
      <div>
        <div class="table-wrap">
          <div class="card-header">
            <h2>🕐 Últimas solicitudes</h2>
            <a href="/admin/prestamos.php" class="btn btn-ghost btn-sm">Ver todos</a>
          </div>
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Lector</th>
                <th>Libro</th>
                <th>Solicitado</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($ultimosPrestamos as $p): ?>
              <tr>
                <td class="muted">#<?= $p['id'] ?></td>
                <td><?= esc($p['lector']) ?></td>
                <td><?= esc($p['libro']) ?></td>
                <td><?= formatearFecha($p['fecha_solicitud']) ?></td>
                <td><span class="badge badge-<?= $p['estado'] ?>"><?= ucfirst($p['estado']) ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$ultimosPrestamos): ?>
              <tr><td colspan="5" style="text-align:center; padding:2rem" class="muted">Sin datos aún</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Más prestados -->
      <div class="table-wrap" style="align-self:start">
        <div class="card-header"><h2>📊 Más prestados</h2></div>
        <div style="padding:0 8px 8px">
          <?php foreach ($librosMasPrestados as $i => $libro): ?>
          <div class="rank-item">
            <div class="n"><?= $i + 1 ?></div>
            <div class="info">
              <div class="t"><?= esc($libro['titulo']) ?></div>
              <div class="a"><?= esc($libro['autor']) ?></div>
            </div>
            <div class="c"><?= $libro['total'] ?> préstamos</div>
          </div>
          <?php endforeach; ?>
          <?php if (!$librosMasPrestados): ?>
            <p class="muted small" style="padding:1rem; text-align:center">Sin datos aún</p>
          <?php endif; ?>
        </div>
      </div>

    </div>

  </main>
</div>

</body>
</html>
