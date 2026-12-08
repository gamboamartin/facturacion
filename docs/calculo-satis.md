# Cálculo mediante Satis

Entrega del 8 de diciembre de 2026. `gamboa.martin/calculo` conserva **v5.0.0**, referencia `fa910c793b040fa9af0c038a0f80d33e2cd89bf4`. La migración modifica referencias de distribución y acceso al repositorio privado; no modifica la biblioteca ni su API. Todas las versiones y sus referencias deben conservarse en Satis sin reemplazar artefactos publicados ni mover tags.

El despliegue autorizado corresponde únicamente a **facturacion.ivitec.mx**. Publicar versiones no autoriza actualizar manifests, locks, permisos, diseños ni configuraciones de otras interfaces. Composer requiere declarar este nombre en el `only` del repositorio Satis canonical de la raíz; los repositorios de dependencias no se heredan. Credenciales fuera de Git, TLS y protecciones de Composer vigentes.

La suite `pruebas/calculo_satis/ejecutar.py` acredita 34 contratos de fechas, meses, restas, edad, rangos y errores, más dos escenarios reales del constructor en procesos separados. Verifica cuatro fuentes por SHA256, la superficie pública y el aislamiento, sin BD/red/PAC/configuración privada. Los comportamientos históricos y sus límites se documentan en su README; no se normalizan resultados para esta migración.

El constructor con error previo termina desde su dependencia `validacion`, conducta caracterizada conservando el dump íntegro en evidencia privada. Un resultado verde de contratos no certifica el acceso a Satis, todas sus versiones, procedencia/checksum del ZIP, persistencia, login ni despliegue. Esas verificaciones y la batería registrada completa son independientes y obligatorias para concluir la entrega.

La reversa debe conservar el manifiesto y lock anteriores, el vendor/artefactos probados y el release anterior de Satis. La recuperación debe mantener la versión y referencia exactas, permisos y configuración de IVITEC; nunca depender de un nuevo acceso público a GitHub o Packagist después de privatizar el paquete.
