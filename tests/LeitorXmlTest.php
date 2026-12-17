<?php

use Frivatti\Danfe\LeitorXml;

it('lê o cabeçalho, o emitente e o destinatário', function () {
    $nota = (new LeitorXml)->ler(xmlDeExemplo());

    expect($nota['chaveFormatada'])->toBe('4126 1299 9999 9900 0199 5500 1000 0090 0110 0009 0010')
        ->and($nota['numero'])->toBe('000.009.001')
        ->and($nota['protocolo'])->toBe('141260000000001 – 09/12/2026 06:52:25')
        ->and($nota['emitente']['regimeTributario'])->toBe('3 - REGIME NORMAL')
        ->and($nota['emitente']['documento'])->toBe('99.999.999/0001-99')
        ->and($nota['destinatario']['horaSaida'])->toBe('07:10:00')
        ->and($nota['transporte']['modalidadeFrete'])->toBe('0 - Remetente')
        ->and($nota['duplicatas'])->toHaveCount(2);
});

it('lê os totais de IBS e CBS e deixa vazio o imposto seletivo ausente', function () {
    $totais = (new LeitorXml)->ler(xmlDeExemplo())['totais'];

    expect($totais['cbs'])->toBe('201,83')
        ->and($totais['ibsUf'])->toBe('22,43')
        ->and($totais['ibsMunicipio'])->toBe('0,00')
        ->and($totais['impostoSeletivo'])->toBe('');
});

it('esconde as linhas facultativas de FCP e monofasia quando os valores são zero', function () {
    $totais = (new LeitorXml)->ler(xmlDeExemplo())['totais'];

    expect($totais['fcp'])->toBeNull()
        ->and($totais['icmsMonofasico'])->toBeNull()
        ->and($totais['ibsCbsMonofasico'])->toBeNull();
});

it('mostra a linha de FCP quando algum valor é positivo', function () {
    $xml = str_replace('<vFCP>0.00</vFCP>', '<vFCP>12.34</vFCP>', xmlDeExemplo());

    expect((new LeitorXml)->ler($xml)['totais']['fcp'][0])->toBe(['VALOR DO FCP', '12,34']);
});

it('imprime no item o CST do ICMS com a origem', function () {
    $itens = (new LeitorXml)->ler(xmlDeExemplo())['itens'];

    expect($itens[0]['cst'])->toBe('020')
        ->and($itens[1]['cst'])->toBe('000')
        ->and($itens[0]['classificacaoTributaria'])->toBe('000001');
});

it('usa a alíquota efetiva quando o grupo gRed é informado', function () {
    $itens = (new LeitorXml)->ler(xmlDeExemplo())['itens'];

    expect($itens[0]['aliquotas'][0][1])->toBe(['CBS', '0,90%'])
        ->and($itens[1]['aliquotas'][0][1])->toBe(['CBS', '0,36%'])
        ->and($itens[1]['aliquotas'][1][0])->toBe(['IBS UF', '0,04%']);
});

it('mostra zero no item o tributo que o XML não traz', function () {
    $item = (new LeitorXml)->ler(xmlDeExemplo())['itens'][0];

    expect($item['bases'][2])->toBe(['IS', '0,00'])
        ->and($item['bases'][3])->toBe(['IPI', '0,00'])
        ->and($item['aliquotas'][1][1])->toBe(['IPI', '0,00%'])
        ->and($item['valores'][1][1])->toBe(['IPI', '0,00']);
});

it('recusa o que não é NF-e modelo 55', function (string $xml) {
    (new LeitorXml)->ler($xml);
})->with([
    'texto qualquer' => ['não é xml'],
    'NFC-e' => [str_replace('<mod>55</mod>', '<mod>65</mod>', file_get_contents(__DIR__.'/fixtures/nfe_reforma.xml'))],
])->throws(InvalidArgumentException::class);

it('deixa em branco a base e a alíquota do IPI calculado por unidade, sem zero ao lado do valor', function () {
    $xml = str_replace(
        '<vBC>300.00</vBC><pIPI>5.0000</pIPI>',
        '<qUnid>10.0000</qUnid><vUnid>1.5000</vUnid>',
        xmlDeExemplo(),
    );
    $item = (new LeitorXml)->ler($xml)['itens'][1];

    expect($item['bases'][3])->toBe(['IPI', ''])
        ->and($item['aliquotas'][1][1])->toBe(['IPI', ''])
        ->and($item['valores'][1][1])->toBe(['IPI', '15,00']);
});
