# Revisión local de Web para presentación — 2026-10-25

El usuario pausa Desktop #27 para revisar las tres aplicaciones. Este bloque
actualiza las bases locales y corrige Web; no publica ni despliega cambios.

## Base local

- Se inició el contenedor DEV existente `hydrobox-mariadb-dev` y se respaldaron
  Core MariaDB y SQLite de autenticación antes de modificar sus esquemas.
- Core subió de 7 a 10 mediante los SQL canónicos 008, 009 y 010 de Desktop.
- SQLite pasó de 27 a 31 migraciones Laravel: sesiones de cámara, perfil personal,
  creación de cuentas y familia de autenticación de cámara.
- Conteos de todas las tablas existentes conservados, excepto los historiales
  de migraciones/versiones. No se ejecutó fresh/reset/seed ni cambio de cuentas.
- Respaldos privados fuera de los repositorios en el workspace:
  `.artifacts/web-presentation-20261025/`. No versionar sus datos.

## Traducción retirada

Se eliminaron los selectores de idioma, el traductor del layout con observador
del DOM y caché, la selección de locale en sesión, el endpoint `/traducir`, su
controlador y los paquetes exclusivos de traducción. Composer retiró doce
paquetes sin actualizar las versiones de los demás. Las funciones internas de
idioma de Laravel permanecen disponibles para sus mensajes normales.

El antiguo POST devuelve 405 por el fallback GET existente; no registra ruta
de traducción ni llama a proveedores externos. Regresión probada como invitado
y como usuario autenticado.

## Navegación y tema

Se reprodujo el recorte de tema/perfil a 1024px: la navegación de escritorio
entraba desde 640px y excedía el ancho disponible. Ahora utiliza menú compacto
hasta el breakpoint xl, conserva el tema en la cabecera y limita el nombre de
usuario. En escritorio, Perfil y Cerrar sesión siguen en el desplegable.

El tema admite inicialización después de DOMContentLoaded y mantiene ambos
controles sincronizados; un fallo de almacenamiento no impide cambiarlo.
Cerrar sesión usa un botón submit y el formulario POST con CSRF existente.

## Verificación

- Laravel: **608 pruebas, 4929 aserciones, todas correctas**, bases temporales.
- Frontend: **20 pruebas correctas** (13 cámara y 7 estilos).
- Vite build, Composer validate/audit, Pint de PHP modificado y diff check: PASS.
- Navegador a 390, 1024 y 1366px, render real de Blade/SCADA con usuario sintético
  no persistido: cambio de tema, persistencia tras recarga, menú, enlace Perfil
  y envío POST de logout correctos. El servidor temporal interceptó Perfil y
  logout para no alterar ninguna cuenta/sesión real; sus handlers reales quedan
  cubiertos por la suite Laravel. Sin órdenes físicas ni permisos de cámara.
- Se actualizaron también los assets versionados en `public/build` para Herd.

Las capturas y resultados de las pruebas están junto a los respaldos privados,
fuera del repositorio. La revisión global del usuario y cualquier push quedan
pendientes; #27 permanece pausada.
