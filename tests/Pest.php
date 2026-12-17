<?php

use Dompdf\Dompdf;
use Frivatti\Danfe\Leiaute;
use Frivatti\Danfe\Medidor;

function xmlDeExemplo(): string
{
    return file_get_contents(__DIR__.'/fixtures/nfe_reforma.xml');
}

/** A nota de exemplo com o primeiro item repetido até ter a quantidade pedida. */
function xmlComItens(int $quantidade): string
{
    $xml = xmlDeExemplo();
    $inicio = strpos($xml, '<det nItem="1">');
    $item = substr($xml, $inicio, strpos($xml, '<det nItem="2">') - $inicio);
    $itens = '';

    for ($numero = 1; $numero <= $quantidade; $numero++) {
        $itens .= str_replace('<det nItem="1">', '<det nItem="'.$numero.'">', $item);
    }

    return substr($xml, 0, $inicio).$itens.substr($xml, strpos($xml, '<total>'));
}

function leiaute(): Leiaute
{
    return new Leiaute(new Medidor((new Dompdf)->getFontMetrics()));
}

/** @return array{codigoBarras: string, codigoContingencia: ?string, qrCode: ?string, logo: ?string} */
function imagensVazias(): array
{
    return ['codigoBarras' => 'data:image/png;base64,', 'codigoContingencia' => null, 'qrCode' => null, 'logo' => null];
}

/**
 * Todo o texto de uma folha, para procurar o que foi impresso.
 *
 * @param  list<array<string, mixed>>  $folha
 */
function textoDaFolha(array $folha): string
{
    $textos = [];

    foreach ($folha as $elemento) {
        if ($elemento['tipo'] === 'caixa') {
            $textos[] = $elemento['rotulo'].' '.$elemento['valor'];
        }

        if ($elemento['tipo'] === 'marca') {
            array_push($textos, ...$elemento['linhas'], ...[$elemento['detalhe']]);

            continue;
        }

        foreach ($elemento['linhas'] ?? [] as $linha) {
            $textos[] = implode('', array_column($linha, 0));
        }
    }

    return implode("\n", $textos);
}
