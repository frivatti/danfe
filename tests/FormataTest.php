<?php

use Frivatti\Danfe\Formata;

it('formata números no padrão brasileiro', function () {
    expect(Formata::numero('24315.5'))->toBe('24.315,50')
        ->and(Formata::numero('10032.5', 3))->toBe('10.032,500')
        ->and(Formata::numero(null))->toBe('')
        ->and(Formata::numero(''))->toBe('');
});

it('mantém as casas do XML dentro do intervalo', function (string $valor, string $esperado) {
    expect(Formata::numeroFlexivel($valor, 2, 4))->toBe($esperado);
})->with([
    'inteiro' => ['2.4000000000', '2,40'],
    'três casas' => ['16329.2950', '16.329,295'],
    'quatro casas' => ['0.0723', '0,0723'],
]);

it('imprime a alíquota com duas a quatro casas', function () {
    expect(Formata::percentual('12.0000'))->toBe('12,00%')
        ->and(Formata::percentual('0.0723'))->toBe('0,0723%')
        ->and(Formata::percentual(null))->toBe('');
});

it('formata documentos, CEP, telefone e datas', function () {
    expect(Formata::documento('99999999000199'))->toBe('99.999.999/0001-99')
        ->and(Formata::documento('12345678901'))->toBe('123.456.789-01')
        ->and(Formata::cep('85880000'))->toBe('85880-000')
        ->and(Formata::telefone('4500000000'))->toBe('(45) 0000-0000')
        ->and(Formata::telefone('47900000000'))->toBe('(47) 90000-0000')
        ->and(Formata::data('2026-12-09T06:51:53-03:00'))->toBe('09/12/2026')
        ->and(Formata::hora('2026-12-09T06:51:53-03:00'))->toBe('06:51:53')
        ->and(Formata::numeroNota('9001'))->toBe('000.009.001')
        ->and(Formata::serie('1'))->toBe('001');
});
