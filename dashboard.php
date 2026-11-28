<?php
session_start();
// Seguridad: Si no ha iniciado sesión o no es admin/empleado, al login
if (!isset($_SESSION['rol'])) {
    header("Location: login.php");
    exit;
}


include 'conexion.php';

// Variables de sesión para los filtros
$empleado_id = $_SESSION['id'] ?? null; 
$rol = $_SESSION['rol'] ?? '';
$correo = $_SESSION['correo'] ?? '';

// Definimos si tiene acceso total (tú o superadmin)
$es_acceso_total = ($rol === 'superadmin' || $rol === 'admin' || $correo === 'miguel@consientt.com');

// 1. OBTENER CITAS UNIENDO LA TABLA PAGOS
if ($es_acceso_total) {
    $sql_citas = "SELECT c.id_cita AS id_cita, cl.nombre AS cliente_nombre, e.nombre AS empleado_nombre, c.fecha_y_hora, c.estado, c.total, p.comprobante_url 
                  FROM citas c
                  JOIN cliente cl ON c.id_cliente = cl.idcliente
                  JOIN empleados e ON c.id_empleado = e.id_empleado
                  LEFT JOIN pagos p ON c.id_cita = p.id_cita
                  ORDER BY c.fecha_y_hora DESC";
    $stmt_citas = $conexion->prepare($sql_citas);
    $stmt_citas->execute();
} else {
    $sql_citas = "SELECT c.id_cita AS id_cita, cl.nombre AS cliente_nombre, e.nombre AS empleado_nombre, c.fecha_y_hora, c.estado, c.total, p.comprobante_url 
                  FROM citas c
                  JOIN cliente cl ON c.id_cliente = cl.idcliente
                  JOIN empleados e ON c.id_empleado = e.id_empleado
                  LEFT JOIN pagos p ON c.id_cita = p.id_cita
                  WHERE c.id_empleado = ?
                  ORDER BY c.fecha_y_hora DESC";
    $stmt_citas = $conexion->prepare($sql_citas);
    $stmt_citas->execute([$empleado_id]);
}
$citas = $stmt_citas->fetchAll(PDO::FETCH_ASSOC);;

// Lógica para calcular estado dinámico (En proceso o Vencida)
$ahoraTime = time();
$duracionEstimada = 3600; // 1 hora de duración por cita en segundos

foreach ($citas as &$cita) {
    $estadoActual = trim($cita['estado']);
    $fechaCitaTime = strtotime($cita['fecha_y_hora']);

    // Solo evaluamos si está pendiente
    if (strcasecmp($estadoActual, 'Pendiente') === 0) {
        if ($ahoraTime >= $fechaCitaTime && $ahoraTime <= ($fechaCitaTime + $duracionEstimada)) {
            $cita['estado_visual'] = 'En proceso';
            $cita['clase_estado'] = 'en-proceso';
        } elseif ($ahoraTime > ($fechaCitaTime + $duracionEstimada)) {
            $cita['estado_visual'] = 'Vencida';
            $cita['clase_estado'] = 'vencida';
        } else {
            $cita['estado_visual'] = $estadoActual;
            $cita['clase_estado'] = strtolower($estadoActual);
        }
    } else {
        $cita['estado_visual'] = $estadoActual;
        $cita['clase_estado'] = strtolower($estadoActual);
    }
}
unset($cita);

// 2. OBTENER CLIENTES
$stmt_clientes = $conexion->query("SELECT * FROM cliente ORDER BY idcliente DESC");
$clientes = $stmt_clientes->fetchAll(PDO::FETCH_ASSOC);

// 3. OBTENER EMPLEADOS
$stmt_empleados = $conexion->query("SELECT * FROM empleados ORDER BY id_empleado DESC");
$empleados = $stmt_empleados->fetchAll(PDO::FETCH_ASSOC);

// 4. OBTENER SERVICIOS
$stmt_servicios = $conexion->query("SELECT * FROM servicios ORDER BY id_servicio DESC");
$servicios = $stmt_servicios->fetchAll(PDO::FETCH_ASSOC);

// 5. OBTENER PAGOS
$stmt_pagos = $conexion->query("
    SELECT
        p.*,
        c.total AS total_cita
    FROM pagos p
    LEFT JOIN citas c ON p.id_cita = c.id_cita
    ORDER BY p.id_pago DESC
");
$pagos = $stmt_pagos->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Panel Administrativo | Consientt Spa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="dashboard.css">
</head>
<body>
<!-- Modal Agregar Servicio -->
<div id="modalServicio" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000;">
    <div style="background: white; padding: 30px; border-radius: 16px; width: 100%; max-width: 400px; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom: 20px; font-family: 'Plus Jakarta Sans', sans-serif; color: #271a2e;">Agregar Nuevo Servicio</h3>
        <form action="agregar_servicio.php" method="POST">
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Nombre del Servicio</label>
                <input type="text" name="nombre" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <!-- 📌 NUEVO CAMPO DE DURACIÓN -->
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Duración (Minutos)</label>
                <input type="number" name="duracion" required placeholder="Ej. 60" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Precio Base ($)</label>
                <input type="number" step="0.01" name="precio" required placeholder="Ej. 750.00" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" style="background: #3a1e3a; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600; flex: 1;">Guardar Servicio</button>
                <button type="button" onclick="cerrarModalServicio()" style="background: #e0e0e0; color: #333; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">Cancelar</button>
            </div>
        </form>
    </div>
</div>
<!-- Modal Registrar Empleado -->
<div id="modalEmpleado" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000;">
    <div style="background: white; padding: 30px; border-radius: 16px; width: 100%; max-width: 400px; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom: 20px; font-family: 'Plus Jakarta Sans', sans-serif; color: #271a2e;">Registrar Nuevo Empleado</h3>
        <form action="agregar_empleado.php" method="POST">
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Nombre Completo</label>
                <input type="text" name="nombre" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Correo Electrónico</label>
                <input type="email" name="correo" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Contraseña Temporal</label>
                <input type="password" name="password" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
          <!-- Rol fijo como Admin -->
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Rol en el sistema</label>
                <input type="text" value="Admin" disabled style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px; background: #f5f5f5; color: #555;">
                <input type="hidden" name="rol" value="admin">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" style="background: #3a1e3a; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600; flex: 1;">Registrar</button>
                <button type="button" onclick="cerrarModalEmpleado()" style="background: #e0e0e0; color: #333; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">Cancelar</button>
            </div>
        </form>
    </div>
</div>
    <!-- Modal Añadir Cliente -->
<div id="modalCliente" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000;">
    <div style="background: white; padding: 30px; border-radius: 16px; width: 100%; max-width: 400px; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
        <h3 style="margin-bottom: 20px; font-family: 'Plus Jakarta Sans', sans-serif; color: #271a2e;">Añadir Nuevo Cliente</h3>
        <form action="agregar_cliente.php" method="POST">
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Nombre Completo</label>
                <input type="text" name="nombre" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="margin-bottom: 15px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Teléfono</label>
                <input type="text" name="telefono" placeholder="Ej. 3322530111" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.9rem;">Correo Electrónico</label>
                <input type="email" name="correo" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="submit" style="background: #3a1e3a; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600; flex: 1;">Guardar Cliente</button>
                <button type="button" onclick="cerrarModalCliente()" style="background: #e0e0e0; color: #333; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">Cancelar</button>
            </div>
        </form>
    </div>
</div>

  <div class="dashboard-container">
    
    <!-- Barra Lateral de Navegación -->
    <aside class="sidebar">
      <div class="sidebar-brand">
        <i class="fas fa-spa brand-icon"></i>
        <h2>Consientt Spa</h2>
      </div>
      
      <nav class="sidebar-menu">
        <button class="menu-item active" data-target="tab-citas">
          <i class="fas fa-calendar-check"></i> Citas
        </button>
        <button class="menu-item" data-target="tab-clientes">
          <i class="fas fa-users"></i> Clientes
        </button>
        <button class="menu-item" data-target="tab-empleados">
          <i class="fas fa-user-tie"></i> Empleados
        </button>
        <button class="menu-item" data-target="tab-servicios">
          <i class="fas fa-hand-holding-heart"></i> Servicios
        </button>
        <button class="menu-item" data-target="tab-pagos">
          <i class="fas fa-credit-card"></i> Pagos
        </button>
      </nav>

      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
      </div>
    </aside>

    <!-- Área Principal de Contenido -->
    <main class="main-content">
      
      <header class="content-header">
        <div class="header-title">
          <span class="header-subtitle">Gestión Interna</span>
          <h1 id="current-tab-title">Control de Citas</h1>
        </div>
        <div class="admin-profile">
          <div class="admin-info">
            <span class="admin-name"><?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Administrador'); ?></span>
            <span class="admin-role"><?php echo $es_acceso_total ? 'Acceso Total' : 'Empleado'; ?></span>
          </div>
          <div class="admin-avatar"><?php echo strtoupper(substr($_SESSION['nombre'] ?? 'A', 0, 1)); ?></div>
        </div>
      </header>

      <div class="content-body">
        
<!-- PESTAÑA: CITAS -->
<section id="tab-citas" class="dashboard-tab active">
  <div class="action-bar" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
    <h3>Registros de <code>citas</code></h3>

    <div id="filtros-citas" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
      <input type="text" id="filtro-cita-busqueda" placeholder="Buscar por #ID o nombre..." style="padding: 7px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.9rem;">
      <input type="date" id="filtro-cita-fecha" title="Filtrar por fecha" style="padding: 7px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.9rem;">
      <button type="button" id="limpiar-filtros-citas" style="padding: 7px 12px; border: none; border-radius: 6px; background: #3a1e3a; color: #fff; cursor: pointer; font-size: 0.85rem;">
        Limpiar
      </button>
    </div>
  </div>
  <div class="table-wrapper">
    <table id="tabla-citas">
      <thead>
        <tr>
          <th>ID Cita</th>
          <th>Cliente</th>
          <th>Atendió (Empleado)</th>
          <th>Fecha y Hora</th>
          <th>Estado</th>
          <th>Total</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($citas)): ?>
          <tr id="fila-sin-citas"><td colspan="7" style="text-align: center;">No hay citas registradas.</td></tr>
        <?php else: ?>
          <?php foreach ($citas as $cita): ?>
            <?php $yaPaso = strtotime($cita['fecha_y_hora']) < time(); ?>
            <tr class="fila-cita"
                data-id="<?php echo htmlspecialchars((string)$cita['id_cita']); ?>"
                data-cliente="<?php echo htmlspecialchars(mb_strtolower(trim($cita['cliente_nombre'] ?? ''), 'UTF-8')); ?>"
                data-fechahora="<?php echo htmlspecialchars(trim($cita['fecha_y_hora'] ?? '')); ?>">
              <td><strong>#<?php echo $cita['id_cita']; ?></strong></td>
              <td><?php echo htmlspecialchars($cita['cliente_nombre']); ?></td>
              <td><?php echo htmlspecialchars($cita['empleado_nombre']); ?></td>
              <td><?php echo htmlspecialchars($cita['fecha_y_hora']); ?></td>
              <td><span class="status-badge <?php echo htmlspecialchars($cita['clase_estado']); ?>"><?php echo htmlspecialchars($cita['estado_visual']); ?></span></td>
              <td><strong>$<?php echo number_format($cita['total'], 2); ?></strong></td>
              
              <!-- BOTONES DE ACCIÓN POR CITA -->
              <td style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">

                <?php if ($yaPaso): ?>
                    <span style="font-size: 0.75rem; color: #856404; background: #fff3cd; padding: 4px 8px; border-radius: 6px; font-weight: 600;">
                        Ya pasó su hora
                    </span>
                <?php endif; ?>

                <!-- 1. Ver Comprobante Base64 -->
                <?php if (!empty($cita['comprobante_url'])): ?>
                    <button type="button" onclick="verComprobante('<?php echo $cita['comprobante_url']; ?>')" class="btn-accion" title="Ver Comprobante de Pago" style="background: #C9A96E; color: white; border: none; padding: 6px 10px; border-radius: 6px; cursor: pointer;">
                        <i class="fas fa-file-image"></i>
                    </button>
                <?php else: ?>
                    <span style="font-size: 0.75rem; color: #999;">Sin comprobante</span>
                <?php endif; ?>

                <!-- 2. Aprobar si está Por Validar -->
                <?php if (strcasecmp(trim($cita['estado']), 'Por Validar') === 0): ?>
                    <a href="cambiar_estado.php?id=<?php echo $cita['id_cita']; ?>&estado=Confirmada" title="Aprobar Cita" style="background: #28a745; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                        <i class="fas fa-check"></i>
                    </a>
                <?php endif; ?>

                <!-- 3. Si la cita ya está Confirmada o Pendiente: Opciones de control de asistencia -->
                <?php if (strcasecmp(trim($cita['estado']), 'Confirmada') === 0 || strcasecmp(trim($cita['estado']), 'Pendiente') === 0): ?>
                    <!-- Marcar como Atendida -->
                    <a href="cambiar_estado.php?id=<?php echo $cita['id_cita']; ?>&estado=Completada" title="Marcar como Atendida" style="background: #17a2b8; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">
                        <i class="fas fa-user-check"></i> Atendida
                    </a>

                    <!-- Marcar como No Asistió -->
                    <a href="cambiar_estado.php?id=<?php echo $cita['id_cita']; ?>&estado=No Asistió" title="Cliente no se presentó" onclick="return confirm('¿Marcar esta cita como que el cliente no se presentó?');" style="background: #6c757d; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 0.85rem;">
                        <i class="fas fa-user-times"></i>
                    </a>
                <?php endif; ?>

                <!-- 4. Reagendar y Cancelar (disponibles si no está completada o cancelada previamente) -->
                <?php if (strcasecmp(trim($cita['estado']), 'Completada') !== 0 && strcasecmp(trim($cita['estado']), 'Cancelada') !== 0): ?>
                    <a href="reagendar_cita.php?id=<?php echo $cita['id_cita']; ?>" title="Reagendar Cita" style="background: #3a1e3a; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                        <i class="fas fa-calendar-alt"></i>
                    </a>

                    <a href="cambiar_estado.php?id=<?php echo $cita['id_cita']; ?>&estado=Cancelada" title="Cancelar Cita" onclick="return confirm('¿Seguro que deseas cancelar esta cita?');" style="background: #dc3545; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                        <i class="fas fa-times"></i>
                    </a>
                <?php endif; ?>

                <!-- 5. Comunicación por WhatsApp con detalle de cita y pago -->
                <?php
                  $idCitaActual = (int)($cita['id_cita'] ?? 0);
                  $totalCita = (float)($cita['total'] ?? ($cita['total_cita'] ?? ($cita['precio'] ?? 0)));

                  $pagadoRaw = $cita['monto_pagado'] ?? ($cita['pagado'] ?? ($cita['anticipo'] ?? null));
                  if ($pagadoRaw !== null && is_numeric($pagadoRaw)) {
                      $pagadoCita = (float)$pagadoRaw;
                  } elseif (isset($conexion) && $idCitaActual > 0) {
                      $stmtPagado = $conexion->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE id_cita = :id_cita");
                      $stmtPagado->execute([':id_cita' => $idCitaActual]);
                      $pagadoCita = (float)$stmtPagado->fetchColumn();
                  } else {
                      $pagadoCita = 0.0;
                  }

                  $faltaPagar = max(0.0, round($totalCita - $pagadoCita, 2));

                  if (strcasecmp(trim($cita['estado'] ?? ''), 'Cancelada') === 0) {
                      $detalleMsg = "Te contactamos de Consientt Spa respecto a tu cita #" . $idCitaActual .
                                    " programada para " . ($cita['fecha_y_hora'] ?? '') . " (actualmente cancelada).";
                  } elseif ($faltaPagar <= 0.01 && $totalCita > 0) {
                      $detalleMsg = "Hola " . ($cita['cliente_nombre'] ?? '') . ", tu cita #" . $idCitaActual .
                                    " en Consientt Spa está validada para el " . ($cita['fecha_y_hora'] ?? '') .
                                    ". Tu pago está completo ($" . number_format($totalCita, 2) . ").";
                  } else {
                      $detalleMsg = "Hola " . ($cita['cliente_nombre'] ?? '') . ", te confirmamos tu cita #" . $idCitaActual .
                                    " en Consientt Spa para el " . ($cita['fecha_y_hora'] ?? '') .
                                    ". Anticipo/pagado: $" . number_format($pagadoCita, 2) .
                                    " | Saldo pendiente por pagar: $" . number_format($faltaPagar, 2) .
                                    " (total del servicio: $" . number_format($totalCita, 2) . ").";
                  }

                  $telRaw = preg_replace('/\D+/', '', (string)($cita['cliente_telefono'] ?? ''));
                  if (strlen($telRaw) === 10) {
                      $telRaw = '52' . $telRaw;
                  }
                  $waUrl = "https://wa.me/" . $telRaw . "?text=" . urlencode($detalleMsg);
                ?>
                <a href="<?php echo htmlspecialchars($waUrl); ?>" target="_blank" rel="noopener noreferrer" title="Enviar mensaje por WhatsApp" style="background: #25D366; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                    <i class="fab fa-whatsapp"></i>
                </a>

              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  const inputBusqueda = document.getElementById('filtro-cita-busqueda');
  const inputFecha = document.getElementById('filtro-cita-fecha');
  const btnLimpiar = document.getElementById('limpiar-filtros-citas');
  const tabla = document.getElementById('tabla-citas');
  if (!inputBusqueda || !inputFecha || !btnLimpiar || !tabla) return;

  const tbody = tabla.querySelector('tbody');
  const filas = Array.from(tbody.querySelectorAll('tr.fila-cita'));

  let filaVaciaFiltro = document.getElementById('fila-sin-resultados-filtro');
  if (!filaVaciaFiltro) {
    filaVaciaFiltro = document.createElement('tr');
    filaVaciaFiltro.id = 'fila-sin-resultados-filtro';
    filaVaciaFiltro.style.display = 'none';
    filaVaciaFiltro.innerHTML = '<td colspan="7" style="text-align: center;">No hay citas que coincidan con el filtro.</td>';
    tbody.appendChild(filaVaciaFiltro);
  }

  function filtrarCitas() {
    const q = inputBusqueda.value.trim().toLowerCase().replace(/^#/, '');
    const fecha = inputFecha.value.trim(); // YYYY-MM-DD

    let visibles = 0;

    filas.forEach((fila) => {
      const id = (fila.dataset.id || '').toLowerCase();
      const cliente = (fila.dataset.cliente || '').toLowerCase();
      const fechaHora = (fila.dataset.fechahora || ''); // ej. "2026-11-29 10:30:00"

      const coincideTexto = !q || id.includes(q) || cliente.includes(q);
      const coincideFecha = !fecha || fechaHora.startsWith(fecha);

      const mostrar = coincideTexto && coincideFecha;
      fila.style.display = mostrar ? '' : 'none';
      if (mostrar) visibles++;
    });

    filaVaciaFiltro.style.display = (filas.length > 0 && visibles === 0) ? '' : 'none';
  }

  inputBusqueda.addEventListener('input', filtrarCitas);
  inputFecha.addEventListener('change', filtrarCitas);

  btnLimpiar.addEventListener('click', () => {
    inputBusqueda.value = '';
    inputFecha.value = '';
    filtrarCitas();
  });
})();
</script>

       <!-- PESTAÑA: CLIENTES -->
<section id="tab-clientes" class="dashboard-tab">
  <div class="action-bar" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
    <h3>Registros de <code>clientes</code></h3>

    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
      <input type="text" id="filtro-cliente-busqueda" placeholder="Buscar por #ID, nombre, teléfono o correo..." style="padding: 7px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.9rem; min-width: 250px;">
      <button type="button" id="limpiar-filtro-cliente" style="padding: 7px 12px; border: none; border-radius: 6px; background: #3a1e3a; color: #fff; cursor: pointer; font-size: 0.85rem;">
        Limpiar
      </button>
      <button class="btn-action" onclick="abrirModalCliente()"><i class="fas fa-plus"></i> Añadir Cliente</button>
    </div>
  </div>
  <div class="table-wrapper">
    <table id="tabla-clientes">
      <thead>
        <tr>
          <th>ID Cliente</th>
          <th>Nombre Completo</th>
          <th>Teléfono</th>
          <th>Correo Electrónico</th>
          <th>Acciones</th> <!-- 📌 NUEVA COLUMNA -->
        </tr>
      </thead>
      <tbody>
        <?php if (empty($clientes)): ?>
          <tr><td colspan="5" style="text-align: center;">No hay clientes registrados.</td></tr>
        <?php else: ?>
          <?php foreach ($clientes as $cli): ?>
            <?php
              $telLimpio = preg_replace('/\D+/', '', (string)($cli['telefono'] ?? ''));
              if (strlen($telLimpio) === 10) {
                  $telLimpio = '52' . $telLimpio;
              }
              $mensajeCli = "Hola " . ($cli['nombre'] ?? '') . ", te saludamos de Consientt Spa.";
              $urlWhatsCli = !empty($telLimpio)
                  ? "https://wa.me/" . $telLimpio . "?text=" . urlencode($mensajeCli)
                  : "";
            ?>
            <tr class="fila-cliente"
                data-id="<?php echo htmlspecialchars((string)($cli['idcliente'] ?? '')); ?>"
                data-nombre="<?php echo htmlspecialchars(mb_strtolower(trim($cli['nombre'] ?? ''), 'UTF-8')); ?>"
                data-telefono="<?php echo htmlspecialchars(preg_replace('/\D+/', '', (string)($cli['telefono'] ?? ''))); ?>"
                data-correo="<?php echo htmlspecialchars(mb_strtolower(trim($cli['correo'] ?? ''), 'UTF-8')); ?>">
              <td><strong>#<?php echo $cli['idcliente']; ?></strong></td>
              <td><?php echo htmlspecialchars($cli['nombre']); ?></td>
              <td><?php echo htmlspecialchars($cli['telefono'] ?? 'N/D'); ?></td>
              <td><?php echo htmlspecialchars($cli['correo']); ?></td>
              
              <!-- 📌 BOTONES DE ACCIÓN PARA CLIENTES -->
              <td style="display: flex; gap: 6px; align-items: center;">

                <?php if (!empty($urlWhatsCli)): ?>
                    <a href="<?php echo htmlspecialchars($urlWhatsCli); ?>" target="_blank" rel="noopener noreferrer" title="Enviar WhatsApp al cliente" style="background: #25D366; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                        <i class="fab fa-whatsapp"></i>
                    </a>
                <?php endif; ?>
                
                <!-- Botón para Editar (puedes enlazarlo a un script de edición) -->
                <a href="editar_cliente.php?id=<?php echo $cli['idcliente']; ?>" title="Editar Cliente" style="background: #C9A96E; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                    <i class="fas fa-edit"></i>
                </a>

                <!-- Botón para Eliminar / Dar de baja -->
                <a href="eliminar_cliente.php?id=<?php echo $cli['idcliente']; ?>" title="Dar de baja" onclick="return confirm('¿Estás seguro de eliminar a este cliente? Se borrarán sus datos del sistema.');" style="background: #dc3545; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                    <i class="fas fa-trash-alt"></i>
                </a>

              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  const inputBusqueda = document.getElementById('filtro-cliente-busqueda');
  const btnLimpiar = document.getElementById('limpiar-filtro-cliente');
  const tabla = document.getElementById('tabla-clientes');
  if (!inputBusqueda || !btnLimpiar || !tabla) return;

  const tbody = tabla.querySelector('tbody');
  const filas = Array.from(tbody.querySelectorAll('tr.fila-cliente'));

  let filaVacia = document.getElementById('fila-sin-clientes-filtro');
  if (!filaVacia) {
    filaVacia = document.createElement('tr');
    filaVacia.id = 'fila-sin-clientes-filtro';
    filaVacia.style.display = 'none';
    filaVacia.innerHTML = '<td colspan="5" style="text-align: center;">No hay clientes que coincidan con la búsqueda.</td>';
    tbody.appendChild(filaVacia);
  }

  function filtrarClientes() {
    const raw = inputBusqueda.value.trim().toLowerCase();
    const qTexto = raw.replace(/^#/, '');
    const qDigitos = raw.replace(/\D+/g, '');

    let visibles = 0;

    filas.forEach((fila) => {
      const id = (fila.dataset.id || '').toLowerCase();
      const nombre = (fila.dataset.nombre || '').toLowerCase();
      const telefono = (fila.dataset.telefono || '').toLowerCase();
      const correo = (fila.dataset.correo || '').toLowerCase();

      const coincideId = !qTexto || id.includes(qTexto);
      const coincideNombre = !qTexto || nombre.includes(qTexto);
      const coincideCorreo = !qTexto || correo.includes(qTexto);
      const coincideTelefono = !qDigitos || telefono.includes(qDigitos);

      const mostrar = !raw || coincideId || coincideNombre || coincideCorreo || coincideTelefono;
      fila.style.display = mostrar ? '' : 'none';
      if (mostrar) visibles++;
    });

    filaVacia.style.display = (filas.length > 0 && visibles === 0) ? '' : 'none';
  }

  inputBusqueda.addEventListener('input', filtrarClientes);
  btnLimpiar.addEventListener('click', () => {
    inputBusqueda.value = '';
    filtrarClientes();
  });
})();
</script>
     <!-- PESTAÑA: EMPLEADOS -->
        <section id="tab-empleados" class="dashboard-tab">
          <div class="action-bar">
            <h3>Registros de <code>empleados</code></h3>
            <button class="btn-action" onclick="abrirModalEmpleado()"><i class="fas fa-plus"></i> Registrar Empleado</button>
          </div>
          <div class="table-wrapper">
            <table>
              <thead>
                <tr>
                  <th>ID Empleado</th>
                  <th>Nombre</th>
                  <th>Correo</th>
                  <th>Rol</th>
                  <th>Acciones</th> <!-- 📌 NUEVA COLUMNA -->
                </tr>
              </thead>
              <tbody>
                <?php if (empty($empleados)): ?>
                  <tr><td colspan="5" style="text-align: center;">No hay empleados registrados.</td></tr>
                <?php else: ?>
                  <?php foreach ($empleados as $emp): ?>
                    <tr>
                      <td><strong>#<?php echo $emp['id_empleado']; ?></strong></td>
                      <td><?php echo htmlspecialchars($emp['nombre']); ?></td>
                      <td><?php echo htmlspecialchars($emp['correo']); ?></td>
                      <td><?php echo htmlspecialchars($emp['rol']); ?></td>
                      
                      <!-- 📌 BOTONES DE ACCIÓN PARA EMPLEADOS -->
                      <td style="display: flex; gap: 6px; align-items: center;">
                        
                        <!-- Botón Editar -->
                        <a href="editar_empleado.php?id=<?php echo $emp['id_empleado']; ?>" title="Editar Empleado" style="background: #C9A96E; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                            <i class="fas fa-edit"></i>
                        </a>

                        <!-- Botón Eliminar / Dar de baja -->
                        <a href="eliminar_empleado.php?id=<?php echo $emp['id_empleado']; ?>" title="Dar de baja" onclick="return confirm('¿Estás seguro de dar de baja a este empleado?');" style="background: #dc3545; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                            <i class="fas fa-trash-alt"></i>
                        </a>

                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

       <!-- PESTAÑA: SERVICIOS -->
        <section id="tab-servicios" class="dashboard-tab">
          <div class="action-bar">
            <h3>Registros de <code>servicios</code></h3>
            <button class="btn-action" onclick="abrirModalServicio()"><i class="fas fa-plus"></i> Agregar Servicio</button>
          </div>
          <div class="table-wrapper">
            <table>
              <thead>
                <tr>
                  <th>ID Servicio</th>
                  <th>Nombre del Servicio</th>
                  <th>Precio Base</th>
                  <th>Acciones</th> <!-- 📌 NUEVA COLUMNA -->
                </tr>
              </thead>
              <tbody>
                <?php if (empty($servicios)): ?>
                  <tr><td colspan="4" style="text-align: center;">No hay servicios registrados.</td></tr>
                <?php else: ?>
                  <?php foreach ($servicios as $ser): ?>
                    <tr>
                      <td><strong>#<?php echo $ser['id_servicio']; ?></strong></td>
                      <td><?php echo htmlspecialchars($ser['nombre']); ?></td>
                      <td><strong>$<?php echo number_format($ser['precio'], 2); ?></strong></td>
                      
                      <!-- 📌 BOTONES DE ACCIÓN PARA SERVICIOS -->
                      <td style="display: flex; gap: 6px; align-items: center;">
                        
                        <!-- Botón Editar -->
                        <a href="editar_servicio.php?id=<?php echo $ser['id_servicio']; ?>" title="Editar Servicio" style="background: #C9A96E; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                            <i class="fas fa-edit"></i>
                        </a>

                        <!-- Botón Eliminar -->
                        <a href="eliminar_servicio.php?id=<?php echo $ser['id_servicio']; ?>" title="Eliminar Servicio" onclick="return confirm('¿Estás seguro de eliminar este servicio?');" style="background: #dc3545; color: white; padding: 6px 10px; border-radius: 6px; text-decoration: none;">
                            <i class="fas fa-trash-alt"></i>
                        </a>

                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

     <!-- PESTAÑA: PAGOS -->
<section id="tab-pagos" class="dashboard-tab">
  <div class="action-bar">
    <h3>Registros de <code>pagos</code></h3>
  </div>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>ID Pago</th>
          <th>ID Cita</th>
          <th>Pagado</th>
          <th>Método</th>
          <th>Falta por pagar</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pagos) || !is_array($pagos)): ?>
          <tr>
            <td colspan="5" style="text-align: center; color: #777; padding: 20px;">
              No hay registros de pagos disponibles.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($pagos as $pag):
            $idPago   = $pag['id_pago'] ?? ($pag['id'] ?? ($pag['pago_id'] ?? ''));
            $idCita   = $pag['id_cita'] ?? ($pag['cita_id'] ?? '');
            $montoRaw = $pag['monto'] ?? ($pag['anticipo'] ?? 0);
            $metodo   = (string)($pag['metodo'] ?? ($pag['modalidad_pago'] ?? ($pag['metodo_pago'] ?? 'Transferencia')));

            $montoPagado = is_numeric($montoRaw) ? (float)$montoRaw : 0.0;

            $totalServicioRaw = $pag['precio_servicio']
              ?? ($pag['total_servicio']
              ?? ($pag['precio']
              ?? ($pag['total_cita'] ?? ($pag['total'] ?? null))));

            $totalServicio = (is_numeric($totalServicioRaw) && (float)$totalServicioRaw > 0)
              ? (float)$totalServicioRaw
              : 0.0;

            $esPagoCompleto = (stripos($metodo, 'completo') !== false) || (stripos($metodo, '100%') !== false);

            if ($esPagoCompleto) {
              $faltaPorPagar = 0.0;
            } elseif ($totalServicio > 0) {
              $faltaPorPagar = max(0.0, round($totalServicio - $montoPagado, 2));
            } else {
              $faltaPorPagar = 0.0;
            }

            $idPagoStr = htmlspecialchars((string)($idPago ?? ''), ENT_QUOTES, 'UTF-8');
            $idCitaStr = htmlspecialchars((string)($idCita ?? ''), ENT_QUOTES, 'UTF-8');
            $metodoStr = htmlspecialchars($metodo !== '' ? $metodo : 'No especificado', ENT_QUOTES, 'UTF-8');
          ?>
            <tr>
              <td><strong>#<?= $idPagoStr !== '' ? $idPagoStr : '—' ?></strong></td>
              <td>Cita #<?= $idCitaStr !== '' ? $idCitaStr : '—' ?></td>
              <td><strong>$<?= number_format($montoPagado, 2) ?></strong></td>
              <td><?= $metodoStr ?></td>
              <td>
                <?php if ($faltaPorPagar <= 0): ?>
                  <span style="color: #15803d; font-weight: 600;">$0.00 (Liquidado)</span>
                <?php else: ?>
                  <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span style="color: #b45309; font-weight: 700;">$<?= number_format($faltaPorPagar, 2) ?></span>
                    <button
                      type="button"
                      class="btn-liquidar"
                      data-id="<?= $idPagoStr ?>"
                      data-restante="<?= htmlspecialchars((string)$faltaPorPagar, ENT_QUOTES, 'UTF-8') ?>"
                      style="background: #3a1e3a; color: #fff; border: none; padding: 5px 10px; border-radius: 6px; cursor: pointer; font-size: 0.82rem;">
                      Marcar liquidado
                    </button>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

      </div>
    </main>
  </div>

  <script>
    const menuItems = document.querySelectorAll('.menu-item');
    const tabs = document.querySelectorAll('.dashboard-tab');
    const tabTitle = document.getElementById('current-tab-title');

    function abrirModalServicio() {
        document.getElementById('modalServicio').style.display = 'flex';
    }

    function cerrarModalServicio() {
        document.getElementById('modalServicio').style.display = 'none';
    }

    function abrirModalEmpleado() {
        document.getElementById('modalEmpleado').style.display = 'flex';
    }

    function cerrarModalEmpleado() {
        document.getElementById('modalEmpleado').style.display = 'none';
    }

    // Funciones para abrir y cerrar el modal de clientes
    function abrirModalCliente() {
        document.getElementById('modalCliente').style.display = 'flex';
    }

    function cerrarModalCliente() {
        document.getElementById('modalCliente').style.display = 'none';
    }

    // Función para abrir el comprobante guardado en Base64
    function verComprobante(base64Data) {
        let ventana = window.open();
        ventana.document.write(`
            <html>
                <head>
                    <title>Comprobante de Pago - Consientt Spa</title>
                </head>
                <body style="display:flex; justify-content:center; align-items:center; height:100vh; background:#1a1a1a; margin:0;">
                    <img src="${base64Data}" style="max-width:95%; max-height:95%; border-radius:8px; box-shadow:0 4px 20px rgba(0,0,0,0.7);">
                </body>
            </html>
        `);
    }

    menuItems.forEach(item => {
      item.addEventListener('click', () => {
        menuItems.forEach(i => i.classList.remove('active'));
        tabs.forEach(t => t.classList.remove('active'));

        item.classList.add('active');
        const targetTab = item.getAttribute('data-target');
        document.getElementById(targetTab).classList.add('active');

        tabTitle.textContent = "Control de " + item.textContent.trim();
      });
    });

    // Marcar pago pendiente como liquidado en la base de datos
    document.querySelectorAll('.btn-liquidar').forEach(btn => {
      btn.addEventListener('click', async () => {
        const idPago = btn.dataset.id;
        const restante = parseFloat(btn.dataset.restante) || 0;

        if (!idPago) return;

        const confirmar = confirm(`¿Confirmar que se liquidaron $${restante.toFixed(2)} del pago #${idPago}?`);
        if (!confirmar) return;

        const formData = new FormData();
        formData.append('id_pago', idPago);
        formData.append('restante', restante);

        try {
          const res = await fetch('marcar_liquidado.php', {
            method: 'POST',
            body: formData
          });
          const data = await res.json();

          if (data.ok) {
            location.reload();
          } else {
            alert(data.error || 'No se pudo actualizar el pago.');
          }
        } catch (err) {
          console.error(err);
          alert('Error de conexión al marcar como liquidado.');
        }
      });
    });
  </script>
</body>
</html>
