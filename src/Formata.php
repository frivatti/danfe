<?php

namespace Frivatti\Danfe;

/**
 * Formatação brasileira dos valores impressos no DANFE.
 * Valor ausente no XML vira texto vazio: o DANFE não imprime o que a nota não traz.
 */
final class Formata
{
    public static function numero(?string $valor, int $decimais = 2): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return number_format((float) $valor, $decimais, ',', '.');
    }

    /**
     * Mantém as casas que o XML traz dentro do intervalo: 2,40 e 16.329,295.
     */
    public static function numeroFlexivel(?string $valor, int $minimo, int $maximo): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        $texto = number_format((float) $valor, $maximo, ',', '.');
        $casasSobrando = $maximo - $minimo;

        while ($casasSobrando > 0 && str_ends_with($texto, '0')) {
            $texto = substr($texto, 0, -1);
            $casasSobrando--;
        }

        return $texto;
    }

    /** Alíquotas são 3v2-4 no leiaute: 0,0723% não pode virar 0,07%. */
    public static function percentual(?string $valor): string
    {
        $numero = self::numeroFlexivel($valor, 2, 4);

        return $numero === '' ? '' : $numero.'%';
    }

    public static function documento(?string $documento): string
    {
        $digitos = self::digitos($documento);

        if (strlen($digitos) === 14) {
            return substr($digitos, 0, 2).'.'.substr($digitos, 2, 3).'.'.substr($digitos, 5, 3)
                .'/'.substr($digitos, 8, 4).'-'.substr($digitos, 12, 2);
        }

        if (strlen($digitos) === 11) {
            return substr($digitos, 0, 3).'.'.substr($digitos, 3, 3).'.'.substr($digitos, 6, 3)
                .'-'.substr($digitos, 9, 2);
        }

        return $documento ?? '';
    }

    public static function cep(?string $cep): string
    {
        $digitos = self::digitos($cep);

        return strlen($digitos) === 8 ? substr($digitos, 0, 5).'-'.substr($digitos, 5) : ($cep ?? '');
    }

    public static function telefone(?string $telefone): string
    {
        $digitos = self::digitos($telefone);

        return match (strlen($digitos)) {
            10 => '('.substr($digitos, 0, 2).') '.substr($digitos, 2, 4).'-'.substr($digitos, 6),
            11 => '('.substr($digitos, 0, 2).') '.substr($digitos, 2, 5).'-'.substr($digitos, 7),
            default => $telefone ?? '',
        };
    }

    /** Data de um campo dhEmi/dhSaiEnt (2026-12-09T06:51:53-03:00) ou dVenc (2027-01-06). */
    public static function data(?string $dataHora): string
    {
        if ($dataHora === null || strlen($dataHora) < 10) {
            return '';
        }

        return substr($dataHora, 8, 2).'/'.substr($dataHora, 5, 2).'/'.substr($dataHora, 0, 4);
    }

    public static function hora(?string $dataHora): string
    {
        if ($dataHora === null || strlen($dataHora) < 19) {
            return '';
        }

        return substr($dataHora, 11, 8);
    }

    public static function chave(string $chave): string
    {
        return trim(chunk_split($chave, 4, ' '));
    }

    /** nNF com 9 dígitos em grupos de três: 000.324.465. */
    public static function numeroNota(?string $numero): string
    {
        $digitos = str_pad(self::digitos($numero), 9, '0', STR_PAD_LEFT);

        return substr($digitos, 0, 3).'.'.substr($digitos, 3, 3).'.'.substr($digitos, 6, 3);
    }

    public static function serie(?string $serie): string
    {
        return str_pad(self::digitos($serie), 3, '0', STR_PAD_LEFT);
    }

    private static function digitos(?string $texto): string
    {
        return implode('', array_filter(str_split($texto ?? ''), 'ctype_digit'));
    }
}
