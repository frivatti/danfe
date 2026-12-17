<?php

use Frivatti\Danfe\LeitorXml;

function semProtocolo(string $xml): string
{
    return substr($xml, 0, strpos($xml, '<protNFe')).substr($xml, strpos($xml, '</protNFe>') + strlen('</protNFe>'));
}

function primeiraFolha(string $xml): array
{
    return leiaute()->folhas((new LeitorXml)->ler($xml), imagensVazias())[0];
}

it('não marca a nota autorizada', function () {
    expect(array_column(primeiraFolha(xmlDeExemplo()), 'tipo'))->not->toContain('marca');
});

it('marca a nota sem protocolo de autorização', function () {
    $texto = textoDaFolha(primeiraFolha(semProtocolo(xmlDeExemplo())));

    expect($texto)->toContain('NF-E NÃO PROTOCOLADA')
        ->and($texto)->toContain('SEM VALOR FISCAL');
});

it('marca a nota denegada com o motivo', function () {
    $xml = str_replace(
        '<cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo>',
        '<cStat>302</cStat><xMotivo>Uso Denegado: Irregularidade fiscal do destinatario</xMotivo>',
        xmlDeExemplo(),
    );
    $texto = textoDaFolha(primeiraFolha($xml));

    expect($texto)->toContain('NF-E DENEGADA')
        ->and($texto)->toContain('Irregularidade fiscal do destinatario');
});

it('marca a nota cancelada pelo evento de cancelamento que veio junto', function () {
    $evento = '<retEvento versao="1.00"><infEvento><tpAmb>1</tpAmb><cStat>135</cStat><tpEvento>110111</tpEvento>'
        .'<dhRegEvento>2026-12-10T08:30:00-03:00</dhRegEvento><nProt>141260000000099</nProt></infEvento></retEvento>';
    $xml = str_replace('</protNFe>', '</protNFe>'.$evento, xmlDeExemplo());
    $texto = textoDaFolha(primeiraFolha($xml));

    expect($texto)->toContain('NF-E CANCELADA')
        ->and($texto)->toContain('10/12/2026 08:30:00 - 141260000000099');
});

it('informa a contingência nos dados adicionais', function () {
    $xml = str_replace(
        ['<tpEmis>1</tpEmis>', '<finNFe>'],
        ['<tpEmis>6</tpEmis>', '<dhCont>2026-12-09T05:00:00-03:00</dhCont><xJust>Sefaz autorizadora fora do ar para teste</xJust><finNFe>'],
        xmlDeExemplo(),
    );

    expect((new LeitorXml)->ler($xml)['contingencia'])
        ->toBe('CONTINGÊNCIA SVC-AN - Entrada em contingência: 09/12/2026 05:00:00 - Justificativa: Sefaz autorizadora fora do ar para teste.')
        ->and(textoDaFolha(primeiraFolha($xml)))->toContain('CONTINGÊNCIA SVC-AN');
});

it('imprime a chave de contingência no formulário de segurança, sem marcar a falta de protocolo', function () {
    $xml = semProtocolo(str_replace('<tpEmis>1</tpEmis>', '<tpEmis>5</tpEmis>', xmlDeExemplo()));
    $nota = (new LeitorXml)->ler($xml);
    $texto = textoDaFolha(primeiraFolha($xml));

    expect($nota['chaveContingencia'])->toHaveLength(36)
        ->and($nota['chaveContingencia'])->toStartWith('41599999999000199')
        ->and($texto)->toContain('DADOS DA NF-E')
        ->and($texto)->not->toContain('NÃO PROTOCOLADA');
});
