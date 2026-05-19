<?php
// ============================================================
//  admin/prestamos.php — Gestión de préstamos (diseño Hojas)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('admin');

$db      = getDB();
$usuario = getUsuarioActual();
$urlBase = '/admin/prestamos.php';

// ── PROCESAR POST (patrón PRG) ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion     = $_POST['accion']      ?? '';
    $prestamoId = (int)($_POST['prestamo_id'] ?? 0);
    $msg        = '';
    $tipo       = 'exito';

    // APROBAR
    if ($accion === 'aprobar' && $prestamoId) {
        $diasPlazo       = (int)($_POST['dias_plazo'] ?? 14);
        $fechaDevolucion = date('Y-m-d', strtotime("+{$diasPlazo} days"));

        $stmt = $db->prepare("
            SELECT p.id, p.libro_id, l.stock_disponible
            FROM prestamos p JOIN libros l ON l.id = p.libro_id
            WHERE p.id = ? AND p.estado = 'pendiente'
        ");
        $stmt->execute([$prestamoId]);
        $fila = $stmt->fetch();

        if (!$fila) {
            $msg = 'Préstamo no encontrado o ya fue procesado.'; $tipo = 'error';
        } elseif ($fila['stock_disponible'] < 1) {
            $msg = 'No hay ejemplares disponibles de ese libro.'; $tipo = 'error';
        } else {
            $db->beginTransaction();
            try {
                $db->prepare("
                    UPDATE prestamos SET estado='aprobado', fecha_aprobacion=NOW(), fecha_devolucion=?
                    WHERE id=?
                ")->execute([$fechaDevolucion, $prestamoId]);
                $db->prepare("UPDATE libros SET stock_disponible=stock_disponible-1 WHERE id=?")
                   ->execute([$fila['libro_id']]);
                $db->commit();
                $msg = "Préstamo #$prestamoId aprobado. Devolución: " . formatearFecha($fechaDevolucion);
            } catch (PDOException $e) {
                $db->rollBack();
                $msg = 'Error al aprobar. Intenta de nuevo.'; $tipo = 'error';
            }
        }
    }

    // RECHAZAR
    elseif ($accion === 'rechazar' && $prestamoId) {
        $obs  = trim($_POST['observaciones'] ?? 'Solicitud rechazada por el administrador.');
        $stmt = $db->prepare("UPDATE prestamos SET estado='vencido', observaciones=? WHERE id=? AND estado='pendiente'");
        $stmt->execute([$obs, $prestamoId]);
        $ok   = $stmt->rowCount();
        $msg  = $ok ? "Solicitud #$prestamoId rechazada." : 'No se pudo rechazar.';
        $tipo = $ok ? 'exito' : 'error';
    }

    // DEVOLVER
    elseif ($accion === 'devolver' && $prestamoId) {
        $stmt = $db->prepare("SELECT * FROM prestamos WHERE id=? AND estado='aprobado'");
        $stmt->execute([$prestamoId]);
        $prestamo = $stmt->fetch();

        if (!$prestamo) {
            $msg = 'Préstamo no encontrado o ya fue devuelto.'; $tipo = 'error';
        } else {
            $diasRetraso = calcularDiasRetraso($prestamo['fecha_devolucion']);
            $db->beginTransaction();
            try {
                $db->prepare("UPDATE prestamos SET estado='devuelto', fecha_devuelto=NOW() WHERE id=?")
                   ->execute([$prestamoId]);
                $db->prepare("UPDATE libros SET stock_disponible=stock_disponible+1 WHERE id=?")
                   ->execute([$prestamo['libro_id']]);
                if ($diasRetraso > 0) {
                    registrarMulta($prestamoId, $prestamo['usuario_id'], $diasRetraso);
                    $monto = calcularMonto($diasRetraso);
                    $msg   = "Devolución registrada. Multa: $diasRetraso día(s) = $" . number_format($monto,0,',','.') . " COP";
                } else {
                    $msg = "Devolución registrada a tiempo. Sin multa.";
                }
                $db->commit();
            } catch (PDOException $e) {
                $db->rollBack();
                $msg = 'Error al registrar devolución.'; $tipo = 'error';
            }
        }
    }

    // PAGAR MULTA
    elseif ($accion === 'pagar_multa') {
        $multaId = (int)($_POST['multa_id'] ?? 0);
        if ($multaId) {
            $db->prepare("UPDATE multas SET pagada=1, fecha_pago=NOW() WHERE id=?")->execute([$multaId]);
            $msg = 'Multa marcada como pagada.';
        }
    }

    $tab = $_POST['tab_actual'] ?? 'prestamos';
    header("Location: {$urlBase}?tab={$tab}&msg=" . urlencode($msg) . "&tipo={$tipo}");
    exit;
}

// ── DATOS ────────────────────────────────────────────────────
$vistaActual  = $_GET['tab']    ?? 'prestamos';
$filtroEstado = $_GET['estado'] ?? '';
$mensaje      = urldecode($_GET['msg']  ?? '');
$tipoMsg      = $_GET['tipo'] ?? 'exito';

$where  = $filtroEstado ? "WHERE p.estado = ?" : "WHERE 1=1";
$params = $filtroEstado ? [$filtroEstado] : [];

$stmtP = $db->prepare("
    SELECT p.*, CONCAT(u.nombre,' ',u.apellido) AS lector_nombre,
           u.email AS lector_email, l.titulo AS libro_titulo, l.autor AS libro_autor
    FROM prestamos p
    JOIN usuarios u ON u.id = p.usuario_id
    JOIN libros   l ON l.id = p.libro_id
    $where
    ORDER BY FIELD(p.estado,'pendiente','aprobado','vencido','devuelto'), p.fecha_solicitud DESC
");
$stmtP->execute($params);
$prestamos = $stmtP->fetchAll();

$contadores = $db->query("SELECT estado, COUNT(*) AS total FROM prestamos GROUP BY estado")
                 ->fetchAll(PDO::FETCH_KEY_PAIR);

$multas = $db->query("
    SELECT m.*, CONCAT(u.nombre,' ',u.apellido) AS lector_nombre,
           l.titulo AS libro_titulo, p.fecha_devolucion
    FROM multas m
    JOIN usuarios  u ON u.id = m.usuario_id
    JOIN prestamos p ON p.id = m.prestamo_id
    JOIN libros    l ON l.id = p.libro_id
    ORDER BY m.pagada ASC, m.fecha_multa DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Préstamos — Admin BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    .modal-overlay {
      display:none !important; position:fixed; inset:0;
      background:rgba(0,0,0,.55); z-index:9999;
      align-items:center; justify-content:center;
    }
    .modal-overlay.abierto { display:flex !important; }
    .modal {
      background:var(--surface); border:1px solid var(--border);
      border-radius:var(--radio-lg); padding:2rem;
      width:100%; max-width:440px;
      box-shadow:0 20px 60px rgba(0,0,0,.25);
      animation:rise .3s cubic-bezier(.22,1,.36,1) both;
    }
    .modal h3 { font-family:'Fraunces',serif; font-size:1.2rem; color:var(--verde); margin-bottom:.75rem; }
    .modal-acciones { display:flex; gap:.7rem; justify-content:flex-end; margin-top:1.4rem; }
    .filtros-pill { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:1.5rem; }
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
      <a href="/admin/usuarios.php">Usuarios</a>
      <a href="/admin/prestamos.php" class="activo">Préstamos</a>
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
      <h1>🔁 Gestión de Préstamos</h1>
    </div>

    <?php if ($mensaje): ?>
      <div class="alerta alerta-<?= esc($tipoMsg) ?> animate-fade"><?= esc($mensaje) ?></div>
    <?php endif; ?>

    <div class="tabs animate-rise delay-1" style="max-width:340px; margin-bottom:1.5rem">
      <button class="tab <?= $vistaActual==='prestamos'?'activo':'' ?>"
              onclick="location.href='<?= $urlBase ?>?tab=prestamos'">Préstamos</button>
      <button class="tab <?= $vistaActual==='multas'?'activo':'' ?>"
              onclick="location.href='<?= $urlBase ?>?tab=multas'">⚠️ Multas</button>
    </div>

    <?php if ($vistaActual === 'prestamos'): ?>

    <div class="filtros-pill animate-rise delay-1">
      <?php
      $estados = [
        ''          => 'Todos',
        'pendiente' => 'Pendientes ('  . ($contadores['pendiente'] ?? 0) . ')',
        'aprobado'  => 'Activos ('     . ($contadores['aprobado']  ?? 0) . ')',
        'devuelto'  => 'Devueltos ('   . ($contadores['devuelto']  ?? 0) . ')',
        'vencido'   => 'Rechazados ('  . ($contadores['vencido']   ?? 0) . ')',
      ];
      foreach ($estados as $val => $etiqueta): ?>
        <a href="<?= $urlBase ?>?tab=prestamos&estado=<?= $val ?>"
           class="btn <?= $filtroEstado===$val ? 'btn-primario' : 'btn-ghost' ?> btn-sm">
          <?= esc($etiqueta) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="table-wrap animate-rise delay-2">
      <table>
        <thead>
          <tr>
            <th>#</th><th>Lector</th><th>Libro</th>
            <th>Solicitado</th><th>Devolución</th><th>Estado</th>
            <th style="text-align:right">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($prestamos): foreach ($prestamos as $p):
          $retraso = ($p['estado']==='aprobado' && $p['fecha_devolucion'])
            ? calcularDiasRetraso($p['fecha_devolucion']) : 0; ?>
          <tr>
            <td class="muted">#<?= $p['id'] ?></td>
            <td>
              <div class="strong"><?= esc($p['lector_nombre']) ?></div>
              <div class="muted small"><?= esc($p['lector_email']) ?></div>
            </td>
            <td>
              <div><?= esc($p['libro_titulo']) ?></div>
              <div class="muted small"><?= esc($p['libro_autor']) ?></div>
            </td>
            <td><?= formatearFecha($p['fecha_solicitud']) ?></td>
            <td>
              <?= formatearFecha($p['fecha_devolucion']) ?>
              <?php if ($retraso > 0): ?>
                <br><small style="color:var(--error);font-weight:600">⚠️ <?= $retraso ?> día(s)</small>
              <?php endif; ?>
              <?php
                // Mostrar plazo solicitado por el lector
                if ($p['estado']==='pendiente' && $p['observaciones'] && preg_match('/(\d+) días/', $p['observaciones'], $m)):
              ?>
                <br><small style="color:var(--dorado);font-weight:500">📅 Pide <?= $m[1] ?> días</small>
              <?php endif; ?>
            </td>
            <td><span class="badge badge-<?= $p['estado'] ?>"><?= ucfirst($p['estado']) ?></span></td>
            <td>
              <div class="actions-cell">
                <?php if ($p['estado']==='pendiente'): ?>
                  <?php
                    $diasSolicitados = 14;
                    if ($p['observaciones'] && preg_match('/(\d+) días/', $p['observaciones'], $mx))
                      $diasSolicitados = (int)$mx[1];
                  ?>
                  <button class="btn btn-dorado btn-sm btn-aprobar"
                          data-id="<?= $p['id'] ?>"
                          data-libro="<?= esc($p['libro_titulo']) ?>"
                          data-lector="<?= esc($p['lector_nombre']) ?>"
                          data-dias="<?= $diasSolicitados ?>">
                    ✅ Aprobar
                  </button>
                  <form method="POST" action="<?= $urlBase ?>" style="margin:0"
                        onsubmit="return confirm('¿Rechazar esta solicitud?')">
                    <input type="hidden" name="accion"      value="rechazar">
                    <input type="hidden" name="prestamo_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="tab_actual"  value="prestamos">
                    <button type="submit" class="btn btn-peligro btn-sm">❌ Rechazar</button>
                  </form>
                <?php elseif ($p['estado']==='aprobado'): ?>
                  <button class="btn btn-primario btn-sm btn-devolver"
                          data-id="<?= $p['id'] ?>"
                          data-libro="<?= esc($p['libro_titulo']) ?>"
                          data-lector="<?= esc($p['lector_nombre']) ?>"
                          data-fecha="<?= $p['fecha_devolucion'] ?>"
                          data-retraso="<?= $retraso ?>">
                    📥 Devolver
                  </button>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="7" style="text-align:center;padding:3rem;color:var(--muted)">No hay préstamos en este estado.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php endif; ?>

    <?php if ($vistaActual === 'multas'): ?>

    <div class="table-wrap animate-rise delay-1">
      <table>
        <thead>
          <tr>
            <th>Lector</th><th>Libro</th>
            <th style="text-align:center">Días retraso</th>
            <th>Monto (COP)</th><th>Fecha multa</th>
            <th>Estado</th><th style="text-align:right">Acción</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($multas): foreach ($multas as $m): ?>
          <tr style="<?= $m['pagada'] ? 'opacity:.6' : '' ?>">
            <td class="strong"><?= esc($m['lector_nombre']) ?></td>
            <td><?= esc($m['libro_titulo']) ?></td>
            <td style="text-align:center"><?= $m['dias_retraso'] ?></td>
            <td><strong>$<?= number_format($m['monto'],0,',','.') ?></strong></td>
            <td><?= formatearFecha($m['fecha_multa']) ?></td>
            <td>
              <?php if ($m['pagada']): ?>
                <span class="badge badge-aprobado">✅ Pagada</span>
                <br><small class="muted"><?= formatearFecha($m['fecha_pago']) ?></small>
              <?php else: ?>
                <span class="badge badge-vencido">⏳ Pendiente</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="actions-cell">
                <?php if (!$m['pagada']): ?>
                <form method="POST" action="<?= $urlBase ?>" style="margin:0">
                  <input type="hidden" name="accion"     value="pagar_multa">
                  <input type="hidden" name="multa_id"   value="<?= $m['id'] ?>">
                  <input type="hidden" name="tab_actual" value="multas">
                  <button type="submit" class="btn btn-dorado btn-sm"
                          onclick="return confirm('¿Confirmar pago de esta multa?')">💰 Cobrar</button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="7" style="text-align:center;padding:3rem;color:var(--muted)">No hay multas registradas.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php endif; ?>

  </main>
</div>

<!-- MODAL APROBAR -->
<div id="modal-aprobar" class="modal-overlay">
  <div class="modal">
    <h3>Aprobar solicitud</h3>
    <div id="modal-aprobar-body" style="margin-bottom:1.4rem; font-size:14px"></div>
    <form method="POST" action="/admin/prestamos.php">
      <input type="hidden" name="accion"      value="aprobar">
      <input type="hidden" name="prestamo_id" id="aprobar-prestamo-id" value="">
      <input type="hidden" name="dias_plazo"  id="aprobar-dias-plazo"  value="14">
      <input type="hidden" name="tab_actual"  value="prestamos">
      <div class="modal-acciones">
        <button type="button" class="btn btn-ghost" onclick="cerrarModal('modal-aprobar')">Cancelar</button>
        <button type="submit" class="btn btn-dorado">Confirmar aprobación</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL DEVOLVER -->
<div id="modal-devolver" class="modal-overlay">
  <div class="modal">
    <h3>📥 Registrar devolución</h3>
    <div id="modal-devolver-info" style="margin-bottom:1rem;font-size:14px"></div>
    <form method="POST" action="/admin/prestamos.php">
      <input type="hidden" name="accion"      value="devolver">
      <input type="hidden" name="prestamo_id" id="devolver-prestamo-id" value="">
      <input type="hidden" name="tab_actual"  value="prestamos">
      <div class="modal-acciones">
        <button type="button" class="btn btn-ghost" onclick="cerrarModal('modal-devolver')">Cancelar</button>
        <button type="submit" class="btn btn-primario">Confirmar devolución</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {

  // Botones Aprobar
  document.querySelectorAll('.btn-aprobar').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var id     = this.dataset.id;
      var libro  = this.dataset.libro;
      var lector = this.dataset.lector;
      var dias   = this.dataset.dias || '14';

      document.getElementById('aprobar-prestamo-id').value = id;
      document.getElementById('aprobar-dias-plazo').value  = dias;

      var html = '<p style="margin-bottom:10px"><strong>' + libro + '</strong><br>'
               + '<span style="color:var(--muted); font-size:13px">' + lector + ' · Préstamo #' + id + '</span></p>';
      html += '<div style="background:var(--surface-2); border-radius:10px; padding:12px 16px; font-size:13px;">'
            + '📅 El cliente solicitó <strong>' + dias + ' días</strong> de plazo.'
            + '</div>';

      document.getElementById('modal-aprobar-body').innerHTML = html;
      document.getElementById('modal-aprobar').classList.add('abierto');
    });
  });

  // Botones Devolver
  document.querySelectorAll('.btn-devolver').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var id          = this.dataset.id;
      var libro       = this.dataset.libro;
      var lector      = this.dataset.lector;
      var fechaLimite = this.dataset.fecha;
      var diasRetraso = parseInt(this.dataset.retraso) || 0;

      document.getElementById('devolver-prestamo-id').value = id;

      var html = '<p><strong>' + libro + '</strong><br>'
               + '<span style="color:var(--muted)">Lector: ' + lector + '</span></p>';
      html += '<p style="margin-top:8px">Fecha límite: <strong>' + fechaLimite + '</strong></p>';

      if (diasRetraso > 0) {
        var monto = (diasRetraso * 2000).toLocaleString('es-CO');
        html += '<div class="alerta alerta-error" style="margin-top:12px">⚠️ <strong>'
              + diasRetraso + ' día(s) de retraso.</strong> Multa: <strong>$' + monto + ' COP</strong></div>';
      } else {
        html += '<div class="alerta alerta-exito" style="margin-top:12px">✅ Devolución a tiempo. Sin multa.</div>';
      }

      document.getElementById('modal-devolver-info').innerHTML = html;
      document.getElementById('modal-devolver').classList.add('abierto');
    });
  });

  // Cerrar modales
  document.querySelectorAll('.modal-overlay').forEach(function(o) {
    o.addEventListener('click', function(e) {
      if (e.target === this) this.classList.remove('abierto');
    });
  });

});

function cerrarModal(id) {
  document.getElementById(id).classList.remove('abierto');
}
</script>
</body>
</html>
