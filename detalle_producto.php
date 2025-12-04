<?php
// detalle_producto.php
session_start();
include 'conexion.php';

// Verificar si hay sesión activa
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.html");
    exit;
}

$id_usuario = $_SESSION['id_usuario'];

// Obtener datos del usuario
$sqlUsuario = "SELECT id_usuario, correo, rol, ultimo_acceso FROM usuarios_globales WHERE id_usuario = ?";
$stmtUsuario = $conn->prepare($sqlUsuario);
$stmtUsuario->bind_param("i", $id_usuario);
$stmtUsuario->execute();
$resUsuario = $stmtUsuario->get_result();
$usuarioGlobal = $resUsuario->fetch_assoc();

if (!$usuarioGlobal) {
    header("Location: index.html");
    exit;
}

// Solo permitimos acceso a clientes
if ($usuarioGlobal['rol'] !== 'cliente') {
    header("Location: dashboard_admin.php");
    exit;
}

// Obtener datos del cliente
$sqlCliente = "SELECT id_cliente, nombre, apellidos, usuario, foto_perfil FROM clientes WHERE id_usuario = ?";
$stmtCliente = $conn->prepare($sqlCliente);
$stmtCliente->bind_param("i", $id_usuario);
$stmtCliente->execute();
$resCliente = $stmtCliente->get_result();
$cliente = $resCliente->fetch_assoc();

$id_cliente = $cliente ? $cliente['id_cliente'] : null;

// Obtener el ID del producto desde la URL
$id_articulo = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id_articulo <= 0) {
    header("Location: dashboard_cliente.php");
    exit;
}

// Obtener datos del producto
$sqlProducto = "SELECT * FROM catalogo WHERE id_articulo = ? AND estado = 'activo' AND visible = 1";
$stmtProducto = $conn->prepare($sqlProducto);
$stmtProducto->bind_param("i", $id_articulo);
$stmtProducto->execute();
$resProducto = $stmtProducto->get_result();
$producto = $resProducto->fetch_assoc();

if (!$producto) {
    header("Location: dashboard_cliente.php");
    exit;
}

// Verificar si el producto está en favoritos
$enFavoritos = false;
if ($id_cliente) {
    $sqlCheckFav = "SELECT id_favorito FROM favoritos WHERE id_cliente = ? AND id_articulo = ?";
    $stmtCheckFav = $conn->prepare($sqlCheckFav);
    $stmtCheckFav->bind_param("ii", $id_cliente, $id_articulo);
    $stmtCheckFav->execute();
    $resCheckFav = $stmtCheckFav->get_result();
    $enFavoritos = $resCheckFav->num_rows > 0;
}

// Verificar si el producto está en el carrito
$enCarrito = false;
if ($id_cliente) {
    $sqlCheckCart = "SELECT id_carrito FROM carrito WHERE id_cliente = ? AND id_articulo = ?";
    $stmtCheckCart = $conn->prepare($sqlCheckCart);
    $stmtCheckCart->bind_param("ii", $id_cliente, $id_articulo);
    $stmtCheckCart->execute();
    $resCheckCart = $stmtCheckCart->get_result();
    $enCarrito = $resCheckCart->num_rows > 0;
}

// Obtener reseñas del producto
$sqlResenas = "
    SELECT r.*, c.nombre, c.apellidos, c.foto_perfil
    FROM resenas r
    LEFT JOIN clientes c ON r.id_cliente = c.id_cliente
    WHERE r.id_articulo = ?
    ORDER BY r.fecha DESC
    LIMIT 10
";
$stmtResenas = $conn->prepare($sqlResenas);
$stmtResenas->bind_param("i", $id_articulo);
$stmtResenas->execute();
$resResenas = $stmtResenas->get_result();
$resenas = [];
while ($row = $resResenas->fetch_assoc()) {
    $resenas[] = $row;
}

// Calcular calificación promedio
$sqlCalificacion = "SELECT AVG(calificacion) AS promedio, COUNT(*) AS total FROM resenas WHERE id_articulo = ?";
$stmtCalificacion = $conn->prepare($sqlCalificacion);
$stmtCalificacion->bind_param("i", $id_articulo);
$stmtCalificacion->execute();
$resCalificacion = $stmtCalificacion->get_result();
$rowCalificacion = $resCalificacion->fetch_assoc();
$calificacionPromedio = $rowCalificacion['promedio'] ? number_format($rowCalificacion['promedio'], 1) : "0.0";
$totalResenas = $rowCalificacion['total'];

// Productos relacionados (misma categoría)
$sqlRelacionados = "
    SELECT * FROM catalogo 
    WHERE categoria = ? AND id_articulo != ? AND estado = 'activo' AND visible = 1
    LIMIT 4
";
$stmtRelacionados = $conn->prepare($sqlRelacionados);
$stmtRelacionados->bind_param("si", $producto['categoria'], $id_articulo);
$stmtRelacionados->execute();
$resRelacionados = $stmtRelacionados->get_result();
$productosRelacionados = [];
while ($row = $resRelacionados->fetch_assoc()) {
    $productosRelacionados[] = $row;
}

// Calcular precio con descuento
$precioFinal = $producto['precio'];
if ($producto['descuento'] > 0) {
    $precioFinal = $producto['precio'] * (1 - $producto['descuento'] / 100);
}

// Costo de envío
$costoEnvio = 50.00;
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($producto['nombre_articulo']) ?> - Flor Express</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'verde-hoja': '#C3D600',
                        'magenta-flor': '#C33A94'
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-gray-50">

    <!-- Navegación -->
    <nav class="bg-white shadow-md sticky top-0 z-50">
        <div class="container mx-auto px-4 py-3 flex items-center justify-between">
            <div class="flex items-center space-x-4">
                <a href="dashboard_cliente.php" class="text-2xl font-bold text-magenta-flor">🌸 Flor Express</a>
            </div>
            <div class="flex items-center space-x-4">
                <a href="dashboard_cliente.php#catalogo" class="text-gray-700 hover:text-magenta-flor">Catálogo</a>
                <a href="dashboard_cliente.php#carrito" class="text-gray-700 hover:text-magenta-flor">🛒 Carrito</a>
                <img src="<?= htmlspecialchars($cliente['foto_perfil'] ?? 'img/default-avatar.png') ?>" alt="Perfil"
                    class="w-10 h-10 rounded-full object-cover border-2 border-magenta-flor">
            </div>
        </div>
    </nav>

    <!-- Contenido Principal -->
    <div class="container mx-auto px-4 py-8">

        <!-- Breadcrumb -->
        <nav class="text-sm mb-6">
            <ol class="flex items-center space-x-2 text-gray-600">
                <li><a href="dashboard_cliente.php" class="hover:text-magenta-flor">Inicio</a></li>
                <li><span class="mx-2">/</span></li>
                <li><a href="dashboard_cliente.php#catalogo" class="hover:text-magenta-flor">Catálogo</a></li>
                <li><span class="mx-2">/</span></li>
                <li class="text-magenta-flor font-semibold"><?= htmlspecialchars($producto['nombre_articulo']) ?></li>
            </ol>
        </nav>

        <!-- Producto Principal -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-12">

            <!-- Imagen del Producto -->
            <div class="bg-white rounded-xl shadow-lg p-6">
                <div class="relative">
                    <img src="<?= htmlspecialchars($producto['imagen_principal']) ?>"
                        alt="<?= htmlspecialchars($producto['nombre_articulo']) ?>"
                        class="w-full h-[500px] object-cover rounded-lg mb-4">

                    <?php if ($producto['descuento'] > 0): ?>
                        <div class="absolute top-4 right-4 bg-red-500 text-white px-3 py-1 rounded-full text-sm font-bold">
                            -<?= number_format($producto['descuento'], 0) ?>% OFF
                        </div>
                    <?php endif; ?>

                    <!-- Imagen secundaria si existe -->
                    <?php if (!empty($producto['imagen_secundaria'])): ?>
                        <div class="flex gap-2">
                            <img src="<?= htmlspecialchars($producto['imagen_principal']) ?>" alt="Vista 1"
                                class="w-20 h-20 object-cover rounded-lg cursor-pointer border-2 border-magenta-flor">
                            <img src="<?= htmlspecialchars($producto['imagen_secundaria']) ?>" alt="Vista 2"
                                class="w-20 h-20 object-cover rounded-lg cursor-pointer border-2 border-gray-200 hover:border-magenta-flor">
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Información del Producto -->
            <div class="bg-white rounded-xl shadow-lg p-8">
                <div class="mb-6">
                    <span
                        class="inline-block bg-verde-hoja text-white px-3 py-1 rounded-full text-sm font-semibold mb-3">
                        <?= htmlspecialchars(ucfirst($producto['categoria'])) ?>
                    </span>
                    <h1 class="text-4xl font-bold text-gray-800 mb-4">
                        <?= htmlspecialchars($producto['nombre_articulo']) ?>
                    </h1>

                    <!-- Calificación -->
                    <div class="flex items-center mb-4">
                        <div class="flex text-yellow-400 text-xl">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= floor($calificacionPromedio)): ?>
                                    ⭐
                                <?php elseif ($i - 0.5 <= $calificacionPromedio): ?>
                                    ⭐
                                <?php else: ?>
                                    ☆
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                        <span class="ml-2 text-gray-600"><?= $calificacionPromedio ?> (<?= $totalResenas ?>
                            reseñas)</span>
                    </div>
                </div>

                <!-- Precio -->
                <div class="mb-6 border-t border-b border-gray-200 py-6">
                    <?php if ($producto['descuento'] > 0): ?>
                        <div class="flex items-center gap-3">
                            <span class="text-4xl font-bold text-magenta-flor">$<?= number_format($precioFinal, 2) ?>
                                MXN</span>
                            <span class="text-2xl text-gray-400 line-through">$<?= number_format($producto['precio'], 2) ?>
                                MXN</span>
                        </div>
                    <?php else: ?>
                        <span class="text-4xl font-bold text-magenta-flor">$<?= number_format($precioFinal, 2) ?> MXN</span>
                    <?php endif; ?>

                    <!-- Información de envío -->
                    <div class="mt-4 bg-blue-50 border-l-4 border-blue-500 p-4 rounded">
                        <div class="flex items-center">
                            <span class="text-blue-700 font-semibold text-lg">🚚 Costo de envío:
                                $<?= number_format($costoEnvio, 2) ?> MXN</span>
                        </div>
                        <p class="text-sm text-gray-600 mt-1">Entrega en 2-3 días hábiles</p>
                    </div>
                </div>

                <!-- Descripción -->
                <div class="mb-6">
                    <h3 class="text-xl font-semibold text-gray-800 mb-3">Descripción</h3>
                    <p class="text-gray-600 leading-relaxed">
                        <?= nl2br(htmlspecialchars($producto['descripcion'])) ?>
                    </p>
                </div>

                <!-- Palabras clave -->
                <?php if (!empty($producto['palabras_clave'])): ?>
                    <div class="mb-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-3">Características</h3>
                        <div class="flex flex-wrap gap-2">
                            <?php
                            $palabras = explode(',', $producto['palabras_clave']);
                            foreach ($palabras as $palabra):
                                ?>
                                <span class="bg-gray-100 text-gray-700 px-3 py-1 rounded-full text-sm">
                                    #<?= htmlspecialchars(trim($palabra)) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Botones de acción -->
                <div class="space-y-3">
                    <button onclick="agregarAlCarrito(<?= $id_articulo ?>)"
                        class="w-full bg-magenta-flor hover:bg-pink-700 text-white font-bold py-4 px-6 rounded-lg transition duration-200 <?= $enCarrito ? 'opacity-50 cursor-not-allowed' : '' ?>"
                        <?= $enCarrito ? 'disabled' : '' ?>>
                        <?= $enCarrito ? '✓ En el Carrito' : '🛒 Agregar al Carrito' ?>
                    </button>

                    <button onclick="toggleFavorito(<?= $id_articulo ?>)" id="btnFavorito"
                        class="w-full <?= $enFavoritos ? 'bg-red-500 hover:bg-red-600' : 'bg-white hover:bg-gray-50' ?> <?= $enFavoritos ? 'text-white' : 'text-magenta-flor' ?> border-2 border-magenta-flor font-bold py-4 px-6 rounded-lg transition duration-200">
                        <?= $enFavoritos ? '❤️ En Favoritos' : '🤍 Agregar a Favoritos' ?>
                    </button>

                    <a href="dashboard_cliente.php#catalogo"
                        class="block w-full text-center bg-verde-hoja hover:bg-green-600 text-white font-bold py-4 px-6 rounded-lg transition duration-200">
                        ← Seguir Comprando
                    </a>
                </div>

                <!-- Total estimado -->
                <div class="mt-6 bg-gray-50 p-4 rounded-lg">
                    <div class="flex justify-between text-gray-700 mb-2">
                        <span>Producto:</span>
                        <span class="font-semibold">$<?= number_format($precioFinal, 2) ?> MXN</span>
                    </div>
                    <div class="flex justify-between text-gray-700 mb-2">
                        <span>Envío:</span>
                        <span class="font-semibold">$<?= number_format($costoEnvio, 2) ?> MXN</span>
                    </div>
                    <div class="border-t border-gray-300 pt-2 mt-2">
                        <div class="flex justify-between text-xl font-bold text-magenta-flor">
                            <span>Total:</span>
                            <span>$<?= number_format($precioFinal + $costoEnvio, 2) ?> MXN</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Reseñas -->
        <div class="bg-white rounded-xl shadow-lg p-8 mb-12">
            <h2 class="text-3xl font-bold text-gray-800 mb-6">Reseñas de Clientes</h2>

            <?php if (count($resenas) > 0): ?>
                <div class="space-y-6">
                    <?php foreach ($resenas as $resena): ?>
                        <div class="border-b border-gray-200 pb-6 last:border-b-0">
                            <div class="flex items-start gap-4">
                                <img src="<?= htmlspecialchars($resena['foto_perfil'] ?? 'img/default-avatar.png') ?>"
                                    alt="<?= htmlspecialchars($resena['nombre']) ?>"
                                    class="w-12 h-12 rounded-full object-cover">
                                <div class="flex-1">
                                    <div class="flex items-center justify-between mb-2">
                                        <h4 class="font-semibold text-gray-800">
                                            <?= htmlspecialchars($resena['nombre'] . ' ' . $resena['apellidos']) ?>
                                        </h4>
                                        <span class="text-sm text-gray-500">
                                            <?= date('d/m/Y', strtotime($resena['fecha'])) ?>
                                        </span>
                                    </div>
                                    <div class="flex text-yellow-400 mb-2">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <?= $i <= $resena['calificacion'] ? '⭐' : '☆' ?>
                                        <?php endfor; ?>
                                    </div>
                                    <p class="text-gray-600"><?= nl2br(htmlspecialchars($resena['comentario'])) ?></p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-gray-500 text-center py-8">Aún no hay reseñas para este producto. ¡Sé el primero en opinar!
                </p>
            <?php endif; ?>
        </div>

        <!-- Productos Relacionados -->
        <?php if (count($productosRelacionados) > 0): ?>
            <div class="mb-12">
                <h2 class="text-3xl font-bold text-gray-800 mb-6">Productos Relacionados</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <?php foreach ($productosRelacionados as $relacionado): ?>
                        <a href="detalle_producto.php?id=<?= $relacionado['id_articulo'] ?>"
                            class="bg-white rounded-xl shadow-lg overflow-hidden hover:shadow-xl transition-all duration-300 transform hover:-translate-y-1">
                            <img src="<?= htmlspecialchars($relacionado['imagen_principal']) ?>"
                                alt="<?= htmlspecialchars($relacionado['nombre_articulo']) ?>" class="w-full h-48 object-cover">
                            <div class="p-4">
                                <h3 class="font-semibold text-gray-800 mb-2 truncate">
                                    <?= htmlspecialchars($relacionado['nombre_articulo']) ?>
                                </h3>
                                <div class="flex items-center justify-between">
                                    <span class="text-xl font-bold text-magenta-flor">
                                        $<?= number_format($relacionado['precio'], 2) ?>
                                    </span>
                                    <span class="text-xs text-gray-500">MXN</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-8 mt-12">
        <div class="container mx-auto px-4 text-center">
            <p class="text-lg font-semibold mb-2">🌸 Flor Express</p>
            <p class="text-gray-400 text-sm">© 2025 Todos los derechos reservados</p>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        function agregarAlCarrito(idArticulo) {
            fetch('actions/agregar_carrito.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id_articulo=${idArticulo}`
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        alert('✅ Producto agregado al carrito');
                        location.reload();
                    } else {
                        alert('❌ ' + (data.message || 'Error al agregar al carrito'));
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('❌ Error al procesar la solicitud');
                });
        }

        function toggleFavorito(idArticulo) {
            fetch('actions/toggle_favorito.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id_articulo=${idArticulo}`
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        alert(data.enFavoritos ? '❤️ Agregado a favoritos' : '🤍 Eliminado de favoritos');
                        location.reload();
                    } else {
                        alert('❌ ' + (data.message || 'Error al procesar favoritos'));
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('❌ Error al procesar la solicitud');
                });
        }
    </script>
</body>

</html>