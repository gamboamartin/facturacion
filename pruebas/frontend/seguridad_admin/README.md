# Administración de accesos

`python3 pruebas/frontend/seguridad_admin/probar_seguridad.py` renderiza las vistas reales con DTO ficticio y ejecuta 43 comprobaciones de interacción en Chromium. No utiliza base de datos, cuentas reales ni servicios externos. Las solicitudes POST se interceptan y se verifica el contrato de deltas y confirmación.

Cubre el catálogo y estado inicial, acceso crítico, escape de etiquetas, búsqueda, marcado visible, conservación de ocultos y selección, filtros, previsualización de altas/retiros e impacto, cierre por teclado, descarte, delta mínimo, CSRF, modo consulta, contraseña vacía y hash ausente, generación segura y visibilidad, perfil seleccionado y resumen, enlaces, modificación sin contraseña, almacenamiento vacío y adaptación móvil.

Incluye entradas desde listas de usuarios y perfiles, sus tres pasos, CTA de creación y fallback nativo al desactivar la función. Las tablas del fixture son un doble de la inclusión nativa; no reemplazan una prueba integrada de DataTables.

La captura se guarda en `pruebas/resultados/seguridad-admin-ui/usuario-movil.png`. La autorización y persistencia corresponden a las suites de backend; esta prueba no las sustituye.

El catálogo amplio contiene 3,005 acciones; comprueba búsqueda, selección y preview. Guarda mediciones locales de carga y búsqueda en `rendimiento.json`, sin umbrales de tiempo dependientes del equipo.
