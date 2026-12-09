# Contratos de `gamboa.martin/encripta` v6.8.0

Referencia `7521e894206fb55b8bd651e80ccebb2ad80bb740`. Migración exclusivamente de distribución a Satis, conservando código, algoritmo, parámetros, hashes y formatos existentes.

```sh
FUENTE_VENDOR=/ruta/absoluta/vendor python3 pruebas/encripta_satis/ejecutar.py
```

Se ejecutan 25 contratos y cuatro constructores aislados: **29 casos**. Cargador Composer restringido a cuatro fuentes reales con hashes exactos, sin autoload global. El constructor requiere siempre `config\generales`, incluso con parámetros explícitos: la única sustitución es `config_sintetica.php`, fixture público identificado por Reflection. Nunca se carga configuración privada, BD, red, sesión persistente ni PAC. PHP arranca sin INI con mbstring y OpenSSL integrado; funciones de red y procesos están bloqueadas.

Las claves/IV del fixture son cadenas públicas ficticias. Los dos vectores AES-256-CBC (vacío y texto) se calcularon independientemente con Python cryptography/AES y padding PKCS7 antes de ejecutar; la batería compara ciphertext exacto y descifrado, además de roundtrip Unicode/binario/bloques. No lee ni recifra datos de usuarios. La evidencia del constructor es privada 0700/0600 y puede contener únicamente esos datos sintéticos.

Se caracterizan también modo deshabilitado, prioridad de parámetros explícitos/fallback, MD5, ciphertext inválido y conservación del estado de error. Los constructores con configuración faltante o error previo imprimen errores y terminan mediante `die`/`exit` históricos: el runner exige ausencia del marcador final, mensajes y hashes reales; nunca interpreta por sí solo un exit cero como éxito.

Los IV fijos y MD5 existentes se preservan para compatibilidad; esta migración no es una actualización criptográfica ni una auditoría de seguridad. Los errores heredados pueden incluir el dato recibido, por lo que las pruebas usan exclusivamente valores ficticios y no imprimen dumps en la salida principal. No se cambian contratos para normalizar ese comportamiento. La publicación privada no retira copias previamente descargadas ni sustituye la custodia de claves.

Ante fallos, detener integración y discutirlos antes de modificar expectativas. El resultado no certifica todas las versiones históricas, consumidores, procedencia de los ZIP Satis ni despliegue; esas verificaciones y la batería completa son independientes. Despliegue autorizado únicamente en IVITEC, conservando configuración y datos cifrados.
