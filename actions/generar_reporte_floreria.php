<?php
session_start();
require_once '../conexion.php';

if (!isset($_SESSION['id_usuario']) || $_SESSION['rol'] !== 'floreria') {
    header('HTTP/1.1 403 Forbidden');
    exit('Acceso denegado');
}

$id_usuario = $_SESSION['id_usuario'];
$tipo_reporte = $_POST['tipo_reporte'] ?? 'ventas_mensual';

// Obtener ID de la florería
$sql_floreria = "SELECT id_floreria FROM florerias WHERE id_usuario = ?";
$stmt = $conn->prepare($sql_floreria);
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$floreria = $stmt->get_result()->fetch_assoc();
$id_floreria = $floreria['id_floreria'];

function formatearPrecio($precio) {
    return '$' . number_format($precio, 2, '.', ',');
}

switch($tipo_reporte) {
    case 'ventas_mensual':
        generarReporteVentasMensual($conn, $id_floreria);
        break;
    case 'pedidos_semanal':
        generarReportePedidosSemanal($conn, $id_floreria);
        break;
    case 'productos_populares':
        generarReporteProductosPopulares($conn, $id_floreria);
        break;
    case 'rendimiento':
        generarReporteRendimiento($conn, $id_floreria);
        break;
    default:
        echo json_encode(['error' => 'Tipo de reporte no válido']);
}

function generarReporteVentasMensual($conn, $id_floreria) {
    $sql = "SELECT 
                MONTH(p.fecha_pedido) as mes,
                YEAR(p.fecha_pedido) as año,
                COUNT(*) as total_pedidos,
                SUM(p.total) as total_ventas,
                AVG(p.total) as promedio_venta
            FROM pedidos p
            JOIN detalles_pedido dp ON p.id_pedido = dp.id_pedido
            WHERE dp.id_floreria = ?
            AND p.fecha_pedido >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            AND p.estado != 'cancelado'
            GROUP BY YEAR(p.fecha_pedido), MONTH(p.fecha_pedido)
            ORDER BY año DESC, mes DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_floreria);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $meses = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];
    
    $html = '
    <div class="mb-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                <h4 class="font-semibold text-green-800">Ventas Totales (6 meses)</h4>
                <p class="text-2xl font-bold text-green-600" id="ventas-totales">$0.00</p>
            </div>
            <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                <h4 class="font-semibold text-blue-800">Pedidos Totales</h4>
                <p class="text-2xl font-bold text-blue-600" id="pedidos-totales">0</p>
            </div>
            <div class="bg-purple-50 p-4 rounded-lg border border-purple-200">
                <h4 class="font-semibold text-purple-800">Ticket Promedio</h4>
                <p class="text-2xl font-bold text-purple-600" id="ticket-promedio">$0.00</p>
            </div>
        </div>
        
        <div class="overflow-x-auto">
            <table class="w-full border-collapse border border-gray-300">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="border border-gray-300 px-4 py-2 text-left">Mes</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Pedidos</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Ventas Totales</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Ticket Promedio</th>
                    </tr>
                </thead>
                <tbody>';
    
    $total_ventas = 0;
    $total_pedidos = 0;
    
    while($row = $result->fetch_assoc()) {
        $mes_nombre = $meses[$row['mes']] . ' ' . $row['año'];
        $ventas = floatval($row['total_ventas']);
        $pedidos = intval($row['total_pedidos']);
        $promedio = floatval($row['promedio_venta']);
        
        $total_ventas += $ventas;
        $total_pedidos += $pedidos;
        
        $html .= '
                    <tr>
                        <td class="border border-gray-300 px-4 py-2">' . $mes_nombre . '</td>
                        <td class="border border-gray-300 px-4 py-2 text-right">' . $pedidos . '</td>
                        <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($ventas) . '</td>
                        <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($promedio) . '</td>
                    </tr>';
    }
    
    $ticket_promedio = $total_pedidos > 0 ? $total_ventas / $total_pedidos : 0;
    
    $html .= '
                </tbody>
            </table>
        </div>
    </div>';
    
    echo json_encode([
        'html' => $html,
        'estadisticas' => [
            'ventas_totales' => formatearPrecio($total_ventas),
            'pedidos_totales' => $total_pedidos,
            'ticket_promedio' => formatearPrecio($ticket_promedio)
        ]
    ]);
}

function generarReportePedidosSemanal($conn, $id_floreria) {
    $sql = "SELECT 
                p.id_pedido,
                p.fecha_pedido,
                p.estado,
                p.total,
                c.nombre as cliente_nombre,
                c.apellidos as cliente_apellidos
            FROM pedidos p
            JOIN detalles_pedido dp ON p.id_pedido = dp.id_pedido
            JOIN clientes c ON p.id_cliente = c.id_cliente
            WHERE dp.id_floreria = ?
            AND p.fecha_pedido >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            ORDER BY p.fecha_pedido DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_floreria);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $estados = [
        'pendiente' => ['color' => 'bg-yellow-100 text-yellow-800', 'texto' => 'Pendiente'],
        'confirmado' => ['color' => 'bg-blue-100 text-blue-800', 'texto' => 'Confirmado'],
        'preparando' => ['color' => 'bg-orange-100 text-orange-800', 'texto' => 'En Preparación'],
        'enviado' => ['color' => 'bg-purple-100 text-purple-800', 'texto' => 'Enviado'],
        'entregado' => ['color' => 'bg-green-100 text-green-800', 'texto' => 'Entregado'],
        'cancelado' => ['color' => 'bg-red-100 text-red-800', 'texto' => 'Cancelado']
    ];
    
    $html = '
    <div class="overflow-x-auto">
        <table class="w-full border-collapse border border-gray-300">
            <thead class="bg-gray-50">
                <tr>
                    <th class="border border-gray-300 px-4 py-2 text-left">ID Pedido</th>
                    <th class="border border-gray-300 px-4 py-2 text-left">Fecha</th>
                    <th class="border border-gray-300 px-4 py-2 text-left">Cliente</th>
                    <th class="border border-gray-300 px-4 py-2 text-left">Estado</th>
                    <th class="border border-gray-300 px-4 py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>';
    
    $total_pedidos = 0;
    $total_ventas = 0;
    
    while($row = $result->fetch_assoc()) {
        $estado = $estados[$row['estado']] ?? $estados['pendiente'];
        $fecha = date('d/m/Y H:i', strtotime($row['fecha_pedido']));
        
        $total_pedidos++;
        $total_ventas += floatval($row['total']);
        
        $html .= '
                <tr>
                    <td class="border border-gray-300 px-4 py-2">#FE-' . str_pad($row['id_pedido'], 3, '0', STR_PAD_LEFT) . '</td>
                    <td class="border border-gray-300 px-4 py-2">' . $fecha . '</td>
                    <td class="border border-gray-300 px-4 py-2">' . htmlspecialchars($row['cliente_nombre'] . ' ' . $row['cliente_apellidos']) . '</td>
                    <td class="border border-gray-300 px-4 py-2">
                        <span class="' . $estado['color'] . ' px-2 py-1 rounded-full text-sm">' . $estado['texto'] . '</span>
                    </td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($row['total']) . '</td>
                </tr>';
    }
    
    $html .= '
            </tbody>
            <tfoot class="bg-gray-50 font-semibold">
                <tr>
                    <td colspan="4" class="border border-gray-300 px-4 py-2 text-right">Total:</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($total_ventas) . '</td>
                </tr>
                <tr>
                    <td colspan="4" class="border border-gray-300 px-4 py-2 text-right">Total Pedidos:</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . $total_pedidos . '</td>
                </tr>
            </tfoot>
        </table>
    </div>';
    
    echo json_encode([
        'html' => $html,
        'estadisticas' => [
            'total_pedidos' => $total_pedidos,
            'total_ventas' => formatearPrecio($total_ventas)
        ]
    ]);
}

function generarReporteProductosPopulares($conn, $id_floreria) {
    $sql = "SELECT 
                cat.nombre_articulo,
                COUNT(*) as total_ventas,
                SUM(dp.cantidad) as total_unidades,
                AVG(cat.precio) as precio_promedio,
                SUM(p.total) as total_ingresos
            FROM detalles_pedido dp
            JOIN catalogo cat ON dp.id_articulo = cat.id_articulo
            JOIN pedidos p ON dp.id_pedido = p.id_pedido
            WHERE dp.id_floreria = ? 
            AND p.estado = 'entregado'
            GROUP BY cat.id_articulo
            ORDER BY total_ventas DESC
            LIMIT 10";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_floreria);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $html = '
    <div class="overflow-x-auto">
        <table class="w-full border-collapse border border-gray-300">
            <thead class="bg-gray-50">
                <tr>
                    <th class="border border-gray-300 px-4 py-2 text-left">Producto</th>
                    <th class="border border-gray-300 px-4 py-2 text-right">Ventas</th>
                    <th class="border border-gray-300 px-4 py-2 text-right">Unidades</th>
                    <th class="border border-gray-300 px-4 py-2 text-right">Precio Promedio</th>
                    <th class="border border-gray-300 px-4 py-2 text-right">Ingresos Totales</th>
                </tr>
            </thead>
            <tbody>';
    
    while($row = $result->fetch_assoc()) {
        $html .= '
                <tr>
                    <td class="border border-gray-300 px-4 py-2">' . htmlspecialchars($row['nombre_articulo']) . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . $row['total_ventas'] . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . $row['total_unidades'] . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($row['precio_promedio']) . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($row['total_ingresos']) . '</td>
                </tr>';
    }
    
    $html .= '
            </tbody>
        </table>
    </div>';
    
    echo json_encode(['html' => $html]);
}

function generarReporteRendimiento($conn, $id_floreria) {
    // Estadísticas de rendimiento
    $sql_rendimiento = "SELECT 
                p.estado,
                COUNT(*) as cantidad,
                SUM(p.total) as monto_total
            FROM pedidos p
            JOIN detalles_pedido dp ON p.id_pedido = dp.id_pedido
            WHERE dp.id_floreria = ?
            AND p.fecha_pedido >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY p.estado";
    
    $stmt = $conn->prepare($sql_rendimiento);
    $stmt->bind_param("i", $id_floreria);
    $stmt->execute();
    $result_rendimiento = $stmt->get_result();
    
    $total_pedidos = 0;
    $pedidos_entregados = 0;
    $total_ventas = 0;
    
    while($row = $result_rendimiento->fetch_assoc()) {
        $total_pedidos += $row['cantidad'];
        $total_ventas += $row['monto_total'];
        if ($row['estado'] == 'entregado') {
            $pedidos_entregados = $row['cantidad'];
        }
    }
    
    $tasa_entrega = $total_pedidos > 0 ? ($pedidos_entregados / $total_pedidos) * 100 : 0;
    
    $html = '
    <div class="mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                <h4 class="font-semibold text-green-800">Tasa de Entrega</h4>
                <p class="text-2xl font-bold text-green-600">' . number_format($tasa_entrega, 1) . '%</p>
            </div>
            <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                <h4 class="font-semibold text-blue-800">Pedidos Totales</h4>
                <p class="text-2xl font-bold text-blue-600">' . $total_pedidos . '</p>
            </div>
            <div class="bg-purple-50 p-4 rounded-lg border border-purple-200">
                <h4 class="font-semibold text-purple-800">Ventas Totales</h4>
                <p class="text-2xl font-bold text-purple-600">' . formatearPrecio($total_ventas) . '</p>
            </div>
            <div class="bg-orange-50 p-4 rounded-lg border border-orange-200">
                <h4 class="font-semibold text-orange-800">Pedidos Entregados</h4>
                <p class="text-2xl font-bold text-orange-600">' . $pedidos_entregados . '</p>
            </div>
        </div>
        
        <h4 class="font-semibold mb-4">Distribución por Estado (Últimos 30 días)</h4>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse border border-gray-300">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="border border-gray-300 px-4 py-2 text-left">Estado</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Cantidad</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Porcentaje</th>
                        <th class="border border-gray-300 px-4 py-2 text-right">Valor Total</th>
                    </tr>
                </thead>
                <tbody>';
    
    mysqli_data_seek($result_rendimiento, 0);
    while($row = $result_rendimiento->fetch_assoc()) {
        $porcentaje = $total_pedidos > 0 ? ($row['cantidad'] / $total_pedidos) * 100 : 0;
        
        $html .= '
                <tr>
                    <td class="border border-gray-300 px-4 py-2">' . ucfirst($row['estado']) . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . $row['cantidad'] . '</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . number_format($porcentaje, 1) . '%</td>
                    <td class="border border-gray-300 px-4 py-2 text-right">' . formatearPrecio($row['monto_total']) . '</td>
                </tr>';
    }
    
    $html .= '
                </tbody>
            </table>
        </div>
    </div>';
    
    echo json_encode(['html' => $html]);
}
?>