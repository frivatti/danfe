<?php

namespace Frivatti\Danfe;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Lê o XML da NF-e (modelo 55) e devolve, já formatado, o que o DANFE imprime.
 * Campo que o XML não traz volta vazio, conforme o item 4.4 da NT 2026.010.
 */
final class LeitorXml
{
    private const REGIMES = [
        '1' => '1 - SIMPLES NACIONAL',
        '2' => '2 - SIMPLES NACIONAL - EXCESSO DE SUBLIMITE DE RECEITA BRUTA',
        '3' => '3 - REGIME NORMAL',
        '4' => '4 - SIMPLES NACIONAL - MICROEMPREENDEDOR INDIVIDUAL',
    ];

    private const SITUACOES_DENEGADA = ['110', '205', '301', '302', '303'];

    private const SITUACOES_CANCELADA = ['101', '135', '151', '155'];

    private const EVENTO_CANCELAMENTO = '110111';

    private const CONTINGENCIAS = [
        '2' => 'CONTINGÊNCIA FS',
        '3' => 'CONTINGÊNCIA SCAN',
        '4' => 'CONTINGÊNCIA EPEC',
        '5' => 'CONTINGÊNCIA FS-DA',
        '6' => 'CONTINGÊNCIA SVC-AN',
        '7' => 'CONTINGÊNCIA SVC-RS',
    ];

    private const MODALIDADES_FRETE = [
        '0' => '0 - Remetente',
        '1' => '1 - Destinatário',
        '2' => '2 - Terceiros',
        '3' => '3 - Próprio Remetente',
        '4' => '4 - Próprio Destinatário',
        '9' => '9 - Sem Frete',
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException quando o XML não é de uma NF-e modelo 55
     */
    public function ler(string $xml): array
    {
        $documento = new DOMDocument;
        $errosInternos = libxml_use_internal_errors(true);
        $carregou = $xml !== '' && $documento->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($errosInternos);

        if (! $carregou) {
            throw new InvalidArgumentException('O conteúdo não é um XML válido.');
        }

        $nota = $this->primeiro($documento, 'infNFe');
        $identificacao = $this->primeiro($nota, 'ide');

        if ($nota === null || $this->valor($identificacao, 'mod') !== '55') {
            throw new InvalidArgumentException('O XML não é de uma NF-e modelo 55.');
        }

        $emitente = $this->primeiro($nota, 'emit');
        $protocolo = $this->primeiro($documento, 'infProt');
        $chave = $this->valor($protocolo, 'chNFe') ?: substr($nota->getAttribute('Id'), 3);

        return [
            'chave' => $chave,
            'chaveFormatada' => Formata::chave($chave),
            'numero' => Formata::numeroNota($this->valor($identificacao, 'nNF')),
            'serie' => Formata::serie($this->valor($identificacao, 'serie')),
            'tipoOperacao' => $this->valor($identificacao, 'tpNF') ?? '',
            'naturezaOperacao' => $this->valor($identificacao, 'natOp') ?? '',
            'homologacao' => $this->valor($identificacao, 'tpAmb') === '2',
            'situacao' => $this->situacao($documento, $identificacao, $protocolo),
            'contingencia' => $this->contingencia($identificacao),
            'chaveContingencia' => $this->chaveContingencia($nota, $identificacao, $emitente),
            'protocolo' => $this->protocolo($protocolo),
            'emitente' => $this->emitente($emitente),
            'destinatario' => $this->destinatario($this->primeiro($nota, 'dest'), $identificacao),
            'duplicatas' => $this->duplicatas($nota),
            'totais' => $this->totais($nota),
            'issqn' => $this->issqn($nota, $emitente),
            'transporte' => $this->transporte($this->primeiro($nota, 'transp')),
            'itens' => $this->itens($nota),
            'informacoesComplementares' => $this->valor($this->primeiro($nota, 'infAdic'), 'infCpl') ?? '',
            'reservadoAoFisco' => $this->valor($this->primeiro($nota, 'infAdic'), 'infAdFisco') ?? '',
            'qrCode' => $this->valor($this->primeiro($documento, 'infNFeSupl'), 'qrCode'),
        ];
    }

    /**
     * Situações em que o DANFE não vale como documento fiscal, com o motivo impresso em destaque.
     * Na contingência em formulário de segurança (FS-DA) a nota é impressa antes da autorização.
     *
     * @return array{marcas: list<string>, detalhe: string}
     */
    private function situacao(DOMDocument $documento, ?DOMElement $identificacao, ?DOMElement $protocolo): array
    {
        $marcas = [];
        $detalhe = '';
        $emissao = $this->valor($identificacao, 'tpEmis');
        $situacao = $this->valor($protocolo, 'cStat');

        if ($this->valor($identificacao, 'tpAmb') === '2') {
            $marcas[] = 'NF-E EMITIDA EM HOMOLOGAÇÃO';
        }

        if ($protocolo === null && ! in_array($emissao, ['2', '5'], true)) {
            $marcas[] = 'NF-E NÃO PROTOCOLADA';
        } elseif (in_array($situacao, self::SITUACOES_DENEGADA, true)) {
            $marcas[] = 'NF-E DENEGADA';
            $detalhe = $this->valor($protocolo, 'xMotivo') ?? '';
        } elseif (in_array($situacao, self::SITUACOES_CANCELADA, true)) {
            $marcas[] = 'NF-E CANCELADA';
        } else {
            $cancelamento = $this->cancelamento($documento);

            if ($cancelamento !== null) {
                $marcas[] = 'NF-E CANCELADA';
                $detalhe = $cancelamento;
            }
        }

        return ['marcas' => $marcas, 'detalhe' => $detalhe];
    }

    /** Evento de cancelamento homologado que veio junto do XML: devolve "data hora - protocolo". */
    private function cancelamento(DOMDocument $documento): ?string
    {
        foreach ($documento->getElementsByTagName('retEvento') as $retorno) {
            $evento = $this->primeiro($retorno, 'infEvento');

            if ($this->valor($evento, 'tpEvento') === self::EVENTO_CANCELAMENTO
                && in_array($this->valor($evento, 'cStat'), self::SITUACOES_CANCELADA, true)) {
                $registro = $this->valor($evento, 'dhRegEvento');

                return trim(Formata::data($registro).' '.Formata::hora($registro).' - '.($this->valor($evento, 'nProt') ?? ''));
            }
        }

        return null;
    }

    /** Texto que vai nos dados adicionais quando a nota foi emitida em contingência. */
    private function contingencia(?DOMElement $identificacao): string
    {
        $tipo = self::CONTINGENCIAS[$this->valor($identificacao, 'tpEmis') ?? ''] ?? null;

        if ($tipo === null) {
            return '';
        }

        $entrada = $this->valor($identificacao, 'dhCont');
        $partes = [$tipo];

        if ($entrada !== null) {
            $partes[] = 'Entrada em contingência: '.Formata::data($entrada).' '.Formata::hora($entrada);
        }

        if ($this->valor($identificacao, 'xJust') !== null) {
            $partes[] = 'Justificativa: '.$this->valor($identificacao, 'xJust');
        }

        return implode(' - ', $partes).'.';
    }

    /**
     * Na contingência em formulário de segurança (FS e FS-DA) o DANFE traz um segundo código de barras,
     * com UF, tipo de emissão, CNPJ, valor da nota, destaque de ICMS, dia da emissão e dígito (36 posições).
     */
    private function chaveContingencia(DOMElement $nota, ?DOMElement $identificacao, ?DOMElement $emitente): ?string
    {
        $emissao = $this->valor($identificacao, 'tpEmis');

        if (! in_array($emissao, ['2', '5'], true)) {
            return null;
        }

        $totais = $this->primeiro($nota, 'ICMSTot');
        $documento = $this->valor($emitente, 'CNPJ') ?? $this->valor($emitente, 'CPF') ?? '';
        $emissaoEm = $this->valor($identificacao, 'dhEmi') ?? '';

        $chave = str_pad($this->valor($identificacao, 'cUF') ?? '', 2, '0', STR_PAD_LEFT)
            .$emissao
            .str_pad($documento, 14, '0', STR_PAD_LEFT)
            .str_pad((string) round((float) ($this->valor($totais, 'vNF') ?? '0') * 100), 14, '0', STR_PAD_LEFT)
            .((float) ($this->valor($totais, 'vICMS') ?? '0') > 0 ? '1' : '2')
            .((float) ($this->valor($totais, 'vST') ?? '0') > 0 ? '1' : '2')
            .substr($emissaoEm, 8, 2);

        return $chave.$this->digitoModulo11($chave);
    }

    private function digitoModulo11(string $numero): string
    {
        $soma = 0;
        $peso = 2;

        for ($posicao = strlen($numero) - 1; $posicao >= 0; $posicao--) {
            $soma += (int) $numero[$posicao] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }

        $resto = $soma % 11;

        return (string) ($resto < 2 ? 0 : 11 - $resto);
    }

    private function protocolo(?DOMElement $protocolo): string
    {
        $numero = $this->valor($protocolo, 'nProt');

        if ($numero === null) {
            return '';
        }

        $recebimento = $this->valor($protocolo, 'dhRecbto');

        return $numero.' – '.Formata::data($recebimento).' '.Formata::hora($recebimento);
    }

    /** @return array<string, string> */
    private function emitente(?DOMElement $emitente): array
    {
        $endereco = $this->primeiro($emitente, 'enderEmit');
        $logradouro = implode(', ', array_filter([
            $this->valor($endereco, 'xLgr'),
            $this->valor($endereco, 'nro'),
            $this->valor($endereco, 'xCpl'),
        ]));

        return [
            'nome' => $this->valor($emitente, 'xNome') ?? '',
            'logradouro' => implode(' – ', array_filter([$logradouro, $this->valor($endereco, 'xBairro')])),
            'municipio' => implode(' – ', array_filter([
                implode('/', array_filter([$this->valor($endereco, 'xMun'), $this->valor($endereco, 'UF')])),
                $this->valor($endereco, 'CEP') ? 'CEP '.Formata::cep($this->valor($endereco, 'CEP')) : null,
            ])),
            'telefone' => $this->valor($endereco, 'fone') ? 'Fone: '.Formata::telefone($this->valor($endereco, 'fone')) : '',
            'inscricaoEstadual' => $this->valor($emitente, 'IE') ?? '',
            'inscricaoEstadualSubstituto' => $this->valor($emitente, 'IEST') ?? '',
            'inscricaoMunicipal' => $this->valor($emitente, 'IM') ?? '',
            'documento' => Formata::documento($this->valor($emitente, 'CNPJ') ?? $this->valor($emitente, 'CPF')),
            'regimeTributario' => self::REGIMES[$this->valor($emitente, 'CRT') ?? ''] ?? '',
        ];
    }

    /** @return array<string, string> */
    private function destinatario(?DOMElement $destinatario, ?DOMElement $identificacao): array
    {
        $endereco = $this->primeiro($destinatario, 'enderDest');
        $saida = $this->valor($identificacao, 'dhSaiEnt');

        return [
            'nome' => $this->valor($destinatario, 'xNome') ?? '',
            'documento' => Formata::documento(
                $this->valor($destinatario, 'CNPJ') ?? $this->valor($destinatario, 'CPF') ?? $this->valor($destinatario, 'idEstrangeiro')
            ),
            'endereco' => implode(', ', array_filter([
                $this->valor($endereco, 'xLgr'),
                $this->valor($endereco, 'nro'),
                $this->valor($endereco, 'xCpl'),
            ])),
            'bairro' => $this->valor($endereco, 'xBairro') ?? '',
            'cep' => Formata::cep($this->valor($endereco, 'CEP')),
            'municipio' => $this->valor($endereco, 'xMun') ?? '',
            'telefone' => Formata::telefone($this->valor($endereco, 'fone')),
            'uf' => $this->valor($endereco, 'UF') ?? '',
            'inscricaoEstadual' => $this->valor($destinatario, 'IE') ?? '',
            'dataEmissao' => Formata::data($this->valor($identificacao, 'dhEmi')),
            'dataSaida' => Formata::data($saida),
            'horaSaida' => Formata::hora($saida),
        ];
    }

    /** @return list<array{numero: string, vencimento: string, valor: string}> */
    private function duplicatas(DOMElement $nota): array
    {
        $duplicatas = [];
        $cobranca = $this->primeiro($nota, 'cobr');

        foreach ($cobranca?->getElementsByTagName('dup') ?? [] as $duplicata) {
            $duplicatas[] = [
                'numero' => $this->valor($duplicata, 'nDup') ?? '',
                'vencimento' => Formata::data($this->valor($duplicata, 'dVenc')),
                'valor' => Formata::numero($this->valor($duplicata, 'vDup')),
            ];
        }

        return $duplicatas;
    }

    /** @return array<string, mixed> */
    private function totais(DOMElement $nota): array
    {
        $icms = $this->primeiro($nota, 'ICMSTot');
        $ibsCbs = $this->primeiro($nota, 'IBSCBSTot');
        $monofasia = $this->primeiro($ibsCbs, 'gMono');

        return [
            'produtos' => Formata::numero($this->valor($icms, 'vProd')),
            'frete' => Formata::numero($this->valor($icms, 'vFrete')),
            'seguro' => Formata::numero($this->valor($icms, 'vSeg')),
            'desconto' => Formata::numero($this->valor($icms, 'vDesc')),
            'outrasDespesas' => Formata::numero($this->valor($icms, 'vOutro')),
            'nota' => Formata::numero($this->valor($icms, 'vNF')),
            'baseIcms' => Formata::numero($this->valor($icms, 'vBC')),
            'icms' => Formata::numero($this->valor($icms, 'vICMS')),
            'baseIcmsSt' => Formata::numero($this->valor($icms, 'vBCST')),
            'icmsSt' => Formata::numero($this->valor($icms, 'vST')),
            'ipi' => Formata::numero($this->valor($icms, 'vIPI')),
            'fcp' => $this->linhaOpcional($icms, [
                ['VALOR DO FCP', 'vFCP'],
                ['VALOR DO FCP RETIDO POR ST', 'vFCPST'],
                ['VALOR DO DIFAL NA UF DE DESTINO', 'vICMSUFDest'],
                ['VALOR DO FCP NA UF DE DESTINO', 'vFCPUFDest'],
            ]),
            'icmsMonofasico' => $this->linhaOpcional($icms, [
                ['BC DO ICMS MONOFÁSICO', 'qBCMono'],
                ['VALOR DO ICMS MONOFÁSICO', 'vICMSMono'],
                ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', 'qBCMonoReten'],
                ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', 'vICMSMonoReten'],
            ]),
            'cbs' => Formata::numero($this->valor($this->primeiro($ibsCbs, 'gCBS'), 'vCBS')),
            'ibsUf' => Formata::numero($this->valor($this->primeiro($ibsCbs, 'gIBSUF'), 'vIBSUF')),
            'ibsMunicipio' => Formata::numero($this->valor($this->primeiro($ibsCbs, 'gIBSMun'), 'vIBSMun')),
            'impostoSeletivo' => Formata::numero($this->valor($this->primeiro($nota, 'ISTot'), 'vIS')),
            'ibsCbsMonofasico' => $monofasia === null ? null : [
                ['VALOR DO IBS MONOFÁSICO', Formata::numero($this->valor($monofasia, 'vIBSMono'))],
                ['VALOR DA CBS MONOFÁSICA', Formata::numero($this->valor($monofasia, 'vCBSMono'))],
                ['VALOR DO IBS MONOFÁSICO POR RETENÇÃO', Formata::numero($this->valor($monofasia, 'vIBSMonoReten'))],
                ['VALOR DA CBS MONOFÁSICA POR RETENÇÃO', Formata::numero($this->valor($monofasia, 'vCBSMonoReten'))],
            ],
        ];
    }

    /**
     * A linha só aparece quando algum dos campos tem valor: o emissor grava esses totais
     * zerados mesmo sem a operação, então zero conta como ausente.
     *
     * @param  list<array{0: string, 1: string}>  $campos
     * @return list<array{0: string, 1: string}>|null
     */
    private function linhaOpcional(?DOMElement $grupo, array $campos): ?array
    {
        $linha = [];
        $temValor = false;

        foreach ($campos as [$rotulo, $tag]) {
            $valor = $this->valor($grupo, $tag);
            $temValor = $temValor || (float) $valor > 0;
            $linha[] = [$rotulo, Formata::numero($valor)];
        }

        return $temValor ? $linha : null;
    }

    /** @return array<string, string>|null */
    private function issqn(DOMElement $nota, ?DOMElement $emitente): ?array
    {
        $issqn = $this->primeiro($nota, 'ISSQNtot');

        if ($issqn === null) {
            return null;
        }

        return [
            'inscricaoMunicipal' => $this->valor($emitente, 'IM') ?? '',
            'servicos' => Formata::numero($this->valor($issqn, 'vServ')),
            'base' => Formata::numero($this->valor($issqn, 'vBC')),
            'issqn' => Formata::numero($this->valor($issqn, 'vISS')),
        ];
    }

    /** @return array<string, string> */
    private function transporte(?DOMElement $transporte): array
    {
        $transportadora = $this->primeiro($transporte, 'transporta');
        $veiculo = $this->primeiro($transporte, 'veicTransp');
        $volumes = $transporte?->getElementsByTagName('vol');
        $primeiroVolume = $volumes?->item(0);
        $quantidade = $pesoBruto = $pesoLiquido = null;

        foreach ($volumes ?? [] as $volume) {
            $quantidade = $this->soma($quantidade, $this->valor($volume, 'qVol'));
            $pesoBruto = $this->soma($pesoBruto, $this->valor($volume, 'pesoB'));
            $pesoLiquido = $this->soma($pesoLiquido, $this->valor($volume, 'pesoL'));
        }

        return [
            'nome' => $this->valor($transportadora, 'xNome') ?? '',
            'modalidadeFrete' => self::MODALIDADES_FRETE[$this->valor($transporte, 'modFrete') ?? ''] ?? '',
            'codigoAntt' => $this->valor($veiculo, 'RNTC') ?? '',
            'placa' => $this->valor($veiculo, 'placa') ?? '',
            'ufVeiculo' => $this->valor($veiculo, 'UF') ?? '',
            'documento' => Formata::documento($this->valor($transportadora, 'CNPJ') ?? $this->valor($transportadora, 'CPF')),
            'endereco' => $this->valor($transportadora, 'xEnder') ?? '',
            'municipio' => $this->valor($transportadora, 'xMun') ?? '',
            'uf' => $this->valor($transportadora, 'UF') ?? '',
            'inscricaoEstadual' => $this->valor($transportadora, 'IE') ?? '',
            'quantidade' => Formata::numeroFlexivel($quantidade, 0, 0),
            'especie' => $this->valor($primeiroVolume, 'esp') ?? '',
            'marca' => $this->valor($primeiroVolume, 'marca') ?? '',
            'numeracao' => $this->valor($primeiroVolume, 'nVol') ?? '',
            'pesoBruto' => $pesoBruto === null ? '' : Formata::numero($pesoBruto, 3).' kg',
            'pesoLiquido' => $pesoLiquido === null ? '' : Formata::numero($pesoLiquido, 3).' kg',
        ];
    }

    /** @return list<array<string, mixed>> */
    private function itens(DOMElement $nota): array
    {
        $itens = [];

        foreach ($nota->getElementsByTagName('det') as $item) {
            $produto = $this->primeiro($item, 'prod');
            $imposto = $this->primeiro($item, 'imposto');
            $icms = $this->primeiroFilho($this->primeiro($imposto, 'ICMS'));
            $ipi = $this->primeiro($imposto, 'IPITrib');
            $impostoSeletivo = $this->primeiro($imposto, 'IS');
            $ibsCbs = $this->primeiro($this->primeiro($imposto, 'IBSCBS'), 'gIBSCBS');
            $ibsUf = $this->primeiro($ibsCbs, 'gIBSUF');
            $ibsMunicipio = $this->primeiro($ibsCbs, 'gIBSMun');
            $cbs = $this->primeiro($ibsCbs, 'gCBS');
            $icmsMonofasico = $this->temAlgum($icms, ['vICMSMono', 'vICMSMonoRet', 'vICMSMonoOp']);
            $ipiPorUnidade = $this->temAlgum($ipi, ['qUnid']);
            $isEspecifico = $this->temAlgum($impostoSeletivo, ['pISEspec']);
            $ibsCbsMonofasico = $this->temAlgum($this->primeiro($imposto, 'IBSCBS'), ['gIBSCBSMono']);

            $itens[] = [
                'descricao' => implode(' - ', array_filter([$this->valor($produto, 'cProd'), $this->valor($produto, 'xProd')])),
                'informacoesAdicionais' => $this->valor($item, 'infAdProd') ?? '',
                'ncm' => $this->valor($produto, 'NCM') ?? '',
                'classificacaoTributaria' => $this->valor($this->primeiro($imposto, 'IBSCBS'), 'cClassTrib') ?? '',
                'cst' => ($this->valor($icms, 'orig') ?? '').($this->valor($icms, 'CST') ?? $this->valor($icms, 'CSOSN') ?? ''),
                'cfop' => $this->valor($produto, 'CFOP') ?? '',
                'quantidade' => Formata::numeroFlexivel($this->valor($produto, 'qCom'), 2, 4),
                'unidade' => $this->valor($produto, 'uCom') ?? '',
                'valorUnitario' => Formata::numeroFlexivel($this->valor($produto, 'vUnCom'), 2, 4),
                'valorTotal' => Formata::numero($this->valor($produto, 'vProd')),
                'bases' => [
                    ['ICMS', Formata::numero($this->tributo($icms, 'vBC', $icmsMonofasico))],
                    ['IBS / CBS', Formata::numero($this->tributo($ibsCbs, 'vBC', $ibsCbsMonofasico))],
                    ['IS', Formata::numero($this->tributo($impostoSeletivo, 'vBCIS', $isEspecifico))],
                    ['IPI', Formata::numero($this->tributo($ipi, 'vBC', $ipiPorUnidade))],
                ],
                'aliquotas' => [
                    [['ICMS', Formata::percentual($this->tributo($icms, 'pICMS', $icmsMonofasico))], ['CBS', $this->aliquota($cbs, 'pCBS', $ibsCbsMonofasico)]],
                    [['IBS UF', $this->aliquota($ibsUf, 'pIBSUF', $ibsCbsMonofasico)], ['IPI', Formata::percentual($this->tributo($ipi, 'pIPI', $ipiPorUnidade))]],
                    [['IBS MUN', $this->aliquota($ibsMunicipio, 'pIBSMun', $ibsCbsMonofasico)], ['IS', Formata::percentual($this->tributo($impostoSeletivo, 'pIS', $isEspecifico))]],
                ],
                'valores' => [
                    [['ICMS', Formata::numero($this->tributo($icms, 'vICMS', $icmsMonofasico))], ['CBS', Formata::numero($this->tributo($cbs, 'vCBS', $ibsCbsMonofasico))]],
                    [['IBS UF', Formata::numero($this->tributo($ibsUf, 'vIBSUF', $ibsCbsMonofasico))], ['IPI', Formata::numero($this->valor($ipi, 'vIPI') ?? '0')]],
                    [['IBS MUN', Formata::numero($this->tributo($ibsMunicipio, 'vIBSMun', $ibsCbsMonofasico))], ['IS', Formata::numero($this->valor($impostoSeletivo, 'vIS') ?? '0')]],
                ],
            ];
        }

        return $itens;
    }

    /** Com gRed (redução ou compra governamental), o DANFE imprime a alíquota efetiva (NT 2026.010, item 4.3). */
    private function aliquota(?DOMElement $grupo, string $tagVigente, bool $outroMetodo): string
    {
        $reducao = $this->primeiro($grupo, 'gRed');

        return Formata::percentual($reducao === null
            ? $this->tributo($grupo, $tagVigente, $outroMetodo)
            : $this->tributo($reducao, 'pAliqEfet', $outroMetodo));
    }

    /**
     * Tributo que não incide no item sai como zero, para a linha não ficar em branco. Tributo calculado
     * por outro método (por unidade, alíquota específica, monofásico) não tem base nem alíquota
     * percentual: esses campos ficam em branco, e não com um zero que contradiz o valor.
     */
    private function tributo(?DOMElement $grupo, string $tag, bool $outroMetodo): ?string
    {
        if ($outroMetodo) {
            return null;
        }

        return $this->valor($grupo, $tag) ?? '0';
    }

    /** @param list<string> $tags */
    private function temAlgum(?DOMElement $grupo, array $tags): bool
    {
        foreach ($tags as $tag) {
            if ($this->primeiro($grupo, $tag) !== null) {
                return true;
            }
        }

        return false;
    }

    private function soma(?string $acumulado, ?string $valor): ?string
    {
        if ($valor === null) {
            return $acumulado;
        }

        return (string) ((float) $acumulado + (float) $valor);
    }

    private function primeiro(DOMDocument|DOMElement|null $no, string $tag): ?DOMElement
    {
        $elemento = $no?->getElementsByTagName($tag)->item(0);

        return $elemento instanceof DOMElement ? $elemento : null;
    }

    /** O grupo ICMS tem um único filho (ICMS00, ICMS20, ICMSSN101...), que guarda os campos. */
    private function primeiroFilho(?DOMElement $no): ?DOMElement
    {
        foreach ($no?->childNodes ?? [] as $filho) {
            if ($filho instanceof DOMElement) {
                return $filho;
            }
        }

        return null;
    }

    private function valor(DOMDocument|DOMElement|null $no, string $tag): ?string
    {
        $valor = $this->primeiro($no, $tag)?->nodeValue;

        return $valor === null ? null : trim($valor);
    }
}
