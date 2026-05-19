<?php
// ============================================================
//  lector/mis_prestamos.php  (diseño Hojas)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('lector');

$db      = getDB();
$usuario = getUsuarioActual();

$stmt = $db->prepare("
    SELECT p.*, l.titulo AS libro_titulo, l.autor AS libro_autor,
           g.nombre AS genero_nombre
    FROM prestamos p
    JOIN libros l ON l.id = p.libro_id
    JOIN generos g ON g.id = l.genero_id
    WHERE p.usuario_id = ?
    ORDER BY FIELD(p.estado,'aprobado','pendiente','vencido','devuelto'), p.fecha_solicitud DESC
");
$stmt->execute([$usuario['id']]);
$prestamos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mis Préstamos — BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="sidebar-brand-icon"><svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" stroke="#c4a484" stroke-width="1.8" stroke-linecap="round"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" stroke="white" stroke-width="1.8" stroke-linecap="round"/></svg></div>
      <div>
        <div class="sidebar-brand-name">Lecturia<span>.</span></div>
        <div class="sidebar-sub">Hola, <?= esc($usuario['nombre']) ?></div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <span class="seccion-titulo">Biblioteca</span>
      <a href="/lector/catalogo.php">📖 Catálogo</a>
      <a href="/lector/mis_prestamos.php" class="activo">🔁 Mis préstamos</a>
      <a href="/lector/mis_multas.php">⚠️ Mis multas</a>
      <span class="seccion-titulo">Cuenta</span>
      <a href="/logout.php">↩ Cerrar sesión</a>
    </nav>
    <div class="sidebar-footer">
      <p class="strong"><?= esc($usuario['nombre'] . ' ' . $usuario['apellido']) ?></p>
      <span class="badge badge-lector">Lector</span>
    </div>
  </aside>

  <main class="main-contenido">
    <div class="main-header animate-rise">
      <h1>🔁 Mis préstamos</h1>
    </div>

    <div class="table-wrap animate-rise delay-1">
      <table>
        <thead>
          <tr>
            <th>Libro</th>
            <th>Solicitado</th>
            <th>Aprobado</th>
            <th>Devolución límite</th>
            <th>Devuelto</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($prestamos): ?>
          <?php foreach ($prestamos as $p):
            $retraso = ($p['estado'] === 'aprobado' && $p['fecha_devolucion'])
              ? calcularDiasRetraso($p['fecha_devolucion']) : 0;
          ?>
          <tr>
            <td>
              <div class="book-cell">
                <div>
                  <div class="t"><?= esc($p['libro_titulo']) ?></div>
                  <div class="a"><?= esc($p['libro_autor']) ?> · <?= esc($p['genero_nombre']) ?></div>
                </div>
              </div>
            </td>
            <td><?= formatearFecha($p['fecha_solicitud']) ?></td>
            <td><?= formatearFecha($p['fecha_aprobacion']) ?></td>
            <td>
              <?= formatearFecha($p['fecha_devolucion']) ?>
              <?php if ($retraso > 0): ?>
                <br><small style="color:var(--error); font-weight:600">⚠️ <?= $retraso ?> día(s) de retraso</small>
              <?php endif; ?>
            </td>
            <td><?= formatearFecha($p['fecha_devuelto']) ?></td>
            <td><span class="badge badge-<?= $p['estado'] ?>"><?= ucfirst($p['estado']) ?></span></td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="6" style="text-align:center; padding:3rem; color:var(--muted)">
              Aún no has solicitado ningún préstamo.<br>
              <a href="/lector/catalogo.php" style="color:var(--verde); font-weight:500">
                Explora el catálogo →
              </a>
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
