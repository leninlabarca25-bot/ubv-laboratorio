# PROMPT PARA GEMINI — Actividad Base de datos II (UBV Sede Zulia)

Copia y pega el siguiente texto en Gemini. Puedes adjuntar también el PDF `Base de datos II.pdf` como referencia.

---

## PROMPT

Eres un experto en bases de datos relacionales y desarrollo web full-stack (PHP + MySQL + Bootstrap). Tu tarea es generar TODO el contenido necesario para cumplir con la actividad universitaria de la materia **Base de datos II** de la Universidad Bolivariana de Venezuela (UBV), Sede Zulia, Eje Territorial Cacique Mara 5 de Julio, dictada por el Lcdo. Pirela Alberto, con fecha de actividad 03/11/2026 y entrega presencial el viernes 12 de noviembre de 2026.

Esta actividad equivale a 2 exámenes:
- **Examen 1:** Base de datos (diseño, normalización, SQL, mínimo 10 tablas).
- **Examen 2:** Sistema/portal web conectado a la base de datos.

A continuación te entrego los requisitos extraídos del documento original y luego las instrucciones detalladas de entrega.

---

### CONTEXTO DEL PROYECTO

**Título de la actividad:** Desarrollo de portal web conectado a base de datos.

**Ámbito:** PFG de Informática de la UBV Sede Zulia, específicamente el laboratorio de programación.

**Tecnologías requeridas:**
- Frontend: **Bootstrap** (HTML5, CSS3, JavaScript).
- Backend/procesos de inserción y carga: **PHP**.
- Base de datos: **MySQL / MariaDB** (relacional).
- Mínimo **10 tablas** en la base de datos.
- Aplicar **normalización de base de datos** vista en clase (al menos hasta 3NF).

---

### REQUISITOS FUNCIONALES (obligatorios)

1. **Login de acceso:** El usuario debe autenticarse para acceder a la página principal.
2. **Sesión con tiempo de inactividad:** Si el sistema tarda **2 minutos sin actividad**, debe cerrar la sesión automáticamente.
3. **Validación de intentos de login:** Si el usuario se equivoca **3 veces** en las credenciales, el sistema debe bloquear el siguiente intento (temporalmente o hasta desbloqueo por admin).
4. **Recuperación de contraseña:** Si el usuario olvidó la clave, el sistema debe:
   - Hacer preguntas de seguridad, **O**
   - Enviar un código a su número celular o al correo electrónico, para poder modificar la clave de acceso.
5. **Módulo CRUD (Buscar, Mostrar, Eliminar, Modificar registros):** Un módulo donde se pueda gestionar registros almacenados en la base de datos.
6. **Búsquedas múltiples:** El módulo CRUD debe permitir buscar por: cédula, nombre, categoría, nombre de materia, día, sección, etc.
7. **Opción de cierre/salir:** El portal debe tener una opción de cerrar sesión / salir del sistema.
8. **Interfaz amigable:** Aplicar iconos amigables al portal web (por ejemplo, FontAwesome o Bootstrap Icons).
9. **Módulo de JOINs:** Una sección donde se muestren valores obtenidos con:
   - INNER JOIN
   - LEFT JOIN
   - RIGHT JOIN
   - CROSS JOIN
10. **Módulo de configuración:** Donde el usuario pueda cambiar el **color principal del sistema** con un botón (y que persista la preferencia, por ejemplo en sesión o base de datos).

---

### ENTREGABLE 1 — BASE DE DATOS (Examen 1)

Genera lo siguiente:

1. **Diccionario de datos:** Para cada una de las (mínimo) 10 tablas, indica:
   - Nombre de la tabla
   - Descripción
   - Campos con: nombre, tipo de dato, longitud, si permite nulos, valor por defecto, si es clave primaria (PK) o foránea (FK), a qué tabla/columna referencia.

2. **Diagrama Entidad-Relación (ER):** Preséntalo en texto (usando Mermaid `erDiagram` o describiendo claramente las entidades, atributos y relaciones con cardinalidad 1:1, 1:N, N:M).

3. **Normalización:** Justifica que las tablas cumplen 1NF, 2NF y 3NF. Indica qué dependencias funcionales se eliminaron y cómo se resolvieron posibles relaciones N:M (tablas intermedias/puente).

4. **Script SQL completo:**
   - `CREATE DATABASE` y `USE`.
   - `CREATE TABLE` para todas las tablas con PK, FK, índices y restricciones.
   - `INSERT` de datos de prueba (mínimo 5 registros por tabla, datos realistas y coherentes entre sí para que los JOINs funcionen).
   - Consultas de ejemplo para cada tipo de JOIN (INNER, LEFT, RIGHT, CROSS) usando las tablas del laboratorio de programación.

5. **Consideraciones de integridad:** Restricciones `ON DELETE`, `ON UPDATE`, `UNIQUE`, `NOT NULL`, `CHECK` donde aplique.

---

### ENTREGABLE 2 — PORTAL WEB / SISTEMA (Examen 2)

Genera el código completo, listo para ejecutar en un servidor local (XAMPP / WAMP / LAMP), estructurado en carpetas y archivos claros.

**Estructura sugerida de carpetas:**
```
/portal-web-lab/
│
├── config/
│   └── database.php        (conexión PDO a MySQL)
├── includes/
│   ├── header.php          (navbar con Bootstrap, iconos, logout)
│   ├── footer.php
│   └── session_timeout.php (control de inactividad de 2 minutos)
├── auth/
│   ├── login.php
│   ├── logout.php
│   ├── forgot_password.php (preguntas de seguridad o código por correo/celular)
│   └── reset_password.php
├── modules/
│   ├── crud.php            (buscar, mostrar, eliminar, modificar + búsquedas múltiples)
│   ├── joins.php           (INNER, LEFT, RIGHT, CROSS JOIN)
│   └── config_color.php    (cambiar color principal del sistema)
├── assets/
│   ├── css/
│   │   └── style.css
│   └── js/
│       └── main.js
├── index.php               (página principal protegida por login)
└── README.md               (instrucciones de instalación y uso)
```

**Funcionalidades que debe incluir el código PHP:**

- **Conexión segura:** Usar **PDO con prepared statements** (consultas preparadas) para evitar SQL Injection. Nunca concatenar variables directamente en SQL.
- **Hash de contraseñas:** Usar `password_hash()` y `password_verify()` de PHP.
- **Control de sesión:** `session_start()`, `session_regenerate_id(true)` tras login exitoso, y control de inactividad de 2 minutos (registrar `$_SESSION['last_activity']` y comparar en cada request).
- **Bloqueo por intentos fallidos:** Contador de intentos fallidos en sesión o en BD; tras 3 fallos, bloquear el intento posterior por un tiempo razonable (ej. 15 minutos) o hasta que un administrador lo desbloquee.
- **Validación y sanitización:** Validar todos los campos de entrada (cédula, nombre, correo, celular, contraseña, etc.). Sanitizar con `filter_var`, `htmlspecialchars`, etc.
- **CRUD completo:** Formularios para insertar, listar (tabla Bootstrap), editar y eliminar registros. Incluir confirmación antes de eliminar.
- **Búsquedas múltiples:** Un buscador que filtre por cédula, nombre, categoría, nombre de materia, día, sección, etc.
- **JOINs:** Página que muestre tablas con resultados de INNER JOIN, LEFT JOIN, RIGHT JOIN y CROSS JOIN, explicando brevemente qué muestra cada uno.
- **Cierre de sesión:** Botón visible de "Salir / Cerrar sesión" que destruya la sesión y redirija al login.
- **Configuración de color:** Botón o selector que cambie el color principal del sistema (variable CSS o clase Bootstrap) y guarde la preferencia (en `$_SESSION` o en una tabla de configuración en BD).
- **Iconos:** Usar Bootstrap Icons o FontAwesome en botones y menús.

**Diseño (Frontend):**
- Usar **Bootstrap 5** (CDN o local).
- Diseño responsivo (mobile-first).
- Navbar con opciones de navegación, iconos amigables y botón de salir.
- Tablas con estilo Bootstrap, alertas (success, danger, warning), formularios bien estructurados.
- Página de login limpia y centrada.

---

### INSTRUCCIONES PARA MITIGAR ERRORES (muy importante)

Para reducir al mínimo los errores, solicito que:

1. **SQL Injection:** Use exclusivamente consultas preparadas con PDO (`prepare`, `bindParam`, `execute`). No usar `mysqli_query` con variables concatenadas.
2. **XSS (Cross-Site Scripting):** Escapar toda salida de datos con `htmlspecialchars()` antes de mostrar en HTML.
3. **Contraseñas seguras:** Nunca guardar contraseñas en texto plano. Usar `PASSWORD_DEFAULT` de PHP.
4. **Manejo de errores:** Envuelve operaciones de BD en bloques `try { ... } catch (PDOException $e) { ... }` y muestra mensajes amigables al usuario, sin revelar detalles internos del servidor.
5. **Sesiones:** Inicia la sesión al inicio de cada archivo protegido. Valida que el usuario esté autenticado antes de mostrar páginas privadas. Controla el timeout de 2 minutos correctamente.
6. **Integridad referencial:** Define claves foráneas con `ON DELETE CASCADE` o `ON DELETE RESTRICT` según corresponda para evitar registros huérfanos.
7. **Pruebas de JOINs:** Asegúrate de que los datos de prueba tengan relaciones válidas para que INNER JOIN, LEFT JOIN, RIGHT JOIN y CROSS JOIN devuelvan resultados esperados y sean demostrables en clase.
8. **Compatibilidad:** El código debe funcionar en PHP 7.4 o superior y MySQL 5.7 / 8.0.
9. **Comentarios:** Comenta en español cada bloque importante del código para que un estudiante pueda explicarlo en la presentación presencial.
10. **Archivo README:** Incluye instrucciones paso a paso para crear la base de datos, configurar la conexión, y ejecutar el portal en XAMPP/WAMP.

---

### FORMATO DE SALIDA QUE SOLICITO

Organiza tu respuesta en las siguientes secciones, claramente diferenciadas con encabezados Markdown:

1. **Resumen del alcance y tecnologías**
2. **Modelo de base de datos** (diccionario, diagrama ER en Mermaid, normalización, justificación 3NF)
3. **Script SQL completo** (bloque de código copiable y ejecutable)
4. **Estructura de archivos del portal** (árbol de carpetas)
5. **Código de cada archivo** (config, auth, modules, assets, index), cada uno en su propio bloque de código con nombre de archivo indicado
6. **Archivo README.md** con instrucciones de instalación y uso
7. **Guía de presentación presencial** (qué explicar para el Examen 1 y qué para el Examen 2, punto por punto, en español)
8. **Checklist de requisitos cumplidos** (lista de los 10 requisitos del PDF con ✅ o ❌)

---

**Nota final:** El trabajo se entrega y explica presencialmente el viernes 12 de noviembre. El viernes 5 no hay clases para desarrollar la actividad. Asegúrate de que todo el código esté comentado en español y sea presentable para una defensa oral ante el profesor Lcdo. Pirela Alberto.

---

Fin del prompt.

---

## CÓMO USARLO

1. Abre [gemini.google.com](https://gemini.google.com).
2. Copia todo el texto del recuadro PROMPT (incluyendo los requisitos y entregables).
3. Opcional: adjunta el archivo `Base de datos II.pdf` como contexto adicional.
4. Envía el prompt.
5. Si Gemini omite algo, pídele específicamente: *"Por favor completa la sección X que faltó"* o *"Agrega el archivo Y que no generaste"*.

El prompt está diseñado para mitigar errores mediante: uso obligatorio de PDO + prepared statements, hash de contraseñas, control de sesiones con timeout, validación/sanitización de entradas, manejo de errores con try-catch, integridad referencial, datos de prueba coherentes para JOINs, y un checklist de verificación final.