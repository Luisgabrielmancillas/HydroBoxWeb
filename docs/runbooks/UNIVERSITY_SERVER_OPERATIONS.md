# Runbook — servidor universidad (diseño)

Estado: **PLANNED / NO DEPLOYMENT EXECUTED** — 2026-09-07

Los nombres entre `<...>` son parámetros, no valores reales. Los comandos
exactos dependen del runtime autorizado por Universidad.

## Preflight

1. Confirmar ticket/aprobación, operador, ventana, versión/digest y rollback.
2. Confirmar espacio, reloj/NTP, DNS, certificado, firewall y health vigente.
3. Verificar que secretos existan en el store externo y no imprimirlos.
4. Verificar último backup y restore drill; crear backup previo a migrations.
5. Comparar migrations/DDL con versiones Web y Core esperadas.

## Deploy / upgrade

1. Poner el artefacto por digest en staging y validar configuración renderizada
   sin mostrar secretos.
2. Ejecutar migrations una sola vez con `migration_operator`; nunca en cada
   réplica. Core usa exclusivamente scripts versionados de Desktop.
3. Arrancar/actualizar HTTP, worker y scheduler; garantizar scheduler singleton.
4. Validar HTTPS, readiness, DB privada, auth, rutas API no destructivas, cola y
   broker autenticado. No publicar un comando físico de prueba.
5. Promover tráfico gradualmente y observar errores/latencia/recursos.
6. Registrar hash, digest, migrations, operador, timestamps y resultado.

## Rollback

1. Detener promoción y retirar la versión nueva del proxy.
2. Volver al digest anterior. No revertir schema automáticamente si perdería
   datos; seguir el plan de compatibilidad de la migration.
3. Si hay corrupción confirmada, aislar escrituras y ejecutar recovery aprobado.
4. Validar health y registrar incidente/decisión. No ocultar estados parciales.

## Backup

1. Crear snapshot lógico consistente de esquema Web y Core con herramienta
   compatible, identidad de backup y cifrado.
2. Guardar manifiesto: versión, timestamp UTC, schema versions, checksum y tamaño.
3. Copiar fuera del host y verificar checksum en destino.
4. Capturar ACL/config/persistencia MQTT y archivos requeridos, nunca `.env` en
   claro.
5. Alertar ante fallo y eliminar staging temporal solo tras confirmar destino.

## Restore drill aislado

1. Crear red/DB temporal sin rutas a producción ni broker productivo.
2. Restaurar copia, validar checksum y ejecutar schema/integrity checks.
3. Arrancar una API aislada en modo seguro y probar lecturas/autorización.
4. Confirmar que no se publicaron comandos, MQTT ni notificaciones externas.
5. Medir tiempo real, documentar pérdida máxima observada y destruir únicamente
   el entorno temporal validado.

## Incidente / disaster recovery

1. Preservar evidencia y revocar credenciales comprometidas.
2. Aislar servicio afectado; mantener DB/MQTT fuera de exposición pública.
3. Seleccionar último backup verificado y entorno de recuperación aprobado.
4. Restaurar, rotar secretos/dispositivos, validar consistencia y reabrir tráfico
   por etapas.
5. Registrar timeline, impacto, RPO/RTO observado y acciones preventivas.

## Verificación periódica

- diario: health, jobs fallidos, disco, backup y certificados;
- semanal: parches/vulnerabilidades, ACL/usuarios y tendencias de capacidad;
- periódico según política: restore drill, rotación/revocación y prueba rollback;
- tras cada cambio: diff de configuración, smoke tests y actualización del
  inventario operativo.
