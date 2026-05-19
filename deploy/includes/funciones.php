<?php
// ============================================================
//  includes/funciones.php  —  Sin cambios respecto al original
// ============================================================

function esc(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

define('MULTA_POR_DIA', 2000);

function calcularDiasRetraso(string $fechaDevolucion): int {
    $hoy    = new DateTime('today');
    $limite = new DateTime($fechaDevolucion);
    $diff   = $hoy->diff($limite);
    return $diff->invert ? $diff->days : 0;
}

function calcularMonto(int $diasRetraso): float {
    return $diasRetraso * MULTA_POR_DIA;
}

function registrarMulta(int $prestamoId, int $usuarioId, int $diasRetraso): void {
    if ($diasRetraso <= 0) return;
    $db    = getDB();
    $monto = calcularMonto($diasRetraso);
    $stmt  = $db->prepare('
        INSERT INTO multas (prestamo_id, usuario_id, monto, dias_retraso)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE monto = VALUES(monto)
    ');
    $stmt->execute([$prestamoId, $usuarioId, $monto, $diasRetraso]);
}

function formatearFecha(?string $fecha): string {
    if (!$fecha) return 'N/A';
    return date('d/m/Y', strtotime($fecha));
}

function fechaLimiteDevolucion(int $diasPlazo = 14): string {
    return date('Y-m-d', strtotime("+{$diasPlazo} days"));
}
