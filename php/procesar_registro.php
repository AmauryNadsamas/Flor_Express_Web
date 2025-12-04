<?php
session_start();
include '../conexion.php';

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $rol = $_POST['rol'] ?? 'cliente';
        $correo = trim($_POST['correo'] ?? '');
        $contrasena = $_POST['contrasena'] ?? '';
        $confirmar_contrasena = $_POST['confirmar_contrasena'] ?? '';

        // Validaciones básicas
        if (empty($correo) || empty($contrasena)) {
            $response['message'] = 'Por favor completa todos los campos obligatorios';
            echo json_encode($response);
            exit;
        }

        if ($contrasena !== $confirmar_contrasena) {
            $response['message'] = 'Las contraseñas no coinciden';
            echo json_encode($response);
            exit;
        }

        if (strlen($contrasena) < 6) {
            $response['message'] = 'La contraseña debe tener al menos 6 caracteres';
            echo json_encode($response);
            exit;
        }

        // Verificar si el correo ya existe
        $sqlCheck = "SELECT id_usuario FROM usuarios_globales WHERE correo = ?";
        $stmtCheck = $conn->prepare($sqlCheck);
        $stmtCheck->bind_param("s", $correo);
        $stmtCheck->execute();
        if ($stmtCheck->get_result()->num_rows > 0) {
            $response['message'] = 'El correo ya está registrado';
            echo json_encode($response);
            exit;
        }

        // Iniciar transacción
        $conn->begin_transaction();

        try {
            $hashed_password = password_hash($contrasena, PASSWORD_DEFAULT);

            // Insertar en usuarios_globales
            $sqlUsuario = "INSERT INTO usuarios_globales (correo, contrasena, rol, fecha_registro, activo) 
                          VALUES (?, ?, ?, NOW(), 1)";
            $stmtUsuario = $conn->prepare($sqlUsuario);
            $stmtUsuario->bind_param("sss", $correo, $hashed_password, $rol);
            $stmtUsuario->execute();
            $id_usuario = $conn->insert_id();

            // Procesar fotos
            $foto_perfil_path = null;
            $foto_floreria_path = null;

            // Crear directorios si no existen
            if (!file_exists('../uploads/clientes')) {
                mkdir('../uploads/clientes', 0777, true);
            }
            if (!file_exists('../uploads/florerias')) {
                mkdir('../uploads/florerias', 0777, true);
            }

            // Subir foto de perfil
            if (isset($_FILES['foto_perfil']) && $_FILES['foto_perfil']['error'] === UPLOAD_ERR_OK) {
                $foto_perfil = $_FILES['foto_perfil'];
                $extension = pathinfo($foto_perfil['name'], PATHINFO_EXTENSION);
                $nombre_archivo = 'perfil_' . $id_usuario . '_' . time() . '.' . $extension;
                $foto_perfil_path = 'uploads/' . ($rol == 'cliente' ? 'clientes/' : 'florerias/') . $nombre_archivo;
                
                if (!move_uploaded_file($foto_perfil['tmp_name'], '../' . $foto_perfil_path)) {
                    throw new Exception('Error al subir la foto de perfil');
                }
            }

            if ($rol === 'cliente') {
                // Insertar en tabla clientes
                $nombre = trim($_POST['nombre'] ?? '');
                $apellidos = trim($_POST['apellidos'] ?? '');
                $usuario = trim($_POST['usuario'] ?? '');
                $fecha_nacimiento = $_POST['fecha_nacimiento'] ?? null;
                $telefono = trim($_POST['telefono'] ?? '');

                // Verificar si el nombre de usuario ya existe (si se proporcionó)
                if (!empty($usuario)) {
                    $sqlCheckUser = "SELECT id_cliente FROM clientes WHERE usuario = ?";
                    $stmtCheckUser = $conn->prepare($sqlCheckUser);
                    $stmtCheckUser->bind_param("s", $usuario);
                    $stmtCheckUser->execute();
                    if ($stmtCheckUser->get_result()->num_rows > 0) {
                        throw new Exception('El nombre de usuario ya está en uso');
                    }
                }

                $sqlCliente = "INSERT INTO clientes (id_usuario, nombre, apellidos, usuario, fecha_nacimiento, telefono, foto_perfil) 
                              VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmtCliente = $conn->prepare($sqlCliente);
                $stmtCliente->bind_param("issssss", $id_usuario, $nombre, $apellidos, $usuario, $fecha_nacimiento, $telefono, $foto_perfil_path);
                $stmtCliente->execute();

            } else if ($rol === 'floreria') {
                // Subir foto de florería
                if (isset($_FILES['foto_floreria']) && $_FILES['foto_floreria']['error'] === UPLOAD_ERR_OK) {
                    $foto_floreria = $_FILES['foto_floreria'];
                    $extension = pathinfo($foto_floreria['name'], PATHINFO_EXTENSION);
                    $nombre_archivo = 'floreria_' . $id_usuario . '_' . time() . '.' . $extension;
                    $foto_floreria_path = 'uploads/florerias/' . $nombre_archivo;
                    
                    if (!move_uploaded_file($foto_floreria['tmp_name'], '../' . $foto_floreria_path)) {
                        throw new Exception('Error al subir la foto de la florería');
                    }
                }

                // Insertar en tabla florerias
                $nombre_floreria = trim($_POST['nombre_floreria'] ?? '');
                $nombre_responsable = trim($_POST['nombre_responsable'] ?? '');
                $descripcion = trim($_POST['descripcion'] ?? '');
                $correo_contacto = trim($_POST['correo_contacto'] ?? $correo);
                $telefono = trim($_POST['telefono'] ?? '');
                $rfc = trim($_POST['rfc'] ?? '');
                $direccion_floreria = trim($_POST['direccion_floreria'] ?? '');
                $estado = trim($_POST['estado'] ?? '');
                $municipio = trim($_POST['municipio'] ?? '');
                $longitud = floatval($_POST['longitud'] ?? 0);
                $latitud = floatval($_POST['latitud'] ?? 0);
                $capacidad_diaria = intval($_POST['capacidad_diaria'] ?? 20);

                $sqlFloreria = "INSERT INTO florerias (id_usuario, nombre_floreria, nombre_responsable, foto_perfil_f, foto_floreria, 
                                descripcion, correo_contacto, telefono, rfc, direccion_floreria, estado, municipio, 
                                longitud, latitud, capacidad_diaria, estatus) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activa')";
                $stmtFloreria = $conn->prepare($sqlFloreria);
                $stmtFloreria->bind_param("isssssssssssddl", 
                    $id_usuario, $nombre_floreria, $nombre_responsable, $foto_perfil_path, $foto_floreria_path,
                    $descripcion, $correo_contacto, $telefono, $rfc, $direccion_floreria, $estado, $municipio,
                    $longitud, $latitud, $capacidad_diaria
                );
                $stmtFloreria->execute();
            }

            $conn->commit();
            $response['success'] = true;
            $response['message'] = 'Registro exitoso. Ya puedes iniciar sesión';

        } catch (Exception $e) {
            $conn->rollback();
            // Eliminar archivos subidos en caso de error
            if ($foto_perfil_path && file_exists('../' . $foto_perfil_path)) {
                unlink('../' . $foto_perfil_path);
            }
            if ($foto_floreria_path && file_exists('../' . $foto_floreria_path)) {
                unlink('../' . $foto_floreria_path);
            }
            throw $e;
        }

    } else {
        $response['message'] = 'Método no permitido';
    }
} catch (Exception $e) {
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);
?>
