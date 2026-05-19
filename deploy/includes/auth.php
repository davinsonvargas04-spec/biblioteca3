<?php
// ============================================================
//  includes/auth.php
//  Funciones de autenticación, sesión y control de acceso.
//  Este archivo se incluye en TODAS las páginas que
//  requieren usuario autenticado.
// ============================================================

require_once __DIR__ . '/../config/database.php';

// Iniciamos la sesión si aún no está activa
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ────────────────────────────────────────────────────────────
//  FUNCIONES DE SESIÓN
// ────────────────────────────────────────────────────────────

/**
 * Verifica si hay un usuario con sesión iniciada.
 */
function estaAutenticado(): bool {
    return isset($_SESSION['usuario_id']);
}

/**
 * Devuelve el rol del usuario en sesión ('admin' o 'lector').
 */
function getRolActual(): ?string {
    return $_SESSION['rol'] ?? null;
}

/**
 * Protege una página: si no hay sesión, redirige al login.
 *
 * @param string|null $rolRequerido  Si se pasa 'admin' o 'lector',
 *                                   verifica también el rol.
 */
function requerirLogin(?string $rolRequerido = null): void {
    if (!estaAutenticado()) {
        header('Location: /index.php?error=sesion');
        exit;
    }

    if ($rolRequerido && getRolActual() !== $rolRequerido) {
        // El usuario está logueado pero no tiene el rol correcto
        header('Location: /index.php?error=acceso');
        exit;
    }
}

/**
 * Retorna los datos del usuario actualmente en sesión.
 */
function getUsuarioActual(): array {
    return [
        'id'      => $_SESSION['usuario_id'] ?? null,
        'nombre'  => $_SESSION['nombre']     ?? '',
        'apellido'=> $_SESSION['apellido']   ?? '',
        'email'   => $_SESSION['email']      ?? '',
        'rol'     => $_SESSION['rol']        ?? '',
    ];
}

// ────────────────────────────────────────────────────────────
//  FUNCIONES DE AUTENTICACIÓN
// ────────────────────────────────────────────────────────────

/**
 * Intenta iniciar sesión con email y contraseña.
 * Devuelve un array con ['exito' => bool, 'mensaje' => string].
 *
 * Seguridad aplicada:
 *  - password_verify() para comparar el hash (nunca texto plano)
 *  - Prepared statements para evitar inyección SQL
 *  - No revelamos si el email existe o no (mensaje genérico)
 */
function iniciarSesion(string $email, string $password): array {
    $db = getDB();

    // Buscamos el usuario por email
    $stmt = $db->prepare('
        SELECT id, nombre, apellido, email, password, rol, activo
        FROM usuarios
        WHERE email = ?
        LIMIT 1
    ');
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    // Verificamos: ¿existe el usuario? ¿contraseña correcta? ¿cuenta activa?
    if (!$usuario || !password_verify($password, $usuario['password'])) {
        return ['exito' => false, 'mensaje' => 'Email o contraseña incorrectos.'];
    }

    if (!$usuario['activo']) {
        return ['exito' => false, 'mensaje' => 'Tu cuenta está desactivada. Contacta al administrador.'];
    }

    // Todo correcto → guardamos datos en la sesión
    $_SESSION['usuario_id'] = $usuario['id'];
    $_SESSION['nombre']     = $usuario['nombre'];
    $_SESSION['apellido']   = $usuario['apellido'];
    $_SESSION['email']      = $usuario['email'];
    $_SESSION['rol']        = $usuario['rol'];

    // Regeneramos el ID de sesión para prevenir Session Fixation
    session_regenerate_id(true);

    return ['exito' => true, 'rol' => $usuario['rol']];
}

/**
 * Registra un nuevo usuario como 'lector'.
 * Devuelve ['exito' => bool, 'mensaje' => string].
 *
 * Seguridad aplicada:
 *  - password_hash() con PASSWORD_DEFAULT (bcrypt)
 *  - Verificación de email duplicado
 */
function registrarUsuario(
    string $nombre,
    string $apellido,
    string $email,
    string $password
): array {
    $db = getDB();

    // Verificamos si el email ya está registrado
    $stmt = $db->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);

    if ($stmt->fetch()) {
        return ['exito' => false, 'mensaje' => 'Ese email ya está registrado.'];
    }

    // Generamos el hash de la contraseña (nunca guardar texto plano)
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $db->prepare('
        INSERT INTO usuarios (nombre, apellido, email, password, rol)
        VALUES (?, ?, ?, ?, "lector")
    ');

    try {
        $stmt->execute([$nombre, $apellido, $email, $hash]);
        return ['exito' => true, 'mensaje' => 'Cuenta creada. Ya puedes iniciar sesión.'];
    } catch (PDOException $e) {
        error_log('Error al registrar usuario: ' . $e->getMessage());
        return ['exito' => false, 'mensaje' => 'Error interno. Intenta de nuevo.'];
    }
}

/**
 * Cierra la sesión de forma segura.
 */
function cerrarSesion(): void {
    $_SESSION = [];                        // Vaciamos el array de sesión
    session_destroy();                     // Destruimos la sesión en el servidor
    // Eliminamos la cookie de sesión del navegador
    setcookie(session_name(), '', time() - 3600, '/');
}
