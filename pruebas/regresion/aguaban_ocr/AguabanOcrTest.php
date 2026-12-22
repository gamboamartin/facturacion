<?php
declare(strict_types=1);

use gamboamartin\facturacion\controllers\_aguaban_medicion_http;
use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_aguaban_ocr;
use gamboamartin\facturacion\models\_aguaban_ocr_openai;
use PHPUnit\Framework\TestCase;

final class AguabanOcrTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['orm/_aguaban_ocr.php', 'orm/_aguaban_ocr_openai.php', 'orm/_aguaban_medicion.php', 'controllers/_aguaban_medicion_http.php'] as $ruta) {
            require_once RAIZ_REPOSITORIO_PRUEBAS.'/'.$ruta;
        }
    }

    public function testFormatoUsaElAnchoYLosDecimalesDelMedidor(): void
    {
        self::assertSame('0012.34', _aguaban_ocr::normalizar('001234', 6, 2));
        self::assertSame('0012.34', _aguaban_ocr::normalizar('0012,34', 6, 2));
        self::assertSame('001234', _aguaban_ocr::normalizar('001234', 6, 0));
        self::assertNull(_aguaban_ocr::normalizar('01234', 6, 2));
        self::assertNull(_aguaban_ocr::normalizar('001.234', 6, 2));
        self::assertNull(_aguaban_ocr::normalizar('00I234', 6, 2));
    }

    public function testRevisorDesactivadoSeIgnoraInclusoSiElMotorLoDevuelve(): void
    {
        $resultado = $this->sugerencia('001234', '991234', revisar: false);
        self::assertSame('sugerida', $resultado['estado']);
        self::assertFalse($resultado['revision_ia']);
        self::assertSame('0012.34', $resultado['lectura']);
        self::assertSame(['principal'], array_column($resultado['candidatos'], 'origen'));
    }

    public function testDoblePasadaCoincidenteSugiereYDiscrepanteNoPrecarga(): void
    {
        $coincide = $this->sugerencia('001234', '0012.34');
        self::assertSame('coincide', $coincide['estado']);
        self::assertSame('0012.34', $coincide['lectura']);
        $difiere = $this->sugerencia('001234', '001235');
        self::assertSame('revisar', $difiere['estado']);
        self::assertNull($difiere['lectura']);
        self::assertSame(['0012.34', '0012.35'], array_column($difiere['candidatos'], 'lectura'));
    }

    public function testRevisionSinConfianzaUsaLaPoliticaConfigurada(): void
    {
        $obligatoria = $this->sugerencia('001234', '001234', confianza: 0.5);
        self::assertNull($obligatoria['lectura']);
        $opcional = $this->sugerencia('001234', '001234', confianza: 0.5, obligatoria: false);
        self::assertSame('0012.34', $opcional['lectura']);
        $opcionalDifiere = $this->sugerencia('001234', '001235', confianza: 0.5, obligatoria: false);
        self::assertNull($opcionalDifiere['lectura']);
    }

    public function testOcrTieneUnaRutaPostSeparadaDeGuardar(): void
    {
        self::assertSame(['ocr', [], 48, 0], _aguaban_medicion_http::resolver('/api/v1/aguaban/puntos/48/ocr', 'POST'));
        self::assertSame(['registrar_lectura', [], 48, 0],
            _aguaban_medicion_http::resolver('/api/v1/aguaban/puntos/48/lecturas', 'POST'));
    }

    public function testInterruptoresDeLecturaYRevisionSonIndependientes(): void
    {
        $ocr = getenv('AGUABAN_OCR_ENABLED');
        $revision = getenv('AGUABAN_OCR_REVIEW_ENABLED');
        try {
            putenv('AGUABAN_OCR_ENABLED=1');
            putenv('AGUABAN_OCR_REVIEW_ENABLED=0');
            self::assertTrue(_aguaban_ocr::opciones()['habilitado']);
            self::assertFalse(_aguaban_ocr::opciones()['revision_ia']);
            putenv('AGUABAN_OCR_REVIEW_ENABLED=1');
            self::assertTrue(_aguaban_ocr::opciones()['revision_ia']);
        } finally {
            putenv($ocr === false ? 'AGUABAN_OCR_ENABLED' : 'AGUABAN_OCR_ENABLED='.$ocr);
            putenv($revision === false ? 'AGUABAN_OCR_REVIEW_ENABLED' : 'AGUABAN_OCR_REVIEW_ENABLED='.$revision);
        }
    }

    public function testOpenAiCoincidenteYDiscrepanteDistinguenConfirmacionDeSugerencia(): void
    {
        $ocr = ['candidatos' => [['origen' => 'principal', 'texto' => '001234', 'confianza' => 0.95]]];
        $coincide = _aguaban_ocr::contrastar_openai($ocr, '001234', 6, 2, 0.85, true, 0.97);
        self::assertSame('coincide', $coincide['estado']);
        self::assertSame('0012.34', $coincide['lectura']);
        $difiere = _aguaban_ocr::contrastar_openai($ocr, '001238', 6, 2, 0.85, true, 0.97);
        self::assertSame('discrepancia', $difiere['estado']);
        self::assertSame('0012.38', $difiere['lectura']);
        self::assertSame(['0012.34', '0012.38'], array_column($difiere['candidatos'], 'lectura'));
        self::assertArrayNotHasKey('confianza', $difiere['candidatos'][1]);
        $preferirPrincipal = _aguaban_ocr::contrastar_openai($ocr, '001238', 6, 2, 0.85, true, 0.90);
        self::assertSame('0012.34', $preferirPrincipal['lectura']);
    }

    public function testOpenAiAusenteOIncompatibleRespetaLaPoliticaYElFormato(): void
    {
        $ocr = ['candidatos' => [['origen' => 'principal', 'texto' => '001234', 'confianza' => 0.91]]];
        $obligatoria = _aguaban_ocr::contrastar_openai($ocr, null, 6, 2, 0.85, true, 0.97);
        self::assertSame('revisar', $obligatoria['estado']);
        self::assertNull($obligatoria['lectura']);
        $opcional = _aguaban_ocr::contrastar_openai($ocr, '01234', 6, 2, 0.85, false, 0.97);
        self::assertSame('sugerida', $opcional['estado']);
        self::assertSame('0012.34', $opcional['lectura']);
        $soloRevision = _aguaban_ocr::contrastar_openai([], '001234', 6, 2, 0.85, true, 0.97);
        self::assertSame('revisar', $soloRevision['estado']);
        self::assertNull($soloRevision['lectura']);
    }

    public function testOpenAiUsaUnRecorteConEsquemaYRechazaRespuestaInvalida(): void
    {
        $peticion = _aguaban_ocr_openai::peticion('visor', 6, 2, 'modelo-ficticio', 'high');
        self::assertFalse($peticion['store']);
        self::assertSame('data:image/jpeg;base64,dmlzb3I=', $peticion['input'][0]['content'][1]['image_url']);
        self::assertTrue($peticion['text']['format']['strict']);
        $salida = ['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant',
            'content' => [['type' => 'output_text', 'text' => '{"digitos":"001234"}']]]]];
        self::assertSame('001234', _aguaban_ocr_openai::digitos($salida));
        self::assertNull(_aguaban_ocr_openai::digitos(['status' => 'incomplete'] + $salida));
        $salida['output'][0]['content'][0] = ['type' => 'refusal', 'refusal' => 'No legible'];
        self::assertNull(_aguaban_ocr_openai::digitos($salida));
        $salida['output'][0]['content'][0] = ['type' => 'output_text', 'text' => '{"digitos":1234}'];
        self::assertNull(_aguaban_ocr_openai::digitos($salida));
    }

    private function sugerencia(string $principal, string $revision, bool $revisar = true, float $confianza = 0.94,
        bool $obligatoria = true): array
    {
        return _aguaban_ocr::sugerir(['candidatos' => [
            ['origen' => 'principal', 'texto' => $principal, 'confianza' => 0.98],
            ['origen' => 'revision', 'texto' => $revision, 'confianza' => $confianza],
        ]], 6, 2, $revisar, 0.85, 0.75, $obligatoria);
    }
}
