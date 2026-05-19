<?php
// ============================================================
//  lector/mis_multas.php  (diseño Hojas)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('lector');

$db      = getDB();
$usuario = getUsuarioActual();

$stmt = $db->prepare("
    SELECT m.*, l.titulo AS libro_titulo, p.fecha_devolucion
    FROM multas m
    JOIN prestamos p ON p.id = m.prestamo_id
    JOIN libros    l ON l.id = p.libro_id
    WHERE m.usuario_id = ?
    ORDER BY m.pagada ASC, m.fecha_multa DESC
");
$stmt->execute([$usuario['id']]);
$multas = $stmt->fetchAll();

$totalPendiente = array_sum(array_column(
    array_filter($multas, fn($m) => !$m['pagada']), 'monto'
));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mis Multas — BiblioSys</title>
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
      <a href="/lector/mis_prestamos.php">🔁 Mis préstamos</a>
      <a href="/lector/mis_multas.php" class="activo">⚠️ Mis multas</a>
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
      <h1>⚠️ Mis multas</h1>
    </div>

    <?php if ($totalPendiente > 0): ?>
    <div class="alerta alerta-error animate-rise">
      Tienes <strong>$<?= number_format($totalPendiente, 0, ',', '.') ?> COP</strong> en multas pendientes.
      Acércate a la biblioteca para regularizar tu situación.
    </div>
    <?php endif; ?>

    <div class="table-wrap animate-rise delay-1">
      <table>
        <thead>
          <tr>
            <th>Libro</th>
            <th>Días de retraso</th>
            <th>Monto (COP)</th>
            <th>Fecha multa</th>
            <th>Estado</th>
            <th>Fecha pago</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($multas): ?>
          <?php foreach ($multas as $m): ?>
          <tr style="<?= $m['pagada'] ? 'opacity:.6' : '' ?>">
            <td><?= esc($m['libro_titulo']) ?></td>
            <td style="text-align:center"><?= $m['dias_retraso'] ?></td>
            <td><strong>$<?= number_format($m['monto'], 0, ',', '.') ?></strong></td>
            <td><?= formatearFecha($m['fecha_multa']) ?></td>
            <td>
              <?php if ($m['pagada']): ?>
                <span class="badge badge-aprobado">✅ Pagada</span>
              <?php else: ?>
                <span class="badge badge-vencido">⏳ Pendiente</span>
              <?php endif; ?>
            </td>
            <td><?= $m['pagada'] ? formatearFecha($m['fecha_pago']) : '—' ?></td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="6" style="text-align:center; padding:3rem; color:var(--muted)">
              ✅ No tienes multas registradas.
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
