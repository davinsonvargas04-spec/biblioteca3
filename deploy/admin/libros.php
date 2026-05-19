<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirLogin('admin');

$db      = getDB();
$usuario = getUsuarioActual();
$mensaje = '';
$tipoMsg = '';
$vista   = $_GET['vista'] ?? 'lista';
$editarId = (int)($_GET['id'] ?? 0);
$libroEditar = null;

function subirPortada(array $archivo): string|false {
    $tiposPermitidos = ['image/jpeg','image/png','image/webp'];
    $maxBytes = 2 * 1024 * 1024;
    if ($archivo['error'] !== UPLOAD_ERR_OK) return false;
    if (!in_array($archivo['type'], $tiposPermitidos)) return false;
    if ($archivo['size'] > $maxBytes) return false;
    $ext = pathinfo($archivo['name'], PATHINFO_EXTENSION);
    $nombreUniq = uniqid('portada_', true) . '.' . strtolower($ext);
    $directorio = __DIR__ . '/../assets/img/portadas/';
    if (!is_dir($directorio)) mkdir($directorio, 0755, true);
    $destino = $directorio . $nombreUniq;
    if (move_uploaded_file($archivo['tmp_name'], $destino))
        return '/assets/img/portadas/' . $nombreUniq;
    return false;
}

function resolverImagen(array $post, array $files): ?string {
    $url = trim($post['imagen_url'] ?? '');
    if ($url) return $url;
    if (!empty($files['portada']['name'])) {
        $ruta = subirPortada($files['portada']);
        return $ruta ?: null;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $titulo   = trim($_POST['titulo']      ?? '');
        $autor    = trim($_POST['autor']       ?? '');
        $isbn     = trim($_POST['isbn']        ?? '') ?: null;
        $generoId = (int)($_POST['genero_id']  ?? 0);
        $anio     = (int)($_POST['anio']       ?? 0) ?: null;
        $editorial = trim($_POST['editorial']  ?? '') ?: null;
        $desc     = trim($_POST['descripcion'] ?? '') ?: null;
        $stock    = max(1, (int)($_POST['stock'] ?? 1));
        $imagen   = resolverImagen($_POST, $_FILES);

        if (!$titulo || !$autor || !$generoId) {
            $mensaje = 'Título, autor y género son obligatorios.'; $tipoMsg = 'error'; $vista = 'crear';
        } else {
            try {
                $db->prepare('INSERT INTO libros (titulo,autor,isbn,genero_id,anio_publicacion,editorial,descripcion,stock_total,stock_disponible,imagen_portada) VALUES (?,?,?,?,?,?,?,?,?,?)')
                   ->execute([$titulo,$autor,$isbn,$generoId,$anio,$editorial,$desc,$stock,$stock,$imagen]);
                $mensaje = "Libro «{$titulo}» creado."; $tipoMsg = 'exito'; $vista = 'lista';
            } catch (PDOException $e) {
                $mensaje = str_contains($e->getMessage(),'isbn') ? 'Ese ISBN ya existe.' : 'Error al guardar.';
                $tipoMsg = 'error'; $vista = 'crear';
            }
        }
    }

    if ($accion === 'editar') {
        $id        = (int)($_POST['id']         ?? 0);
        $titulo    = trim($_POST['titulo']      ?? '');
        $autor     = trim($_POST['autor']       ?? '');
        $isbn      = trim($_POST['isbn']        ?? '') ?: null;
        $generoId  = (int)($_POST['genero_id']  ?? 0);
        $anio      = (int)($_POST['anio']       ?? 0) ?: null;
        $editorial = trim($_POST['editorial']   ?? '') ?: null;
        $desc      = trim($_POST['descripcion'] ?? '') ?: null;
        $stockTotal = max(1, (int)($_POST['stock'] ?? 1));
        $nuevaImagen    = resolverImagen($_POST, $_FILES);
        $mantenerActual = (int)($_POST['mantener_imagen'] ?? 0);
        $imagenActual   = trim($_POST['imagen_actual'] ?? '') ?: null;
        $imagen = $nuevaImagen ?: ($mantenerActual ? $imagenActual : null);

        if (!$titulo || !$autor || !$generoId || !$id) {
            $mensaje = 'Datos incompletos.'; $tipoMsg = 'error'; $vista = 'editar'; $editarId = $id;
        } else {
            $enPrestamo = (int)$db->prepare("SELECT COUNT(*) FROM prestamos WHERE libro_id=? AND estado='aprobado'")->execute([$id]) ? 0 : 0;
            $stmtC = $db->prepare("SELECT COUNT(*) FROM prestamos WHERE libro_id=? AND estado='aprobado'");
            $stmtC->execute([$id]); $enPrestamo = (int)$stmtC->fetchColumn();
            $nuevoDisp = max(0, $stockTotal - $enPrestamo);
            $db->prepare('UPDATE libros SET titulo=?,autor=?,isbn=?,genero_id=?,anio_publicacion=?,editorial=?,descripcion=?,stock_total=?,stock_disponible=?,imagen_portada=? WHERE id=?')
               ->execute([$titulo,$autor,$isbn,$generoId,$anio,$editorial,$desc,$stockTotal,$nuevoDisp,$imagen,$id]);
            $mensaje = 'Libro actualizado.'; $tipoMsg = 'exito'; $vista = 'lista';
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        $chk = $db->prepare("SELECT COUNT(*) FROM prestamos WHERE libro_id=? AND estado IN ('pendiente','aprobado')");
        $chk->execute([$id]);
        if ((int)$chk->fetchColumn() > 0) {
            $mensaje = 'No se puede eliminar: el libro tiene préstamos activos.'; $tipoMsg = 'error';
        } else {
            $db->prepare('DELETE FROM libros WHERE id=?')->execute([$id]);
            $mensaje = 'Libro eliminado.'; $tipoMsg = 'exito';
        }
        $vista = 'lista';
    }
}

$generos = $db->query('SELECT id, nombre FROM generos ORDER BY nombre')->fetchAll();

if ($vista === 'editar' && $editarId) {
    $stmt = $db->prepare('SELECT * FROM libros WHERE id=?');
    $stmt->execute([$editarId]);
    $libroEditar = $stmt->fetch();
    if (!$libroEditar) { $mensaje = 'Libro no encontrado.'; $tipoMsg = 'error'; $vista = 'lista'; }
}

$libros = [];
if ($vista === 'lista') {
    $busqTitulo = trim($_GET['titulo']  ?? '');
    $busqAutor  = trim($_GET['autor']   ?? '');
    $busqGenero = (int)($_GET['genero'] ?? 0);
    $where = ['1=1']; $params = [];
    if ($busqTitulo) { $where[] = 'l.titulo LIKE ?'; $params[] = "%{$busqTitulo}%"; }
    if ($busqAutor)  { $where[] = 'l.autor  LIKE ?'; $params[] = "%{$busqAutor}%"; }
    if ($busqGenero) { $where[] = 'l.genero_id = ?'; $params[] = $busqGenero; }
    $stmt = $db->prepare('SELECT l.*, g.nombre AS genero_nombre FROM libros l JOIN generos g ON g.id=l.genero_id WHERE ' . implode(' AND ', $where) . ' ORDER BY l.titulo ASC');
    $stmt->execute($params);
    $libros = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Libros — Admin BiblioSys</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    .portada-preview { width:110px; height:155px; object-fit:cover; border-radius:10px; border:1.5px solid var(--border); display:block; }
    .portada-placeholder { width:110px; height:155px; background:var(--surface-2); border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:2rem; color:var(--muted); border:1.5px dashed var(--border); }
    .portada-grupo { display:flex; gap:1.5rem; align-items:flex-start; }
    .portada-inputs { flex:1; }
    .separador-o { text-align:center; color:var(--muted); font-size:12px; margin:.6rem 0; }
    .portada-mini { width:36px; height:50px; object-fit:cover; border-radius:5px; vertical-align:middle; }
    .portada-mini-ph { width:36px; height:50px; background:var(--surface-2); border-radius:5px; display:inline-flex; align-items:center; justify-content:center; font-size:14px; vertical-align:middle; color:var(--muted); }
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
      <a href="/admin/libros.php" class="activo">Libros</a>
      <a href="/admin/usuarios.php">Usuarios</a>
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
      <h1><?= match($vista) { 'crear' => 'Nuevo libro', 'editar' => 'Editar libro', default => 'Catálogo de libros' } ?></h1>
      <?php if ($vista === 'lista'): ?>
        <a href="?vista=crear" class="btn btn-primario">+ Agregar libro</a>
      <?php else: ?>
        <a href="?vista=lista" class="btn btn-ghost">← Volver</a>
      <?php endif; ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alerta alerta-<?= esc($tipoMsg) ?> animate-fade"><?= esc($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($vista === 'lista'): ?>

    <form method="GET" style="margin-bottom:20px">
      <input type="hidden" name="vista" value="lista">
      <div class="filters">
        <input type="text" name="titulo" placeholder="Buscar por título..." value="<?= esc($busqTitulo ?? '') ?>">
        <input type="text" name="autor"  placeholder="Autor..."            value="<?= esc($busqAutor  ?? '') ?>">
        <select name="genero">
          <option value="">Todos los géneros</option>
          <?php foreach ($generos as $g): ?>
            <option value="<?= $g['id'] ?>" <?= ($busqGenero ?? 0) == $g['id'] ? 'selected':'' ?>><?= esc($g['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primario">Buscar</button>
        <a href="?vista=lista" class="btn btn-ghost">Limpiar</a>
      </div>
    </form>

    <div class="table-wrap animate-rise delay-1">
      <div class="card-header">
        <h2><?= count($libros) ?> libro(s)</h2>
      </div>
      <table>
        <thead>
          <tr>
            <th>Portada</th><th>Título</th><th>Autor</th>
            <th>Género</th><th>Año</th>
            <th style="text-align:center">Total</th>
            <th style="text-align:center">Disp.</th>
            <th style="text-align:right">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($libros): foreach ($libros as $libro): ?>
          <tr>
            <td>
              <?php if ($libro['imagen_portada']): ?>
                <img src="<?= esc($libro['imagen_portada']) ?>" alt="" class="portada-mini"
                     onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'">
                <span class="portada-mini-ph" style="display:none">?</span>
              <?php else: ?>
                <span class="portada-mini-ph">?</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="strong"><?= esc($libro['titulo']) ?></div>
              <?php if ($libro['isbn']): ?>
                <div class="muted small">ISBN: <?= esc($libro['isbn']) ?></div>
              <?php endif; ?>
            </td>
            <td><?= esc($libro['autor']) ?></td>
            <td><?= esc($libro['genero_nombre']) ?></td>
            <td class="muted"><?= $libro['anio_publicacion'] ?: '—' ?></td>
            <td style="text-align:center"><?= $libro['stock_total'] ?></td>
            <td style="text-align:center">
              <span style="color:<?= $libro['stock_disponible'] > 0 ? 'var(--exito)' : 'var(--error)' ?>; font-weight:600">
                <?= $libro['stock_disponible'] ?>
              </span>
            </td>
            <td>
              <div class="actions-cell">
                <a href="?vista=editar&id=<?= $libro['id'] ?>" class="btn btn-ghost btn-sm">Editar</a>
                <form method="POST" style="margin:0"
                      onsubmit="return confirm('¿Eliminar este libro?')">
                  <input type="hidden" name="accion" value="eliminar">
                  <input type="hidden" name="id"     value="<?= $libro['id'] ?>">
                  <button type="submit" class="btn btn-peligro btn-sm">Eliminar</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="8" style="text-align:center;padding:3rem;color:var(--muted)">No se encontraron libros.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php endif; ?>

    <?php if ($vista === 'crear' || $vista === 'editar'): ?>
    <div class="table-wrap animate-rise" style="max-width:700px">
      <div class="card-body">
        <form method="POST" action="/admin/libros.php" enctype="multipart/form-data">
          <input type="hidden" name="accion" value="<?= $vista ?>">
          <?php if ($vista === 'editar'): ?>
            <input type="hidden" name="id"            value="<?= $libroEditar['id'] ?>">
            <input type="hidden" name="imagen_actual" value="<?= esc($libroEditar['imagen_portada'] ?? '') ?>">
          <?php endif; ?>

          <div class="campo-grupo">
            <div class="campo">
              <label>Título</label>
              <input type="text" name="titulo" required value="<?= esc($libroEditar['titulo'] ?? $_POST['titulo'] ?? '') ?>">
            </div>
            <div class="campo">
              <label>Autor</label>
              <input type="text" name="autor" required value="<?= esc($libroEditar['autor'] ?? $_POST['autor'] ?? '') ?>">
            </div>
          </div>

          <div class="campo-grupo">
            <div class="campo">
              <label>Género</label>
              <select name="genero_id" required>
                <option value="">— Selecciona —</option>
                <?php foreach ($generos as $g): ?>
                  <option value="<?= $g['id'] ?>" <?= ($libroEditar['genero_id'] ?? '') == $g['id'] ? 'selected':'' ?>>
                    <?= esc($g['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="campo">
              <label>ISBN</label>
              <input type="text" name="isbn" placeholder="978-..." value="<?= esc($libroEditar['isbn'] ?? '') ?>">
            </div>
          </div>

          <div class="campo-grupo">
            <div class="campo">
              <label>Año de publicación</label>
              <input type="number" name="anio" min="1000" max="<?= date('Y') ?>"
                     value="<?= esc($libroEditar['anio_publicacion'] ?? '') ?>">
            </div>
            <div class="campo">
              <label>Editorial</label>
              <input type="text" name="editorial" value="<?= esc($libroEditar['editorial'] ?? '') ?>">
            </div>
          </div>

          <div class="campo">
            <label>Ejemplares disponibles</label>
            <input type="number" name="stock" min="1" value="<?= $libroEditar['stock_total'] ?? 1 ?>">
            <?php if ($vista === 'editar'): ?>
              <p class="muted small" style="margin-top:5px">
                Actualmente: <?= $libroEditar['stock_disponible'] ?> disponibles de <?= $libroEditar['stock_total'] ?> totales.
              </p>
            <?php endif; ?>
          </div>

          <div class="campo">
            <label>Descripción / Sinopsis</label>
            <textarea name="descripcion" rows="3" placeholder="Resumen del libro..."><?= esc($libroEditar['descripcion'] ?? '') ?></textarea>
          </div>

          <!-- Portada -->
          <div class="campo">
            <label>Portada del libro</label>
            <div class="portada-grupo">
              <div id="preview-contenedor">
                <?php $imgActual = $libroEditar['imagen_portada'] ?? null; ?>
                <?php if ($imgActual): ?>
                  <img src="<?= esc($imgActual) ?>" id="preview-img" class="portada-preview"
                       onerror="this.style.display='none';document.getElementById('preview-ph').style.display='flex'">
                  <div id="preview-ph" class="portada-placeholder" style="display:none">?</div>
                <?php else: ?>
                  <img id="preview-img" class="portada-preview" style="display:none" src="" alt="">
                  <div id="preview-ph" class="portada-placeholder">?</div>
                <?php endif; ?>
              </div>
              <div class="portada-inputs">
                <div class="campo" style="margin-bottom:8px">
                  <label style="font-size:11px">URL de imagen externa</label>
                  <input type="url" name="imagen_url" id="imagen-url"
                         placeholder="https://covers.openlibrary.org/..."
                         oninput="previsualizarUrl(this.value)">
                </div>
                <div class="separador-o">— o —</div>
                <div class="campo" style="margin-top:8px">
                  <label style="font-size:11px">Subir imagen (JPG, PNG, WEBP — máx. 2MB)</label>
                  <input type="file" name="portada" id="portada-file"
                         accept="image/jpeg,image/png,image/webp"
                         onchange="previsualizarArchivo(this)">
                </div>
                <?php if ($vista === 'editar' && $imgActual): ?>
                  <label style="display:flex;align-items:center;gap:8px;font-size:12px;margin-top:10px;cursor:pointer;color:var(--muted)">
                    <input type="checkbox" name="mantener_imagen" value="1" checked>
                    Mantener la portada actual si no se cambia
                  </label>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
            <a href="?vista=lista" class="btn btn-ghost">Cancelar</a>
            <button type="submit" class="btn btn-primario">
              <?= $vista === 'editar' ? 'Guardar cambios' : 'Crear libro' ?>
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

  </main>
</div>

<script>
function previsualizarUrl(url) {
  var img = document.getElementById('preview-img');
  var ph  = document.getElementById('preview-ph');
  if (url) {
    img.src = url; img.style.display = 'block'; ph.style.display = 'none';
    img.onerror = function() { img.style.display = 'none'; ph.style.display = 'flex'; };
  } else { img.style.display = 'none'; ph.style.display = 'flex'; }
}
function previsualizarArchivo(input) {
  var img = document.getElementById('preview-img');
  var ph  = document.getElementById('preview-ph');
  if (input.files && input.files[0]) {
    var reader = new FileReader();
    reader.onload = function(e) {
      img.src = e.target.result; img.style.display = 'block'; ph.style.display = 'none';
      document.getElementById('imagen-url').value = '';
    };
    reader.readAsDataURL(input.files[0]);
  }
}
</script>
</body>
</html>
