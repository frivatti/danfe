<?php

use Frivatti\Danfe\Danfe;
use Frivatti\Danfe\LeitorXml;

it('gera o PDF', function () {
    expect((new Danfe(xmlDeExemplo()))->render())->toStartWith('%PDF-');
});

it('cabe numa folha só a nota com poucos itens', function () {
    $folhas = leiaute()->folhas((new LeitorXml)->ler(xmlDeExemplo()), imagensVazias());

    expect($folhas)->toHaveCount(1)
        ->and(textoDaFolha($folhas[0]))->toContain('FOLHA 1/1')
        ->and(textoDaFolha($folhas[0]))->toContain('DADOS ADICIONAIS');
});

it('distribui muitos itens em várias folhas, sem perder nenhum e com os dados adicionais em todas', function () {
    $folhas = leiaute()->folhas((new LeitorXml)->ler(xmlComItens(60)), imagensVazias());
    $total = count($folhas);
    $itensImpressos = 0;

    foreach ($folhas as $indice => $folha) {
        $texto = textoDaFolha($folha);
        $itensImpressos += substr_count($texto, '4520 - CARNE RESFRIADA');

        expect($texto)->toContain('FOLHA '.($indice + 1).'/'.$total)
            ->and($texto)->toContain('DADOS ADICIONAIS');
    }

    expect($total)->toBeGreaterThan(1)
        ->and($itensImpressos)->toBe(60)
        ->and(textoDaFolha($folhas[0]))->toContain('DESTINATÁRIO / REMETENTE')
        ->and(textoDaFolha($folhas[1]))->not->toContain('DESTINATÁRIO / REMETENTE');
});

it('não passa do pé da folha', function () {
    $folhas = leiaute()->folhas((new LeitorXml)->ler(xmlComItens(60)), imagensVazias());

    foreach ($folhas as $folha) {
        foreach ($folha as $elemento) {
            if (isset($elemento['h'])) {
                expect($elemento['y'] + $elemento['h'])->toBeLessThanOrEqual(291.0 + 0.001);
            }
        }
    }
});

it('marca a nota de homologação como sem valor fiscal', function () {
    $xml = str_replace('<tpAmb>1</tpAmb><finNFe>', '<tpAmb>2</tpAmb><finNFe>', xmlDeExemplo());
    $folha = leiaute()->folhas((new LeitorXml)->ler($xml), imagensVazias())[0];

    expect(array_column($folha, 'tipo'))->toContain('marca')
        ->and(textoDaFolha($folha))->toContain('SEM VALOR FISCAL');
});

it('continua nas folhas seguintes as informações complementares longas, sem cobrir os itens', function () {
    $texto = trim(str_repeat('Observação longa do emitente para conferir a continuação do texto. ', 120));
    $xml = str_replace(
        '<infCpl>Documento de exemplo, com valores inventados, para testar o leiaute da Reforma Tributaria (IBS/CBS/IS).</infCpl>',
        '<infCpl>'.$texto.' FIM DO TEXTO</infCpl>',
        xmlDeExemplo(),
    );
    $folhas = leiaute()->folhas((new LeitorXml)->ler($xml), imagensVazias());

    expect(count($folhas))->toBeGreaterThan(1)
        ->and(textoDaFolha($folhas[0]))->not->toContain('FIM DO TEXTO')
        ->and(textoDaFolha($folhas[1]))->toContain('INFORMAÇÕES COMPLEMENTARES (CONTINUAÇÃO)')
        ->and(textoDaFolha(end($folhas)))->toContain('FIM DO TEXTO');

    foreach ($folhas as $folha) {
        foreach ($folha as $elemento) {
            if (isset($elemento['h'])) {
                expect($elemento['y'] + $elemento['h'])->toBeLessThanOrEqual(291.0 + 0.001);
            }
        }
    }
});

it('imprime as informações do fisco no quadro reservado ao fisco, separadas das complementares', function () {
    $xml = str_replace('<infCpl>', '<infAdFisco>DIFERIMENTO PARCIAL CONFORME REGULAMENTO</infAdFisco><infCpl>', xmlDeExemplo());
    $nota = (new LeitorXml)->ler($xml);
    $folha = leiaute()->folhas($nota, imagensVazias())[0];

    expect($nota['reservadoAoFisco'])->toBe('DIFERIMENTO PARCIAL CONFORME REGULAMENTO')
        ->and($nota['informacoesComplementares'])->not->toContain('DIFERIMENTO')
        ->and(textoDaFolha($folha))->toContain('DIFERIMENTO PARCIAL CONFORME REGULAMENTO');
});
