# frivatti/danfe

Gera o **DANFE da NF-e (modelo 55) no leiaute da Reforma Tributária**, conforme a
**NT 2026.010**, com os quadros de
**IBS, CBS e Imposto Seletivo**, em PDF, a partir do XML da nota.

```php
$pdf = (new \Frivatti\Danfe\Danfe($xml))->render();
```

---

## Instalação

```bash
composer require frivatti/danfe
```

**Requisitos:** PHP 8.2+, extensões `dom` e `gd`.
Usa [`dompdf/dompdf`](https://github.com/dompdf/dompdf) para o PDF e
[`tecnickcom/tc-lib-barcode`](https://github.com/tecnickcom/tc-lib-barcode) (1.x ou 2.x) para o código de barras e o QR Code.

## Uso

```php
use Frivatti\Danfe\Danfe;

// Só o XML (nfeProc ou NFe)
$pdf = (new Danfe($xml))->render();

// Com o logo do emitente (PNG ou JPEG)
$pdf = (new Danfe($xml))
    ->comLogo(file_get_contents('logo.png'))
    ->render();

// Em um controller Laravel
return response($pdf, 200, ['Content-Type' => 'application/pdf']);
```

O construtor lança `InvalidArgumentException` quando o conteúdo não é um XML válido ou não é uma NF-e modelo 55
(a NFC-e, modelo 65, tem outro leiaute).

## O que sai no DANFE

| Quadro | Observação |
|---|---|
| Canhoto, cabeçalho, chave e código de barras | O cabeçalho se repete em todas as folhas, com `FOLHA n/N` |
| Destinatário / remetente | |
| Fatura / duplicatas | Só quando a nota tem duplicatas |
| Total dos produtos e da nota, ICMS / IPI | Linhas de FCP, DIFAL e monofasia só quando há valor |
| **Total do IBS / CBS / IS** | Novo na reforma |
| ISSQN | Só quando a nota tem serviço |
| Transportador / volumes | |
| Itens | CST, CFOP, `[NCM] [cClassTrib]` e as bases, alíquotas e valores de ICMS, IBS UF, IBS Mun, CBS, IS e IPI |
| Dados adicionais | No pé de todas as folhas: informações complementares (`infCpl`), reservado ao fisco (`infAdFisco`) e o QR Code quando o XML traz |

### Regras de impressão

- **Alíquota efetiva:** com o grupo `gRed`, o item mostra `pAliqEfet` (NT 2026.010, item 4.3).
- **Tributo que não incide** no item sai como `0,00`, para a linha não ficar em branco.
- **Tributo calculado por outro método** (IPI por unidade, IS com alíquota específica, ICMS ou IBS/CBS monofásico)
  fica com base e alíquota **em branco**, em vez de um zero que contradiz o valor.
- **Informações complementares longas** continuam nas folhas seguintes, com o rótulo `(CONTINUAÇÃO)`;
  se o texto for maior que os itens, são acrescentadas folhas.
- **Nota sem valor fiscal** recebe marca d'água com o motivo e `SEM VALOR FISCAL`: homologação (`tpAmb = 2`),
  sem protocolo de autorização, denegada (com o motivo da SEFAZ) e cancelada (pelo `cStat` ou pelo evento de
  cancelamento que vier junto no XML).
- **Contingência** (`tpEmis` 2 a 7): o tipo, a entrada em contingência e a justificativa vão nos dados adicionais.
  Em FS e FS-DA sai também o segundo código de barras ("DADOS DA NF-E") e a falta de protocolo não é marcada.
- **Quadros facultativos** da NT (duplicatas, ISSQN, FCP/DIFAL, monofasia, QR Code) só aparecem quando o XML tem os dados.

## Como funciona

```
XML ──▶ LeitorXml ──▶ Leiaute ──▶ resources/danfe.php + danfe.css ──▶ dompdf ──▶ PDF
         (dados)     (posições em mm,
                      paginação)
```

| Classe | Papel |
|---|---|
| `Danfe` | API pública: recebe o XML, gera os códigos de barras e devolve o PDF |
| `LeitorXml` | Lê o XML e devolve os dados já formatados |
| `Leiaute` | Posiciona cada quadro em milímetros e distribui os itens pelas folhas |
| `Medidor` | Mede o texto com as métricas do próprio dompdf, para a quebra de linha bater com o PDF |
| `Formata` | Números, percentuais, CNPJ/CPF, CEP, telefone e datas no formato brasileiro |

## Desenvolvimento

```bash
composer install
vendor/bin/pest
```

Os testes usam `tests/fixtures/nfe_reforma.xml`, uma nota **inventada** (CNPJs, nomes, chave e protocolo fictícios).
Nunca adicione XML de nota real ao repositório.

## Versões

Segue [versionamento semântico](https://semver.org/lang/pt-BR/). O que vai para a `main` só chega aos sistemas
quando sai uma release:

- `v1.x.Y` — correção
- `v1.X.0` — novidade que não muda o uso
- `vX.0.0` — mudança que exige ajuste em quem usa

## Limitações

- Só o modelo **retrato**; o paisagem ainda não foi feito.
- O quadro "Tipo de regime de apuração do IBS e da CBS" sai em branco, porque o XML ainda não tem a tag (como manda a NT).
