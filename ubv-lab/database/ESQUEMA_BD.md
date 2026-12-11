> **Edición portable.** El instalador de este paquete crea como usuarios principales al administrador `31249847` / `lenin654321` y al docente `8855669932` / `12345678999`, además de los estudiantes `33333333` y `44444444` (clave `123456`). Vea `LEEME.txt` en la raíz del paquete.

# Esquema de Base de Datos · UBV Laboratorio

**Sistema:** Control de Prácticas Académicas e Inventario del Laboratorio de Programación
**Base de datos:** `ubv_laboratorio`
**Motores:** MySQL 5.7+/8.0 (XAMPP) y PostgreSQL 12+
**Tablas:** exactamente 10, normalizadas en 3FN.

> La tabla `reservas_laboratorio` conserva su nombre físico para no romper las llaves foráneas. Conceptual y funcionalmente representa el **Registro de Prácticas y Asignaciones de Laboratorio**.

---

## 1. Listado de tablas y llaves

| # | Tabla | Llave primaria (PK) | Llaves foráneas (FK) | Propósito |
|---|-------|---------------------|----------------------|-----------|
| 1 | `roles` | `id_rol` | — | Catálogo de roles del sistema. |
| 2 | `usuarios` | `id_usuario` | `id_rol → roles(id_rol)` | Datos de acceso y perfil de los responsables. |
| 3 | `preguntas_seguridad` | `id_pregunta` | `id_usuario → usuarios(id_usuario)` | Pregunta y respuesta cifrada por usuario (1:1). |
| 4 | `configuracion_usuario` | `id_config` | `id_usuario → usuarios(id_usuario)` | Color principal del tema por usuario (1:1). |
| 5 | `categorias_equipo` | `id_categoria` | — | Catálogo de categorías de recursos. |
| 6 | `equipos` | `id_equipo` | `id_categoria → categorias_equipo(id_categoria)` (NULL permitido) | Inventario técnico del laboratorio. |
| 7 | `materias` | `id_materia` | — | Catálogo de unidades curriculares y trayecto. |
| 8 | `secciones` | `id_seccion` | — | Catálogo de secciones y turno. |
| 9 | `dias_semana` | `id_dia` | — | Catálogo de días de práctica. |
| 10 | `reservas_laboratorio` | `id_reserva` | `id_usuario → usuarios`, `id_equipo → equipos`, `id_materia → materias`, `id_seccion → secciones`, `id_dia → dias_semana` | Registro de prácticas y asignaciones. |

### Detalle de columnas

**roles:** `id_rol` (PK, entero autoincremental), `nombre_rol` (único, obligatorio).

**usuarios:** `id_usuario` (PK), `cedula` (único), `nombre`, `apellido`, `correo` (único), `telefono`, `clave_hash`, `id_rol` (FK), `intentos_fallidos` (entero, por defecto 0), `bloqueado` (booleano/tinyint), `creado_en` (marca de tiempo).

**preguntas_seguridad:** `id_pregunta` (PK), `id_usuario` (FK único), `pregunta`, `respuesta_hash`.

**configuracion_usuario:** `id_config` (PK), `id_usuario` (FK único), `color_tema` (hex `#RRGGBB`, por defecto `#0b3d6b`).

**categorias_equipo:** `id_categoria` (PK), `nombre_categoria` (único).

**equipos:** `id_equipo` (PK), `codigo_inventario` (único), `nombre_equipo`, `estado` (`Operativo`, `En mantenimiento`, `Desincorporado`), `id_categoria` (FK opcional).

**materias:** `id_materia` (PK), `codigo_materia` (único), `nombre_materia`, `trayecto`.

**secciones:** `id_seccion` (PK), `codigo_seccion` (único), `turno` (`Mañana`, `Tarde`, `Noche`).

**dias_semana:** `id_dia` (PK), `nombre_dia` (único; `Lunes` a `Viernes`).

**reservas_laboratorio:** `id_reserva` (PK), `id_usuario` (FK), `id_equipo` (FK), `id_materia` (FK), `id_seccion` (FK), `id_dia` (FK), `hora_inicio`, `hora_fin`, `estado_reserva` (dato histórico fijo `Asignada`; no se muestra ni se edita en la interfaz).

---

## 2. Justificación de la normalización

### Primera Forma Normal (1FN)

- Todos los atributos almacenan **valores atómicos**: no hay listas, arreglos ni grupos repetidos.
- Cada práctica es una fila independiente; no se guardan varias asignaciones en una misma columna.
- Los teléfonos y correos son valores únicos por usuario (no multivaluados).
- Cada tabla tiene una clave primaria que identifica de forma única sus filas.

### Segunda Forma Normal (2FN)

- Todas las tablas usan una **clave primaria simple** (autoincremental), por lo que no existen dependencias parciales de una clave compuesta.
- En `reservas_laboratorio`, los atributos de horario dependen de la asignación completa, no de una parte de ella.
- Los catálogos (`roles`, `categorias_equipo`, `materias`, `secciones`, `dias_semana`) contienen únicamente los datos propios de su entidad.
- Las relaciones 1:1 (`preguntas_seguridad`, `configuracion_usuario`) se resuelven con FK única, evitando duplicar datos en `usuarios`.

### Tercera Forma Normal (3FN)

- No existen **dependencias transitivas**: el nombre del rol vive solo en `roles`; el nombre de la categoría, solo en `categorias_equipo`; los datos de la materia, solo en `materias`; el turno, solo en `secciones`; el nombre del día, solo en `dias_semana`.
- `usuarios` no almacena el nombre del rol ni el color del tema: esos valores se obtienen por FK desde `roles` y `configuracion_usuario`.
- `reservas_laboratorio` no repite cédula, nombre del equipo, nombre de materia, turno ni día; solo guarda las FKs.
- No se almacenan datos derivados (por ejemplo, el nombre completo o los conteos); se calculan en las consultas.

### Relaciones N:M resueltas

`reservas_laboratorio` es una **entidad asociativa** que resuelve la relación de muchos a muchos entre usuarios, equipos, materias, secciones y días. Cada combinación válida se registra como una práctica con su bloque horario.

- Un usuario puede tener muchas prácticas asignadas (1:N).
- Un equipo puede aparecer en muchas prácticas (1:N).
- Una materia, sección o día puede repetirse en muchas prácticas (1:N).
- La tabla de prácticas combina esas dimensiones (N:M resuelto).

---

## 3. Integridad y restricciones

- **Claves únicas:** cédula y correo en `usuarios`; código de inventario en `equipos`; códigos de materia y sección; nombres de categoría, rol y día.
- **ON DELETE CASCADE:** al eliminar un usuario se eliminan sus preguntas, configuración y prácticas; al eliminar un equipo se eliminan sus prácticas.
- **ON DELETE SET NULL:** al eliminar una categoría, los equipos quedan «sin categoría» (permite demostrar `LEFT JOIN` y `RIGHT JOIN` con valores `NULL`).
- **ON DELETE RESTRICT:** materias, secciones y días no pueden eliminarse mientras tengan prácticas.
- **CHECK:** estados técnicos válidos y `hora_fin > hora_inicio`.
- **Regla de negocio:** solo se asignan equipos con estado `Operativo` y no puede repetirse la misma estación en el mismo día y bloque horario.
- **Precisión:** contraseñas y respuestas de seguridad se guardan con `password_hash()` (bcrypt); nunca en texto plano.

---

## 4. Usuarios que crea el instalador

| Cédula | Nombre | Rol | Contraseña |
|--------|--------|-----|------------|
| 31249847 | Lenin Labarca | Administrador | `lenin654321` |
| 8855669932 | Alberto Pirela | Docente | `12345678999` |
| 33333333 | María Rodríguez | Estudiante | `123456` |
| 44444444 | Carlos Díaz | Estudiante | `123456` |

**Respuestas de seguridad:** `Firulais` (usuarios 1 y 4), `Maracaibo` (usuario 2), `Azul` (usuario 3).

**Categorías:** Computación, Redes, Servidores, Periféricos, Proyectores.

**Estados técnicos de ejemplo:**

| Estado | Equipos |
|--------|---------|
| `Operativo` | LAB-PC-001, LAB-PC-002, LAB-RED-001, LAB-RED-002, LAB-SRV-001, LAB-PER-001, LAB-PRO-001, LAB-OTR-001 |
| `En mantenimiento` | LAB-PC-003, LAB-PRO-002 |
| `Desincorporado` | LAB-SRV-002 |

Datos preparados para demostrar los cuatro JOIN:

- **Sin categoría:** `LAB-OTR-001` → produce `NULL` en `LEFT JOIN` y `RIGHT JOIN`.
- **Sin prácticas:** el usuario `44444444` y los equipos `LAB-PC-003`, `LAB-SRV-002`, `LAB-PRO-002` y `LAB-OTR-001` → producen `NULL` en `LEFT JOIN` y `RIGHT JOIN`.
- **INNER JOIN:** 8 prácticas con usuario, equipo, materia, sección y día válidos.
- **CROSS JOIN:** 3 secciones × 5 días → 15 filas de malla horaria.
