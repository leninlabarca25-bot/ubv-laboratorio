/* ==================================================================
   UBV · Laboratorio de Programación
   Comportamientos generales:
   - Cierre silencioso de sesión tras 120 s de inactividad.
   - Validación y bloqueo de caracteres en tiempo real.
   - Confirmaciones, vista previa de color y alertas.
   ================================================================== */
(function () {
    'use strict';

    /* ------------------------------------------------------------------
     * Cierre silencioso por inactividad (sin reloj en pantalla).
     * El servidor valida además el timestamp de la sesión.
     * ------------------------------------------------------------------ */
    var esApp = document.body && document.body.getAttribute('data-app') === '1';

    if (esApp) {
        var LIMITE = 120000;      // 120 segundos
        var ultimaActividad = Date.now();
        var ultimoLatido = 0;
        var redirigiendo = false;

        function salirPorInactividad() {
            if (redirigiendo) {
                return;
            }
            redirigiendo = true;
            window.location.href = 'logout.php?expirado=1';
        }

        function latir() {
            var ahora = Date.now();
            if (ahora - ultimoLatido < 30000) {
                return;
            }
            ultimoLatido = ahora;
            fetch('heartbeat.php', {
                headers: { 'X-Requested-With': 'fetch' },
                cache: 'no-store'
            }).then(function (respuesta) {
                if (respuesta.status === 401) {
                    window.location.href = 'login.php?expirado=1';
                }
            }).catch(function () {
                /* Sin conexión: el servidor volverá a validar al navegar. */
            });
        }

        function registrarActividad() {
            ultimaActividad = Date.now();
            latir();
        }

        ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart'].forEach(function (evento) {
            document.addEventListener(evento, registrarActividad, { passive: true });
        });
        window.addEventListener('focus', registrarActividad);

        window.setInterval(function () {
            if (Date.now() - ultimaActividad >= LIMITE) {
                salirPorInactividad();
            }
        }, 5000);
    }

    /* ------------------------------------------------------------------
     * Validación en vivo: longitud y caracteres permitidos.
     * ------------------------------------------------------------------ */
    var reglas = {
        cedula: function (valor) {
            return valor.replace(/\D/g, '').slice(0, 10);
        },
        telefono: function (valor) {
            return valor.replace(/[^0-9-]/g, '').slice(0, 12);
        },
        nombre: function (valor) {
            return valor.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s'.-]/g, '').slice(0, 60);
        },
        correo: function (valor) {
            return valor.replace(/\s/g, '').slice(0, 120);
        },
        codigo: function (valor) {
            return valor.toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 20);
        },
        clave: function (valor) {
            return valor.replace(/\s/g, '').slice(0, 60);
        }
    };

    document.querySelectorAll('[data-rule]').forEach(function (campo) {
        var regla = reglas[campo.getAttribute('data-rule')];
        if (!regla) {
            return;
        }
        var aplicar = function () {
            var limpio = regla(campo.value);
            if (campo.maxLength > 0 && limpio.length > campo.maxLength) {
                limpio = limpio.slice(0, campo.maxLength);
            }
            if (limpio !== campo.value) {
                campo.value = limpio;
            }
        };
        campo.addEventListener('input', aplicar);
        campo.addEventListener('blur', aplicar);
    });

    /* ------------------------------------------------------------------
     * Mostrar / ocultar contraseña.
     * ------------------------------------------------------------------ */
    document.querySelectorAll('[data-toggle-pass]').forEach(function (boton) {
        var selector = boton.getAttribute('data-toggle-pass');
        var campo = document.querySelector(selector);
        if (!campo) {
            return;
        }
        boton.addEventListener('click', function () {
            var oculto = campo.type === 'password';
            campo.type = oculto ? 'text' : 'password';
            boton.innerHTML = oculto
                ? '<i class="bi bi-eye-slash"></i>'
                : '<i class="bi bi-eye"></i>';
        });
    });

    /* ------------------------------------------------------------------
     * Confirmación de eliminación.
     * ------------------------------------------------------------------ */
    document.querySelectorAll('form[data-confirm]').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            var mensaje = formulario.getAttribute('data-confirm') ||
                '¿Confirma que desea eliminar este registro?';
            if (!window.confirm(mensaje)) {
                evento.preventDefault();
            }
        });
    });

    /* ------------------------------------------------------------------
     * Vista previa del color principal.
     * ------------------------------------------------------------------ */
    document.querySelectorAll('[data-color-input]').forEach(function (entrada) {
        entrada.addEventListener('input', function () {
            document.documentElement.style.setProperty('--primary-color', entrada.value);
        });
    });

    /* ------------------------------------------------------------------
     * Alertas auto-ocultables.
     * ------------------------------------------------------------------ */
    document.querySelectorAll('.app-alert').forEach(function (alerta) {
        window.setTimeout(function () {
            if (window.bootstrap && bootstrap.Alert) {
                bootstrap.Alert.getOrCreateInstance(alerta).close();
            }
        }, 7000);
    });

    /* ------------------------------------------------------------------
     * Tooltips.
     * ------------------------------------------------------------------ */
    if (window.bootstrap) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (elemento) {
            new bootstrap.Tooltip(elemento);
        });
    }
})();
