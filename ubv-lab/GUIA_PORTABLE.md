> **Edición portable.** El instalador de este paquete crea como usuarios principales al administrador `31249847` / `lenin654321` y al docente `8855669932` / `12345678999`, además de los estudiantes `33333333` y `44444444` (clave `123456`). Vea `LEEME.txt` en la raíz del paquete.

# Cómo llevar el sistema UBV Laboratorio a otra computadora

## Lo primero: qué es realmente el proyecto

La carpeta del proyecto pesa apenas **0.27 MB**: contiene el código PHP, el CSS, el JavaScript y los scripts SQL. No contiene a PHP, MySQL ni PostgreSQL.

Para que el sistema funcione en otra computadora se necesitan **tres piezas**:

1. **PHP 8.0 o superior** con las extensiones `pdo_mysql`, `mysqli`, `pdo_pgsql` y `pgsql`.
2. **MySQL o MariaDB** (XAMPP lo incluye).
3. **PostgreSQL 12 o superior**.

Por eso, copiar solo la carpeta del proyecto **no es suficiente** para que funcione en una computadora limpia.

> **Buena noticia:** el diseño ya incluye Bootstrap y sus iconos dentro de `assets/vendor/`, así que la interfaz **no necesita internet** para verse correctamente. Solo se necesita internet si vas a descargar los instaladores de XAMPP o PostgreSQL.

---

## Opción A (recomendada): instalar los programas en la otra PC

Es la forma más segura y la que menos falla en una exposición. El disco externo solo se usa para transportar el proyecto y, si quieres, los instaladores.

### 1. Qué copiar al disco externo

Copia estas cosas a una carpeta del disco, por ejemplo `E:\UBV-LABORATORIO\`:

| Elemento | Obligatorio | Para qué sirve |
|----------|-------------|----------------|
| Carpeta completa `Proyecto predeterminado` | Sí | Es el sistema (código y scripts SQL). |
| Instalador de XAMPP para Windows x64 | Opcional | Evita descargarlo en la otra PC. |
| Instalador de PostgreSQL 18 para Windows x64 | Opcional | Evita descargarlo en la otra PC. |
| Esta guía (`GUIA_PORTABLE.md`) | Recomendado | Para seguir los pasos sin depender de internet. |

No copies `C:\xampp` ni `C:\Program Files\PostgreSQL` completos: en la otra computadora es mejor instalarlos de forma normal.

### 2. Instalar XAMPP en la otra computadora

1. Ejecuta el instalador de XAMPP y déjalo en `C:\xampp`.
2. Abre el **Panel de Control de XAMPP**.
3. Pulsa **Start** en **Apache** y en **MySQL**.
4. Comprueba que ambos queden en verde.

### 3. Instalar PostgreSQL en la otra computadora

1. Ejecuta el instalador de PostgreSQL 18.
2. Instala en la ruta por defecto: `C:\Program Files\PostgreSQL\18`.
3. Cuando pida la contraseña del usuario `postgres`, escribe:

   ```
   123456789
   ```

   Esa es la contraseña que usa el proyecto. Si decides usar otra, luego debes cambiarla también en `config/Database.php` (se explica más abajo).
4. Puerto: deja **5432**.
5. Termina la instalación y verifica que el servicio `postgresql-x64-18` esté iniciado.

### 4. Habilitar las extensiones de PostgreSQL en PHP

1. Abre con el Bloc de notas:

   ```
   C:\xampp\php\php.ini
   ```

2. Busca estas dos líneas y quítales el punto y coma (`;`) del inicio:

   ```ini
   extension=pdo_pgsql
   extension=pgsql
   ```

3. Verifica que también estén activas (sin punto y coma):

   ```ini
   extension=pdo_mysql
   extension=mysqli
   ```

4. Guarda el archivo y **reinicia Apache** desde el Panel de XAMPP.

> Si no haces este paso, el instalador mostrará que PostgreSQL no está disponible o un error de driver.

### 5. Copiar el proyecto a la otra computadora

1. Copia la carpeta `Proyecto predeterminado` al disco externo.
2. En la otra computadora, copia esa carpeta dentro de:

   ```
   C:\xampp\htdocs\
   ```

3. Renómbrala a algo corto y sin espacios, por ejemplo:

   ```
   C:\xampp\htdocs\ubv-lab
   ```

### 6. Revisar las credenciales

Abre:

```
C:\xampp\htdocs\ubv-lab\config\Database.php
```

En el método `credenciales()` deben estar estos valores:

```php
'mysql' => array(
    'host'   => 'localhost',
    'port'   => '3306',
    'dbname' => 'ubv_laboratorio',
    'user'   => 'root',
    'pass'   => '',
),
'pgsql' => array(
    'host'   => 'localhost',
    'port'   => '5432',
    'dbname' => 'ubv_laboratorio',
    'user'   => 'postgres',
    'pass'   => '123456789',
),
```

- Si el MySQL de la otra PC tiene contraseña de root, escríbela en `'pass'`.
- Si la contraseña de PostgreSQL es distinta, escríbela en `'pass'`.
- Si PostgreSQL usa otro puerto, cámbialo en `'port'`.

### 7. Crear las bases de datos y las tablas

1. Abre en el navegador:

   ```
   http://localhost/ubv-lab/instalar.php
   ```

2. Deben aparecer **MySQL: Servidor disponible** y **PostgreSQL: Servidor disponible**.
3. Pulsa **Instalar / Reinstalar bases de datos**.
4. Debe confirmar:

   ```
   32 sentencias ejecutadas · 10 tablas creadas.   (MySQL)
   30 sentencias ejecutadas · 10 tablas creadas.   (PostgreSQL)
   ```

### 8. Entrar al sistema

Abre:

```
http://localhost/ubv-lab/login.php
```

Usuarios que crea el instalador:

| Cédula | Rol | Contraseña |
|--------|-----|------------|
| `31249847` | Administrador | `lenin654321` |
| `8855669932` | Docente | `12345678999` |
| `33333333` | Estudiante | `123456` |
| `44444444` | Estudiante | `123456` |

### 9. Después de instalar

Por seguridad, elimina o renombra `instalar.php` cuando termines. Ese archivo **borra y recrea todas las tablas** cada vez que se ejecuta.

---

## Opción B: totalmente portable, sin instalar nada

Esta opción permite ejecutar el sistema desde el disco externo en cualquier PC con Windows, pero es más delicada. Requiere llevar los programas junto con el proyecto.

### Estructura sugerida del disco

```
E:\UBV-LAB\
├── app\                 Copia de la carpeta del proyecto
├── runtime\
│   ├── php\             Copia de C:\xampp\php
│   ├── mysql\           Copia de C:\xampp\mysql
│   └── pgsql\           Copia de C:\Program Files\PostgreSQL\18
├── INICIAR.bat
└── DETENER.bat
```

### Limitaciones que debes conocer

- **La letra del disco puede cambiar** entre computadoras (`E:`, `F:`, etc.). Los scripts deben calcular su propia ruta con `%~dp0`, no usar una letra fija.
- **Puertos ocupados:** si la otra PC ya tiene MySQL en 3306 o PostgreSQL en 5432, hay conflicto. Conviene usar puertos alternos, por ejemplo MySQL `3307` y PostgreSQL `5433`, y ajustar `config/Database.php`.
- **PostgreSQL necesita inicializar su carpeta de datos** en el disco (`initdb`) la primera vez. No conviene copiar la carpeta `data` de una instalación activa.
- **MySQL/MariaDB necesita inicializar sus tablas de sistema** si no copias su carpeta `data`.
- **Windows necesita los runtime de Visual C++** que usan PHP y PostgreSQL. En muchas PC ya están, pero no en todas.
- **El disco debe ser NTFS o exFAT** y con espacio suficiente. La copia completa de los tres programas puede superar los 700 MB.
- **No uses la Opción B para la entrega final** sin probarla antes en la computadora donde la vas a presentar.

Si quieres esta opción, se pueden preparar `INICIAR.bat` y `DETENER.bat` a medida, pero hay que probarlos en la otra PC y ajustar puertos y rutas.

---

## Lista de verificación antes de exponer

1. Apache y MySQL en verde; PostgreSQL iniciado.
2. `instalar.php` muestra ambos motores como disponibles.
3. Las 10 tablas se crearon en los dos motores.
4. Inicia sesión con `31249847 / lenin654321`.
5. Abre los seis módulos sin errores.
6. En **Carga Académica**, pulsa **Excel** y **PDF**: los dos archivos deben descargarse y abrir bien.
7. En **Recuperar clave**, la imagen del captcha debe verse y validarse correctamente.
8. Registra una práctica y confirma que aparece en MySQL y PostgreSQL.
9. Prueba el cierre por inactividad (2 minutos).
10. Elimina o protege `instalar.php`.
