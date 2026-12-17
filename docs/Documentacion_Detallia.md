# Documentación de la aplicación Detallia

> Documento de referencia para gerencia y para el mantenimiento técnico del sistema.
> Actualizado: diciembre 2026.

---

## 1. Descripción general

**Detallia** es el sistema interno de **Buadnet** para gestionar clientes
corporativos, kits de obsequios, compras a proveedores, inventario, entregas y
rutas. Centraliza en un solo lugar a quién se entrega cada kit, a qué costo y con
qué marca/clasificación, reemplazando el manejo disperso en hojas de cálculo.

- **Usuarios:** personal interno de Buadnet (Administrador, Jefe, Asistente).
- **Estado:** en producción, alojada en el hosting del cliente (cPanel) bajo
  `buadnet.com.ec/Detallia`.
- **Autoría:** desarrollo a medida; el código es de autoría del desarrollador
  (ver documento de licencia de uso).

---

## 2. Tecnología y arquitectura

| Componente | Detalle |
|---|---|
| Lenguaje | PHP (sin framework), conexión a base con **mysqli** y consultas preparadas |
| Base de datos | MySQL / MariaDB (InnoDB, utf8mb4) |
| Interfaz | Plantilla **Minia** (Bootstrap) — licencia Envato/ThemeForest |
| Librerías front | Bootstrap, Choices.js, Feather/MDI icons |
| Hosting | cPanel del cliente (`buadnet.com.ec`) |
| Estructura | Carpeta `Admin/` con las pantallas; `database/` con los scripts SQL; `docs/` con el diseño de la base |

La configuración de conexión vive en `Admin/layouts/config.php` (no versionado,
contiene credenciales reales — ver Respaldos y Riesgos).

---

## 3. Módulos principales

- **Accesos y seguridad:** Usuarios, Roles, Permisos y **Bitácora de auditoría**
  (registra quién crea, edita o elimina, con dispositivo e IP).
- **Clientes:** listado con filtros múltiples, importación desde Excel,
  **Validación de contactos** (confirmación de direcciones), Dashboard de clientes
  y **Buscar contacto** (rastreo en clientes, aprobación, papelera y bitácora).
- **Catálogo:** Marcas, Artículos (con imagen/SKU), Categorías, Proveedores.
- **Compras y Cotizaciones:** facturas de compra (envío, personalización, IVA
  editable, 3 decimales) e historial de precios por proveedor.
- **Kits y Presupuesto de Kits:** armado de kits y simulador de costos por tipo de
  cliente (género, marca), con vínculo al inventario, conversión de presupuesto a
  kit, vista agrupada por marca, matriz Marca × Clasificación y exportación.
- **Inventario / Stock:** movimientos ligados a compras, entregas, devoluciones,
  solicitudes y rutas.
- **Entregas, Rutas y Devoluciones:** control de entregas con descuento de
  inventario, confirmación del transportador, hoja de ruta en PDF/Excel y filtros.
- **Tarjetas:** generador de tarjetas imprimibles A4 con selección de nombres.
- **Papelera:** recuperación de registros eliminados.
- **Búsqueda global** en el encabezado.

---

## 4. Roles y accesos

| Rol | Uso |
|---|---|
| Administrador | Acceso total, configuración, usuarios y permisos |
| Jefe | Operación y supervisión (clientes, rutas, entregas, kits) |
| Asistente | Operación diaria según permisos |

El acceso a cada pantalla se controla por rol. Las acciones quedan registradas en
la **Bitácora de auditoría** con usuario, dispositivo e IP.

---

## 5. Diseño de la base de datos (DER)

El diseño completo está en la carpeta `docs/mysql/`:

| Archivo | Contenido |
|---|---|
| `Detallia_DER.png` / `.svg` | Diagrama entidad-relación ya generado (imagen) |
| `Detallia_mysql_01_estructura.sql` | Estructura completa (tablas y llaves foráneas) |
| `Detallia_mysql_02_relaciones_logicas.sql` | Relaciones lógicas opcionales |
| `README.md` | Instrucciones para generar el DER en MySQL Workbench |

![DER de Detallia](mysql/Detallia_DER.png)

Los cambios de estructura se aplican mediante **scripts numerados** en la carpeta
`database/` (01, 02, 03 … 43). Cada cambio nuevo es un script que se ejecuta en
phpMyAdmin.

---

## 6. Respaldos (importante)

Actualmente **no hay respaldo automático** de la base de datos. Se recomienda
configurar un respaldo programado, ya que el hosting del cliente lo soporta:

- **Base de datos:** exportación periódica (diaria recomendada) de la base MySQL.
- **Archivos:** respaldo de la carpeta de la aplicación, en especial
  `Admin/layouts/config.php` (credenciales) y `Admin/assets/images/` (imágenes de
  kits, artículos y tarjetas).
- **Guardar fuera del servidor** una copia reciente (descarga o almacenamiento
  externo), por si falla el hosting.

---

## 7. Mantenimiento

- **Rama de trabajo:** el desarrollo se realiza en la rama
  `claude/detallia-git-connection-rmy17j` del repositorio y se publica al hosting.
- **Cambios de base de datos:** se aplican ejecutando el script `.sql`
  correspondiente en phpMyAdmin (en orden).
- **Buenas prácticas pendientes:** pruebas de los flujos críticos y un ambiente de
  pruebas separado del de producción.

---

## 8. Riesgos y deudas técnicas

1. **Sin respaldo automático** (prioridad alta) — objetivo próximo periodo.
2. **Un solo entorno (producción):** los cambios se prueban sobre datos reales;
   objetivo: habilitar un ambiente de pruebas.
3. **Sin pruebas automatizadas:** validación manual de cambios.
4. **Migraciones manuales:** depende de ejecutarlas a mano en phpMyAdmin.
5. **`config.php`** contiene credenciales y no se versiona: respaldarlo aparte.
6. **Dependencias de terceros:** plantilla Minia (Envato) y librerías abiertas.

---

## 9. Cifras de referencia (dic 2026)

- ~**317** clientes.
- **1,799** registros en la bitácora de auditoría.
- **41** pantallas administrativas, **32** tablas, **43** scripts de migración.
- **136** cambios (commits) registrados en 2026; desarrollo iniciado en julio 2026.
