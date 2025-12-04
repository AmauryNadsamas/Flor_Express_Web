<?php
session_start();
require_once '../conexion.php';

// Verificar que el usuario esté logueado y sea administrador
if (!isset($_SESSION['id_usuario']) || $_SESSION['rol'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['success' => false, 'message' => 'Acceso denegado']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id_floreria = $data['id_floreria'] ?? null;
$nuevo_estatus = $data['estatus'] ?? null;

if (!$id_floreria || !$nuevo_estatus) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit();
}

// Validar que el estatus sea válido
if (!in_array($nuevo_estatus, ['activa', 'inactiva'])) {
    echo json_encode(['success' => false, 'message' => 'Estatus no válido']);
    exit();
}

try {
    // Actualizar el estatus de la florería
    $sql = "UPDATE florerias SET estatus = ? WHERE id_floreria = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $nuevo_estatus, $id_floreria);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true, 
            'message' => 'Estatus actualizado correctamente',
            'nuevo_estatus' => $nuevo_estatus
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al actualizar el estatus']);
    }
    
    $stmt->close();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

$conn->close();
?>