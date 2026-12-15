<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Timbrado bloqueado | Facturación</title>
    <link rel="stylesheet" href="vendor/gamboa.martin/template_1/assets/libraries/bootstrap/dist/css/bootstrap.min.css">
</head>
<body>
<main class="container">
    <h1>Timbrado bloqueado</h1>
    <dl class="alert alert-warning">
        <dt>Folio de la factura</dt>
        <dd><?= $escapar($folio) ?></dd>
        <dt>Motivo</dt>
        <dd><?= $escapar($motivo) ?></dd>
    </dl>
    <a class="btn btn-primary" href="<?= $escapar($regreso) ?>">Volver a Facturas</a>
</main>
</body>
</html>
