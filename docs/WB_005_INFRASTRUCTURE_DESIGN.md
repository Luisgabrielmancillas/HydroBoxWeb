# WB-005 — Infraestructura reproducible del servidor universidad

Actualizado: 2026-09-07

Estado: **DESIGN COMPLETE / IMPLEMENTATION AND DEPLOYMENT PENDING**

Este documento define la topología y los controles mínimos para alojar Web,
API, MariaDB y MQTT. No acredita acceso al servidor, DNS, certificados,
backups, deployment ni operación real.

## 1. Datos que deben confirmar Universidad/operaciones

No se deben inventar ni incorporar credenciales al repositorio:

- distribución, versión, arquitectura CPU, RAM, disco y política de parches;
- FQDN públicos, DNS, proxy/WAF institucional y método de emisión TLS;
- puertos entrantes permitidos y origen de los dispositivos Edge;
- runtime autorizado (Docker Compose, Podman u otro) y usuario de servicio;
- almacenamiento persistente, cifrado en reposo y destino externo de backups;
- RPO, RTO, retención, responsables, ventana de mantenimiento y escalamiento;
- correo/webhook institucional para alertas y política de logs/datos personales.

Hasta confirmar estos datos, cualquier manifest será de laboratorio y no de
producción. La elección del runtime permanece **PROPOSED**.

## 2. Entornos y promociones

| Entorno | Datos | Entrada | Propósito |
|---|---|---|---|
| Local/CI | sintéticos y efímeros | loopback | tests, lint, build y validación de manifests |
| Staging | no productivos | FQDN separado | migrations, restore drill y smoke tests |
| Producción | reales | FQDN productivo | operación autorizada |

No compartir bases, volúmenes, claves, client IDs MQTT ni cookies entre
entornos. Un artefacto inmutable se construye una vez y se promueve por digest;
la configuración y los secretos se inyectan en cada entorno.

## 3. Topología objetivo

```mermaid
flowchart LR
    C[Web / Mobile / Desktop] -->|HTTPS 443| RP[Reverse proxy / TLS]
    E[Jetson Edge] -->|MQTTS 8883| MQ[MQTT broker]
    E -->|HTTPS 443 sync/API| RP
    RP -->|HTTP red privada| APP[Laravel Web + API]
    APP --> W[Queue worker]
    APP --> S[Scheduler]
    APP -->|3306 privada| DB[(MariaDB)]
    W --> DB
    S --> DB
    APP -->|MQTT red privada| MQ
    DB --> B[Backup job]
    MQ --> B
    APP --> L[Logs / métricas]
    MQ --> L
    DB --> L
```

Redes lógicas:

- `public`: solo reverse proxy; 443 público. Puerto 80 únicamente para redirect
  o challenge aprobado.
- `application`: proxy, aplicación, worker y scheduler; sin acceso entrante
  directo desde Internet.
- `data`: aplicación/worker/scheduler, MariaDB y broker. MariaDB nunca publica
  3306 al host o Internet.
- MQTT externo usa 8883/TLS y ACL. El listener 1883, si existe, queda solo en
  red privada y no se anuncia a clientes remotos.

El proceso HTTP, worker y scheduler usan la misma imagen versionada, pero roles
separados. Solo una instancia ejecuta el scheduler. No se ejecutan migrations
automáticamente al arrancar cada réplica.

## 4. Servicios y persistencia

| Servicio | Estado/volumen | Health mínimo | Política |
|---|---|---|---|
| Reverse proxy | certificados/config | HTTPS local | TLS moderno, headers, límites y logs sin secretos |
| Laravel HTTP | `storage/` cuando aplique | liveness + readiness DB | usuario no root, filesystem read-only salvo paths necesarios |
| Queue worker | sin endpoint público | proceso + cola/failed jobs | timeout, retry y shutdown ordenado |
| Scheduler | lock/DB | última ejecución | singleton y tareas idempotentes |
| MariaDB | data dir | `mariadb-admin ping` + query | 10.6 compatible, red privada y mínimo privilegio |
| MQTT broker | persistence + ACL | conexión autenticada | anonymous=false, TLS externo, ACL por identidad |
| Backup | staging cifrado temporal | último backup/restore | copia fuera del host y checksum |

Core v4 pertenece a `Desktop/database/`; Laravel lo consume por la conexión
`hydrobox_core`. El esquema Web legacy y las tablas propias de API usan la
conexión `DB_*`. Ningún cliente accede directamente a MariaDB.

## 5. Identidades y secretos

Identidades DB separadas:

- `web_runtime`: permisos mínimos sobre esquema Web;
- `core_api_runtime`: SELECT/INSERT/UPDATE requeridos sobre Core, sin DDL;
- `migration_operator`: DDL temporalmente durante una ventana aprobada;
- `backup_operator`: permisos de backup, sin uso por la aplicación.

Identidades MQTT separadas por dispositivo Edge y por servicio. La API publica
solo topics de comandos autorizados; cada Edge consume su namespace y publica
telemetría/estado propios. Wildcards globales y usuarios compartidos quedan
prohibidos. Topics/payloads definitivos pertenecen a HD-012/WB-007.

Secretos fuera de imágenes, Git y logs. El mecanismo concreto puede ser secret
store institucional o archivos root-only montados; debe soportar bootstrap,
rotación, revocación y auditoría. `.env` es solo mecanismo local, nunca artefacto
distribuible ni backup en claro.

## 6. TLS, firewall y headers

- HTTPS obligatorio; cookies `Secure`, `HttpOnly` y `SameSite` según el flujo.
- MQTTS obligatorio para Edge remoto; verificar CA y hostname, sin
  `insecure=true`.
- Deny-by-default. Entrada esperada: 443 desde clientes y 8883 solo desde redes
  Edge aprobadas; SSH limitado a administración institucional.
- 3306, HTTP de aplicación, métricas y listeners internos no se publican.
- Egress se limita a DNS/NTP, repositorio/registry aprobados, correo/alertas y
  destino de backup según necesidad documentada.
- Proxy aplica tamaño/timeout/rate limit coherente con API; nunca convierte un
  timeout de comando en ACK físico.

## 7. Backup, restore y disaster recovery

Política inicial **PROPOSED**, pendiente de RPO/RTO institucional:

1. backup lógico diario de ambos esquemas y binlogs/estrategia incremental si
   el RPO lo exige;
2. copia cifrada fuera del host, retención por generaciones y acceso separado;
3. backup de persistencia/ACL MQTT y archivos de aplicación necesarios;
4. checksum, inventario de versión Core/Web y reporte de éxito/fallo;
5. restore drill periódico en entorno aislado, seguido de schema checks, tests
   de lectura y reconciliación sin publicar comandos;
6. eliminación segura del staging temporal tras verificar la copia.

Un backup no se considera válido hasta completar al menos un restore drill.
Ver `docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md`.

## 8. Observabilidad y alertas

Logs estructurados a stdout/stderr con request/correlation ID y redacción de
passwords, tokens, cookies y payloads sensibles. Rotación/retención ocurre en la
plataforma. Métricas mínimas: disponibilidad/latencia/error HTTP, cola, jobs
fallidos, scheduler, conexiones MQTT, auth/ACL failures, DB capacity/latency,
disco, expiración TLS y antigüedad de backup.

Alertar por: health degradado, error rate, cola atrasada, DB/disco críticos,
broker inaccesible, certificado próximo a expirar, backup/restore fallido y
Edge stale. Los umbrales definitivos pertenecen a observabilidad/operación.

## 9. Pipeline reproducible

1. CI valida Composer/npm locks, PHP, tests, OpenAPI y build Vite.
2. Construye imagen no-root con versión/hash y dependencias desde locks.
3. Escanea dependencias/imagen y genera SBOM; fallos críticos bloquean promoción.
4. Firma/publica por digest en registry aprobado.
5. Staging inyecta secretos externos, ejecuta migrations explícitas, smoke tests
   y restore drill cuando corresponda.
6. Producción requiere aprobación, backup previo, migration plan, health gate y
   rollback probado. No se despliega desde una laptop sin trazabilidad.

## 10. Threat model resumido

| Riesgo | Control requerido | Riesgo residual |
|---|---|---|
| DB expuesta/exfiltración | red privada, mínimo privilegio, TLS interno si cruza host | compromiso del host |
| Suplantación Edge | identidad por dispositivo, TLS, ACL, revocación | robo de credencial hasta revocar |
| Replay/duplicado | UUID, idempotencia, expiry, inbox/outbox | conflictos offline requieren HD-012 |
| Fake ACK | lifecycle separado; solo evidencia Edge/Arduino | transporte real pendiente |
| Secretos en Git/logs | secret store/mount, redacción y scans | error operativo humano |
| Supply chain | locks, digest, SBOM, scan y firma | vulnerabilidad desconocida |
| Pérdida/ransomware | backup cifrado off-host + restore drill | RPO/RTO sin confirmar |
| Abuso API/MQTT | authz, rate limit, ACL, auditoría | tuning pendiente de carga real |

## 11. Gates y criterio de handoff

Antes de implementar manifests productivos deben resolverse los datos de la
sección 1. Antes de deployment real se requiere autorización explícita, acceso
institucional, DNS/TLS, secretos, backup destino y rollback. WB-005 no autoriza
WB-007, retiro de API/MQTT legacy ni cambio incompatible de contratos.
