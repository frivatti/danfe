<?php
/**
 * @var list<list<array<string, mixed>>> $folhas
 * @var string $estilo
 */
$e = static fn (?string $texto): string => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$mm = static fn (float $valor): string => number_format($valor, 2, '.', '').'mm';
$borda = 0.2;
$recuo = 0.8;
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style><?= $estilo ?></style>
</head>
<body>
<?php foreach ($folhas as $folha): ?>
<div class="folha">
<?php foreach ($folha as $elemento): ?>
<?php if ($elemento['tipo'] === 'retangulo'): ?>
    <div class="retangulo<?= $elemento['fundo'] ? ' fundo' : '' ?>" style="left: <?= $mm($elemento['x']) ?>; top: <?= $mm($elemento['y']) ?>; width: <?= $mm($elemento['w'] - $borda) ?>; height: <?= $mm($elemento['h'] - $borda) ?>;"></div>
<?php elseif ($elemento['tipo'] === 'caixa'): ?>
    <div class="caixa <?= $e($elemento['estilo']) ?>" style="left: <?= $mm($elemento['x']) ?>; top: <?= $mm($elemento['y']) ?>; width: <?= $mm($elemento['w'] - $borda - 2 * $recuo) ?>; height: <?= $mm($elemento['h'] - $borda) ?>; text-align: <?= ['L' => 'left', 'C' => 'center', 'R' => 'right'][$elemento['alinhamento']] ?>;">
        <div class="rotulo"><?= $e($elemento['rotulo']) ?></div>
        <div class="valor"><?= $e($elemento['valor']) ?></div>
    </div>
<?php elseif ($elemento['tipo'] === 'texto'): ?>
    <div class="texto <?= $e($elemento['estilo']) ?>" style="left: <?= $mm($elemento['x'] + $recuo) ?>; top: <?= $mm($elemento['y']) ?>; width: <?= $mm($elemento['w'] - 2 * $recuo) ?>; font-size: <?= $elemento['tamanho'] ?>pt; text-align: <?= ['L' => 'left', 'C' => 'center', 'R' => 'right'][$elemento['alinhamento']] ?>;">
<?php foreach ($elemento['linhas'] as $linha): ?>
        <div class="linha" style="height: <?= $mm($elemento['entrelinha']) ?>; line-height: <?= $mm($elemento['entrelinha']) ?>;"><?php foreach ($linha as [$trecho, $classe]): ?><span class="<?= $e($classe) ?>"><?= $e($trecho) ?></span><?php endforeach ?></div>
<?php endforeach ?>
    </div>
<?php elseif ($elemento['tipo'] === 'imagem'): ?>
    <img class="imagem" src="<?= $e($elemento['src']) ?>" style="left: <?= $mm($elemento['x']) ?>; top: <?= $mm($elemento['y']) ?>; width: <?= $mm($elemento['w']) ?>; height: <?= $mm($elemento['h']) ?>;" alt="">
<?php elseif ($elemento['tipo'] === 'corte'): ?>
    <div class="corte" style="top: <?= $mm($elemento['y']) ?>;"></div>
<?php elseif ($elemento['tipo'] === 'marca'): ?>
<?php foreach ([...$elemento['linhas'], ...($elemento['detalhe'] === '' ? [] : [$elemento['detalhe']])] as $ordem => $linhaDaMarca): ?>
    <div class="marca<?= $ordem >= count($elemento['linhas']) ? ' marca-detalhe' : '' ?>" style="top: <?= $mm(115 + $ordem * 17) ?>;"><?= $e($linhaDaMarca) ?></div>
<?php endforeach ?>
<?php endif ?>
<?php endforeach ?>
</div>
<?php endforeach ?>
</body>
</html>
