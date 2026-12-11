# Guía de Despliegue en Render (Plan Gratuito · MySQL + PostgreSQL)

Este proyecto está listo para desplegarse en **Render** usando el **Plan Gratuito (Free Tier)** con **ambas bases de datos activas** (**PostgreSQL + MySQL/MariaDB**) y replicación dual en cada operación `INSERT`, `UPDATE` y `DELETE`.

---

## Cómo funcionan las dos bases de datos en Render Gratis

Render ofrece **PostgreSQL administrado gratuito**, pero **no** ofrece un servicio MySQL administrado en su plan gratuito. Para que el sistema funcione en Render **100% gratis con un solo clic** y **sin perder datos**:

1. **PostgreSQL (Render Managed PostgreSQL · Free):**
   - Lo crea automáticamente `render.yaml` (`ubv-lab-postgres`) y conecta su `DATABASE_URL` con SSL (`sslmode=require`) al servicio web.
   - Es la fuente persistente principal en Render.
2. **MySQL / MariaDB (Modo dual inteligente):**
   - **Por defecto (1 clic, sin cuentas externas):** El contenedor Docker arranca un motor **MariaDB de baja memoria** en `127.0.0.1:3306`. Cada escritura de la aplicación se ejecuta en transacciones duales reales sobre **MySQL (MariaDB) + PostgreSQL**.
   - **Protección contra reinicios del Plan Gratuito:** Cuando Render duerme el contenedor tras 15 minutos de inactividad y vuelve a encenderlo, `scripts/bootstrap_db.php` detecta automáticamente los datos persistentes en **Render PostgreSQL**, recrea las 10 tablas en MariaDB y **sincroniza todos los registros e IDs (`AUTO_INCREMENT`)** antes de abrir el tráfico HTTP. Así no pierdes datos ni desincronizas las secuencias.
   - **Opcional (MySQL externo persistente, ej. Aiven Free MySQL o Clever Cloud):** Si en cualquier momento agregas `MYSQL_URL` (o `MYSQL_HOST`, `MYSQL_PORT`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`) y `MYSQL_SSL=true` en Render, el contenedor desactiva MariaDB local y usa directamente tu MySQL externo. *(Nota: usa MySQL 8 o MariaDB reales; evita TiDB Serverless porque sus IDs autoincrementales saltan de 30.000 en 30.000 y se desalinean con PostgreSQL).*

---

## Paso 1: Subir el proyecto a GitHub

Abre PowerShell dentro de la carpeta del proyecto (`C:\xampp\htdocs\UBV-Laboratorio-Portable`) y ejecuta:

```powershell
git init
git add .
git commit -m "Preparar UBV Laboratorio para despliegue en Render con MySQL y PostgreSQL"
git branch -M main
```

Crea un repositorio nuevo en [github.com](https://github.com/new) (por ejemplo `ubv-laboratorio`) y enlázalo:

```powershell
git remote add origin https://github.com/TU_USUARIO/ubv-laboratorio.git
git push -u origin main
```

---

## Paso 2: Desplegar en Render en 1 clic (Blueprint)

1. Inicia sesión en [dashboard.render.com](https://dashboard.render.com).
2. Pulsa **New +** → **Blueprint**.
3. Conecta tu repositorio de GitHub `ubv-laboratorio`.
4. Render leerá automáticamente el archivo `render.yaml` y te mostrará dos recursos en **Plan Free**:
   - Base de datos PostgreSQL: `ubv-lab-postgres`
   - Servicio web Docker: `ubv-lab-web`
5. Pulsa **Apply** (o **Deploy Blueprint**).
6. Espera 2–4 minutos mientras Render construye la imagen Docker (PHP 8.2 + Apache + extensiones `pdo_mysql` / `pdo_pgsql` + MariaDB) y ejecuta la inicialización automática de las 10 tablas.

---

## Paso 3: Verificar que ambos motores estén activos

1. Abre el endpoint de salud de tu servicio:
   ```
   https://TU-APP.onrender.com/health.php
   ```
   Debes ver una respuesta JSON como esta:
   ```json
   {
     "status": "ok",
     "service": "ubv-lab",
     "php": "8.2.x",
     "databases": {
       "mysql": { "ok": true, "mode": "embedded" },
       "pgsql": { "ok": true }
     },
     "both_online": true
   }
   ```
2. Abre la aplicación principal:
   ```
   https://TU-APP.onrender.com/login.php
   ```
3. Inicia sesión con las cuentas iniciales creadas automáticamente en ambos motores:

| Rol | Cédula | Contraseña | Respuesta de seguridad |
|-----|--------|------------|------------------------|
| Administrador | `31249847` | `lenin654321` | `Firulais` |
| Docente | `8855669932` | `12345678999` | `Maracaibo` |
| Estudiante | `33333333` | `123456` | `Azul` |
| Estudiante | `44444444` | `123456` | `Firulais` |

4. Entra al módulo **Cruces y Auditoría** → pulsa **Ver SQL** → cambia el motor de lectura entre **MySQL** y **PostgreSQL** y pulsa **Aplicar** para comprobar que ambos motores devuelven exactamente los mismos registros.

---

## Paso 4 (Opcional): Usar el instalador web protegido (`/instalar.php`)

Por seguridad, en producción `/instalar.php` exige el valor de la variable `INSTALL_TOKEN` (que Render genera automáticamente al crear el Blueprint):

1. En el panel de Render → `ubv-lab-web` → **Environment** → copia el valor de `INSTALL_TOKEN`.
2. Abre `https://TU-APP.onrender.com/instalar.php` e ingresa ese token.
3. Desde ahí puedes ver el diagnóstico de ambos motores o reinstalar los datos iniciales.
4. Si prefieres deshabilitar por completo `/instalar.php`, simplemente borra la variable `INSTALL_TOKEN` en Render (el instalador devolverá HTTP `403`).

---

## Opción alternativa: Conectar un MySQL externo gratuito (ej. Aiven)

Si prefieres que MySQL también viva en un servidor gestionado independiente:

1. Crea una base gratuita **MySQL** en [Aiven](https://aiven.io/) (plan Free, 1 GB) o **Clever Cloud**.
2. En el panel de Render → `ubv-lab-web` → **Environment**, configura:
   - `MYSQL_EMBEDDED` = `false`
   - `MYSQL_URL` = *(pega el Service URI `mysql://avnadmin:...@...aivencloud.com:.../defaultdb?ssl-mode=REQUIRED`)*
   - `MYSQL_SSL` = `true`
   - `MYSQL_SSL_VERIFY` = `false` *(o pega el certificado CA de Aiven en `MYSQL_SSL_CA_PEM` para verificación estricta)*
3. Guarda los cambios. Render redesplegará el servicio, apagará MariaDB local y sincronizará las 10 tablas hacia tu MySQL externo automáticamente.

---

## Consideraciones importantes del Plan Gratuito de Render

- **Reposo automático (spin-down):** El servicio web gratuito se duerme tras 15 minutos sin visitas; la primera petición después de dormir tarda ~20–40 segundos en despertar mientras arranca el contenedor y sincroniza MariaDB desde PostgreSQL.
- **Expiración de PostgreSQL Free (30 días):** Las bases de datos PostgreSQL gratuitas en Render vencen a los **30 días** desde su creación. Para proyectos de entrega académica alcanza de sobra, pero si necesitas mantenerlo activo más de 30 días, haz un respaldo (`pg_dump`) o actualiza la BD al plan pago básico de Render.
- **Compatibilidad local intacta:** El proyecto sigue funcionando sin cambios en Windows con **XAMPP + PostgreSQL 18** (`INICIAR_SISTEMA.bat` y `ubv-lab/config/Database.php` conservan sus credenciales locales por defecto cuando no existen variables de entorno).
