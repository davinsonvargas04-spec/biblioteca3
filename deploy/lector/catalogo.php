<?php
// ============================================================
//  lector/catalogo.php  —  Catálogo con selector de plazo
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('lector');

$db      = getDB();
$usuario = getUsuarioActual();

// ── Filtros
$busqueda  = trim($_GET['q']       ?? '');
$generoFil = (int)($_GET['genero'] ?? 0);
$soloDisp  = isset($_GET['disponible']);

$where  = ['1=1'];
$params = [];

if ($busqueda) {
    $where[]  = '(l.titulo LIKE ? OR l.autor LIKE ? OR l.isbn LIKE ?)';
    $like     = '%' . $busqueda . '%';
    $params   = array_merge($params, [$like, $like, $like]);
}
if ($generoFil) {
    $where[]  = 'l.genero_id = ?';
    $params[] = $generoFil;
}
if ($soloDisp) {
    $where[] = 'l.stock_disponible > 0';
}

$sql = '
    SELECT l.*, g.nombre AS genero_nombre
    FROM libros l
    JOIN generos g ON g.id = l.genero_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY l.titulo
';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$libros = $stmt->fetchAll();

$generos = $db->query('SELECT * FROM generos ORDER BY nombre')->fetchAll();

// ── Plazos disponibles
$plazos = [
    7  => '1 semana (7 días)',
    14 => '2 semanas (14 días)',
    21 => '3 semanas (21 días)',
    30 => '1 mes (30 días)',
];

// ── Procesar solicitud
$alertaMensaje = $alertaTipo = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['solicitar'])) {
    $libroId   = (int)$_POST['libro_id'];
    $diasPlazo = (int)($_POST['dias_plazo'] ?? 14);

    // Validar plazo
    if (!array_key_exists($diasPlazo, $plazos)) $diasPlazo = 14;

    $libro = $db->prepare('SELECT stock_disponible, titulo FROM libros WHERE id = ?');
    $libro->execute([$libroId]);
    $lib = $libro->fetch();

    if (!$lib || $lib['stock_disponible'] < 1) {
        $alertaMensaje = 'Este libro no está disponible en este momento.';
        $alertaTipo    = 'error';
    } else {
        $chk = $db->prepare("SELECT id FROM prestamos WHERE usuario_id=? AND libro_id=? AND estado IN ('pendiente','aprobado')");
        $chk->execute([$usuario['id'], $libroId]);
        if ($chk->fetch()) {
            $alertaMensaje = 'Ya tienes un préstamo activo o pendiente de este libro.';
            $alertaTipo    = 'error';
        } else {
            // Guardamos dias_plazo en observaciones para que el admin lo vea
            $obs = "Plazo solicitado: {$diasPlazo} días";
            $ins = $db->prepare("INSERT INTO prestamos (usuario_id, libro_id, fecha_solicitud, estado, observaciones) VALUES (?,?,CURDATE(),'pendiente',?)");
            $ins->execute([$usuario['id'], $libroId, $obs]);
            $alertaMensaje = '¡Solicitud enviada! Pediste "' . esc($lib['titulo']) . '" por ' . $diasPlazo . ' días. El administrador la revisará pronto.';
            $alertaTipo    = 'exito';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Catálogo — BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    .modal-overlay {
      display: none !important; position: fixed; inset: 0;
      background: rgba(0,0,0,.5); z-index: 9999;
      align-items: center; justify-content: center;
    }
    .modal-overlay.abierto { display: flex !important; }
    .modal {
      background: var(--surface); border: 1px solid var(--border);
      border-radius: var(--radio-lg); padding: 2rem;
      width: 100%; max-width: 420px;
      box-shadow: 0 24px 60px rgba(0,0,0,.25);
    }
    .modal h3 { font-family: 'Outfit', serif; font-size: 1.2rem; color: var(--verde); margin-bottom: .5rem; }
    .modal-sub { font-size: 13px; color: var(--muted); margin-bottom: 1.4rem; }
    .plazo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 1.4rem; }
    .plazo-opcion { display: none; }
    .plazo-opcion + label {
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      padding: 14px 10px; border: 1.5px solid var(--border); border-radius: 12px;
      cursor: pointer; transition: all .15s; text-align: center; gap: 4px;
    }
    .plazo-opcion + label .dias { font-family: 'Outfit', serif; font-size: 1.5rem; color: var(--verde); line-height: 1; }
    .plazo-opcion + label .label { font-size: 11px; color: var(--muted); }
    .plazo-opcion:checked + label {
      border-color: var(--verde); background: rgba(46,74,58,.08);
    }
    .plazo-opcion + label:hover { border-color: var(--verde-medio); }
    .modal-acciones { display: flex; gap: .7rem; justify-content: flex-end; }
  </style>
</head>
<body>

<div class="layout">

  <!-- Sidebar -->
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
      <a href="/lector/catalogo.php" class="activo">📖 Catálogo</a>
      <a href="/lector/mis_prestamos.php">🔁 Mis préstamos</a>
      <a href="/lector/mis_multas.php">⚠️ Mis multas</a>
      <span class="seccion-titulo">Cuenta</span>
      <a href="/logout.php">↩ Cerrar sesión</a>
    </nav>
    <div class="sidebar-footer">
      <p class="strong"><?= esc($usuario['nombre'] . ' ' . $usuario['apellido']) ?></p>
      <span class="badge badge-lector">Lector</span>
    </div>
  </aside>

  <!-- Contenido -->
  <main class="main-contenido">

    <div class="main-header animate-rise">
      <div>
        <span class="eyebrow">Catálogo</span>
        <h1>Explora los libros</h1>
      </div>
    </div>

    <?php if ($alertaMensaje): ?>
      <div class="alerta alerta-<?= esc($alertaTipo) ?> animate-fade"><?= esc($alertaMensaje) ?></div>
    <?php endif; ?>

    <!-- Filtros -->
    <form method="GET" action="" class="filters animate-rise delay-1">
      <input type="text" name="q" placeholder="🔍  Busca por título, autor o ISBN…"
             value="<?= esc($busqueda) ?>">
      <select name="genero">
        <option value="">Todos los géneros</option>
        <?php foreach ($generos as $g): ?>
          <option value="<?= $g['id'] ?>" <?= $generoFil == $g['id'] ? 'selected' : '' ?>>
            <?= esc($g['nombre']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <label style="display:flex;align-items:center;gap:8px;font-size:14px;white-space:nowrap;cursor:pointer">
        <input type="checkbox" name="disponible" <?= $soloDisp ? 'checked' : '' ?>>
        Solo disponibles
      </label>
      <button type="submit" class="btn btn-primario">Filtrar</button>
    </form>

    <!-- Grid de libros -->
    <?php if ($libros): ?>
    <div class="book-grid animate-rise delay-2">
      <?php foreach ($libros as $libro): ?>
      <div class="book-card">
        <div class="cover">
          <?php if (!empty($libro['imagen_portada'])): ?>
            <img src="<?= esc($libro['imagen_portada']) ?>" alt="<?= esc($libro['titulo']) ?>" loading="lazy"
                 onerror="this.src='https://placehold.co/240x360/efe9da/2e4a3a?text=Sin+portada&font=lora'">
          <?php else: ?>
            <img src="https://placehold.co/240x360/efe9da/2e4a3a?text=<?= urlencode(mb_substr($libro['titulo'],0,20)) ?>&font=lora"
                 alt="<?= esc($libro['titulo']) ?>">
          <?php endif; ?>
          <?php if ($libro['stock_disponible'] > 0): ?>
            <span class="availability">Disponible (<?= (int)$libro['stock_disponible'] ?>)</span>
          <?php else: ?>
            <span class="availability none">No disponible</span>
          <?php endif; ?>
        </div>
        <div class="body">
          <span class="cat"><?= esc($libro['genero_nombre']) ?></span>
          <span class="title"><?= esc($libro['titulo']) ?></span>
          <span class="author"><?= esc($libro['autor']) ?></span>
          <div class="meta">
            <span class="year"><?= esc($libro['anio_publicacion'] ?? '') ?></span>
            <?php if ($libro['stock_disponible'] > 0): ?>
              <button class="btn btn-primario btn-sm btn-pedir"
                      data-id="<?= $libro['id'] ?>"
                      data-titulo="<?= esc($libro['titulo']) ?>">
                📖 Pedir
              </button>
            <?php else: ?>
              <span class="badge badge-vencido">Sin stock</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
      <div style="border:1px dashed var(--border); background:var(--surface); border-radius:var(--radio); padding:60px; text-align:center; color:var(--muted)">
        <p style="font-size:2rem; margin-bottom:12px">📭</p>
        <p>No se encontraron libros con esos criterios.</p>
        <a href="/lector/catalogo.php" class="btn btn-ghost mt-4">Limpiar filtros</a>
      </div>
    <?php endif; ?>

  </main>
</div>

<!-- ══ MODAL SOLICITAR PRÉSTAMO ══ -->
<div id="modal-pedir" class="modal-overlay">
  <div class="modal">
    <h3>📖 Solicitar préstamo</h3>
    <p id="modal-libro-nombre" class="modal-sub"></p>

    <form method="POST" action="/lector/catalogo.php<?= $busqueda || $generoFil || $soloDisp ? '?' . http_build_query(['q'=>$busqueda,'genero'=>$generoFil,'disponible'=>$soloDisp?'on':'']) : '' ?>">
      <input type="hidden" name="solicitar"  value="1">
      <input type="hidden" name="libro_id"   id="modal-libro-id" value="">

      <p style="font-size:13px; font-weight:500; margin-bottom:10px; color:var(--text)">¿Por cuánto tiempo necesitas el libro?</p>

      <div class="plazo-grid">
        <input class="plazo-opcion" type="radio" name="dias_plazo" id="p7"  value="7">
        <label for="p7">
          <span class="dias">7</span>
          <span class="label">días · 1 semana</span>
        </label>

        <input class="plazo-opcion" type="radio" name="dias_plazo" id="p14" value="14" checked>
        <label for="p14">
          <span class="dias">14</span>
          <span class="label">días · 2 semanas</span>
        </label>

        <input class="plazo-opcion" type="radio" name="dias_plazo" id="p21" value="21">
        <label for="p21">
          <span class="dias">21</span>
          <span class="label">días · 3 semanas</span>
        </label>

        <input class="plazo-opcion" type="radio" name="dias_plazo" id="p30" value="30">
        <label for="p30">
          <span class="dias">30</span>
          <span class="label">días · 1 mes</span>
        </label>
      </div>

      <p style="font-size:11px; color:var(--muted); margin-bottom:1.2rem">
        La multa por retraso es de <strong>$2.000 COP por día</strong>. El plazo final lo confirma el administrador.
      </p>

      <div class="modal-acciones">
        <button type="button" class="btn btn-ghost" onclick="cerrarModalPedir()">Cancelar</button>
        <button type="submit" class="btn btn-primario">Enviar solicitud →</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  document.querySelectorAll('.btn-pedir').forEach(function(btn) {
    btn.addEventListener('click', function() {
      document.getElementById('modal-libro-id').value    = this.dataset.id;
      document.getElementById('modal-libro-nombre').textContent = '"' + this.dataset.titulo + '"';
      document.getElementById('modal-pedir').classList.add('abierto');
    });
  });

  document.getElementById('modal-pedir').addEventListener('click', function(e) {
    if (e.target === this) cerrarModalPedir();
  });
});

function cerrarModalPedir() {
  document.getElementById('modal-pedir').classList.remove('abierto');
}
</script>
</body>
</html>
