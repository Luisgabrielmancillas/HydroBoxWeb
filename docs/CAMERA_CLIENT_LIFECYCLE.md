# Cámara: cerrar Desktop no apaga la fuente de vídeo

2026-10-23. Aclaración aceptada en Desktop DEC-090, dentro de #27/B.
Implementación local y probada, todavía no publicada ni aplicada al servidor.

Desktop es un viewer: salir de su cuenta/ventana solo termina su receptor WHEP
y grant de reproducción. La captura/publicación pertenece a Edge, no a Main.
Web/Mobile deben conservar sus grants autorizados, también con la misma cuenta.
No se requiere grabar vídeo permanentemente: sin viewers el servicio puede
esperar nueva demanda, pero abrir otro cliente no debe requerir abrir Desktop.

## Corrección del backend

El logout ya revocaba una familia de autenticación, pero adicionalmente cerraba
TODOS los grants de cámara del usuario. Ese cierre global interrumpía otros
clientes. Ahora cada grant API nuevo registra `auth_family_uuid` interno,
resuelto por el servidor desde el access token y ApiRefreshToken existentes.
No lo recibe del cliente, no lo expone ni vincula por email/device_name.

Logout/reuse/expiración del refresh revocan solo los grants de esa familia, en
la misma transacción. Rotar tokens no cambia la familia ni el ownership de vídeo.
Un Idempotency-Key previo no permite recuperar el secreto del grant desde otra
familia. El cierre explícito de playback sigue apuntando a un UUID. Cambio de
password, suspensión/baja y revocación global siguen cerrando todos los grants
de la cuenta; la independencia entre clientes no anula seguridad ni TTL/scopes.

SCADA con cookie mantiene su grant sin familia API. Un bearer persistente sin
familia emitida por HumanTokenService no puede crear nuevos grants API sin
ownership. Los límites de viewers configurados no cambian.

## Migration y límites de aceptación

Migration aditiva nullable/indexada, sin borrar ni reasignar registros previos.
Un grant antiguo sin familia no puede distinguirse de un grant de navegador:
NO se infiere el dueño. Antes de activar una actualización real hay que dejar
expirar/drenar los grants previos y reabrirlos con el código nuevo. La revocación
global sigue pudiendo retirarlos; no se promete cierre selectivo de grants
históricos sin ownership. Migration/rollback probados solo en DB efímeras;
aplicarlos en el servidor requiere autorización de deployment y respaldo.

Esto no acredita streaming físico: el runtime de cámara Edge sigue separado,
pero su entrada actual solo comprueba configuración/self-test, sin componer
todavía captura/WHIP productivo ni una unidad de servicio desplegada. También
deben verificarse renovación de grants/publicación, relay y permisos de cámara.
No afirmar continuidad real por pasar tests de API o por cerrar un receptor.

Aceptación pendiente: cerrar/matar Desktop con viewers Web/Mobile activos,
misma cuenta y cuentas diferentes; abrirlos con Desktop ausente desde el inicio;
expiración/renovación/revocación y reinicio Jetson. Servicio y red/relay deben
estar operativos: no se promete acceso remoto sin Internet ni ante pérdida de
alimentación. La cámara local offline de DEC-088 sigue siendo otro criterio
obligatorio de #27, no una excepción a la autenticación.

Verificación local:411 pruebas Laravel/3830 aserciones Windows y Linux;12
escenarios MariaDB/100 aserciones en ambas plataformas (incluye fresh/upgrade/
rollback de metadata y rechazo de petición retirada);20 tests JS de cámara/
estilos PASS. Ninguna migration real, contraseña real, cámara física o relay
desplegado se utilizó para estos resultados. Aplicar la migration antes de
activar esta versión del backend, no ejecutar código nuevo contra schema viejo.
