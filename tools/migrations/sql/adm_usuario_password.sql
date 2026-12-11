-- Aplicar antes del código que guarda hashes Argon2id.
ALTER TABLE adm_usuario MODIFY COLUMN password VARCHAR(255) NOT NULL;
