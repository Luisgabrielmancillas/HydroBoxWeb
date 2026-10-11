# CAM-03 — frontera media Web, primer corte de WB-009

2026-10-10. **Implementado y verificado localmente, sin publicación ni media
física.** Forma parte del hardening previo al piloto, no reabre WB-008 ni cambia
contratos API v1, roles/scopes, tablas, principal UUID o TTL del servidor.

## Corrección

SCADA recibía un Location WHEP arbitrario y lo usaba en DELETE con el grant.
Se valida ahora HTTPS, mismo origen efectivo del relay configurado y ausencia
de userinfo/query/fragment/controles/backslash, antes de cualquier envío del
bearer. POST y DELETE media usan redirect:error, credentials:omit,
referrerPolicy:no-referrer, no-store, token acotado y timeout 10 s. El SDP
se lee por stream con límite 64 KiB/deadline y se exige 201/application-sdp;
no se acepta un 200 genérico ni HTML.

El origen permitido proviene de configuración del servidor, no del Location
ni de una URL arbitraria de respuesta. `CameraRelayOrigin` también rechaza
config insegura antes de que la API emita un grant. Retorna el mismo error 503
camera.unavailable existente, no un nuevo contrato. No se revela signing_key.

La CSP de **solo scada.index** limita connect-src a self + relay HTTPS validado.
Otras páginas (incluido Chatify Web autenticado) conservan su política existente.
Vite HMR solo puede añadir el origen explícito del hot file validado cuando
APP_ENV es local; no se permiten esos orígenes en producción por esa excepción.
Un origen ausente/inválido no se convierte en wildcard https: o *.

## Lifecycle y presentación

Generación de conexión y cleanup de sesiones/recursos tardíos al salir de la
página. Un POST recibido después de close no restaura peer/token/video; un
recurso tardío válido se cierra únicamente dentro del origen autorizado.
Se limpia el listener ICE tanto por éxito como por timeout. El TTL detiene
reproducción y un fallo permite reconectar. La señal de track **no** enciende
LIVE: se espera el evento playing del video; no simula frames físicos.

El cierre remoto sigue best-effort; no se promete revocación confirmada durante
una caída. Los límites de requests/readers no sustituyen capacidad, firewall,
validación del relay ni una prueba WebRTC real. No hubo configuración de servidor,
cámara, Jetson, broker, credenciales reales o migración de DB persistente.

## Pruebas

- 223 pruebas Laravel/Pest, 2440 assertions, SQLite en memoria. Incluyen origen
  CSP, config adversarial, aislamiento de otras rutas/HMR, API camera existente,
  scope/sitio/ownership y ausencia de grants para config rechazada.
- 13 pruebas Node, incluidas guardas de URL/headers/timeout/SDP y evaluación del
  **script SCADA real** con DOM/peer/fetch sintéticos: Location adversarial,
  señal track vs playing, cierre antes de respuesta API y durante WHEP POST.
- Vite build OK, sin cambio composer.lock/package-lock.json. Los assets
  public/build ya estaban versionados; el nuevo manifest/bundle se mantienen
  coherentes con el source, sin un manifest que apunte a un archivo ausente.
- Las pruebas de Node están añadidas al verificador local y al job frontend
  de CI. La CI remota de este corte todavía necesita push autorizado.

## Siguiente frontera

Mobile mantiene su CSP relay-only previa, pero aún necesita su guarda propia de
Location/redirect/cleanup y pruebas adversariales. Este corte no afirma haber
corregido Android, WebView físico, NAT/TURN, PKI o cámara real. El piloto y Desktop
#27/Web #10/Mobile #10 permanecen abiertos hasta el resto de criterios.
