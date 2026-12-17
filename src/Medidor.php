<?php

namespace Frivatti\Danfe;

use Dompdf\FontMetrics;

/**
 * Mede o texto com as mesmas métricas que o dompdf usa para desenhar. Com isso a quebra
 * de linhas e a paginação calculadas aqui batem com o PDF.
 */
final class Medidor
{
    public const FONTE = 'helvetica';

    private const PONTOS_POR_MM = 72 / 25.4;

    /** @var array<string, string> */
    private array $fontes = [];

    public function __construct(private readonly FontMetrics $metricas) {}

    public function largura(string $texto, float $tamanho, bool $negrito = false): float
    {
        return $this->metricas->getTextWidth($texto, $this->fonte($negrito), $tamanho) / self::PONTOS_POR_MM;
    }

    /**
     * Quebra por palavras; palavra maior que a largura é cortada por caracteres.
     *
     * @return list<string>
     */
    public function quebrar(string $texto, float $largura, float $tamanho, bool $negrito = false): array
    {
        $linhas = [];

        foreach (preg_split('/\R/u', trim($texto)) as $paragrafo) {
            $linha = '';

            foreach (preg_split('/\s+/u', trim($paragrafo), -1, PREG_SPLIT_NO_EMPTY) as $palavra) {
                $tentativa = $linha === '' ? $palavra : $linha.' '.$palavra;

                if ($this->largura($tentativa, $tamanho, $negrito) <= $largura) {
                    $linha = $tentativa;

                    continue;
                }

                if ($linha !== '') {
                    $linhas[] = $linha;
                }

                $linha = $palavra;

                while ($this->largura($linha, $tamanho, $negrito) > $largura && mb_strlen($linha) > 1) {
                    $corte = $this->caberAte($linha, $largura, $tamanho, $negrito);
                    $linhas[] = mb_substr($linha, 0, $corte);
                    $linha = mb_substr($linha, $corte);
                }
            }

            if ($linha !== '') {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /**
     * "ICMS.......1.680,00" na largura dada. Sem valor, o rótulo fica sozinho e o resto
     * é preenchido com espaço, para não sugerir um valor que o XML não tem.
     *
     * @return list<array{0: string, 1: string}> trechos [texto, classe]
     */
    public function pontilhar(string $rotulo, string $valor, float $largura, float $tamanho): array
    {
        $sobra = $largura - $this->largura($rotulo, $tamanho) - $this->largura($valor, $tamanho);
        $enchimento = $valor === '' ? "\u{00A0}" : '.';
        $quantidade = max(1, (int) floor($sobra / $this->largura($enchimento, $tamanho)));

        return [
            [$rotulo, 'rotulo'],
            [str_repeat($enchimento, $quantidade), 'pontos'],
            [$valor, ''],
        ];
    }

    private function caberAte(string $texto, float $largura, float $tamanho, bool $negrito): int
    {
        $corte = mb_strlen($texto);

        while ($corte > 1 && $this->largura(mb_substr($texto, 0, $corte), $tamanho, $negrito) > $largura) {
            $corte--;
        }

        return $corte;
    }

    private function fonte(bool $negrito): string
    {
        $estilo = $negrito ? 'bold' : 'normal';

        return $this->fontes[$estilo] ??= $this->metricas->getFont(self::FONTE, $estilo);
    }
}
