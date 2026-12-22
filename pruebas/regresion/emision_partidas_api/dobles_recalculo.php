<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PHPUnit\Framework\Assert;

final class fc_partida
{
    public function __construct(private readonly \PartidasPdoDoble $link)
    {
    }

    public function modifica_bd(array $registro, int $id): bool
    {
        Assert::assertTrue($this->link->inTransaction());
        Assert::assertSame(21, $id);
        $this->link->precioAplicado = $registro['valor_unitario'];
        return true;
    }
}

final class fc_traslado
{
    public function __construct(private readonly \PartidasPdoDoble $link)
    {
    }

    public function elimina_bd(int $id): bool
    {
        Assert::assertTrue($this->link->inTransaction());
        $this->link->cambiosImpuestos[] = "elimina traslado $id";
        return true;
    }

    public function alta_registro(array $registro): bool
    {
        Assert::assertTrue($this->link->inTransaction());
        Assert::assertSame(21, $registro['fc_partida_id']);
        $this->link->cambiosImpuestos[] = 'alta traslado ' . $registro['cat_sat_factor_id'];
        return true;
    }
}

final class fc_retenido
{
    public function __construct(private readonly \PartidasPdoDoble $link)
    {
    }

    public function alta_registro(array $registro): bool
    {
        Assert::assertTrue($this->link->inTransaction());
        Assert::assertSame(21, $registro['fc_partida_id']);
        $this->link->cambiosImpuestos[] = 'alta retencion ' . $registro['cat_sat_factor_id'];
        return true;
    }
}
