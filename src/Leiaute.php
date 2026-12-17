<?php

namespace Frivatti\Danfe;

/**
 * Posiciona, em milímetros, cada quadro do DANFE retrato da NT 2026.010 (página 8) e
 * distribui os itens pelas folhas. As larguras vêm do modelo da NT, na largura útil de 195 mm.
 *
 * Cada folha é uma lista de elementos que o template só desenha:
 * caixa (rótulo e valor), faixa (título de bloco), retangulo, texto, imagem, corte e marca.
 */
final class Leiaute
{
    private const ESQUERDA = 7.5;

    private const TOPO = 6.0;

    private const LARGURA = 195.0;

    private const FUNDO = 291.0;

    private const LINHA = 6.3;

    private const LINHA_CABECALHO = 7.8;

    private const TITULO = 3.6;

    private const ESPACO = 1.8;

    private const FONTE_ITEM = 5.3;

    private const ENTRELINHA_ITEM = 2.05;

    private const RECUO = 0.8;

    private const COLUNAS_ITEM = [41.3, 12.1, 14.6, 17.2, 17.2, 27.0, 26.7, 38.9];

    private const CABECALHO_ITENS = 5.0;

    /** Acima disso o texto das informações complementares continua na folha seguinte. */
    private const MAXIMO_LINHAS_DADOS = 20;

    public function __construct(private readonly Medidor $medidor) {}

    /**
     * @param  array<string, mixed>  $nota  saída do LeitorXml
     * @param  array{codigoBarras: string, codigoContingencia: ?string, qrCode: ?string, logo: ?string}  $imagens  data URIs
     * @return list<list<array<string, mixed>>>
     */
    public function folhas(array $nota, array $imagens): array
    {
        $itens = array_map(fn (array $item): array => $this->item($item), $nota['itens']);
        $dadosAdicionais = $this->dadosAdicionais($nota, $imagens['qrCode']);
        $limiteDosItens = self::FUNDO - $dadosAdicionais['altura'] - self::ESPACO;

        $rascunho = [];
        $inicioPrimeira = $this->blocosDaPrimeiraFolha($rascunho, $nota, $imagens, '1/1');
        $inicioSeguintes = $this->cabecalho($rascunho, $nota, $imagens, self::TOPO, '1/1') + self::ESPACO
            + self::TITULO + self::CABECALHO_ITENS;

        $distribuicao = $this->distribuir(
            array_column($itens, 'altura'),
            $limiteDosItens - $inicioPrimeira,
            $limiteDosItens - $inicioSeguintes,
        );
        $distribuicao = array_pad($distribuicao, count($dadosAdicionais['trechos']), []);
        $total = count($distribuicao);

        $folhas = [];

        foreach ($distribuicao as $indice => $itensDaFolha) {
            $folha = [];
            $numeroFolha = ($indice + 1).'/'.$total;

            if ($indice === 0) {
                $y = $this->blocosDaPrimeiraFolha($folha, $nota, $imagens, $numeroFolha);
            } else {
                $y = $this->cabecalhoItens($folha, $this->cabecalho($folha, $nota, $imagens, self::TOPO, $numeroFolha) + self::ESPACO);
            }

            foreach ($itensDaFolha as $indiceItem) {
                $y = $this->posicionar($folha, $itens[$indiceItem]['elementos'], $y);
            }

            $this->completarGrade($folha, $y, $limiteDosItens);
            $this->posicionar($folha, $this->dadosAdicionaisDaFolha($dadosAdicionais, $indice), self::FUNDO - $dadosAdicionais['altura']);

            if ($nota['situacao']['marcas'] !== []) {
                $folha[] = ['tipo' => 'marca', 'linhas' => [...$nota['situacao']['marcas'], 'SEM VALOR FISCAL'], 'detalhe' => $nota['situacao']['detalhe']];
            }

            $folhas[] = $folha;
        }

        return $folhas;
    }

    /**
     * As colunas dos itens descem até o fim do espaço da folha, como no formulário impresso.
     *
     * @param  list<array<string, mixed>>  $folha
     */
    private function completarGrade(array &$folha, float $y, float $limite): void
    {
        if ($limite - $y < 1) {
            return;
        }

        $x = self::ESQUERDA;

        foreach (self::COLUNAS_ITEM as $largura) {
            $folha[] = $this->retangulo($x, $y, $largura, $limite - $y);
            $x += $largura;
        }
    }

    /** Maior fonte, até a desejada, em que o texto cabe numa linha da largura dada. */
    private function caber(string $texto, float $largura, float $tamanho): float
    {
        $util = $largura - 2 * self::RECUO;
        $necessario = $this->medidor->largura($texto, $tamanho);

        return $necessario <= $util ? $tamanho : floor($tamanho * $util / $necessario * 10) / 10;
    }

    /**
     * @param  list<float>  $alturas
     * @return list<list<int>> índices dos itens de cada folha
     */
    private function distribuir(array $alturas, float $espacoPrimeira, float $espacoSeguintes): array
    {
        $folhas = [[]];
        $livre = $espacoPrimeira;

        foreach ($alturas as $indice => $altura) {
            $folhaAtual = count($folhas) - 1;
            $folhaVazia = $folhas[$folhaAtual] === [];

            if ($altura > $livre && (! $folhaVazia || $folhaAtual === 0)) {
                $folhas[] = [];
                $folhaAtual++;
                $livre = $espacoSeguintes;
            }

            $folhas[$folhaAtual][] = $indice;
            $livre -= $altura;
        }

        return $folhas;
    }

    /**
     * @param  list<array<string, mixed>>  $folha
     * @param  array<string, mixed>  $nota
     * @param  array{codigoBarras: string, codigoContingencia: ?string, qrCode: ?string, logo: ?string}  $imagens
     */
    private function blocosDaPrimeiraFolha(array &$folha, array $nota, array $imagens, string $numeroFolha): float
    {
        $y = $this->canhoto($folha, $nota, self::TOPO);
        $y = $this->cabecalho($folha, $nota, $imagens, $y, $numeroFolha) + self::ESPACO;
        $y = $this->destinatario($folha, $nota['destinatario'], $y) + self::ESPACO;

        if ($nota['duplicatas'] !== []) {
            $y = $this->duplicatas($folha, $nota['duplicatas'], $y) + self::ESPACO;
        }

        $y = $this->totais($folha, $nota['totais'], $y) + self::ESPACO;

        if ($nota['issqn'] !== null) {
            $y = $this->issqn($folha, $nota['issqn'], $y) + self::ESPACO;
        }

        $y = $this->transporte($folha, $nota['transporte'], $y) + self::ESPACO;

        return $this->cabecalhoItens($folha, $y);
    }

    /** @param list<array<string, mixed>> $folha */
    private function canhoto(array &$folha, array $nota, float $y): float
    {
        $largura = 161.5;
        $alturaTexto = 8.0;
        $recebedor = 'RECEBEMOS DE '.mb_strtoupper($nota['emitente']['nome'])
            .' OS PRODUTOS/SERVIÇOS CONSTANTES DA NOTA FISCAL ELETRÔNICA INDICADA AO LADO';

        $folha[] = $this->retangulo(self::ESQUERDA, $y, $largura, $alturaTexto);
        $folha[] = $this->texto(self::ESQUERDA, $y + 2.6, $largura, $this->linhas(
            $this->medidor->quebrar($recebedor, $largura - 2 * self::RECUO, 6, true), 'negrito'
        ), 6, 2.6);
        $this->linhaDeCaixas($folha, $y + $alturaTexto, 7.6, [
            [48.7, 'DATA DE RECEBIMENTO', ''],
            [112.8, 'IDENTIFICAÇÃO E ASSINATURA DO RECEBEDOR', ''],
        ]);

        $xNumero = self::ESQUERDA + $largura;
        $folha[] = $this->retangulo($xNumero, $y, self::LARGURA - $largura, 15.6);
        $folha[] = $this->texto($xNumero, $y + 3.5, self::LARGURA - $largura, [[['NF-e', 'negrito']]], 10, 4.2, 'C');
        $folha[] = $this->texto($xNumero, $y + 7.8, self::LARGURA - $largura, [
            [['Nº '.$nota['numero'], '']],
            [['SÉRIE '.$nota['serie'], '']],
        ], 7, 2.6, 'C');

        $folha[] = ['tipo' => 'corte', 'y' => $y + 17.2];

        return $y + 18.6;
    }

    /**
     * Emitente, DANFE e chave, mais natureza, inscrições e regime. Repete em todas as folhas.
     *
     * @param  list<array<string, mixed>>  $folha
     * @param  array{codigoBarras: string, codigoContingencia: ?string, qrCode: ?string, logo: ?string}  $imagens
     */
    private function cabecalho(array &$folha, array $nota, array $imagens, float $y, string $numeroFolha): float
    {
        $emitente = $nota['emitente'];
        $larguraEmitente = 60.7;
        $larguraDanfe = 44.5;
        $larguraChave = self::LARGURA - $larguraEmitente - $larguraDanfe;
        $altura = 23.5;

        $folha[] = $this->retangulo(self::ESQUERDA, $y, $larguraEmitente, $altura);
        $xTexto = self::ESQUERDA;
        $larguraTexto = $larguraEmitente;

        if ($imagens['logo'] !== null) {
            $folha[] = ['tipo' => 'imagem', 'x' => self::ESQUERDA + 1.5, 'y' => $y + 3, 'w' => 18, 'h' => 17.5, 'src' => $imagens['logo']];
            $xTexto += 20;
            $larguraTexto -= 20;
        }

        $nome = $this->medidor->quebrar($emitente['nome'], $larguraTexto - 2 * self::RECUO, 9, true);
        $endereco = [];

        foreach (['logradouro', 'municipio', 'telefone'] as $campo) {
            array_push($endereco, ...$this->medidor->quebrar($emitente[$campo], $larguraTexto - 2 * self::RECUO, 7));
        }

        $alturaConteudo = count($nome) * 3.6 + count($endereco) * 2.9;
        $yTexto = $y + max(1, ($altura - $alturaConteudo) / 2);
        $folha[] = $this->texto($xTexto, $yTexto, $larguraTexto, $this->linhas($nome, 'negrito'), 9, 3.6, 'C');
        $folha[] = $this->texto($xTexto, $yTexto + count($nome) * 3.6, $larguraTexto, $this->linhas($endereco, ''), 7, 2.9, 'C');

        $xDanfe = self::ESQUERDA + $larguraEmitente;
        $folha[] = $this->retangulo($xDanfe, $y, $larguraDanfe, $altura);
        $folha[] = $this->texto($xDanfe, $y + 1, $larguraDanfe, [[['DANFE', 'negrito']]], 11, 4.5, 'C');
        $subtitulo = 'DOCUMENTO AUXILIAR DA NOTA FISCAL ELETRÔNICA';
        $folha[] = $this->texto($xDanfe, $y + 5.3, $larguraDanfe, [[[$subtitulo, 'rotulo']]], $this->caber($subtitulo, $larguraDanfe, 5), 2.2, 'C');
        $folha[] = $this->retangulo($xDanfe + ($larguraDanfe - 6.4) / 2, $y + 8.4, 6.4, 5.4);
        $folha[] = $this->texto($xDanfe + ($larguraDanfe - 6.4) / 2, $y + 9.6, 6.4, [[[$nota['tipoOperacao'], 'negrito']]], 8, 3, 'C');
        $folha[] = $this->texto($xDanfe, $y + 15.2, $larguraDanfe, [
            [["0 - ENTRADA\u{00A0}\u{00A0}\u{00A0}1 - SAÍDA", '']],
            [['Nº '.$nota['numero'], '']],
            [["SÉRIE {$nota['serie']}\u{00A0}\u{00A0}\u{00A0}FOLHA {$numeroFolha}", '']],
        ], 6.5, 2.5, 'C');

        $xChave = $xDanfe + $larguraDanfe;
        $folha[] = $this->retangulo($xChave, $y, $larguraChave, 8.4);
        $folha[] = ['tipo' => 'imagem', 'x' => $xChave + 8, 'y' => $y + 0.6, 'w' => $larguraChave - 16, 'h' => 7.2, 'src' => $imagens['codigoBarras']];
        $folha[] = $this->caixa($xChave, $y + 8.4, $larguraChave, 8.5, 'CHAVE DE ACESSO', $nota['chaveFormatada'], 'C', 'destaque');
        $folha[] = $this->retangulo($xChave, $y + 16.9, $larguraChave, $altura - 16.9);
        if ($imagens['codigoContingencia'] !== null) {
            $folha[] = ['tipo' => 'imagem', 'x' => $xChave + 8, 'y' => $y + 17.5, 'w' => $larguraChave - 16, 'h' => $altura - 18.1, 'src' => $imagens['codigoContingencia']];
        } else {
            $consulta = [
                ['Consulte a autenticidade no portal nacional da NF-e ', 'rotulo'],
                ['www.nfe.fazenda.gov.br/portal', 'link'],
                [' ou no site da SEFAZ autorizadora', 'rotulo'],
            ];
            $tamanhoConsulta = $this->caber(implode('', array_column($consulta, 0)), $larguraChave, 5.3);
            $folha[] = $this->texto($xChave, $y + 18.6, $larguraChave, [$consulta], $tamanhoConsulta, 2.4);
        }

        $y += $altura;
        $this->linhaDeCaixas($folha, $y, self::LINHA_CABECALHO, [
            [$larguraEmitente + $larguraDanfe, 'NATUREZA DA OPERAÇÃO', $nota['naturezaOperacao']],
            $nota['chaveContingencia'] === null
                ? [$larguraChave, 'PROTOCOLO DE AUTORIZAÇÃO DE USO', $nota['protocolo'], 'R']
                : [$larguraChave, 'DADOS DA NF-E', Formata::chave($nota['chaveContingencia']), 'R'],
        ], 'cabecalho');
        $y += self::LINHA_CABECALHO;
        $this->linhaDeCaixas($folha, $y, self::LINHA_CABECALHO, [
            [60.7, 'INSCRIÇÃO ESTADUAL', $emitente['inscricaoEstadual']],
            [69.8, 'INSCRIÇÃO ESTADUAL DO SUBSTITUTO TRIBUTÁRIO', $emitente['inscricaoEstadualSubstituto']],
            [64.5, 'CNPJ / CPF', $emitente['documento'], 'R'],
        ], 'cabecalho');
        $y += self::LINHA_CABECALHO;
        // O tipo de regime de apuração ainda não tem tag publicada: a NT manda reservar o campo em branco.
        $this->linhaDeCaixas($folha, $y, self::LINHA_CABECALHO, [
            [95.0, 'CÓDIGO DO REGIME TRIBUTÁRIO', $emitente['regimeTributario']],
            [100.0, 'TIPO DE REGIME DE APURAÇÃO DO IBS E DA CBS', ''],
        ], 'cabecalho');

        return $y + self::LINHA_CABECALHO;
    }

    /** @param list<array<string, mixed>> $folha */
    private function destinatario(array &$folha, array $destinatario, float $y): float
    {
        $y = $this->faixa($folha, $y, 'DESTINATÁRIO / REMETENTE');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [109.0, 'NOME / RAZÃO SOCIAL', $destinatario['nome']],
            [50.0, 'CNPJ / CPF', $destinatario['documento']],
            [36.0, 'DATA DE EMISSÃO', $destinatario['dataEmissao']],
        ]);
        $y += self::LINHA;
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [89.6, 'ENDEREÇO', $destinatario['endereco']],
            [46.9, 'BAIRRO / DISTRITO', $destinatario['bairro']],
            [22.5, 'CEP', $destinatario['cep']],
            [36.0, 'DATA DE ENTRADA / SAÍDA', $destinatario['dataSaida']],
        ]);
        $y += self::LINHA;
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [58.4, 'MUNICÍPIO', $destinatario['municipio']],
            [35.0, 'FONE / FAX', $destinatario['telefone']],
            [15.6, 'UF', $destinatario['uf']],
            [50.0, 'INSCRIÇÃO ESTADUAL', $destinatario['inscricaoEstadual']],
            [36.0, 'HORA DE SAÍDA', $destinatario['horaSaida']],
        ]);

        return $y + self::LINHA;
    }

    /**
     * @param  list<array<string, mixed>>  $folha
     * @param  list<array{numero: string, vencimento: string, valor: string}>  $duplicatas
     */
    private function duplicatas(array &$folha, array $duplicatas, float $y): float
    {
        $y = $this->faixa($folha, $y, 'FATURA / DUPLICATAS');

        foreach (array_chunk($duplicatas, 3) as $linha) {
            $caixas = [];
            $linha = array_pad($linha, 3, ['numero' => '', 'vencimento' => '', 'valor' => '']);

            foreach ($linha as $duplicata) {
                array_push(
                    $caixas,
                    [25.5, 'FATURA/DUPLICATA', $duplicata['numero']],
                    [20.5, 'VENCIMENTO', $duplicata['vencimento']],
                    [19.0, 'VALOR', $duplicata['valor']],
                );
            }

            $this->linhaDeCaixas($folha, $y, self::LINHA, $caixas);
            $y += self::LINHA;
        }

        return $y;
    }

    /** @param list<array<string, mixed>> $folha */
    private function totais(array &$folha, array $totais, float $y): float
    {
        $y = $this->faixa($folha, $y, 'TOTAL DOS PRODUTOS E TOTAL DA NOTA');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [43.6, 'VALOR TOTAL DOS PRODUTOS', $totais['produtos']],
            [38.4, 'VALOR DO FRETE', $totais['frete']],
            [38.9, 'VALOR DO SEGURO', $totais['seguro']],
            [35.6, 'DESCONTO', $totais['desconto']],
            [38.5, 'OUTRAS DESPESAS', $totais['outrasDespesas']],
        ]);
        $y += self::LINHA;
        $this->linhaDeCaixas($folha, $y, self::LINHA, [[self::LARGURA, 'VALOR TOTAL DA NOTA', $totais['nota']]]);
        $y += self::LINHA + self::ESPACO;

        $y = $this->faixa($folha, $y, 'TOTAL DO ICMS / IPI');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [43.6, 'BASE DE CÁLCULO DO ICMS', $totais['baseIcms']],
            [38.4, 'VALOR DO ICMS', $totais['icms']],
            [38.9, 'BASE DE CÁLCULO DO ICMS ST', $totais['baseIcmsSt']],
            [35.6, 'VALOR DO ICMS ST', $totais['icmsSt']],
            [38.5, 'VALOR DO IPI', $totais['ipi']],
        ]);
        $y += self::LINHA;
        $y = $this->linhaOpcional($folha, $y, $totais['fcp'], [48.7, 43.6, 48.8, 53.9]);
        $y = $this->linhaOpcional($folha, $y, $totais['icmsMonofasico'], [48.7, 43.6, 48.8, 53.9]);
        $y += self::ESPACO;

        $y = $this->faixa($folha, $y, 'TOTAL DO IBS / CBS / IS');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [52.5, 'VALOR DA CBS', $totais['cbs']],
            [47.5, 'VALOR DO IBS UF', $totais['ibsUf']],
            [48.8, 'VALOR DO IBS MUNICÍPIO', $totais['ibsMunicipio']],
            [46.2, 'VALOR DO IMPOSTO SELETIVO', $totais['impostoSeletivo']],
        ]);
        $y += self::LINHA;

        return $this->linhaOpcional($folha, $y, $totais['ibsCbsMonofasico'], [48.7, 33.8, 63.8, 48.7]);
    }

    /**
     * @param  list<array<string, mixed>>  $folha
     * @param  list<array{0: string, 1: string}>|null  $campos
     * @param  list<float>  $larguras
     */
    private function linhaOpcional(array &$folha, float $y, ?array $campos, array $larguras): float
    {
        if ($campos === null) {
            return $y;
        }

        $caixas = [];

        foreach ($campos as $indice => [$rotulo, $valor]) {
            $caixas[] = [$larguras[$indice], $rotulo, $valor];
        }

        $this->linhaDeCaixas($folha, $y, self::LINHA, $caixas);

        return $y + self::LINHA;
    }

    /** @param list<array<string, mixed>> $folha */
    private function issqn(array &$folha, array $issqn, float $y): float
    {
        $y = $this->faixa($folha, $y, 'CÁLCULO DO ISSQN');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [54.6, 'INSCRIÇÃO MUNICIPAL', $issqn['inscricaoMunicipal']],
            [46.8, 'VALOR TOTAL DOS SERVIÇOS', $issqn['servicos']],
            [46.8, 'BASE DE CÁLCULO DO ISSQN', $issqn['base']],
            [46.8, 'VALOR DO ISSQN', $issqn['issqn']],
        ]);

        return $y + self::LINHA;
    }

    /** @param list<array<string, mixed>> $folha */
    private function transporte(array &$folha, array $transporte, float $y): float
    {
        $y = $this->faixa($folha, $y, 'TRANSPORTADOR / VOLUMES TRANSPORTADOS');
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [58.4, 'RAZÃO SOCIAL', $transporte['nome']],
            [27.3, 'FRETE POR CONTA', $transporte['modalidadeFrete']],
            [27.3, 'CÓDIGO ANTT', $transporte['codigoAntt']],
            [27.3, 'PLACA DO VEÍCULO', $transporte['placa']],
            [15.2, 'UF', $transporte['ufVeiculo']],
            [39.5, 'CNPJ / CPF', $transporte['documento']],
        ]);
        $y += self::LINHA;
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [77.9, 'ENDEREÇO', $transporte['endereco']],
            [47.0, 'MUNICÍPIO', $transporte['municipio']],
            [15.5, 'UF', $transporte['uf']],
            [54.6, 'INSCRIÇÃO ESTADUAL', $transporte['inscricaoEstadual']],
        ]);
        $y += self::LINHA;
        $this->linhaDeCaixas($folha, $y, self::LINHA, [
            [31.1, 'QUANTIDADE', $transporte['quantidade']],
            [39.0, 'ESPÉCIE', $transporte['especie']],
            [31.1, 'MARCA', $transporte['marca']],
            [35.3, 'NUMERAÇÃO', $transporte['numeracao']],
            [29.2, 'PESO BRUTO', $transporte['pesoBruto']],
            [29.3, 'PESO LÍQUIDO', $transporte['pesoLiquido']],
        ]);

        return $y + self::LINHA;
    }

    /** @param list<array<string, mixed>> $folha */
    private function cabecalhoItens(array &$folha, float $y): float
    {
        $y = $this->faixa($folha, $y, 'DADOS DOS PRODUTOS / SERVIÇOS');
        $titulos = [
            [['DESCRIÇÃO DO PRODUTO / SERVIÇO']],
            [['CST /'], ['CFOP']],
            [['QTD / UN']],
            [['VLR UNIT']],
            [['VLR TOTAL']],
            [['BASES DE CÁLCULO']],
            [['ALÍQUOTAS']],
            [['VALOR DOS TRIBUTOS']],
        ];
        $x = self::ESQUERDA;

        foreach (self::COLUNAS_ITEM as $indice => $largura) {
            $folha[] = $this->retangulo($x, $y, $largura, self::CABECALHO_ITENS, true);
            $linhas = array_map(fn (array $linha): array => [[$linha[0], 'negrito']], $titulos[$indice]);
            $folha[] = $this->texto($x, $y + (self::CABECALHO_ITENS - count($linhas) * 2.2) / 2, $largura, $linhas, 5.3, 2.2, 'C');
            $x += $largura;
        }

        return $y + self::CABECALHO_ITENS;
    }

    /**
     * Uma faixa por item, com y relativo ao topo do item.
     *
     * @param  array<string, mixed>  $item
     * @return array{altura: float, elementos: list<array<string, mixed>>}
     */
    private function item(array $item): array
    {
        [$descricao, $cst, $quantidade, $unitario, $total, $bases, $aliquotas, $valores] = self::COLUNAS_ITEM;
        $util = fn (float $largura): float => $largura - 2 * self::RECUO;
        $lh = self::ENTRELINHA_ITEM;
        $fonte = self::FONTE_ITEM;

        $linhasDescricao = $this->linhas($this->medidor->quebrar($item['descricao'], $util($descricao), $fonte), '');
        $linhasInformacoes = $this->linhas($this->medidor->quebrar($item['informacoesAdicionais'], $util($descricao), $fonte), 'rotulo');
        $rodape = trim(($item['ncm'] !== '' ? "[NCM {$item['ncm']}] " : '')
            .($item['classificacaoTributaria'] !== '' ? "[cClassTrib {$item['classificacaoTributaria']}]" : ''));
        $linhasRodape = $this->linhas($this->medidor->quebrar($rodape, $util($descricao), $fonte), 'rotulo');

        $quantidadeLinhas = max(count($linhasDescricao) + count($linhasInformacoes) + count($linhasRodape), 4);
        $altura = $quantidadeLinhas * $lh + 1.2;
        $elementos = [];
        $x = self::ESQUERDA;

        foreach (self::COLUNAS_ITEM as $largura) {
            $elementos[] = $this->retangulo($x, 0, $largura, $altura);
            $x += $largura;
        }

        $x = self::ESQUERDA;
        $elementos[] = $this->texto($x, 0.6, $descricao, [...$linhasDescricao, ...$linhasInformacoes], $fonte, $lh);
        $elementos[] = $this->texto($x, 0.6 + ($quantidadeLinhas - count($linhasRodape)) * $lh, $descricao, $linhasRodape, $fonte, $lh, 'R');
        $x += $descricao;

        $elementos[] = $this->texto($x, 0.6, $cst, [
            $this->medidor->pontilhar('CST', $item['cst'], $util($cst), $fonte),
            $this->medidor->pontilhar('CFOP', $item['cfop'], $util($cst), $fonte),
        ], $fonte, $lh, 'L', 'item');
        $x += $cst;

        $elementos[] = $this->texto($x, 0.6, $quantidade, [
            [[$item['quantidade'], '']],
            [[$item['unidade'] === '' ? '' : '['.$item['unidade'].']', 'rotulo']],
        ], $fonte, $lh, 'C');
        $x += $quantidade;
        $elementos[] = $this->texto($x, 0.6, $unitario, [[[$item['valorUnitario'], '']]], $fonte, $lh, 'C');
        $x += $unitario;
        $elementos[] = $this->texto($x, 0.6, $total, [[[$item['valorTotal'], '']]], $fonte, $lh, 'C');
        $x += $total;

        $linhasBases = array_map(
            fn (array $base): array => $this->medidor->pontilhar($base[0], $base[1], $util($bases), $fonte),
            $item['bases'],
        );
        $elementos[] = $this->texto($x, 0.6, $bases, $linhasBases, $fonte, $lh, 'L', 'item');
        $x += $bases;

        foreach ([[$aliquotas, $item['aliquotas']], [$valores, $item['valores']]] as [$largura, $pares]) {
            $elementos[] = $this->pares($x, $largura, $pares);
            $x += $largura;
        }

        return ['altura' => $altura, 'elementos' => $elementos];
    }

    /**
     * "ICMS....12,00% / CBS....0,90%" em três linhas, com a barra alinhada entre elas.
     * Cada lado ganha a largura do seu maior par e a sobra é dividida em pontilhado.
     * Se nem assim couber (alíquota com quatro casas), a fonte da coluna diminui.
     *
     * @param  list<array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}>  $pares
     * @return array<string, mixed>
     */
    private function pares(float $x, float $largura, array $pares): array
    {
        $util = $largura - 2 * self::RECUO;
        $separador = ' / ';
        $natural = function (int $lado, float $fonte) use ($pares): float {
            $maior = 0.0;

            foreach ($pares as $par) {
                $maior = max($maior, $this->medidor->largura($par[$lado][0].'..'.$par[$lado][1], $fonte));
            }

            return $maior;
        };

        $fonte = self::FONTE_ITEM;
        $necessario = $natural(0, $fonte) + $this->medidor->largura($separador, $fonte) + $natural(1, $fonte);

        if ($necessario > $util) {
            $fonte = max(3.8, floor($fonte * $util / $necessario * 10) / 10);
        }

        $esquerda = $natural(0, $fonte);
        $direita = $natural(1, $fonte);
        $sobra = max(0, $util - $esquerda - $direita - $this->medidor->largura($separador, $fonte)) / 2;
        $linhas = [];

        foreach ($pares as $par) {
            $linhas[] = [
                ...$this->medidor->pontilhar($par[0][0], $par[0][1], $esquerda + $sobra, $fonte),
                [$separador, ''],
                ...$this->medidor->pontilhar($par[1][0], $par[1][1], $direita + $sobra, $fonte),
            ];
        }

        return $this->texto($x, 0.6, $largura, $linhas, $fonte, self::ENTRELINHA_ITEM, 'L', 'item');
    }

    /**
     * O quadro de dados adicionais vai no pé de todas as folhas, com altura limitada. Texto que cabe
     * num quadro se repete em todas; texto maior continua de folha em folha, e as folhas depois do
     * fim do texto mostram o quadro vazio.
     *
     * @return array{altura: float, trechos: list<list<array<string, mixed>>>, vazio: list<array<string, mixed>>}
     */
    private function dadosAdicionais(array $nota, ?string $qrCode): array
    {
        $larguraQr = $qrCode === null ? 0.0 : 40.0;
        $larguraBloco = self::LARGURA - ($qrCode === null ? 0.0 : $larguraQr + 1.5);
        $larguraInformacoes = round($larguraBloco * 0.57, 1);
        $texto = $nota['informacoesComplementares'];

        if ($nota['contingencia'] !== '') {
            $texto = trim($nota['contingencia'].' '.$texto);
        }

        if ($nota['homologacao']) {
            $texto = trim('NF-E EMITIDA EM AMBIENTE DE HOMOLOGAÇÃO - SEM VALOR FISCAL. '.$texto);
        }

        $trechos = array_chunk($this->medidor->quebrar($texto, $larguraInformacoes - 2 * self::RECUO, 6), self::MAXIMO_LINHAS_DADOS);
        $trechosDoFisco = array_chunk($this->medidor->quebrar($nota['reservadoAoFisco'], $larguraBloco - $larguraInformacoes - 2 * self::RECUO, 6), self::MAXIMO_LINHAS_DADOS);
        $quantidade = max(1, count($trechos), count($trechosDoFisco));
        $alturaCorpo = max(27.0, 3.2 + max(count($trechos[0] ?? []), count($trechosDoFisco[0] ?? [])) * 2.5 + 1);
        $quadro = fn (array $linhas, array $linhasDoFisco, bool $continuacao): array => $this->quadroDeDadosAdicionais(
            $linhas, $linhasDoFisco, $continuacao, $larguraBloco, $larguraInformacoes, $alturaCorpo, $qrCode,
        );

        $elementos = [];

        for ($indice = 0; $indice < $quantidade; $indice++) {
            $elementos[] = $quadro($trechos[$indice] ?? [], $trechosDoFisco[$indice] ?? [], $indice > 0);
        }

        return [
            'altura' => 5.0 + $alturaCorpo,
            'trechos' => $elementos,
            'vazio' => $quadro([], [], false),
        ];
    }

    /**
     * @param  array{altura: float, trechos: list<list<array<string, mixed>>>, vazio: list<array<string, mixed>>}  $dadosAdicionais
     * @return list<array<string, mixed>>
     */
    private function dadosAdicionaisDaFolha(array $dadosAdicionais, int $indice): array
    {
        if (count($dadosAdicionais['trechos']) === 1) {
            return $dadosAdicionais['trechos'][0];
        }

        return $dadosAdicionais['trechos'][$indice] ?? $dadosAdicionais['vazio'];
    }

    /**
     * @param  list<string>  $linhas
     * @param  list<string>  $linhasDoFisco
     * @return list<array<string, mixed>> com y relativo
     */
    private function quadroDeDadosAdicionais(array $linhas, array $linhasDoFisco, bool $continuacao, float $larguraBloco, float $larguraInformacoes, float $alturaCorpo, ?string $qrCode): array
    {
        $sufixo = $continuacao ? ' (CONTINUAÇÃO)' : '';

        $elementos = [];
        $elementos[] = $this->retangulo(self::ESQUERDA, 0, $larguraBloco, 5.0, true);
        $elementos[] = $this->texto(self::ESQUERDA, 1.2, $larguraBloco, [[['DADOS ADICIONAIS', 'negrito']]], 7.5, 3);
        $elementos[] = $this->retangulo(self::ESQUERDA, 5.0, $larguraInformacoes, $alturaCorpo);
        $elementos[] = $this->texto(self::ESQUERDA, 5.5, $larguraInformacoes, [[['INFORMAÇÕES COMPLEMENTARES'.$sufixo, 'rotulo']]], 5, 2.2);
        $elementos[] = $this->texto(self::ESQUERDA, 7.9, $larguraInformacoes, $this->linhas($linhas, ''), 6, 2.5);
        $elementos[] = $this->retangulo(self::ESQUERDA + $larguraInformacoes, 5.0, $larguraBloco - $larguraInformacoes, $alturaCorpo);
        $elementos[] = $this->texto(self::ESQUERDA + $larguraInformacoes, 5.5, $larguraBloco - $larguraInformacoes, [[['RESERVADO AO FISCO'.$sufixo, 'rotulo']]], 5, 2.2);
        $elementos[] = $this->texto(self::ESQUERDA + $larguraInformacoes, 7.9, $larguraBloco - $larguraInformacoes, $this->linhas($linhasDoFisco, ''), 6, 2.5);

        if ($qrCode !== null) {
            $larguraQr = 40.0;
            $xQr = self::ESQUERDA + self::LARGURA - $larguraQr;
            $lado = min($larguraQr - 8, $alturaCorpo - 4);
            $elementos[] = $this->retangulo($xQr, 0, $larguraQr, 5.0, true);
            $elementos[] = $this->texto($xQr, 1.2, $larguraQr, [[['QR CODE', 'negrito']]], 7.5, 3, 'C');
            $elementos[] = $this->retangulo($xQr, 5.0, $larguraQr, $alturaCorpo);
            $elementos[] = ['tipo' => 'imagem', 'x' => $xQr + ($larguraQr - $lado) / 2, 'y' => 5.0 + ($alturaCorpo - $lado) / 2, 'w' => $lado, 'h' => $lado, 'src' => $qrCode];
        }

        return $elementos;
    }

    /**
     * @param  list<array<string, mixed>>  $folha
     * @param  list<array<string, mixed>>  $elementos  com y relativo
     */
    private function posicionar(array &$folha, array $elementos, float $y): float
    {
        $fim = $y;

        foreach ($elementos as $elemento) {
            $elemento['y'] += $y;
            $fim = max($fim, $elemento['y'] + ($elemento['h'] ?? 0));
            $folha[] = $elemento;
        }

        return $fim;
    }

    /** @param list<array<string, mixed>> $folha */
    private function faixa(array &$folha, float $y, string $titulo): float
    {
        $folha[] = $this->retangulo(self::ESQUERDA, $y, self::LARGURA, self::TITULO, true);
        $folha[] = $this->texto(self::ESQUERDA, $y + 0.5, self::LARGURA, [[[$titulo, 'negrito']]], 7, 2.8);

        return $y + self::TITULO;
    }

    /**
     * @param  list<array<string, mixed>>  $folha
     * @param  list<array{0: float, 1: string, 2: string, 3?: string}>  $caixas  [largura, rótulo, valor, alinhamento]
     */
    private function linhaDeCaixas(array &$folha, float $y, float $altura, array $caixas, string $estilo = ''): void
    {
        $x = self::ESQUERDA;

        foreach ($caixas as $caixa) {
            $folha[] = $this->caixa($x, $y, $caixa[0], $altura, $caixa[1], $caixa[2], $caixa[3] ?? 'L', $estilo);
            $x += $caixa[0];
        }
    }

    /** @return array<string, mixed> */
    private function caixa(float $x, float $y, float $w, float $h, string $rotulo, string $valor, string $alinhamento = 'L', string $estilo = ''): array
    {
        return ['tipo' => 'caixa', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rotulo' => $rotulo, 'valor' => $valor, 'alinhamento' => $alinhamento, 'estilo' => $estilo];
    }

    /** @return array<string, mixed> */
    private function retangulo(float $x, float $y, float $w, float $h, bool $fundo = false): array
    {
        return ['tipo' => 'retangulo', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'fundo' => $fundo];
    }

    /**
     * @param  list<list<array{0: string, 1: string}>>  $linhas
     * @return array<string, mixed>
     */
    private function texto(float $x, float $y, float $w, array $linhas, float $tamanho, float $entrelinha, string $alinhamento = 'L', string $estilo = ''): array
    {
        return ['tipo' => 'texto', 'x' => $x, 'y' => $y, 'w' => $w, 'linhas' => $linhas, 'tamanho' => $tamanho, 'entrelinha' => $entrelinha, 'alinhamento' => $alinhamento, 'estilo' => $estilo];
    }

    /**
     * @param  list<string>  $textos
     * @return list<list<array{0: string, 1: string}>>
     */
    private function linhas(array $textos, string $classe): array
    {
        return array_map(fn (string $texto): array => [[$texto, $classe]], $textos);
    }
}
