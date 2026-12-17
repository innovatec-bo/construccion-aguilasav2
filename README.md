# OVERVIEW · Version 2

Aplicación en **Laravel 11** que complementa a **Version 1 (CodeIgniter 3)** en la gestión de proyectos de construcción eléctrica. Provee APIs internas, centraliza la configuración y concentra los módulos que se están modernizando.

> Ambas versiones conviven durante la transición y **comparten la base de datos MySQL / MariaDB**.

---

## Contenido

- [Objetivo](#objetivo)
- [Arquitectura](#arquitectura)
- [Stack](#stack)
- [Módulos](#módulos)
- [Almacén: reglas de negocio](#almacén-reglas-de-negocio)
- [Modelo de datos](#modelo-de-datos)
- [API interna](#api-interna)

---

## Objetivo

- Migrar de forma gradual funciones del sistema legacy a una base moderna.
- Ofrecer a Version 1 servicios mediante una API REST.

---

## Arquitectura

```mermaid
flowchart LR
    U([Usuarios]) --> V1["Version 1<br/>CodeIgniter 3"]
    U --> V2["Version 2<br/>Laravel 11"]
    V1 -->|"REST /api/v1"| V2
    V1 --> DB[("MySQL / MariaDB<br/>compartida")]
    V2 --> DB
```

Version 1 consume la API mediante cURL (`application/libraries/WorkflowSyncNotifier.php`), usando la variable `SYSTEM_V2_URL` de su propio `.env` seguida de `/api/v1`.

---

## Stack

| Componente | Detalle |
|---|---|
| **Framework** | Laravel 11 |
| **PHP** | 8.2 o superior (mínimo de Laravel 11) |
| **Base de datos** | MySQL / MariaDB, compartida con Version 1 |
| **Interfaz** | Livewire `^3.4` |
| **Excel** | `maatwebsite/excel` `^3.1` |
| **Configuración** | Spatie Laravel Settings y *feature flags* |

> Version 1 recomienda PHP 8.2 y Version 2 exige 8.2 o superior. En un mismo servidor se necesitan ambas versiones de PHP (por ejemplo, dos *pools* de PHP-FPM).

---

## Módulos

### Workflow de proyectos

Reporte maestro-detalle del flujo de trabajo, migrado desde Version 1.

- Tabla de caché `workflows` para agilizar las consultas.
- `WorkflowPaginationHandler` para el filtrado y la paginación.
- Comando Artisan de sincronización.
- Version 1 notifica y consulta a través de la API.

### Resumen de materiales y almacén *(migración en curso)*

Traslado a Version 2 de la gestión de ingresos y egresos de almacén (interfaz y backend).

- Formularios de movimientos en Livewire (`App\Livewire\Admin\MaterialSummaryCreate` y `MaterialSummary`).
- Unificación de `MaterialSummaryPaginationHandler`, para que Version 1 consuma la implementación de Version 2 por API.

### Ajuste por toma de inventario *(en desarrollo)*

Carga periódica (mensual) del conteo físico para que el sistema coincida con el almacén.

- Componente `MaterialSummaryAdjustment`.
- Controlador `App\Http\Controllers\admin\MaterialSummaryController::loadAdjustment`.
- Vista `admin.materials-summary.load-adjustment`.

**Formato del archivo Excel:**

| Hoja | Obligatoria | Uso |
|---|---|---|
| `Ajuste` | Sí | Cantidad con signo por estado (NVO, MEO, RBE). Es lo que se carga. |
| `Inventario` | No | Muestra saldo y conteo para verificación. |

La vista previa muestra **Saldo, Ajuste y Saldo resultante** (saldo + ajuste). Admite un detalle opcional.

### Almacén Interno *(en desarrollo)*

Inventario propio de la empresa, separado del almacén de proyectos.

- Varios almacenes y transferencias entre ellos.
- Precios en bolivianos, con costo promedio ponderado global por material y estado.
- No se permite stock negativo.
- Precio 0 permitido para donaciones.
- Carga mediante plantilla Excel mientras no exista la interfaz.
- Tablas con prefijo `inv_` y namespace `App\Inventory`.

### Reportes y exportaciones

| Exportación | Contenido |
|---|---|
| `MaterialMovementTrackingExport` | Kardex con saldo acumulado por material y estado. |
| `MaterialPhysicalInventoryExport` | Plantilla de inventario general. |

**Columnas del kardex:** Código, Nombre, U.M., Estado, Fecha (dd/mm/aaaa), Proyecto, ID Mov., Movimiento, Tipo, Cantidad (con signo) y Saldo.

- El saldo es global entre proyectos y no distingue tensión.
- Se ordena por código numérico y conserva el autofiltro.
- Los filtros no alteran el saldo real.
- El filtro de material acepta uno o varios códigos.

---

## Almacén: reglas de negocio

### Control de existencias

- El stock se identifica por **código de material y estado**.
- La **tensión** se registra en los movimientos solo como referencia y no interviene en los saldos.
- No se debe prestar ni entregar material sin stock en el almacén general.

### Tipos de movimiento

| Tipo | Efecto en stock | Nota |
|---|---|---|
| 3 | Ingreso | Recojo de CRE; el estado se define por línea. |
| 9 | Ingreso | Código 221. |
| 18 | Ingreso | Devolución de constructor; puede ser material retirado de obra. |
| 19 | Ingreso | Depurar pendientes en CRE |
| 4 | Egreso | Entrega. |
| 8 | Egreso | Material devuelto a CRE |
| 13 | Egreso | Conciliación 222. |
| 17 | Egreso | Entrega. |
| 12 | Ajuste | Para la toma de inventario (`movement_type`: `adjustment`). |
| 14 | Ninguno | Solicitud a almacén. |

Una solicitud (tipo 14) se considera **cerrada** cuando existe un movimiento cuyo `parent_summary_id_msu` es el id de la solicitud. También puede registrarse una entrega sin solicitud previa en el sistema.

---

## Modelo de datos

| Tabla | Contenido | Campos principales |
|---|---|---|
| `mat_materials_summary` | Cabecera del movimiento | `project_id_msu`, `summary_type_id_msu`, `entry_date_msu`, `tension_level_msu`, `parent_summary_id_msu`, `correlative_counter_msu`, `deleted_msu` |
| `mat_projects_materials` | Detalle de materiales | `materials_summary_id_prm`, `material_id_prm`, `quantity_prm`, `status_id_prm`, `tension_id_prm`, `deleted_prm` |
| `mat_materials_summary_types` | Catálogo de tipos de movimiento | |
| `workflows` | Caché del reporte de workflow | |
| `inv_*` | Almacén Interno | |

> Version 1 y Version 2 escriben en las mismas tablas `mat_*`. Cualquier cambio de esquema o de cálculo debe revisarse en ambas.

Por ahora los ajustes de inventario se registran en el proyecto dedicado `zz.99.9999`, con un ajuste moderado en el sistema, el proyecto `zz.99.9999` no hara falta 

---

## API interna

- Rutas en `routes/api.php`, bajo el prefijo `v1`.
- Controladores en `App\Http\Controllers\api\v1`, que extienden `BaseApiController`.
- Respuestas mediante `sendResponse` y `sendError`.

---