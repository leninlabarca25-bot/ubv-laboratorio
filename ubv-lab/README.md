> **Edición portable.** El instalador de este paquete crea como usuarios principales al administrador `31249847` / `lenin654321` y al docente `8855669932` / `12345678999`, además de los estudiantes `33333333` y `44444444` (clave `123456`). Vea `LEEME.txt` en la raíz del paquete.

# UBV Lab · Control de Prácticas Académicas e Inventario

Sistema web del **Laboratorio de Programación del PFG de Informática, UBV Sede Zulia**, para registrar y auditar las prácticas académicas asignadas a las estaciones del laboratorio, mantener el inventario técnico y administrar la carga académica.

Todas las escrituras (`INSERT`, `UPDATE`, `DELETE`) se replican de forma **silenciosa en MySQL y PostgreSQL**. La interfaz no muestra indicadores de conexión, selectores de motor ni cronómetros.

---

## 1. Requisitos

- PHP **8.0+** con las extensiones `pdo_mysql` y `pdo_pgsql` habilitadas.
- MySQL / MariaDB (XAMPP) en el puerto **3306**.
- PostgreSQL en el puerto **5432**.
- Navegador moderno.
- **No requiere conexión a internet:** Bootstrap y Bootstrap Icons están incluidos en `assets/vendor/`.

Credenciales por defecto (en `config/Database.php`, método `credenciales()`):

| Motor | Host | Puerto | Base | Usuario | Clave |
|-------|------|--------|------|---------|-------|
| MySQL | localhost | 3306 | ubv_laboratorio | root | *(vacía)* |
| PostgreSQL | localhost | 5432 | ubv_laboratorio | postgres | 123456789 |

Si su PostgreSQL usa otra contraseña, cámbiela únicamente en `config/Database.php`; el instalador toma los mismos valores.

---

## 2. Instalación paso a paso

1. Copie la carpeta del proyecto dentro de `C:\xampp\htdocs\` (por ejemplo `htdocs\ubv-lab`).
2. Inicie **Apache** y **MySQL** desde el Panel de Control de XAMPP.
3. Verifique que el servicio **PostgreSQL** esté iniciado (`services.msc`).
4. Habilite el driver de PostgreSQL en PHP:
   - Abra `C:\xampp\php\php.ini`.
   - Busque `;extension=pdo_pgsql` y elimine el punto y coma: `extension=pdo_pgsql`.
   - Repita con `;extension=pgsql` (recomendado).
   - Guarde y **reinicie Apache**.
5. Abra en el navegador:
   ```
   http://localhost/ubv-lab/instalar.php
   ```
   y pulse **Instalar / Reinstalar bases de datos**.
6. Abra `http://localhost/ubv-lab/login.php` e ingrese con:
   - **Cédula:** `31249847` · **Contraseña:** `lenin654321` (Administrador)
   - También: `8855669932` (Docente, clave `12345678999`), `33333333` y `44444444` (clave `123456`).

El instalador crea la base `ubv_laboratorio`, las 10 tablas y los datos de prueba en ambos motores. Se puede ejecutar de nuevo: elimina y recrea todo.

> **Importante:** elimine o proteja `instalar.php` al terminar, porque recrea las tablas.

---

## 3. Interfaz

Arquitectura horizontal de doble barra, estética institucional plana:

- **Franja superior (52 px)** con el color principal elegido: identidad «UBV · Laboratorio de Programación PFG Informática», nombre del usuario, rol discreto y botón **Salir**.
- **Sub-barra blanca** con pestañas horizontales e iconos: Control de Prácticas, Inventario de Equipos, Carga Académica, Cruces y Auditoría, Usuarios (solo Administrador) y Preferencias.
- Contenedores blancos con borde `1px solid #d0d7de`, radio `4px`, sin sombras flotantes; tablas densas con encabezado `#f3f4f6` y acciones compactas `btn-sm`.

---

## 4. Módulos y funcionalidades

### Autenticación (`login.php`, `registro.php`, `recuperar.php`)
- Acceso por **cédula o correo**.
- Contraseñas con `password_hash()` (bcrypt).
- **Bloqueo automático al tercer intento fallido**, replicado en MySQL y PostgreSQL.
- Registro público con rol **Docente** o **Estudiante** (el rol Administrador solo se asigna desde el módulo Usuarios), pregunta y respuesta de seguridad y color inicial automático.
- Recuperación por **pregunta de seguridad** o **código de 6 dígitos** (simulado en pantalla; listo para integrar SMS/correo).
- **Captcha propio** en la recuperación: imagen PNG generada por PHP (sin GD ni internet), de un solo uso, con vencimiento a 5 minutos y bloqueo temporal tras varios fallos.
- Al recuperar la clave se desbloquea la cuenta (`intentos_fallidos = 0`, `bloqueado = FALSE`) en ambos motores.

### Sesión (`includes/session.php`, `logout.php`, `heartbeat.php`, `assets/js/app.js`)
- Cierre automático tras **120 segundos de inactividad**, sin ningún reloj visible.
- La actividad del usuario se detecta por eventos JS (ratón, teclado, desplazamiento, tacto) y se confirma en el servidor con un timestamp de sesión.
- `heartbeat.php` mantiene viva la sesión y responde `401` cuando el servidor ya la considera expirada.
- Tokens **CSRF** en todos los formularios.

### Control de Prácticas (`index.php`, módulo principal)
- Registro central: **Registro de Prácticas y Asignaciones de Laboratorio**.
- Cada fila vincula responsable (`id_usuario`), estación (`id_equipo` y su categoría), unidad curricular (`id_materia`), sección/turno (`id_seccion`), día (`id_dia`) y bloque horario.
- CRUD completo con modales Bootstrap; sin estados de reserva visibles.
- Validación de choque por estación, día y rango horario, y exigencia de estación en estado `Operativo`.
- Búsqueda multicriterio combinable por **cédula, nombre, categoría, unidad curricular, día y sección**, con `LOWER(campo) LIKE LOWER(?)` (compatible con ambos motores).

### Inventario de Equipos (`inventario.php`)
- Catálogo de equipos y categorías con estado técnico: `Operativo`, `En mantenimiento`, `Desincorporado`.
- Solo el **Administrador** crea, modifica o elimina equipos y categorías; los demás roles consultan.
- Indicadores de equipos por estado y conteo de prácticas asignadas por recurso.

### Carga Académica (`academico.php`)
- CRUD de unidades curriculares (código, nombre, trayecto) y secciones.
- Turnos disponibles: `Mañana`, `Tarde`, `Noche`.
- Solo el **Administrador** puede crear, modificar o eliminar; los demás roles consultan.
- **Descarga del reporte** para los tres roles con los botones **Excel** y **PDF**
  (`academico_export.php`): indicadores, unidades curriculares y secciones con sus
  prácticas. No requiere librerías externas ni conexión a internet.

### Cruces y Auditoría (`joins.php`)
- **INNER JOIN:** prácticas asignadas con detalle completo.
- **LEFT JOIN:** padrón de usuarios con y sin prácticas registradas.
- **RIGHT JOIN:** cobertura del inventario con y sin prácticas asignadas.
- **CROSS JOIN:** malla horaria Secciones × Días con conteo de prácticas.
- La consulta SQL permanece oculta tras **`Ver SQL`**; el conmutador MySQL/PostgreSQL vive dentro de ese panel, solo para verificación académica.
- Los valores `NULL` se resaltan con una etiqueta.

### Usuarios (`usuarios.php`, solo Administrador)
- CRUD del padrón de responsables, con rol, estado de bloqueo y pregunta de seguridad.
- Desbloqueo manual y restablecimiento de clave (al definir nueva clave se desbloquea la cuenta).
- Protección de la propia cuenta: no puede eliminarse ni quitarse el rol.

### Preferencias (`configuracion.php`)
- Paleta de colores institucionales y selector libre.
- Guarda `color_tema` en `configuracion_usuario` en ambos motores.
- El color se aplica al instante mediante la variable CSS `--primary-color`.

### Permisos por rol

| Módulo | Administrador | Docente | Estudiante |
|--------|---------------|---------|------------|
| Control de Prácticas | CRUD | CRUD | Solo lectura |
| Inventario de Equipos | CRUD | Solo lectura | Solo lectura |
| Carga Académica | CRUD | Solo lectura | Solo lectura |
| Cruces y Auditoría | Consulta | Consulta | Consulta |
| Usuarios | CRUD | — | — |
| Preferencias | Color propio | Color propio | Color propio |

---

## 5. Estructura del proyecto

```
ubv-lab/
├── assets/
│   ├── css/style.css
│   ├── js/app.js
│   └── vendor/               Bootstrap e iconos locales (sin internet)
├── config/
│   └── Database.php          Conexión dual + executeDual/transacciones
├── database/
│   ├── mysql.sql             Esquema y datos de prueba (MySQL)
│   ├── postgresql.sql        Esquema y datos de prueba (PostgreSQL)
│   └── ESQUEMA_BD.md         Diccionario, PK/FK y justificación 3FN
├── includes/
│   ├── session.php           Sesión, timeout, CSRF y helpers
│   ├── header.php            Franja institucional + sub-barra de navegación
│   ├── export.php            Generador de Excel (.xlsx) y PDF sin dependencias
│   ├── captcha.php           Captcha PNG, estado en sesión y validación
│   └── footer.php
├── academico.php
├── academico_export.php      Descarga de la carga académica en Excel o PDF
├── captcha.php               Imagen PNG del captcha de recuperación
├── configuracion.php
├── heartbeat.php
├── index.php
├── instalar.php
├── inventario.php
├── joins.php
├── login.php
├── logout.php
├── recuperar.php
├── registro.php
├── usuarios.php
└── README.md
```

---

## 6. Seguridad implementada

- Consultas **preparadas con PDO** en todas las lecturas y escrituras.
- Escapado de salida con `htmlspecialchars()`.
- Hash bcrypt para claves y respuestas de seguridad.
- Tokens CSRF por sesión.
- **Captcha de imagen de un solo uso** en la recuperación de claves, con caducidad de 5 minutos, límite de intentos y bloqueo temporal.
- Regeneración del ID de sesión al iniciar sesión.
- Cookies `HttpOnly` y `SameSite=Lax`.
- Validación de longitud, expresiones regulares y bloqueo de caracteres en tiempo real (`data-rule`) en todos los formularios.
- Mensajes de error amigables; los detalles se registran con `error_log`.
- Restricciones de integridad (`PK`, `FK`, `UNIQUE`, `CHECK`) en ambos motores.

---

## 7. Cómo funciona el motor dual

- `Database::query()` lee de MySQL por defecto; si MySQL no está disponible, usa PostgreSQL automáticamente.
- `Database::executeDual()` ejecuta cada `INSERT`, `UPDATE` y `DELETE` en MySQL y PostgreSQL.
- Para operaciones de varios pasos (alta de usuario, recuperación de clave) se usan transacciones duales: si un motor falla, se revierte en ambos.
- Los identificadores autoincrementales se mantienen alineados porque las inserciones son idénticas y en el mismo orden en ambos motores.
- El único conmutador de lectura visible está dentro del panel **Ver SQL** del módulo de auditoría.

---

## 8. Solución de problemas

| Síntoma | Solución |
|---------|----------|
| `could not find driver` | Habilite `pdo_pgsql` en `php.ini` y reinicie Apache. |
| `autenticación password falló` (PostgreSQL) | Ajuste la contraseña en `config/Database.php` o cambie la del usuario `postgres` a `123456789`. |
| No se guardan cambios | Ambos motores deben estar activos; el sistema exige escritura dual. |
| La sesión no se cierra | Verifique que JavaScript esté habilitado y que `heartbeat.php` sea accesible. |
| «Sesión expiró o el formulario no es válido» | Recargue la página (token CSRF vencido). |
| Un equipo no aparece para asignar | Solo se asignan estaciones con estado `Operativo`. |

---

## 9. Pruebas rápidas sugeridas

1. Iniciar sesión con `31249847 / lenin654321`.
2. Errar 3 veces la clave de `44444444` y comprobar el bloqueo y el desbloqueo desde **Usuarios**.
3. Recuperar la cuenta de `44444444` con la respuesta `Firulais` y una clave nueva.
4. Registrar, modificar y eliminar una práctica; verificar el cambio en MySQL y PostgreSQL.
5. Intentar asignar una estación en un día y bloque ya ocupados (debe rechazarse).
6. Filtrar prácticas por cédula + categoría + unidad curricular + día simultáneamente.
7. Crear una categoría, un equipo y una sección; comprobar los contadores del inventario y la carga académica.
8. Abrir **Cruces y Auditoría**, recorrer las cuatro pestañas y conmutar el motor dentro de **Ver SQL**.
9. Cambiar el color en **Preferencias** y recargar para confirmar la persistencia.
10. Esperar 2 minutos sin actividad y verificar el cierre automático, sin reloj en pantalla.
